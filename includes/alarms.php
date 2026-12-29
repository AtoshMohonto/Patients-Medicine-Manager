<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/schedule.php';
require_once __DIR__ . '/web_push.php';

/** Each alarm rings at its time and once more if a dose is still not marked as taken. */
const ALARM_REPEAT_MINUTES = 15;
/** How long after its time an alarm may still go out (late cron run, app opened a bit later). */
const ALARM_WINDOW_SECONDS = 840;

/** Time columns in alarm_settings. Doses with their own clock time ring at that time instead. */
const ALARM_TIME_COLUMNS = ['morning' => 'morning_time', 'afternoon' => 'noon_time', 'evening' => 'night_time'];

/** Every clock time at which one of this user's medicines is due. */
function customDoseTimes(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare('SELECT DISTINCT dose_times FROM prescription_items WHERE user_id = ? AND dose_times IS NOT NULL');
    $stmt->execute([$userId]);
    $times = parseDoseTimes(implode(',', $stmt->fetchAll(PDO::FETCH_COLUMN)), 100);
    $stmt = $pdo->prepare('SELECT DISTINCT intake_frequency FROM medicines WHERE user_id = ?');
    $stmt->execute([$userId]);
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $frequency) {
        $times = array_merge($times, parseDoseTimes((string) (frequencyDoses((string) $frequency)['dose_times'] ?? '')));
    }
    return array_values(array_unique($times));
}

function alarmSettings(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare('SELECT enabled, morning_time, noon_time, night_time FROM alarm_settings WHERE user_id = ?');
    $stmt->execute([$userId]);
    return $stmt->fetch() ?: ['enabled' => 0, 'morning_time' => '08:00:00', 'noon_time' => '14:00:00', 'night_time' => '21:00:00'];
}

/** The clock time of a dose, 'HH:MM': its own, or the alarm time for morning, noon and night. */
function doseClock(array $settings, string $period): string
{
    return isset(ALARM_TIME_COLUMNS[$period]) ? substr((string) $settings[ALARM_TIME_COLUMNS[$period]], 0, 5) : $period;
}

/**
 * From when a dose of that day can be marked as taken: 1 hour before its clock time, or 2 hours
 * before noon and night. Morning is open from 4:00, because people get up at different times.
 */
function doseOpensAt(array $settings, string $period, DateTimeImmutable $day): DateTimeImmutable
{
    $midnight = $day->setTime(0, 0);
    $opens = $day->modify($day->format('Y-m-d') . ' ' . doseClock($settings, $period))
        ->modify(isset(ALARM_TIME_COLUMNS[$period]) ? '-2 hours' : '-1 hour');
    if ($period === 'morning') {
        $opens = min($opens, $day->setTime(4, 0));
    }
    return max($opens, $midnight);
}

/**
 * After the times of a medicine were changed: a dose already taken today counts for the nearest new
 * time, so nobody is asked to take it a second time. $doses: the new doses, as itemDoses() gives them.
 */
function carryTodaysTicks(PDO $pdo, int $userId, ?int $memberId, string $name, array $doses): void
{
    $settings = alarmSettings($pdo, $userId);
    $key = [$userId, $memberId, $name, date('Y-m-d')];
    $where = 'user_id = ? AND family_member_id <=> ? AND medication_name = ? AND medication_date = ?';
    $stmt = $pdo->prepare("SELECT id, dose_period FROM daily_medications WHERE {$where} AND status = 'taken' ORDER BY id");
    $stmt->execute($key);
    $taken = array_column($stmt->fetchAll(), 'dose_period', 'id');
    $minutes = static function (string $period) use ($settings): int {
        [$hour, $minute] = explode(':', doseClock($settings, $period));
        return (int) $hour * 60 + (int) $minute;
    };
    $free = array_diff(array_map('strval', array_keys($doses)), $taken);
    $old = array_filter($taken, static fn (string $period): bool => !isset($doses[$period]));
    uasort($old, static fn (string $a, string $b): int => $minutes($a) <=> $minutes($b));
    foreach ($old as $id => $period) {
        if (!$free) {
            break;
        }
        usort($free, static fn (string $a, string $b): int => abs($minutes($a) - $minutes($period)) <=> abs($minutes($b) - $minutes($period)));
        $new = array_shift($free);
        $pdo->prepare("DELETE FROM daily_medications WHERE {$where} AND dose_period = ? AND status = 'pending'")->execute([...$key, $new]);
        $pdo->prepare('UPDATE daily_medications SET dose_period = ? WHERE id = ?')->execute([$new, $id]);
    }
}

/** Doses scheduled today for one period that are not marked as taken (same rules as the Today page). */
function pendingDoses(PDO $pdo, int $userId, string $period, DateTimeImmutable $now): array
{
    $stmt = $pdo->prepare(
        "SELECT family_member_id, medication_name FROM daily_medications
         WHERE user_id = ? AND medication_date = ? AND dose_period = ? AND status = 'taken'"
    );
    $stmt->execute([$userId, $now->format('Y-m-d'), $period]);
    $taken = [];
    foreach ($stmt->fetchAll() as $row) {
        $taken[(int) ($row['family_member_id'] ?? 0) . '|' . $row['medication_name']] = true;
    }

    $doses = [];
    foreach (dailyScheduleItems($pdo, $userId) as $item) {
        $dose = itemDoses($item)[$period] ?? null;
        if ($dose === null || isset($taken[(int) ($item['family_member_id'] ?? 0) . '|' . $item['medicine_name']])) {
            continue;
        }
        $course = computeCourseDuration($item, $now->setTime(0, 0));
        if ($course['is_completed'] || $course['is_future']) {
            continue;
        }
        $doses[] = [
            'name' => (string) $item['medicine_name'],
            'dose' => (string) $dose,
            'timing' => (string) $item['timing'],
            'patient' => (string) ($item['family_member_name'] ?? ''),
        ];
    }
    usort($doses, static fn (array $a, array $b): int => [$a['patient'], $a['name']] <=> [$b['patient'], $b['name']]);
    return $doses;
}

/** Today's alarm moments in time order: [key, period, timestamp]. */
function alarmSlots(array $settings, DateTimeImmutable $now, array $customTimes = []): array
{
    $slots = [];
    $times = array_map(static fn (string $column): string => (string) $settings[$column], ALARM_TIME_COLUMNS);
    foreach ($times + array_combine($customTimes, $customTimes) as $period => $clock) {
        $time = $now->modify($now->format('Y-m-d') . ' ' . $clock);
        foreach ([0, ALARM_REPEAT_MINUTES] as $repeat) {
            // The time is part of the key, so moving an alarm later the same day rings again
            $slots[] = [
                'key' => $time->format('Y-m-d Hi') . "|{$period}|{$repeat}",
                'period' => $period,
                'at' => $time->getTimestamp() + $repeat * 60,
            ];
        }
    }
    usort($slots, static fn(array $a, array $b): int => $a['at'] <=> $b['at']);
    return $slots;
}

/** Alarms that should be ringing now, each with its doses. */
function dueAlarms(PDO $pdo, int $userId, array $settings, DateTimeImmutable $now): array
{
    $due = [];
    foreach (alarmSlots($settings, $now, customDoseTimes($pdo, $userId)) as $slot) {
        $age = $now->getTimestamp() - $slot['at'];
        if ($age < 0 || $age > ALARM_WINDOW_SECONDS) {
            continue;
        }
        $doses = pendingDoses($pdo, $userId, $slot['period'], $now);
        if ($doses) {
            $due[] = ['key' => $slot['key'], 'title' => dosePeriodLabel((string) $slot['period']) . ' medicines', 'doses' => $doses];
        }
    }
    return $due;
}

function doseLines(array $doses): string
{
    $lines = array_map(
        static fn(array $d): string => $d['name'] . ' — ' . $d['dose'] . ($d['patient'] !== '' ? ' (' . $d['patient'] . ')' : ''),
        array_slice($doses, 0, 5)
    );
    $more = count($doses) - count($lines);
    if ($more > 0) {
        $lines[] = "+{$more}";
    }
    // Long names must not push the message over the 4 KB limit of push services
    return mb_substr(implode("\n", $lines), 0, 800);
}

function alarmNotification(array $alarm, string $language = 'en'): array
{
    // One tag per time: the repeat replaces the first notification, another time of day does not
    return ['title' => translateText('Time for your ' . lcfirst($alarm['title']), $language), 'body' => doseLines($alarm['doses']), 'tag' => 'mm-alarm-' . explode('|', $alarm['key'])[1]];
}

/** Called every minute by cron/send_alarms.php. Returns the number of notifications sent. */
function sendDueAlarms(PDO $pdo, ?DateTimeImmutable $now = null): int
{
    $now ??= new DateTimeImmutable();
    setAppSetting($pdo, 'alarm_cron_last_run', (string) time());
    $pdo->prepare('DELETE FROM alarm_log WHERE sent_at < ?')->execute([time() - 172800]);

    $users = $pdo->query(
        'SELECT a.*, u.language FROM alarm_settings a JOIN users u ON u.id = a.user_id
         WHERE a.enabled = 1 AND u.is_active = 1
           AND EXISTS (SELECT 1 FROM push_subscriptions s WHERE s.user_id = a.user_id)'
    )->fetchAll();

    $sent = 0;
    // Claiming the slot first keeps overlapping cron runs from sending it twice
    $claim = $pdo->prepare('INSERT IGNORE INTO alarm_log (user_id, slot_key, sent_at) VALUES (?, ?, ?)');
    foreach ($users as $settings) {
        $userId = (int) $settings['user_id'];
        foreach (dueAlarms($pdo, $userId, $settings, $now) as $alarm) {
            $claim->execute([$userId, $alarm['key'], time()]);
            if ($claim->rowCount() === 1) {
                $sent += pushToUser($pdo, $userId, alarmNotification($alarm, (string) $settings['language']))['sent'];
            }
        }
    }
    return $sent;
}

/**
 * Doses of $ownerId that should have been taken by now: at least $delay minutes late, today only.
 * With $window only those that became late in the last few minutes, for sending one alert.
 */
function missedDoses(PDO $pdo, int $ownerId, int $delay, DateTimeImmutable $now, bool $window = false): array
{
    // Looking from $delay minutes ago also covers a late evening dose after midnight
    $then = $window ? $now->modify("-{$delay} minutes") : $now;
    $missed = [];
    foreach (alarmSlots(alarmSettings($pdo, $ownerId), $then, customDoseTimes($pdo, $ownerId)) as $slot) {
        $late = $now->getTimestamp() - $slot['at'] - $delay * 60;
        if (!str_ends_with($slot['key'], '|0') || $late < 0 || ($window && $late > ALARM_WINDOW_SECONDS)) {
            continue;
        }
        $doses = pendingDoses($pdo, $ownerId, (string) $slot['period'], $then);
        if ($doses) {
            $missed[] = ['key' => $slot['key'], 'label' => dosePeriodLabel((string) $slot['period']), 'doses' => $doses];
        }
    }
    return $missed;
}

/** Tells family members about doses that were not marked as taken. Runs with the alarms every minute. */
function sendFamilyAlerts(PDO $pdo, ?DateTimeImmutable $now = null): int
{
    $now ??= new DateTimeImmutable();
    $links = $pdo->query(
        'SELECT c.user_id, c.caregiver_id, c.delay_minutes, o.name, r.language
         FROM care_links c
         JOIN users o ON o.id = c.user_id AND o.is_active = 1
         JOIN users r ON r.id = c.caregiver_id AND r.is_active = 1
         WHERE EXISTS (SELECT 1 FROM push_subscriptions s WHERE s.user_id = c.caregiver_id)'
    )->fetchAll();
    $claim = $pdo->prepare('INSERT IGNORE INTO alarm_log (user_id, slot_key, sent_at) VALUES (?, ?, ?)');
    $sent = 0;
    foreach ($links as $link) {
        foreach (missedDoses($pdo, (int) $link['user_id'], (int) $link['delay_minutes'], $now, true) as $missed) {
            $claim->execute([$link['caregiver_id'], 'm' . $link['user_id'] . '|' . $missed['key'], time()]);
            if ($claim->rowCount() === 1) {
                $sent += pushToUser($pdo, (int) $link['caregiver_id'], [
                    'title' => translateText('Missed dose', (string) $link['language']) . ': ' . $link['name'],
                    'body' => translateText($missed['label'], (string) $link['language']) . "\n" . doseLines($missed['doses']),
                    'tag' => 'mm-family-' . $link['user_id'] . '-' . explode('|', $missed['key'])[1],
                ])['sent'];
            }
        }
    }
    return $sent;
}

/** True if the server's scheduled job has run recently, i.e. alarms arrive with the app closed. */
function alarmCronWorking(PDO $pdo): bool
{
    return time() - (int) appSetting($pdo, 'alarm_cron_last_run', '0') < 900;
}
