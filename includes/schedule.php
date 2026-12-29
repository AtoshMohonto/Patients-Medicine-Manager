<?php
declare(strict_types=1);

/**
 * The one list of what has to be taken every day. Today, the alarms and the history all
 * use it, so a medicine is never shown in one place and forgotten in another.
 *
 * It holds the prescribed medicines plus every inventory medicine whose intake frequency
 * is a daily pattern ("1-0-1", "Every 8 hours", "06:00, 14:00, 22:00") and that no
 * prescription already covers.
 *
 * A dose belongs to a period: 'morning', 'afternoon', 'evening' or a clock time like '14:00'.
 * One medicine can have both, for example 1-0-1 and one more at 17:00.
 */
const DAY_PERIODS = ['morning' => 'Morning', 'afternoon' => 'Noon', 'evening' => 'Night'];

/** Four doses a day without getting up at night: hospitals call this "every 6 hours while awake". */
const FOUR_A_DAY_TIMES = '06:00,12:00,18:00,22:00';

/** Buttons that fill in the times of a medicine: [text => times]. */
const DOSE_TIME_PICKS = [
    'Every 6 hours (4 times a day)' => FOUR_A_DAY_TIMES,
    'Every 6 hours, day and night' => '00:00,06:00,12:00,18:00',
    'Every 8 hours' => '06:00,14:00,22:00',
    'Every 12 hours' => '08:00,20:00',
];

/** "6:00, 14:00 22:00" => ['06:00', '14:00', '22:00'], sorted and without repeats; [] if none is valid. */
function parseDoseTimes(string $text, int $max = 12): array
{
    $times = [];
    foreach (preg_split('/[,;\s]+/', trim($text)) ?: [] as $part) {
        if (preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', $part, $m)) {
            $times[] = sprintf('%02d:%02d', $m[1], $m[2]);
        }
    }
    sort($times);
    return array_slice(array_values(array_unique($times)), 0, $max);
}

/**
 * Clock times written in an inventory medicine's frequency ("Every 8 hours", "06:00, 14:00"), or null.
 * "Every 6 hours" and "1-1-1-1" leave the night free. "Every 6 hours, day and night" and
 * "Every 6 hours from 07:30" are exact to the hour.
 */
function parseFrequencyTimes(string $frequency): ?array
{
    if (preg_match('/^\s*(every\s+6\s*(hours?|hrs?|h)|(4|four)\s+times\s+(a|per)\s+day|[1১](\s*[-–+]\s*[1১]){3})\s*$/iu', $frequency)) {
        return parseDoseTimes(FOUR_A_DAY_TIMES);
    }
    $everyHours = [4 => '06:00', 6 => '06:00', 8 => '06:00', 12 => '08:00'];
    if (preg_match('/^\s*every\s+(\d{1,2})\s*(?:hours?|hrs?|h)(?:\s+from\s+(\d{1,2}:\d{2})|,?\s+day\s+and\s+night)?\s*$/i', $frequency, $m) && isset($everyHours[(int) $m[1]])) {
        [$start, $minute] = explode(':', parseDoseTimes($m[2] ?? '')[0] ?? $everyHours[(int) $m[1]]);
        return parseDoseTimes(implode(',', array_map(static fn (int $h): string => (((int) $start + $h) % 24) . ':' . $minute, range(0, 23, (int) $m[1]))));
    }
    return preg_match('/^\s*\d{1,2}:\d{2}(\s*[,;]\s*\d{1,2}:\d{2})*\s*$/', $frequency) ? (parseDoseTimes($frequency) ?: null) : null;
}

/** The doses of one schedule item: [period => amount]. Empty for medicines taken only when needed. */
function itemDoses(array $item): array
{
    $doses = [
        'morning' => trim((string) ($item['morning_dose'] ?? '')),
        'afternoon' => trim((string) ($item['noon_dose'] ?? '')),
        'evening' => trim((string) ($item['night_dose'] ?? '')),
    ];
    return array_filter($doses, static fn (string $dose): bool => $dose !== '' && $dose !== '0')
        + array_fill_keys(parseDoseTimes((string) ($item['dose_times'] ?? '')), trim((string) ($item['times_dose'] ?? '')) ?: '1');
}

function isDosePeriod(string $period): bool
{
    return isset(DAY_PERIODS[$period]) || preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $period) === 1;
}

function dosePeriodLabel(string $period): string
{
    return DAY_PERIODS[$period] ?? (isDosePeriod($period) ? date('g:i A', (int) strtotime("2000-01-01 {$period}")) : ucfirst($period));
}

/** The part of the day a dose is listed under on Today; 'late' is the afternoon, between noon and night. */
function dosePeriodGroup(string $period): string
{
    return isset(DAY_PERIODS[$period]) ? $period : ($period < '12:00' ? 'morning' : ($period < '15:00' ? 'afternoon' : ($period < '19:00' ? 'late' : 'evening')));
}

/** "1-0-1", "1 × 06:00, 14:00, 22:00", "1-0-1 + 1 × 17:00" or "As needed" */
function dosePatternLabel(array $item): string
{
    $doses = itemDoses($item);
    $times = array_diff_key($doses, DAY_PERIODS);
    $parts = [];
    if (count($doses) > count($times)) {
        $parts[] = ($doses['morning'] ?? '0') . '-' . ($doses['afternoon'] ?? '0') . '-' . ($doses['evening'] ?? '0');
    }
    if ($times) {
        $parts[] = reset($times) . ' × ' . implode(', ', array_keys($times));
    }
    return $parts ? implode(' + ', $parts) : 'As needed';
}

/** The box a dose is taken from: the linked one, else the best match by name. */
function matchInventoryForItem(array $item, array $medicines): ?array
{
    $clean = mb_strtolower(trim((string) $item['medicine_name']));
    $best = null;
    $bestScore = -1;
    foreach ($medicines as $m) {
        if (!empty($item['inventory_medicine_id']) && (int) $m['id'] === (int) $item['inventory_medicine_id']) {
            return $m;
        }
        $mn = mb_strtolower(trim((string) $m['medicine_name']));
        if ($mn === '' || ($clean !== $mn && !str_starts_with($clean, $mn . ' '))) {
            continue;
        }
        $score = (!empty($m['is_shared']) ? 10 : 0) + ((($m['family_member_id'] ?? null) == ($item['family_member_id'] ?? null)) ? 5 : 0) + (!empty($m['deduct_on_take']) ? 2 : 0);
        if ($score > $bestScore) {
            $bestScore = $score;
            $best = $m;
        }
    }
    return $best;
}

/** Frequency of a medicine whose doses are in a prescription. Not a daily pattern, so it is never scheduled twice. */
const FREQUENCY_FROM_PRESCRIPTION = 'As prescribed';

/**
 * Gives a prescribed medicine its own entry in the medicine list, so its stock can be counted.
 * Uses the entry it already has. $ownOnly: another person's medicine of the same name does not count.
 * Returns the medicine id, or null when the course is over.
 */
function ensureStockRecord(PDO $pdo, int $userId, array $item, bool $ownOnly): ?int
{
    if (computeCourseDuration($item)['is_completed']) {
        return null;
    }
    $stmt = $pdo->prepare('SELECT * FROM medicines WHERE user_id = ? ORDER BY id');
    $stmt->execute([$userId]);
    $medicines = $stmt->fetchAll();
    if ($ownOnly) {
        $medicines = array_filter($medicines, static fn (array $m): bool => !empty($m['is_shared'])
            || (int) $m['family_member_id'] === (int) $item['family_member_id']
            || (int) $m['id'] === (int) $item['inventory_medicine_id']);
    }
    if ($match = matchInventoryForItem($item, $medicines)) {
        return (int) $match['id'];
    }
    $isDrops = $item['form_type'] === 'Drops';
    $pdo->prepare(
        'INSERT INTO medicines (user_id, medicine_name, form_type, dosage_strength, intake_frequency, stock_quantity, start_date, duration_value, duration_unit, is_lifetime, deduct_on_take, open_shelf_days, eye_target, family_member_id, prescription_id)
         VALUES (?, ?, ?, "Not specified", ?, 0, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([
        $userId, $item['medicine_name'], $item['form_type'], FREQUENCY_FROM_PRESCRIPTION, $item['start_date'],
        $item['duration_value'], $item['duration_unit'], $item['is_lifetime'],
        in_array($item['form_type'], ['Drops', 'Syrup', 'Inhaler', 'Ointment'], true) ? 0 : 1,
        $isDrops ? 28 : null, $isDrops ? ($item['eye_target'] ?: 'both') : null,
        $item['family_member_id'], $item['prescription_id'],
    ]);
    $id = (int) $pdo->lastInsertId();
    $pdo->prepare('UPDATE prescription_items SET inventory_medicine_id = ? WHERE id = ? AND user_id = ?')->execute([$id, $item['id'], $userId]);
    return $id;
}

function createMissingStockRecords(PDO $pdo, int $userId): void
{
    $stmt = $pdo->prepare('SELECT * FROM prescription_items WHERE user_id = ? ORDER BY id');
    $stmt->execute([$userId]);
    foreach ($stmt->fetchAll() as $item) {
        ensureStockRecord($pdo, $userId, $item, false);
    }
}

/** Who takes each medicine now: [medicine id => schedule items]. */
function medicineTakers(array $scheduleItems, array $medicines): array
{
    $takers = [];
    foreach ($scheduleItems as $item) {
        $box = computeCourseDuration($item)['is_completed'] ? null : matchInventoryForItem($item, $medicines);
        if ($box !== null) {
            $takers[(int) $box['id']][] = $item;
        }
    }
    return $takers;
}

/** "2 strips + 4 pieces", or '' when the strip size is not known. */
function stockPackLabel(int $stock, ?int $packSize): string
{
    if ($packSize === null || $packSize < 2 || $stock < $packSize) {
        return '';
    }
    $strips = intdiv($stock, $packSize);
    $loose = $stock % $packSize;
    return $strips . ($strips === 1 ? ' strip' : ' strips') . ($loose ? " + {$loose}" . ($loose === 1 ? ' piece' : ' pieces') : '');
}

/** An optional price typed by a person: null when empty. */
function parsePrice(mixed $value): ?float
{
    $value = trim((string) $value);
    return $value === '' ? null : round(max(0.0, min(99999999.0, (float) $value)), 2);
}

/** An optional number of pieces per strip: null when empty or zero. */
function parsePackSize(mixed $value): ?int
{
    return max(0, min(10000, (int) $value)) ?: null;
}

/** How many days each medicine lasts at today's schedule: [medicine id => days]. */
function stockDaysLeft(array $scheduleItems, array $medicines): array
{
    $perDay = [];
    foreach ($scheduleItems as $item) {
        $course = computeCourseDuration($item);
        $box = $course['is_completed'] || $course['is_future'] ? null : matchInventoryForItem($item, $medicines);
        if ($box === null || empty($box['deduct_on_take'])) {
            continue;
        }
        foreach (itemDoses($item) as $dose) {
            $perDay[(int) $box['id']] = ($perDay[(int) $box['id']] ?? 0) + parseDoseCount((string) $dose);
        }
    }
    $days = [];
    foreach ($medicines as $m) {
        if (isset($perDay[(int) $m['id']])) {
            $days[(int) $m['id']] = intdiv((int) $m['stock_quantity'], $perDay[(int) $m['id']]);
        }
    }
    return $days;
}

function stockDaysLabel(int $days): string
{
    return $days === 0 ? 'Less than a day left' : ($days === 1 ? 'About 1 day left' : "About {$days} days left");
}

/** Below this many the medicine counts as low stock. */
const LOW_STOCK_DEFAULT = 10;

function medicineIsLowStock(array $medicine): bool
{
    return (int) $medicine['stock_quantity'] < (int) ($medicine['low_stock_limit'] ?? LOW_STOCK_DEFAULT);
}

/**
 * How many doses were due from $fromDate until today, counted from the day tracking began.
 * $member: 'all', 'self' or a family member id.
 */
function expectedDoses(array $scheduleItems, string $fromDate, string $member = 'all'): int
{
    $today = new DateTimeImmutable('today');
    $expected = 0;
    foreach ($scheduleItems as $item) {
        if (($member === 'self' && $item['family_member_id'] !== null)
            || ($member !== 'all' && $member !== 'self' && (int) $item['family_member_id'] !== (int) $member)) {
            continue;
        }
        $course = computeCourseDuration($item, $today);
        $start = max($fromDate, trackingStart($item));
        $end = $today->format('Y-m-d');
        if (!$course['is_lifetime'] && !empty($course['end_date'])) {
            // end_date is the first day after the course, so the last dose day is the day before it
            $end = min($end, (new DateTimeImmutable($course['end_date']))->modify('-1 day')->format('Y-m-d'));
        }
        if ($start <= $end) {
            $days = (int) (new DateTimeImmutable($start))->diff(new DateTimeImmutable($end))->format('%a') + 1;
            $expected += $days * count(itemDoses($item));
        }
    }
    return $expected;
}

/** First day on which a missing dose counts as missed. */
function trackingStart(array $item): string
{
    return max((string) $item['start_date'], (string) ($item['tracking_start_date'] ?: substr((string) $item['created_at'], 0, 10)));
}

function adherencePercent(int $taken, int $expected): ?int
{
    return $expected > 0 ? min(100, (int) round($taken / $expected * 100)) : ($taken > 0 ? 100 : null);
}

/** "1-0-1 (Morning & Night)" => ['1', '0', '1']; null if it is not a morning-noon-night pattern. */
function parseDoseFrequency(string $frequency): ?array
{
    $bangla = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];
    $frequency = str_replace($bangla, array_map('strval', range(0, 9)), $frequency);
    $dose = '(\d{1,3}(?:[.\/]\d{1,2})?)';
    // Four times a day ("1-1-1-1") has clock times instead, see parseFrequencyTimes()
    if (!preg_match("~^\s*{$dose}\s*[-–+]\s*{$dose}\s*[-–+]\s*{$dose}(?!\s*[-–+/.\d])~u", $frequency, $m)) {
        return null;
    }
    $doses = array_map(static fn (string $d): string => (float) $d > 0 ? $d : '0', [$m[1], $m[2], $m[3]]);
    return $doses === ['0', '0', '0'] ? null : $doses;
}

/** The dose fields for an inventory medicine's frequency, also as dosePatternLabel() writes it; null if it is not a daily pattern. */
function frequencyDoses(string $frequency): ?array
{
    $rest = trim($frequency);
    $amount = '1';
    $periods = parseDoseFrequency($rest);
    if ($periods !== null) {
        $rest = '';
    } elseif (preg_match('~^(\S+)\s\+\s((?:\S+\s*×\s*)?\d{1,2}:\d{2}.*)$~u', $rest, $m) && ($periods = parseDoseFrequency($m[1])) !== null) {
        $rest = $m[2];
    }
    if (preg_match('~^(\d{1,3}(?:[./]\d{1,2})?)\s*×\s*(.+)$~u', $rest, $m)) {
        [, $amount, $rest] = $m;
    }
    $times = $rest === '' ? null : parseFrequencyTimes($rest);
    if ($times === null && ($periods === null || $rest !== '')) {
        return null;
    }
    return [
        'morning_dose' => $periods[0] ?? '0',
        'noon_dose' => $periods[1] ?? '0',
        'night_dose' => $periods[2] ?? '0',
        'dose_times' => $times === null ? null : implode(',', $times),
        'times_dose' => $times === null ? null : $amount,
    ];
}

/** The name an inventory medicine has on Today and in the dose history. */
function inventoryDoseName(array $medicine): string
{
    $base = trim((string) $medicine['medicine_name']);
    $strength = trim((string) $medicine['dosage_strength']);
    $showStrength = $strength !== '' && strcasecmp($strength, 'Not specified') !== 0 && mb_stripos($base, $strength) === false;
    return mb_substr($showStrength ? "{$base} {$strength}" : $base, 0, 150);
}

function dailyScheduleItems(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare(
        'SELECT pi.*, p.doctor_name, p.file_path, p.file_type, f.name AS family_member_name
         FROM prescription_items pi
         LEFT JOIN prescriptions p ON p.id = pi.prescription_id
         LEFT JOIN family_members f ON f.id = pi.family_member_id
         WHERE pi.user_id = ?
         ORDER BY pi.start_date DESC, pi.created_at DESC'
    );
    $stmt->execute([$userId]);
    $items = $stmt->fetchAll();

    // What prescriptions already cover: a linked medicine always, a medicine with the same name
    // unless it was added after both the prescription and the end of its course.
    $linked = [];
    $named = [];
    foreach ($items as $item) {
        if (!empty($item['inventory_medicine_id'])) {
            $linked[(int) $item['inventory_medicine_id']] = true;
        }
        $course = computeCourseDuration($item);
        $named[] = [
            'name' => mb_strtolower(trim((string) $item['medicine_name'])),
            'member' => (int) ($item['family_member_id'] ?? 0),
            'ended' => $course['is_completed'] ? $course['end_date'] : null,
            'created' => (string) $item['created_at'],
        ];
    }

    $stmt = $pdo->prepare(
        'SELECT m.*, f.name AS family_member_name
         FROM medicines m
         LEFT JOIN family_members f ON f.id = m.family_member_id
         WHERE m.user_id = ?
         ORDER BY m.stock_quantity > 0 DESC, m.expiry_date IS NULL, m.expiry_date, m.id'
    );
    $stmt->execute([$userId]);

    $seen = [];
    foreach ($stmt->fetchAll() as $medicine) {
        $doses = frequencyDoses((string) $medicine['intake_frequency']);
        if ($doses === null || isset($linked[(int) $medicine['id']])) {
            continue;
        }
        $base = trim((string) $medicine['medicine_name']);
        $name = inventoryDoseName($medicine);
        $member = (int) ($medicine['family_member_id'] ?? 0);
        $added = substr((string) $medicine['created_at'], 0, 10);

        $needle = mb_strtolower($base);
        foreach ($named as $rx) {
            $sameName = $rx['name'] === $needle || str_starts_with($rx['name'], $needle . ' ');
            $samePerson = $rx['member'] === $member || !empty($medicine['is_shared']);
            if ($sameName && $samePerson && ($rx['ended'] === null || $added < $rx['ended'] || $medicine['created_at'] <= $rx['created'])) {
                continue 2;
            }
        }
        // Two boxes of the same medicine are one dose; the box that expires first is used first
        $key = $member . '|' . mb_strtolower($name);
        if (isset($seen[$key])) {
            continue;
        }
        $seen[$key] = true;

        $items[] = $doses + [
            'id' => 0,
            'prescription_id' => 0,
            'family_member_id' => $medicine['family_member_id'],
            'inventory_medicine_id' => $medicine['id'],
            'medicine_name' => $name,
            'form_type' => $medicine['form_type'],
            'timing' => 'Any Time',
            'duration_days' => 0,
            'duration_value' => $medicine['duration_value'],
            'duration_unit' => $medicine['duration_unit'],
            'is_lifetime' => $medicine['is_lifetime'],
            'start_date' => $medicine['start_date'] ?: $added,
            'tracking_start_date' => max($added, (string) $medicine['tracking_start_date']),
            'eye_target' => $medicine['eye_target'],
            'is_antibiotic' => 0,
            'notes' => $medicine['special_instructions'],
            'created_at' => $medicine['created_at'],
            'doctor_name' => null,
            'file_path' => null,
            'file_type' => null,
            'family_member_name' => $medicine['family_member_name'],
        ];
    }
    return $items;
}
