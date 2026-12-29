<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/alarms.php';
requireAuth();

$pdo = getDbConnection();
$userId = (int) $_SESSION['user_id'];
$todayStr = date('Y-m-d');
$today = new DateTimeImmutable('today');

// Load family members
$stmt = $pdo->prepare('SELECT id, name, relationship FROM family_members WHERE user_id = ? ORDER BY name');
$stmt->execute([$userId]);
$familyMembers = $stmt->fetchAll();

// Optional family member filter
$filterMember = isset($_GET['member']) ? trim((string) $_GET['member']) : 'all';

// Prescribed medicines plus inventory medicines with a daily pattern
$scheduleItems = dailyScheduleItems($pdo, $userId);

// Preload user inventory medicines for live shared stock & eye-drop open-date badges
$stmt = $pdo->prepare('SELECT id, medicine_name, stock_quantity, low_stock_limit, is_shared, deduct_on_take, opened_date, open_shelf_days, eye_target, family_member_id, form_type FROM medicines WHERE user_id = ?');
$stmt->execute([$userId]);
$allInvMeds = $stmt->fetchAll();
$alarmTimes = alarmSettings($pdo, $userId);
$daysLeft = stockDaysLeft($scheduleItems, $allInvMeds);

// Load today's taken statuses from daily_medications
$takenMap = [];
$stmt = $pdo->prepare(
    'SELECT family_member_id, medication_name, dose_period, status
     FROM daily_medications
     WHERE user_id = ? AND medication_date = ?'
);
$stmt->execute([$userId, $todayStr]);
foreach ($stmt->fetchAll() as $row) {
    $key = ((int) ($row['family_member_id'] ?? 0)) . '|' . $row['medication_name'] . '|' . $row['dose_period'];
    $takenMap[$key] = $row['status'];
}

// Low stock count for compact alert pill
$lowStockCount = count(array_filter($allInvMeds, 'medicineIsLowStock'));

// People who asked this user to watch their doses
$stmt = $pdo->prepare('SELECT c.user_id, c.delay_minutes, u.name FROM care_links c JOIN users u ON u.id = c.user_id AND u.is_active = 1 WHERE c.caregiver_id = ? ORDER BY u.name');
$stmt->execute([$userId]);
$watched = $stmt->fetchAll();
foreach ($watched as &$person) {
    $person['missed'] = missedDoses($pdo, (int) $person['user_id'], (int) $person['delay_minutes'], new DateTimeImmutable());
}
unset($person);

// Upcoming buy/injection reminders (next 7 days or overdue)
$upcomingReminders = [];
try {
    $soonDate = $today->modify('+7 days')->format('Y-m-d');
    $remStmt = $pdo->prepare(
        'SELECT id, medicine_name, reminder_type, buy_quantity, due_date, preferred_shop
         FROM medicine_reminders
         WHERE user_id = ? AND status = "pending" AND due_date <= ?
         ORDER BY due_date ASC LIMIT 4'
    );
    $remStmt->execute([$userId, $soonDate]);
    $upcomingReminders = $remStmt->fetchAll();
} catch (Throwable $ignore) {
    $upcomingReminders = [];
}

$stmt = $pdo->prepare(
    'SELECT a.appointment_date, a.location, d.name AS doctor_name, f.name AS family_member_name
     FROM appointments a
     LEFT JOIN doctors d ON d.id = a.doctor_id
     LEFT JOIN family_members f ON f.id = a.family_member_id
     WHERE a.user_id = ? AND a.appointment_date >= ? AND a.appointment_date < ?
     ORDER BY a.appointment_date LIMIT 3'
);
$stmt->execute([$userId, $todayStr, $today->modify('+8 days')->format('Y-m-d')]);
$upcomingAppointments = $stmt->fetchAll();

$periodMeta = [
    'morning' => ['label' => 'Morning', 'icon' => 'sunrise'],
    'afternoon' => ['label' => 'Noon', 'icon' => 'sun'],
    'late' => ['label' => 'Afternoon', 'icon' => 'sunset'],
    'evening' => ['label' => 'Night', 'icon' => 'moon'],
];

$schedule = [
    'morning' => [],
    'afternoon' => [],
    'late' => [],
    'evening' => [],
];
$antibioticHistory = [];
$completedItems = [];
$totalDosesToday = 0;
$takenDosesToday = 0;
$endingSoonCount = 0;

foreach ($scheduleItems as $item) {
    // Filter by family member if selected
    if ($filterMember === 'self' && $item['family_member_id'] !== null) {
        continue;
    }
    if ($filterMember !== 'all' && $filterMember !== 'self' && (int) $item['family_member_id'] !== (int) $filterMember) {
        continue;
    }

    $dur = computeCourseDuration($item, $today);
    $item['duration_info'] = $dur;
    $item['days_left'] = $dur['days_left'];
    $item['is_lifetime'] = $dur['is_lifetime'];
    $item['is_future'] = $dur['is_future'];
    $item['is_completed'] = $dur['is_completed'];

    if (!empty($item['is_antibiotic'])) {
        $antibioticHistory[] = $item;
    }

    if ($item['is_completed']) {
        $completedItems[] = $item;
        continue;
    }

    if ($dur['is_ending_soon']) {
        $endingSoonCount++;
    }

    if ($item['is_future']) {
        continue;
    }

    foreach (itemDoses($item) as $periodKey => $doseVal) {
        $group = dosePeriodGroup((string) $periodKey);
        $lookupKey = ((int) ($item['family_member_id'] ?? 0)) . '|' . $item['medicine_name'] . '|' . $periodKey;
        $isTaken = ($takenMap[$lookupKey] ?? 'pending') === 'taken';
        $totalDosesToday++;
        if ($isTaken) {
            $takenDosesToday++;
        }

        $schedule[$group][] = [
            'item' => $item,
            'inv' => matchInventoryForItem($item, $allInvMeds),
            'period' => $periodKey,
            'period_label' => dosePeriodLabel((string) $periodKey),
            'dose_label' => (string) $doseVal,
            'taken' => $isTaken,
            'opens' => doseOpensAt($alarmTimes, (string) $periodKey, $today),
        ];
    }
}
// Few medicines have an afternoon dose, so that button is there only when needed
if (!$schedule['late']) {
    unset($periodMeta['late']);
}
$now = new DateTimeImmutable();

// Within a time of day: before meal, after meal, any time, then doses with their own clock time
$mealOrder = ['Before Meal' => 0, 'After Meal' => 1, 'Any Time' => 2];
$doseGroups = [];
foreach ($schedule as $periodKey => $entries) {
    $groups = [];
    foreach ($entries as $entry) {
        $hasClock = !isset(DAY_PERIODS[$entry['period']]);
        $timing = isset($mealOrder[$entry['item']['timing']]) ? $entry['item']['timing'] : 'Any Time';
        $key = $hasClock ? '9' . $entry['period'] : (string) $mealOrder[$timing];
        $groups[$key]['label'] = $hasClock ? $entry['period_label'] : $timing;
        $groups[$key]['entries'][] = $entry;
    }
    ksort($groups, SORT_STRING);
    $doseGroups[$periodKey] = $groups;
}

/** Marks every dose inside the nearest [data-dose-scope]. */
function renderTakeAllButton(array $entries, bool $main): void
{
    if (count($entries) < 2) {
        return; // a single dose has its own circle
    }
    $left = array_filter($entries, static fn (array $entry): bool => !$entry['taken']);
    $due = array_filter($left, static fn (array $entry): bool => $entry['opens'] <= new DateTimeImmutable());
    $state = $due ? 'take' : ($left ? 'wait' : 'done');
    ?>
    <button type="button" data-take-all="<?= $state ?>" <?= $state === 'done' ? 'disabled' : '' ?>
            class="take-all <?= $main ? 'take-all-main' : '' ?> shrink-0 inline-flex items-center justify-center gap-1.5 rounded-full px-3.5 min-h-[40px] text-xs font-semibold cursor-pointer">
        <?= icon('check', 'w-3.5 h-3.5') ?>
        <span><?= ['take' => 'Mark all taken', 'wait' => 'Not time yet', 'done' => 'All taken'][$state] ?></span>
    </button>
    <?php
}

$progressPct = $totalDosesToday > 0 ? (int) round(($takenDosesToday / $totalDosesToday) * 100) : 0;
$ringRadius = 30;
$ringCircumference = round(2 * M_PI * $ringRadius, 2);
$ringOffset = round($ringCircumference * (1 - ($progressPct / 100)), 2);

$hour = (int) date('G');
$greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
$firstName = explode(' ', trim((string) ($_SESSION['name'] ?? 'Patient')))[0];

$pageTitle = 'Today';
require_once __DIR__ . '/../../includes/header.php';
?>
<div class="flex-1 flex">
    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>
    <main class="flex-1 min-w-0 p-4 sm:p-6 lg:p-8 mobile-nav-spacer">
        <div class="max-w-5xl mx-auto space-y-5 sm:space-y-6">

            <!-- Watch-Style Today Progress Hero -->
            <section class="rounded-3xl bg-gradient-to-br from-teal-700 via-teal-800 to-slate-900 p-5 sm:p-7 text-white shadow-sm">
                <div class="flex items-center justify-between gap-4">
                    <div class="min-w-0">
                        <p class="text-xs font-medium text-teal-200"><?= e(date('l, F j')) ?></p>
                        <h1 class="mt-1 text-xl sm:text-2xl font-bold tracking-tight truncate"><?= e($greeting) ?>, <?= e($firstName) ?></h1>
                        <p class="mt-1.5 text-sm text-teal-100 tabular-nums" id="dose-summary-text">
                            <?php if ($totalDosesToday === 0): ?>
                                No doses scheduled for today
                            <?php elseif ($takenDosesToday === $totalDosesToday): ?>
                                All <?= $totalDosesToday ?> dose<?= $totalDosesToday === 1 ? '' : 's' ?> completed today
                            <?php else: ?>
                                <?= $takenDosesToday ?> of <?= $totalDosesToday ?> dose<?= $totalDosesToday === 1 ? '' : 's' ?> taken today
                            <?php endif; ?>
                        </p>
                    </div>

                    <!-- Circular Progress Ring -->
                    <div class="relative h-20 w-20 shrink-0 flex items-center justify-center" aria-label="Daily medication progress">
                        <svg class="h-20 w-20 -rotate-90" viewBox="0 0 76 76">
                            <circle class="progress-ring-track" cx="38" cy="38" r="<?= $ringRadius ?>" fill="none" stroke-width="7"/>
                            <circle id="dose-progress-ring"
                                    class="progress-ring-value"
                                    cx="38" cy="38" r="<?= $ringRadius ?>"
                                    fill="none" stroke="#ffffff" stroke-width="7" stroke-linecap="round"
                                    stroke-dasharray="<?= $ringCircumference ?>"
                                    stroke-dashoffset="<?= $ringOffset ?>"
                                    data-circumference="<?= $ringCircumference ?>"/>
                        </svg>
                        <span id="dose-progress-pct" class="absolute text-base font-bold tabular-nums"><?= $progressPct ?>%</span>
                    </div>
                </div>

                <!-- Compact Glance Stats -->
                <div class="mt-5 grid grid-cols-3 gap-2.5 sm:gap-3 pt-4 border-t border-white/15">
                    <div class="rounded-2xl bg-glass/10 px-3 py-2.5 backdrop-blur-sm">
                        <p class="text-[11px] font-medium text-teal-100">Remaining</p>
                        <p id="dose-remaining-count" class="mt-0.5 text-lg font-bold tabular-nums"><?= max(0, $totalDosesToday - $takenDosesToday) ?></p>
                    </div>
                    <a href="<?= e(appUrl('modules/medicines/view.php')) ?>" class="rounded-2xl bg-glass/10 hover:bg-glass/15 px-3 py-2.5 backdrop-blur-sm transition">
                        <p class="text-[11px] font-medium text-teal-100">Low Stock</p>
                        <p class="mt-0.5 text-lg font-bold tabular-nums <?= $lowStockCount > 0 ? 'text-amber-300' : '' ?>"><?= $lowStockCount ?></p>
                    </a>
                    <div class="rounded-2xl bg-glass/10 px-3 py-2.5 backdrop-blur-sm">
                        <p class="text-[11px] font-medium text-teal-100">Ending Soon</p>
                        <p class="mt-0.5 text-lg font-bold tabular-nums <?= $endingSoonCount > 0 ? 'text-amber-300' : '' ?>"><?= $endingSoonCount ?></p>
                    </div>
                </div>
            </section>

            <?php if ($watched): ?>
                <section class="app-card rounded-3xl p-4 sm:p-5">
                    <div class="flex items-center justify-between mb-3">
                        <div class="flex items-center gap-2">
                            <span class="inline-flex h-8 w-8 items-center justify-center rounded-xl bg-teal-50 text-teal-700"><?= icon('heart-pulse', 'w-4 h-4') ?></span>
                            <h2 class="text-sm font-bold text-slate-900">Family doses today</h2>
                        </div>
                        <a href="<?= e(appUrl('modules/family/alerts.php')) ?>" class="py-2 text-xs font-semibold text-teal-800 hover:underline">Manage</a>
                    </div>
                    <div class="space-y-2">
                        <?php foreach ($watched as $person): ?>
                            <div class="rounded-2xl border p-3 <?= $person['missed'] ? 'border-rose-200 bg-rose-50' : 'border-slate-200 bg-slate-50' ?>">
                                <p class="text-sm font-semibold text-slate-900"><?= e($person['name']) ?></p>
                                <?php foreach ($person['missed'] as $missed): ?>
                                    <p class="mt-0.5 text-xs text-rose-700"><strong>Missed dose</strong> · <span><?= e($missed['label']) ?></span>: <span><?= e(implode(', ', array_column($missed['doses'], 'name'))) ?></span></p>
                                <?php endforeach; ?>
                                <?php if (!$person['missed']): ?>
                                    <p class="mt-0.5 text-xs text-slate-600">No missed doses so far today</p>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>

            <?php if (!empty($upcomingReminders)): ?>
                <section class="app-card rounded-3xl p-4 sm:p-5 border-amber-200/80 bg-amber-50/40">
                    <div class="flex items-center justify-between mb-3">
                        <div class="flex items-center gap-2">
                            <span class="inline-flex h-8 w-8 items-center justify-center rounded-xl bg-amber-100 text-amber-800">
                                <?= icon('bell', 'w-4 h-4') ?>
                            </span>
                            <h2 class="text-sm font-bold text-slate-900">Upcoming Refills &amp; Injections</h2>
                        </div>
                        <a href="<?= e(appUrl('modules/reminders/index.php')) ?>" class="py-2 text-xs font-semibold text-teal-800 hover:underline">View all</a>
                    </div>
                    <div class="grid gap-2 sm:grid-cols-2">
                        <?php foreach ($upcomingReminders as $rem):
                            $isOverdue = $rem['due_date'] < $todayStr;
                            ?>
                            <a href="<?= e(appUrl('modules/reminders/index.php')) ?>" class="flex items-center justify-between gap-3 rounded-2xl border <?= $isOverdue ? 'border-rose-200 bg-rose-50/60' : 'border-amber-200/70 bg-white' ?> p-3 hover:border-teal-300 transition">
                                <div class="min-w-0">
                                    <p class="text-sm font-semibold text-slate-900 truncate"><?= e($rem['medicine_name']) ?></p>
                                    <p class="text-xs text-slate-500 truncate">Buy: <?= e($rem['buy_quantity']) ?><?= !empty($rem['preferred_shop']) ? ' · ' . e($rem['preferred_shop']) : '' ?></p>
                                </div>
                                <span class="shrink-0 rounded-full px-2.5 py-0.5 text-[11px] font-semibold tabular-nums <?= $isOverdue ? 'bg-rose-100 text-rose-700' : 'bg-amber-100 text-amber-800' ?>">
                                    <?= $isOverdue ? 'Overdue' : e($rem['due_date']) ?>
                                </span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>

            <?php if (!empty($upcomingAppointments)): ?>
                <a href="<?= e(appUrl('modules/appointments/index.php')) ?>" class="block app-card rounded-3xl p-4 sm:p-5 hover:border-teal-300 transition">
                    <span class="flex items-center gap-2 mb-2">
                        <span class="inline-flex h-8 w-8 items-center justify-center rounded-xl bg-teal-50 text-teal-700"><?= icon('calendar', 'w-4 h-4') ?></span>
                        <span class="text-sm font-bold text-slate-900">Doctor visits this week</span>
                    </span>
                    <?php foreach ($upcomingAppointments as $visit): ?>
                        <span class="block text-sm text-slate-700">
                            <strong class="font-semibold tabular-nums"><?= e(date('D, M j · g:i A', (int) strtotime((string) $visit['appointment_date']))) ?></strong>
                            — <?= e(doctorLabel($visit['doctor_name'], 'Doctor visit')) ?><?= $visit['family_member_name'] ? ' · ' . e($visit['family_member_name']) : '' ?><?= $visit['location'] ? ' · ' . e($visit['location']) : '' ?>
                        </span>
                    <?php endforeach; ?>
                </a>
            <?php endif; ?>

            <!-- Filter Bar: Period Pills + Family Selector -->
            <section class="space-y-2.5">
                <div class="flex items-center gap-2 overflow-x-auto no-scrollbar pb-0.5" role="tablist" aria-label="Time of day">
                    <button type="button" data-period-tab="all" class="period-tab shrink-0 inline-flex items-center gap-1.5 rounded-full bg-slate-900 text-white px-4 py-2 text-xs font-semibold min-h-[40px] transition cursor-pointer">
                        <span>All</span>
                        <span class="rounded-full bg-glass/10 px-1.5 py-0.5 text-[10px] tabular-nums"><?= $totalDosesToday ?></span>
                    </button>
                    <?php foreach ($periodMeta as $key => $meta): ?>
                        <button type="button" data-period-tab="<?= e($key) ?>" class="period-tab shrink-0 inline-flex items-center gap-1.5 rounded-full bg-white border border-slate-200 text-slate-600 px-4 py-2 text-xs font-semibold min-h-[40px] hover:border-slate-300 transition cursor-pointer">
                            <?= icon($meta['icon'], 'w-3.5 h-3.5') ?>
                            <span><?= e($meta['label']) ?></span>
                            <span class="rounded-full bg-slate-100 px-1.5 py-0.5 text-[10px] text-slate-600 tabular-nums"><?= count($schedule[$key]) ?></span>
                        </button>
                    <?php endforeach; ?>
                </div>

                <?php if (!empty($familyMembers)): ?>
                    <nav class="flex items-center gap-2 overflow-x-auto no-scrollbar pb-0.5" aria-label="Filter by family member">
                        <?php foreach (['all' => 'Everyone', 'self' => 'Myself'] + array_column($familyMembers, 'name', 'id') as $memberKey => $memberName):
                            $isChosen = (string) $memberKey === $filterMember; ?>
                            <a href="<?= e(appUrl('modules/dashboard/index.php?member=' . $memberKey)) ?>" data-member-tab <?= $isChosen ? 'aria-current="true"' : '' ?>
                               class="person-chip shrink-0 inline-flex items-center gap-1.5 rounded-full px-4 py-2 text-xs font-semibold min-h-[40px]">
                                <?= icon($memberKey === 'all' ? 'users' : 'user', 'w-3.5 h-3.5') ?>
                                <span><?= e($memberName) ?></span>
                            </a>
                        <?php endforeach; ?>
                    </nav>
                <?php endif; ?>
            </section>

            <!-- Today's Dose Checklist -->
            <?php if ($totalDosesToday === 0): ?>
                <section class="app-card rounded-3xl p-8 sm:p-10 text-center">
                    <span class="inline-flex h-12 w-12 items-center justify-center rounded-2xl bg-teal-50 text-teal-700">
                        <?= icon('pill', 'w-6 h-6') ?>
                    </span>
                    <h2 class="mt-4 text-base font-bold text-slate-900">Your schedule is clear</h2>
                    <p class="mt-1.5 text-sm text-slate-500 max-w-sm mx-auto">Add a medicine with a daily pattern such as 1-0-1, or a full prescription, and its doses appear here.</p>
                    <div class="mt-5 flex flex-col sm:flex-row justify-center gap-2.5">
                        <a href="<?= e(appUrl('modules/medicines/add.php')) ?>" class="btn-primary">
                            <?= icon('plus', 'w-4 h-4') ?>
                            <span>Add Medicine</span>
                        </a>
                        <a href="<?= e(appUrl('modules/prescriptions/add.php')) ?>" class="btn-secondary">
                            <?= icon('file-text', 'w-4 h-4') ?>
                            <span>Add Prescription</span>
                        </a>
                    </div>
                </section>
            <?php else: ?>
                <div class="space-y-4">
                    <?php foreach ($periodMeta as $periodKey => $meta): ?>
                        <?php if (empty($schedule[$periodKey])) continue; ?>
                        <section class="dose-group app-card rounded-3xl p-4 sm:p-5" data-period-section="<?= e($periodKey) ?>" data-dose-scope>
                            <div class="flex flex-wrap items-center justify-between gap-2 mb-3 px-1">
                                <div class="flex items-center gap-2">
                                    <span class="inline-flex h-8 w-8 items-center justify-center rounded-xl bg-teal-50 text-teal-700">
                                        <?= icon($meta['icon'], 'w-4 h-4') ?>
                                    </span>
                                    <div>
                                        <h2 class="text-sm font-bold text-slate-900"><?= e($meta['label']) ?></h2>
                                        <p class="text-xs font-medium text-slate-500 tabular-nums"><?= count($schedule[$periodKey]) ?> item<?= count($schedule[$periodKey]) === 1 ? '' : 's' ?></p>
                                    </div>
                                </div>
                                <?php renderTakeAllButton($schedule[$periodKey], true); ?>
                            </div>

                            <div class="space-y-2.5">
                                <?php
                                $dropsInPeriod = 0;
                                foreach ($schedule[$periodKey] as $enCheck) {
                                    if (($enCheck['item']['form_type'] ?? '') === 'Drops') $dropsInPeriod++;
                                }
                                if ($dropsInPeriod >= 2): ?>
                                    <div class="flex items-center gap-2 rounded-2xl border border-sky-200 bg-sky-50/70 px-3.5 py-2.5 text-xs font-medium text-sky-900">
                                        <?= icon('droplet', 'w-4 h-4 text-sky-700 shrink-0') ?>
                                        <span>Wait at least <strong>5 minutes</strong> between different eye drops.</span>
                                    </div>
                                <?php endif; ?>

                                <?php foreach ($doseGroups[$periodKey] as $group): ?>
                                <div class="space-y-2.5" role="group" aria-label="<?= e($group['label']) ?>" data-dose-scope>
                                <?php if (count($doseGroups[$periodKey]) > 1): ?>
                                    <div class="flex flex-wrap items-center justify-between gap-2 px-1 pt-1.5 min-h-[40px]">
                                        <h3 class="text-xs font-semibold text-slate-600 tabular-nums"><?= e($group['label']) ?></h3>
                                        <?php renderTakeAllButton($group['entries'], false); ?>
                                    </div>
                                <?php endif; ?>
                                <?php foreach ($group['entries'] as $entry):
                                    $item = $entry['item'];
                                    $inv = $entry['inv'] ?? null;
                                    $isTaken = $entry['taken'];
                                    $isWaiting = !$isTaken && $entry['opens'] > $now;
                                    $durInfo = $item['duration_info'];
                                    $eyeSide = eyeTargetLabel($item['eye_target'] ?? ($inv['eye_target'] ?? null));
                                    $openStatus = $inv ? computeOpenedStatus($inv) : null;
                                    $priorStarted = !empty($item['tracking_start_date']) && $item['start_date'] < $item['tracking_start_date'];
                                    $detailPayload = json_encode([
                                        'name' => (string) $item['medicine_name'],
                                        'form' => (string) $item['form_type'],
                                        'dose' => (string) $entry['dose_label'],
                                        'period' => (string) $entry['period_label'],
                                        'timing' => (string) ($item['timing'] ?: 'Any Time'),
                                        'patient' => (string) ($item['family_member_name'] ?: 'Myself'),
                                        'doctor' => (string) ($item['doctor_name'] ?: 'Not specified'),
                                        'start_date' => (string) $item['start_date'],
                                        'duration_label' => $durInfo['is_lifetime'] ? 'Lifetime / Ongoing' : ($durInfo['label'] . ' (' . $durInfo['course_text'] . ')'),
                                        'is_antibiotic' => !empty($item['is_antibiotic']),
                                        'notes' => trim(((string) ($item['notes'] ?? '')) . ($eyeSide ? "\nEye: {$eyeSide}" : '') . (($item['form_type'] ?? '') === 'Drops' ? "\nWait 5 minutes between different eye drops." : '')),
                                        'times' => appUrl('modules/medicines/times.php?' . ($item['id'] ? 'item=' . (int) $item['id'] : 'medicine=' . (int) $item['inventory_medicine_id'])),
                                        'pattern' => dosePatternLabel($item),
                                        'profile' => $inv ? appUrl('modules/medicines/profile.php?id=' . (int) $inv['id']) : '',
                                        'attachment' => attachmentUrl((int) $item['prescription_id'], $item['file_path']),
                                    ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
                                    ?>
                                    <article class="dose-card flex items-center gap-3.5 rounded-2xl border p-3.5 sm:p-4 transition <?= $isTaken ? 'border-emerald-200/80 bg-emerald-50/50' : 'border-slate-200/90 bg-slate-50/40' ?>"
                                             data-opens="<?= $entry['opens']->getTimestamp() ?>" data-opens-label="<?= e($entry['opens']->format('g:i A')) ?>"
                                             data-taken="<?= $isTaken ? '1' : '0' ?>">
                                        <button type="button"
                                                class="dose-check-btn <?= $isTaken ? 'is-taken' : ($isWaiting ? 'is-waiting' : '') ?>"
                                                aria-label="Mark <?= e($item['medicine_name']) ?> as <?= $isTaken ? 'pending' : 'taken' ?>"
                                                aria-pressed="<?= $isTaken ? 'true' : 'false' ?>"
                                                data-med-name="<?= e($item['medicine_name']) ?>"
                                                data-dose-label="<?= e($entry['dose_label']) ?>"
                                                data-dose-period="<?= e($entry['period']) ?>"
                                                data-family-id="<?= (int) ($item['family_member_id'] ?? 0) ?>"
                                                data-inv-id="<?= (int) ($inv['id'] ?? ($item['inventory_medicine_id'] ?? 0)) ?>">
                                            <?= icon('check', 'w-5 h-5') ?>
                                            <?= icon('clock', 'wait-icon w-5 h-5') ?>
                                        </button>

                                        <button type="button"
                                                class="min-w-0 flex-1 text-left cursor-pointer group"
                                                data-view-rx='<?= $detailPayload ?>'>
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                <p class="dose-title text-[15px] font-semibold break-words <?= $isTaken ? 'text-slate-500 line-through' : 'text-slate-900' ?>">
                                                    <?= e($item['medicine_name']) ?>
                                                </p>
                                                <?php if (!empty($item['is_antibiotic'])): ?>
                                                    <span class="shrink-0 rounded-full bg-amber-100 text-amber-800 px-2 py-0.5 text-[10px] font-semibold">Antibiotic</span>
                                                <?php endif; ?>
                                                <?php if ($eyeSide !== ''): ?>
                                                    <span class="shrink-0 inline-flex items-center gap-0.5 rounded-full bg-sky-100 text-sky-800 px-2 py-0.5 text-[10px] font-semibold"><?= e($eyeSide) ?></span>
                                                <?php endif; ?>
                                                <?php if ($inv && !empty($inv['is_shared'])): ?>
                                                    <span class="shrink-0 rounded-full bg-indigo-50 border border-indigo-200 text-indigo-700 px-2 py-0.5 text-[10px] font-semibold">Shared</span>
                                                <?php endif; ?>
                                            </div>
                                            <p class="mt-0.5 text-xs text-slate-500 break-words">
                                                <?php if (!isset(DAY_PERIODS[$entry['period']])): ?><strong class="font-semibold text-slate-700 tabular-nums"><?= e($entry['period_label']) ?></strong> · <?php endif; ?><?= e($entry['dose_label']) ?> · <?= e($item['timing'] ?: 'Any Time') ?> · <?= e($item['family_member_name'] ?: 'Myself') ?>
                                                <?php if ($inv && !empty($inv['deduct_on_take'])): ?>
                                                    · <span class="dose-stock-chip font-medium <?= medicineIsLowStock($inv) ? 'text-amber-700' : 'text-slate-600' ?>" data-low-limit="<?= (int) ($inv['low_stock_limit'] ?? LOW_STOCK_DEFAULT) ?>" data-stock-inv="<?= (int) $inv['id'] ?>">Stock <?= (int) $inv['stock_quantity'] ?></span>
                                                <?php endif; ?>
                                            </p>
                                            <?php if ($inv && isset($daysLeft[(int) $inv['id']]) && $daysLeft[(int) $inv['id']] <= 5): ?>
                                                <p class="mt-0.5 text-[11px] font-semibold text-amber-700"><?= e(stockDaysLabel($daysLeft[(int) $inv['id']])) ?></p>
                                            <?php endif; ?>
                                            <?php if ($openStatus !== null && ($openStatus['is_expired'] || $openStatus['is_soon'])): ?>
                                                <p class="mt-0.5 text-[11px] font-semibold <?= $openStatus['is_expired'] ? 'text-rose-600' : 'text-amber-700' ?>"><?= e($openStatus['label']) ?></p>
                                            <?php elseif ($priorStarted): ?>
                                                <p class="mt-0.5 text-[11px] text-slate-400">Started <?= e($item['start_date']) ?> · Tracking since <?= e($item['tracking_start_date']) ?></p>
                                            <?php endif; ?>
                                        </button>

                                        <div class="shrink-0 text-right flex flex-col items-end gap-1">
                                            <?php if ($durInfo['is_lifetime']): ?>
                                                <span class="inline-flex items-center gap-1 rounded-full bg-teal-50 border border-teal-200 px-2.5 py-0.5 text-[11px] font-semibold text-teal-800">
                                                    <?= icon('infinity', 'w-3 h-3') ?> Lifetime
                                                </span>
                                            <?php elseif ($durInfo['is_ending_soon']): ?>
                                                <span class="rounded-full bg-amber-50 border border-amber-200 px-2.5 py-0.5 text-[11px] font-semibold text-amber-800 tabular-nums">
                                                    <?= e($durInfo['label']) ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="rounded-full bg-white border border-slate-200 px-2.5 py-0.5 text-[11px] font-medium text-slate-600 tabular-nums">
                                                    <?= e($durInfo['label']) ?>
                                                </span>
                                            <?php endif; ?>
                                            <span class="dose-status-label text-[11px] font-semibold <?= $isTaken ? 'text-emerald-700' : 'text-slate-400' ?>">
                                                <?= $isTaken ? 'Taken' : ($isWaiting ? 'From ' . $entry['opens']->format('g:i A') : 'Tap to log') ?>
                                            </span>
                                        </div>
                                    </article>
                                <?php endforeach; ?>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </section>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <!-- Secondary Glance Cards: Antibiotics & Family -->
            <section class="grid gap-4 sm:gap-5 lg:grid-cols-2">
                <div class="app-card rounded-3xl p-5">
                    <div class="flex items-center justify-between mb-3">
                        <h2 class="text-sm font-bold text-slate-900">Antibiotic history</h2>
                        <span class="text-xs font-medium text-slate-400 tabular-nums"><?= count($antibioticHistory) ?></span>
                    </div>
                    <?php if (empty($antibioticHistory)): ?>
                        <p class="text-sm text-slate-500">No antibiotic courses recorded.</p>
                    <?php else: ?>
                        <div class="space-y-2.5">
                            <?php foreach (array_slice($antibioticHistory, 0, 4) as $ab): ?>
                                <div class="flex items-center justify-between gap-3 rounded-2xl border border-amber-200/70 bg-amber-50/50 p-3.5">
                                    <div class="min-w-0">
                                        <p class="text-sm font-semibold text-slate-900 truncate"><?= e($ab['medicine_name']) ?></p>
                                        <p class="text-xs text-slate-600 truncate">Started <?= e($ab['start_date']) ?> · <?= e($ab['doctor_name'] ?: 'Doctor unlisted') ?></p>
                                    </div>
                                    <span class="shrink-0 rounded-full bg-white border border-amber-200 px-2.5 py-0.5 text-[11px] font-semibold text-amber-800 tabular-nums">
                                        <?= (int) $ab['duration_days'] ?>d
                                    </span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="app-card rounded-3xl p-5">
                    <div class="flex items-center justify-between mb-3">
                        <h2 class="text-sm font-bold text-slate-900">Family profiles</h2>
                        <a href="<?= e(appUrl('modules/family/manage.php')) ?>" class="py-2 text-xs font-semibold text-teal-700 hover:underline">Manage</a>
                    </div>
                    <?php if (empty($familyMembers)): ?>
                        <p class="text-sm text-slate-500">No dependents added yet. Add family members to track their doses separately.</p>
                    <?php else: ?>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                            <?php foreach ($familyMembers as $fm): ?>
                                <a href="<?= e(appUrl('modules/dashboard/index.php?member=' . (int) $fm['id'])) ?>" class="flex items-center gap-3 rounded-2xl border border-slate-200/80 bg-slate-50/60 p-3 hover:border-teal-200 hover:bg-teal-50/50 transition">
                                    <span class="inline-flex h-9 w-9 items-center justify-center rounded-full bg-white border border-slate-200 text-xs font-bold text-teal-800 shrink-0">
                                        <?= e(mb_strtoupper(mb_substr((string) $fm['name'], 0, 1))) ?>
                                    </span>
                                    <div class="min-w-0">
                                        <p class="text-sm font-semibold text-slate-900 truncate"><?= e($fm['name']) ?></p>
                                        <p class="text-xs text-slate-500 truncate"><?= e($fm['relationship']) ?></p>
                                    </div>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </section>

            <?php if (!empty($completedItems)): ?>
                <details class="app-card rounded-3xl p-5 group">
                    <summary class="flex items-center justify-between cursor-pointer list-none">
                        <span class="text-sm font-bold text-slate-700">Completed courses (<?= count($completedItems) ?>)</span>
                        <span class="text-slate-400 group-open:rotate-90 transition-transform"><?= icon('chevron-right', 'w-4 h-4') ?></span>
                    </summary>
                    <div class="mt-3 space-y-2">
                        <?php foreach ($completedItems as $done): ?>
                            <div class="flex items-center justify-between gap-3 rounded-2xl bg-slate-50 p-3 text-sm">
                                <div class="min-w-0">
                                    <p class="font-medium text-slate-700 truncate"><?= e($done['medicine_name']) ?></p>
                                    <p class="text-xs text-slate-500"><?= e($done['family_member_name'] ?: 'Myself') ?> · Started <?= e($done['start_date']) ?></p>
                                </div>
                                <span class="rounded-full bg-emerald-50 text-emerald-700 px-2.5 py-0.5 text-[11px] font-semibold">Completed</span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </details>
            <?php endif; ?>
        </div>
    </main>
</div>

<!-- Prescription / Dose Detail Modal -->
<div id="rx-detail-modal" class="modal-backdrop no-print" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="rx-detail-title">
    <div class="modal-panel">
        <div class="mx-auto mb-3 h-1.5 w-10 rounded-full bg-slate-200 md:hidden"></div>
        <div class="flex items-start justify-between gap-3 mb-4">
            <div class="min-w-0">
                <p id="rx-detail-badge" class="text-[11px] font-semibold uppercase tracking-wider text-teal-700"></p>
                <h2 id="rx-detail-title" class="text-lg font-bold text-slate-900 truncate"></h2>
            </div>
            <button type="button" data-close-modal="rx-detail-modal" class="inline-flex h-9 w-9 items-center justify-center rounded-full bg-slate-100 text-slate-600 shrink-0" aria-label="Close">
                <?= icon('x', 'w-4 h-4') ?>
            </button>
        </div>

        <dl class="grid grid-cols-2 gap-3 text-sm">
            <div class="rounded-2xl bg-slate-50 p-3">
                <dt class="text-[11px] font-medium text-slate-500">Dose</dt>
                <dd id="rx-detail-dose" class="mt-0.5 font-semibold text-slate-900"></dd>
            </div>
            <div class="rounded-2xl bg-slate-50 p-3">
                <dt class="text-[11px] font-medium text-slate-500">Timing</dt>
                <dd id="rx-detail-timing" class="mt-0.5 font-semibold text-slate-900"></dd>
            </div>
            <div class="rounded-2xl bg-slate-50 p-3">
                <dt class="text-[11px] font-medium text-slate-500">For</dt>
                <dd id="rx-detail-patient" class="mt-0.5 font-semibold text-slate-900"></dd>
            </div>
            <div class="rounded-2xl bg-slate-50 p-3">
                <dt class="text-[11px] font-medium text-slate-500">Course Left</dt>
                <dd id="rx-detail-left" class="mt-0.5 font-semibold text-slate-900 tabular-nums"></dd>
            </div>
            <div class="col-span-2 rounded-2xl bg-slate-50 p-3">
                <dt class="text-[11px] font-medium text-slate-500">Dose times</dt>
                <dd class="mt-0.5 flex flex-wrap items-center justify-between gap-2">
                    <span id="rx-detail-pattern" class="font-semibold text-slate-900 tabular-nums"></span>
                    <a id="rx-detail-times" href="#" class="btn-secondary"><?= icon('clock', 'w-4 h-4') ?> <span>Change times</span></a>
                </dd>
            </div>
            <div class="col-span-2 rounded-2xl bg-slate-50 p-3">
                <dt class="text-[11px] font-medium text-slate-500">Prescribing Doctor</dt>
                <dd id="rx-detail-doctor" class="mt-0.5 font-semibold text-slate-900"></dd>
            </div>
        </dl>

        <div id="rx-detail-notes-wrap" class="hidden mt-3 rounded-2xl border border-slate-200 bg-white p-3.5 text-sm text-slate-600">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400 mb-1">Notes</p>
            <p id="rx-detail-notes"></p>
        </div>

        <div class="mt-5 flex flex-col sm:flex-row gap-2.5">
            <a id="rx-detail-profile" href="#" class="hidden btn-secondary flex-1">
                <?= icon('pill', 'w-4 h-4') ?>
                <span>Medicine profile</span>
            </a>
            <a id="rx-detail-attachment" href="#" target="_blank" rel="noopener" class="hidden btn-secondary flex-1">
                <?= icon('paperclip', 'w-4 h-4') ?>
                <span>View Attachment</span>
            </a>
            <button type="button" data-close-modal="rx-detail-modal" class="btn-primary flex-1">Done</button>
        </div>
    </div>
</div>

<script>
(function () {
  'use strict';

  var CSRF_TOKEN = <?= json_encode(csrfToken()) ?>;
  var TOGGLE_URL = <?= json_encode(appUrl('modules/dashboard/toggle_dose.php')) ?>;

  // Installed apps stay open overnight: reload when the calendar day changes so
  // yesterday's checkmarks are not shown (or logged) as today's.
  var loadedDay = new Date().toDateString();
  document.addEventListener('visibilitychange', function () {
    if (!document.hidden && new Date().toDateString() !== loadedDay) window.location.reload();
  });

  // ── Period Tabs ────────────────────────────────────────────────────────────
  var tabs = document.querySelectorAll('[data-period-tab]');
  var sections = document.querySelectorAll('[data-period-section]');

  tabs.forEach(function (tab) {
    tab.addEventListener('click', function () {
      var target = tab.getAttribute('data-period-tab');
      tabs.forEach(function (t) {
        var active = t === tab;
        t.classList.toggle('bg-slate-900', active);
        t.classList.toggle('text-white', active);
        t.classList.toggle('bg-white', !active);
        t.classList.toggle('text-slate-600', !active);
        t.classList.toggle('border', !active);
        t.classList.toggle('border-slate-200', !active);
      });
      sections.forEach(function (sec) {
        var show = target === 'all' || sec.getAttribute('data-period-section') === target;
        sec.style.display = show ? '' : 'none';
      });
      // Choosing a person keeps the time of day
      document.querySelectorAll('[data-member-tab]').forEach(function (link) {
        var url = new URL(link.href);
        url.searchParams.set('period', target);
        link.href = url.href;
      });
    });
    if (tab.getAttribute('data-period-tab') === new URLSearchParams(location.search).get('period')) tab.click();
  });
  var chosenMember = document.querySelector('[data-member-tab][aria-current]');
  if (chosenMember) chosenMember.parentNode.scrollLeft = chosenMember.offsetLeft - chosenMember.parentNode.offsetLeft - 40;

  // ── Update Watch-Style Ring Progress ───────────────────────────────────────
  function refreshProgressRing() {
    var cards = document.querySelectorAll('.dose-card');
    var total = cards.length;
    var taken = document.querySelectorAll('.dose-card[data-taken="1"]').length;
    var pct = total > 0 ? Math.round((taken / total) * 100) : 0;

    var ring = document.getElementById('dose-progress-ring');
    var pctEl = document.getElementById('dose-progress-pct');
    var summaryEl = document.getElementById('dose-summary-text');
    var remEl = document.getElementById('dose-remaining-count');

    if (ring) {
      var circ = parseFloat(ring.getAttribute('data-circumference') || '188.5');
      ring.setAttribute('stroke-dashoffset', (circ * (1 - pct / 100)).toFixed(2));
    }
    if (pctEl) pctEl.textContent = pct + '%';
    if (remEl) remEl.textContent = String(Math.max(0, total - taken));
    if (summaryEl) {
      if (total === 0) summaryEl.textContent = 'No doses scheduled for today';
      else if (taken === total) summaryEl.textContent = 'All ' + total + ' dose' + (total === 1 ? '' : 's') + ' completed today';
      else summaryEl.textContent = taken + ' of ' + total + ' dose' + (total === 1 ? '' : 's') + ' taken today';
    }
  }

  // ── Marking doses, one or many at once ─────────────────────────────────────
  function isTaken(card) { return card.getAttribute('data-taken') === '1'; }

  // A dose can be marked only when its time has come. The server's clock counts, not the phone's.
  var CLOCK_SKEW = <?= time() ?> * 1000 - Date.now();
  function isWaiting(card) {
    return !isTaken(card) && Date.now() + CLOCK_SKEW < Number(card.getAttribute('data-opens')) * 1000;
  }
  function sayNotYet(card) {
    window.mmToast('Not time for this dose yet. You can mark it from ' + card.getAttribute('data-opens-label') + '.', 'error');
  }

  function setDoses(cards, taken, later) {
    var buttons = cards.map(function (card) { return card.querySelector('.dose-check-btn'); });
    function paint(state) {
      cards.forEach(function (card, i) { applyCardState(card, buttons[i], state); });
      refreshProgressRing();
      refreshTakeAll();
    }
    buttons.forEach(function (b) { b.disabled = true; });
    paint(taken);

    return fetch(TOGGLE_URL, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF_TOKEN },
      body: JSON.stringify({
        csrf_token: CSRF_TOKEN,
        status: taken ? 'taken' : 'pending',
        doses: buttons.map(function (b) {
          return {
            medication_name: b.getAttribute('data-med-name'),
            dose_label: b.getAttribute('data-dose-label') || '1',
            dose_period: b.getAttribute('data-dose-period'),
            family_member_id: parseInt(b.getAttribute('data-family-id') || '0', 10) || null,
            inventory_medicine_id: parseInt(b.getAttribute('data-inv-id') || '0', 10) || null
          };
        })
      })
    })
    .then(function (res) { return res.json().then(function (d) { return { ok: res.ok, data: d }; }); })
    .then(function (result) {
      if (!result.ok || !result.data.ok) {
        throw new Error(result.data.error || 'Could not update dose.');
      }
      // Update ALL matching stock badges on the page (so Father & Mother see the SAME updated shared stock live!)
      result.data.results.forEach(function (r) {
        if (!r.stock_changed || r.inventory_id == null || r.new_stock == null) return;
        document.querySelectorAll('[data-stock-inv="' + r.inventory_id + '"]').forEach(function (el) {
          el.textContent = 'Stock ' + r.new_stock;
          var low = r.new_stock < parseInt(el.getAttribute('data-low-limit'), 10);
          el.classList.toggle('text-amber-700', low);
          el.classList.toggle('text-slate-600', !low);
        });
      });
      var first = result.data.results[0];
      var message = taken ? 'Dose marked as taken' : 'Dose marked as pending';
      if (later) {
        message = cards.length + ' marked as taken · ' + later + ' not due yet';
      } else if (cards.length > 1) {
        message = cards.length + ' doses marked as ' + (taken ? 'taken' : 'pending');
      } else if (first.stock_changed && first.new_stock != null) {
        message = (taken ? 'Taken' : 'Restored') + ' · Stock now ' + first.new_stock + ' — ' + first.stock_med_name + (first.is_shared ? ' (Shared)' : '');
      }
      window.mmToast(message, taken ? 'success' : '');
      return true;
    })
    .catch(function (err) {
      // Nothing was saved: show the old state again
      paint(!taken);
      window.mmToast(err.message || 'Connection error. Please try again.', 'error');
      return false;
    })
    .finally(function () {
      buttons.forEach(function (b) { b.disabled = false; });
      refreshTakeAll();
    });
  }

  document.addEventListener('click', function (e) {
    var btn = e.target.closest('.dose-check-btn');
    if (!btn || btn.disabled) return;
    var card = btn.closest('.dose-card');
    if (isWaiting(card)) sayNotYet(card);
    else setDoses([card], !isTaken(card));
  });

  // "Mark all taken" for a time of day or a group in it. Undo takes back only what that tap marked.
  var takeAllButtons = Array.prototype.slice.call(document.querySelectorAll('[data-take-all]'));

  function scopeCards(btn) {
    return Array.prototype.slice.call(btn.closest('[data-dose-scope]').querySelectorAll('.dose-card'));
  }

  function refreshTakeAll() {
    takeAllButtons.forEach(function (btn) {
      if (btn.mmMarked && !btn.mmMarked.every(isTaken)) btn.mmMarked = null;
      var left = scopeCards(btn).filter(function (card) { return !isTaken(card); });
      var state = !left.every(isWaiting) ? 'take' : (btn.mmMarked ? 'undo' : (left.length ? 'wait' : 'done'));
      var busy = scopeCards(btn).some(function (card) { return card.querySelector('.dose-check-btn').disabled; });
      btn.disabled = busy || state === 'done';
      if (btn.getAttribute('data-take-all') === state) return;
      btn.setAttribute('data-take-all', state);
      btn.querySelector('span').textContent = { take: 'Mark all taken', undo: 'Undo', wait: 'Not time yet', done: 'All taken' }[state];
    });
  }

  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-take-all]');
    if (!btn || btn.disabled) return;
    if (btn.getAttribute('data-take-all') === 'undo') {
      setDoses(btn.mmMarked, false);
      return;
    }
    var left = scopeCards(btn).filter(function (card) { return !isTaken(card); });
    var cards = left.filter(function (card) { return !isWaiting(card); });
    if (!cards.length) {
      left.sort(function (a, b) { return a.getAttribute('data-opens') - b.getAttribute('data-opens'); });
      sayNotYet(left[0]);
      return;
    }
    btn.mmMarked = cards;
    setDoses(cards, true, left.length - cards.length).then(function (saved) {
      if (!saved) btn.mmMarked = null;
      refreshTakeAll();
    });
  });

  // Doses open by themselves while the page stays on the screen
  setInterval(function () {
    document.querySelectorAll('.is-waiting').forEach(function (btn) {
      var card = btn.closest('.dose-card');
      if (!isWaiting(card)) applyCardState(card, btn, false);
    });
    refreshTakeAll();
  }, 20000);

  function applyCardState(card, btn, taken) {
    card.setAttribute('data-taken', taken ? '1' : '0');
    var waiting = isWaiting(card);
    btn.classList.toggle('is-waiting', waiting);
    btn.classList.toggle('is-taken', taken);
    btn.setAttribute('aria-pressed', taken ? 'true' : 'false');

    card.classList.toggle('border-emerald-200/80', taken);
    card.classList.toggle('bg-emerald-50/50', taken);
    card.classList.toggle('border-slate-200/90', !taken);
    card.classList.toggle('bg-slate-50/40', !taken);

    var title = card.querySelector('.dose-title');
    if (title) {
      title.classList.toggle('text-slate-500', taken);
      title.classList.toggle('line-through', taken);
      title.classList.toggle('text-slate-900', !taken);
    }
    var statusLabel = card.querySelector('.dose-status-label');
    if (statusLabel) {
      statusLabel.textContent = taken ? 'Taken' : (waiting ? 'From ' + card.getAttribute('data-opens-label') : 'Tap to log');
      statusLabel.classList.toggle('text-emerald-700', taken);
      statusLabel.classList.toggle('text-slate-400', !taken);
    }
  }

  // ── Prescription Detail Modal ──────────────────────────────────────────────
  document.addEventListener('click', function (e) {
    var trigger = e.target.closest('[data-view-rx]');
    if (!trigger) return;
    try {
      var d = JSON.parse(trigger.getAttribute('data-view-rx'));
      document.getElementById('rx-detail-badge').textContent = d.form + ' · ' + d.period + (d.is_antibiotic ? ' · Antibiotic' : '');
      document.getElementById('rx-detail-title').textContent = d.name;
      document.getElementById('rx-detail-dose').textContent = d.dose;
      document.getElementById('rx-detail-timing').textContent = d.timing;
      document.getElementById('rx-detail-patient').textContent = d.patient;
      document.getElementById('rx-detail-left').textContent = d.duration_label || 'Ongoing';
      document.getElementById('rx-detail-doctor').textContent = d.doctor;
      document.getElementById('rx-detail-pattern').textContent = d.pattern;
      document.getElementById('rx-detail-times').href = d.times;

      var notesWrap = document.getElementById('rx-detail-notes-wrap');
      if (d.notes && d.notes.trim() !== '') {
        document.getElementById('rx-detail-notes').textContent = d.notes;
        notesWrap.classList.remove('hidden');
      } else {
        notesWrap.classList.add('hidden');
      }

      var profileLink = document.getElementById('rx-detail-profile');
      profileLink.classList.toggle('hidden', !d.profile);
      if (d.profile) profileLink.href = d.profile;

      var attachLink = document.getElementById('rx-detail-attachment');
      if (d.attachment && d.attachment.trim() !== '') {
        attachLink.href = d.attachment;
        attachLink.classList.remove('hidden');
      } else {
        attachLink.classList.add('hidden');
      }

      window.mmOpenModal('rx-detail-modal');
    } catch (err) {}
  });
})();
</script>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
