<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/alarms.php';
require_once __DIR__ . '/../medicines/medicine_db.php';

requireAuth();

$pdo = getDbConnection();
$userId = (int) $_SESSION['user_id'];
$today = new DateTimeImmutable('today');
$todayStr = $today->format('Y-m-d');

$error = null;
$success = null;

// Load family members & inventory medicines
$stmt = $pdo->prepare('SELECT id, name FROM family_members WHERE user_id = ? ORDER BY name ASC');
$stmt->execute([$userId]);
$familyMembers = $stmt->fetchAll();
$allowedFamilyIds = array_map('intval', array_column($familyMembers, 'id'));

$invMeds = getAllMedicines($userId);

// Handle retroactive past-dose logging or deletion
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf()) {
        $error = 'Your session expired. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'log_past_dose') {
            $medName = trim((string) ($_POST['medication_name'] ?? ''));
            $medDate = trim((string) ($_POST['medication_date'] ?? $todayStr));
            $period = (string) ($_POST['dose_period'] ?? '');
            if ($period === 'time') {
                $period = parseDoseTimes((string) ($_POST['dose_time'] ?? ''))[0] ?? '';
            }
            $fmRaw = (string) ($_POST['family_member_id'] ?? '');
            $fmId = $fmRaw === '' ? null : (int) $fmRaw;
            if ($fmId !== null && !in_array($fmId, $allowedFamilyIds, true)) $fmId = null;
            $status = in_array($_POST['status'] ?? '', ['taken', 'pending'], true) ? (string) $_POST['status'] : 'taken';
            $notes = trim((string) ($_POST['notes'] ?? ''));
            $invId = !empty($_POST['inventory_medicine_id']) ? (int) $_POST['inventory_medicine_id'] : null;
            $deductNow = !empty($_POST['deduct_stock']) && $status === 'taken' && $invId !== null;
            $qty = max(1, (int) ($_POST['deduct_qty'] ?? 1));
            $stockById = array_column($invMeds, 'stock_quantity', 'id');
            if ($invId !== null && !isset($stockById[$invId])) {
                $invId = null;
                $deductNow = false;
            }

            if ($medName === '') {
                $error = 'Medicine name is required.';
            } elseif (validDate($medDate) === null) {
                $error = 'Please choose a valid date.';
            } elseif (!isDosePeriod($period)) {
                $error = 'Please choose the time of the dose.';
            } elseif ($status === 'taken' && doseOpensAt(alarmSettings($pdo, $userId), $period, new DateTimeImmutable($medDate)) > new DateTimeImmutable()) {
                $error = 'It is not time for this dose yet.';
            } else {
                $pdo->beginTransaction();
                try {
                    $check = $pdo->prepare('SELECT id, stock_deducted, deduct_qty, inventory_medicine_id FROM daily_medications WHERE user_id = ? AND family_member_id <=> ? AND medication_name = ? AND dose_period = ? AND medication_date = ? LIMIT 1');
                    $check->execute([$userId, $fmId, $medName, $period, $medDate]);
                    $existing = $check->fetch();

                    $stockDeductedFlag = 0;
                    if ($existing && (int) $existing['stock_deducted'] === 1) {
                        // Already deducted once: keep the original quantity and source so a delete restores exactly that.
                        $stockDeductedFlag = 1;
                        $qty = (int) $existing['deduct_qty'];
                        $invId = $existing['inventory_medicine_id'];
                    } elseif ($deductNow && (int) $stockById[$invId] > 0) {
                        $qty = min($qty, (int) $stockById[$invId]);
                        adjustMedicineStock($invId, $userId, -$qty);
                        $stockDeductedFlag = 1;
                    }

                    if ($existing) {
                        $upd = $pdo->prepare('UPDATE daily_medications SET status = ?, is_retroactive = 1, notes = ?, inventory_medicine_id = COALESCE(?, inventory_medicine_id), deduct_qty = ?, stock_deducted = ? WHERE id = ? AND user_id = ?');
                        $upd->execute([$status, $notes !== '' ? $notes : null, $invId, $qty, $stockDeductedFlag, (int) $existing['id'], $userId]);
                    } else {
                        $ins = $pdo->prepare('INSERT INTO daily_medications (user_id, family_member_id, inventory_medicine_id, medication_name, dose_period, medication_date, status, deduct_qty, stock_deducted, is_retroactive, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?)');
                        $ins->execute([$userId, $fmId, $invId, $medName, $period, $medDate, $status, $qty, $stockDeductedFlag, $notes !== '' ? $notes : null]);
                    }
                    $pdo->commit();
                    setFlash('success', 'Past dose saved to history.');
                    header('Location: ' . appUrl('modules/history/index.php'));
                    exit;
                } catch (Throwable $e) {
                    $pdo->rollBack();
                    $error = userSafeError($e, 'Could not log past dose.');
                }
            }
        } elseif ($action === 'delete_log') {
            $logId = (int) ($_POST['log_id'] ?? 0);
            if ($logId > 0) {
                $pdo->beginTransaction();
                try {
                    $st = $pdo->prepare('SELECT inventory_medicine_id, deduct_qty, stock_deducted FROM daily_medications WHERE id = ? AND user_id = ? LIMIT 1');
                    $st->execute([$logId, $userId]);
                    $row = $st->fetch();
                    if ($row) {
                        if (!empty($row['stock_deducted']) && !empty($row['inventory_medicine_id'])) {
                            adjustMedicineStock((int) $row['inventory_medicine_id'], $userId, max(1, (int) $row['deduct_qty']));
                        }
                        $pdo->prepare('DELETE FROM daily_medications WHERE id = ? AND user_id = ?')->execute([$logId, $userId]);
                    }
                    $pdo->commit();
                    $success = 'Log entry removed.';
                } catch (Throwable $e) {
                    $pdo->rollBack();
                    $error = userSafeError($e, 'Could not remove log entry.');
                }
            }
        }
    }
}

// Filters
$range = (string) ($_GET['range'] ?? '30');
$memberFilter = (string) ($_GET['member'] ?? 'all');
$statusFilter = (string) ($_GET['status'] ?? 'all');
$activeTab = in_array($_GET['tab'] ?? '', ['doses', 'courses', 'purchases'], true) ? (string) $_GET['tab'] : 'doses';
$search = trim((string) ($_GET['q'] ?? ''));

$fromDate = match ($range) {
    '7' => $today->modify('-6 days')->format('Y-m-d'),
    '30' => $today->modify('-29 days')->format('Y-m-d'),
    '90' => $today->modify('-89 days')->format('Y-m-d'),
    default => '2000-01-01',
};

// Query dose logs
$sql = ' FROM daily_medications dm
        LEFT JOIN family_members f ON f.id = dm.family_member_id
        LEFT JOIN medicines m ON m.id = dm.inventory_medicine_id
        WHERE dm.user_id = ? AND dm.medication_date >= ?';
$params = [$userId, $fromDate];

if ($memberFilter === 'self') {
    $sql .= ' AND dm.family_member_id IS NULL';
} elseif ($memberFilter !== 'all') {
    $sql .= ' AND dm.family_member_id = ?';
    $params[] = (int) $memberFilter;
}
// Adherence compares against every scheduled dose, so it ignores the status/search filters below.
$countSql = 'SELECT COUNT(*)' . $sql . ' AND dm.status = "taken"';
$stmt = $pdo->prepare($countSql);
$stmt->execute($params);
$adherenceTaken = (int) $stmt->fetchColumn();

if (in_array($statusFilter, ['taken', 'pending'], true)) {
    $sql .= ' AND dm.status = ?';
    $params[] = $statusFilter;
}
if ($search !== '') {
    $sql .= ' AND dm.medication_name LIKE ?';
    $params[] = '%' . $search . '%';
}
// Counted in SQL because the list below only shows the latest 300 rows
$stmt = $pdo->prepare('SELECT COUNT(*)' . $sql . ' AND dm.status = "taken"');
$stmt->execute($params);
$takenCount = (int) $stmt->fetchColumn();

$sql = 'SELECT dm.*, f.name AS family_member_name, m.is_shared AS inv_shared' . $sql . ' ORDER BY dm.medication_date DESC, CASE dm.dose_period WHEN "morning" THEN "08:00" WHEN "afternoon" THEN "13:00" WHEN "evening" THEN "20:00" ELSE dm.dose_period END DESC, dm.updated_at DESC LIMIT 300';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$logs = $stmt->fetchAll();

// Group dose logs by date
$groupedLogs = [];
foreach ($logs as $l) {
    $groupedLogs[$l['medication_date']][] = $l;
}

// Load courses (active + completed) and detect prior-start items
$courses = dailyScheduleItems($pdo, $userId);

$hasPriorStarted = false;
$activeCoursesCount = 0;
$earliestTracking = null;
$expectedTrackedDoses = expectedDoses($courses, $fromDate, $memberFilter);

foreach ($courses as &$c) {
    $dur = computeCourseDuration($c, $today);
    $c['duration_info'] = $dur;
    if (!$dur['is_completed']) $activeCoursesCount++;

    $c['effective_tracking_start'] = trackingStart($c);
    if ((string) $c['start_date'] < $c['effective_tracking_start']) {
        $hasPriorStarted = true;
    }
    if ($earliestTracking === null || $c['effective_tracking_start'] < $earliestTracking) {
        $earliestTracking = $c['effective_tracking_start'];
    }
}
unset($c);

$adherencePct = adherencePercent($adherenceTaken, $expectedTrackedDoses);

// Load purchases in window
$stmt = $pdo->prepare('SELECT * FROM medicine_purchases WHERE user_id = ? AND purchase_date >= ? ORDER BY purchase_date DESC, created_at DESC LIMIT 100');
$stmt->execute([$userId, $fromDate]);
$purchaseHistory = $stmt->fetchAll();
$spentTotal = 0.0;
foreach ($purchaseHistory as $ph) {
    $spentTotal += (float) $ph['total_price'];
}

$pageTitle = 'Medicine History';
require_once __DIR__ . '/../../includes/header.php';
?>
<div class="flex-1 flex">
    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>
    <main class="flex-1 min-w-0 p-4 sm:p-6 lg:p-8 mobile-nav-spacer">
        <div class="max-w-5xl mx-auto space-y-5 sm:space-y-6">

            <div class="no-print flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-slate-900">Medicine History</h1>
                    <p class="mt-0.5 text-sm text-slate-500">Complete dose log, adherence since tracking began, courses, and purchases.</p>
                </div>
                <div class="flex gap-2">
                    <button type="button" data-open-modal="past-dose-modal" class="btn-secondary flex-1 sm:flex-none">
                        <?= icon('plus', 'w-4 h-4') ?>
                        <span>Log Past Dose</span>
                    </button>
                    <button type="button" onclick="window.print()" class="btn-primary flex-1 sm:flex-none">
                        <?= icon('printer', 'w-4 h-4') ?>
                        <span>Print</span>
                    </button>
                </div>
            </div>

            <?php if ($success !== null): ?>
                <div class="no-print flex items-center gap-2.5 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">
                    <?= icon('check-circle', 'w-4 h-4 shrink-0') ?>
                    <span><?= e($success) ?></span>
                </div>
            <?php endif; ?>
            <?php if ($error !== null): ?>
                <div class="no-print flex items-center gap-2.5 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-700" role="alert">
                    <?= icon('alert-circle', 'w-4 h-4 shrink-0') ?>
                    <span><?= e($error) ?></span>
                </div>
            <?php endif; ?>

            <!-- Print Header -->
            <div class="hidden print:block border-b border-slate-300 pb-3 mb-4">
                <p class="text-xs font-semibold uppercase tracking-wider text-teal-700"><?= e(appName()) ?></p>
                <h2 class="text-xl font-bold text-slate-900">Medication History Summary — <?= e($_SESSION['name'] ?? 'Patient') ?></h2>
                <p class="text-xs text-slate-500">Generated <?= e(date('Y-m-d H:i')) ?> · Filter: <?= $range === 'all' ? 'All time' : "Last {$range} days" ?></p>
            </div>

            <!-- Glance KPIs -->
            <section class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
                <div class="app-card rounded-2xl p-4 sm:p-5">
                    <p class="text-xs font-medium text-slate-500">Doses Taken</p>
                    <p class="mt-1 text-2xl sm:text-3xl font-bold text-emerald-700 tabular-nums"><?= $takenCount ?></p>
                </div>
                <div class="app-card rounded-2xl p-4 sm:p-5">
                    <p class="text-xs font-medium text-slate-500">Adherence</p>
                    <p class="mt-1 text-2xl sm:text-3xl font-bold text-slate-900 tabular-nums"><?= $adherencePct !== null ? $adherencePct . '%' : '—' ?></p>
                    <p class="text-[11px] text-slate-400">Since tracking started</p>
                </div>
                <div class="app-card rounded-2xl p-4 sm:p-5">
                    <p class="text-xs font-medium text-slate-500">Active Courses</p>
                    <p class="mt-1 text-2xl sm:text-3xl font-bold text-teal-800 tabular-nums"><?= $activeCoursesCount ?></p>
                </div>
                <div class="app-card rounded-2xl p-4 sm:p-5">
                    <p class="text-xs font-medium text-slate-500">Spent</p>
                    <p class="mt-1 text-2xl sm:text-3xl font-bold text-slate-900 tabular-nums"><?= number_format($spentTotal, 0) ?></p>
                </div>
            </section>

            <?php if ($hasPriorStarted): ?>
                <div class="flex items-start gap-2.5 rounded-2xl border border-teal-200/80 bg-teal-50/60 px-4 py-3 text-xs text-teal-900">
                    <?= icon('check-circle', 'w-4 h-4 text-teal-700 shrink-0 mt-0.5') ?>
                    <span>Some medicines were started before you began using <?= e(appShortName()) ?>. Days before each medicine's tracking start date (earliest: <strong><?= e($earliestTracking) ?></strong>) are <strong>not counted as missed</strong>. You can optionally add past records using <strong>Log Past Dose</strong>.</span>
                </div>
            <?php endif; ?>

            <!-- Tabs & Filters -->
            <section class="no-print flex flex-col gap-3">
                <div class="flex items-center gap-2 overflow-x-auto no-scrollbar pb-0.5">
                    <?php
                    $tabs = [
                        'doses' => 'Dose Log',
                        'courses' => 'Medicine Courses',
                        'purchases' => 'Buy History',
                    ];
                    foreach ($tabs as $tKey => $tLabel):
                        $isActive = $activeTab === $tKey;
                        $href = appUrl('modules/history/index.php?tab=' . $tKey . '&range=' . urlencode($range) . '&member=' . urlencode($memberFilter) . '&status=' . urlencode($statusFilter) . '&q=' . urlencode($search));
                        ?>
                        <a href="<?= e($href) ?>" class="shrink-0 rounded-full px-4 py-2 text-xs font-semibold min-h-[38px] inline-flex items-center transition <?= $isActive ? 'bg-slate-900 text-white' : 'bg-white border border-slate-200 text-slate-600 hover:border-slate-300' ?>">
                            <?= e($tLabel) ?>
                        </a>
                    <?php endforeach; ?>
                </div>

                <form method="get" action="<?= e(appUrl('modules/history/index.php')) ?>" class="grid gap-2.5 sm:grid-cols-4">
                    <input type="hidden" name="tab" value="<?= e($activeTab) ?>">
                    <select name="range" aria-label="Period" onchange="this.form.submit()" class="app-input text-xs font-semibold">
                        <option value="7" <?= $range === '7' ? 'selected' : '' ?>>Last 7 days</option>
                        <option value="30" <?= $range === '30' ? 'selected' : '' ?>>Last 30 days</option>
                        <option value="90" <?= $range === '90' ? 'selected' : '' ?>>Last 90 days</option>
                        <option value="all" <?= $range === 'all' ? 'selected' : '' ?>>All time</option>
                    </select>
                    <select name="member" aria-label="Person" onchange="this.form.submit()" class="app-input text-xs font-semibold">
                        <option value="all" <?= $memberFilter === 'all' ? 'selected' : '' ?>>Everyone</option>
                        <option value="self" <?= $memberFilter === 'self' ? 'selected' : '' ?>>Myself</option>
                        <?php foreach ($familyMembers as $m): ?>
                            <option value="<?= (int) $m['id'] ?>" <?= (string) $m['id'] === $memberFilter ? 'selected' : '' ?>><?= e($m['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select name="status" aria-label="Status" onchange="this.form.submit()" class="app-input text-xs font-semibold">
                        <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>All statuses</option>
                        <option value="taken" <?= $statusFilter === 'taken' ? 'selected' : '' ?>>Taken only</option>
                        <option value="pending" <?= $statusFilter === 'pending' ? 'selected' : '' ?>>Pending only</option>
                    </select>
                    <div class="flex gap-2">
                        <input type="search" name="q" value="<?= e($search) ?>" placeholder="Search medicine..." aria-label="Search medicine" class="app-input text-xs min-w-0">
                        <button type="submit" class="btn-secondary shrink-0 px-3.5" aria-label="Search"><?= icon('search', 'w-4 h-4') ?></button>
                    </div>
                </form>
            </section>

            <!-- TAB 1: Dose Log -->
            <?php if ($activeTab === 'doses'): ?>
                <section class="app-card rounded-3xl p-4 sm:p-6">
                    <?php if (empty($groupedLogs)): ?>
                        <div class="py-10 text-center">
                            <span class="inline-flex h-12 w-12 items-center justify-center rounded-2xl bg-slate-100 text-slate-500">
                                <?= icon('clock', 'w-6 h-6') ?>
                            </span>
                            <h2 class="mt-4 text-base font-bold text-slate-900">No dose records in this range</h2>
                            <p class="mt-1 text-sm text-slate-500">Check off doses on Today or use <strong>Log Past Dose</strong> to record earlier intakes.</p>
                        </div>
                    <?php else: ?>
                        <div class="space-y-5">
                            <?php foreach ($groupedLogs as $dateKey => $dayRows):
                                $dateObj = DateTimeImmutable::createFromFormat('Y-m-d', $dateKey);
                                $niceDate = $dateKey === $todayStr ? 'Today · ' . $dateObj?->format('M j, Y') : ($dateObj ? $dateObj->format('D, M j, Y') : $dateKey);
                                ?>
                                <div>
                                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-2 px-1"><?= e($niceDate) ?></h3>
                                    <div class="space-y-2">
                                        <?php foreach ($dayRows as $row):
                                            $isTaken = $row['status'] === 'taken';
                                            $pLabel = dosePeriodLabel((string) $row['dose_period']);
                                            $timeLogged = !empty($row['updated_at']) ? date('h:i A', strtotime((string) $row['updated_at'])) : '';
                                            ?>
                                            <div class="flex items-center justify-between gap-3 rounded-2xl border <?= $isTaken ? 'border-emerald-200/70 bg-emerald-50/40' : 'border-slate-200 bg-slate-50/50' ?> p-3.5">
                                                <div class="min-w-0 flex-1">
                                                    <div class="flex flex-wrap items-center gap-1.5">
                                                        <p class="text-sm font-semibold text-slate-900 truncate"><?= e($row['medication_name']) ?></p>
                                                        <span class="rounded-full px-2 py-0.5 text-[10px] font-semibold <?= $isTaken ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-700' ?>">
                                                            <?= $isTaken ? 'Taken' : 'Pending' ?>
                                                        </span>
                                                        <?php if (!empty($row['stock_deducted'])): ?>
                                                            <span class="rounded-full bg-indigo-50 border border-indigo-200 px-2 py-0.5 text-[10px] font-semibold text-indigo-700 tabular-nums">
                                                                <?= !empty($row['inv_shared']) ? 'Shared ' : 'Stock ' ?>-<?= max(1, (int) $row['deduct_qty']) ?>
                                                            </span>
                                                        <?php endif; ?>
                                                        <?php if (!empty($row['is_retroactive'])): ?>
                                                            <span class="rounded-full bg-amber-50 border border-amber-200 px-2 py-0.5 text-[10px] font-semibold text-amber-800">Past log</span>
                                                        <?php endif; ?>
                                                    </div>
                                                    <p class="mt-0.5 text-xs text-slate-500">
                                                        <?= e($pLabel) ?> · <?= e($row['family_member_name'] ?: 'Myself') ?><?= $timeLogged !== '' ? ' · Logged ' . e($timeLogged) : '' ?>
                                                        <?= !empty($row['notes']) ? ' · ' . e($row['notes']) : '' ?>
                                                    </p>
                                                </div>
                                                <form method="post" action="<?= e(appUrl('modules/history/index.php')) ?>" class="no-print shrink-0" data-confirm="Remove this dose log entry? If stock was deducted, it will be restored." data-confirm-title="Delete log">
                                                    <?= csrfField() ?>
                                                    <input type="hidden" name="action" value="delete_log">
                                                    <input type="hidden" name="log_id" value="<?= (int) $row['id'] ?>">
                                                    <button type="submit" class="inline-flex h-9 w-9 items-center justify-center rounded-xl border border-rose-200 bg-white text-rose-600 hover:bg-rose-50 cursor-pointer" title="Delete">
                                                        <?= icon('trash', 'w-3.5 h-3.5') ?>
                                                    </button>
                                                </form>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>
            <?php endif; ?>

            <!-- TAB 2: Courses & Prescriptions -->
            <?php if ($activeTab === 'courses'): ?>
                <section class="app-card rounded-3xl p-4 sm:p-6">
                    <?php if (empty($courses)): ?>
                        <p class="py-8 text-center text-sm text-slate-500">No daily medicines recorded yet.</p>
                    <?php else: ?>
                        <div class="space-y-2.5">
                            <?php foreach ($courses as $c):
                                $dur = $c['duration_info'];
                                ?>
                                <div class="rounded-2xl border border-slate-200/90 bg-slate-50/40 p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                                    <div class="min-w-0">
                                        <p class="text-sm font-bold text-slate-900 flex flex-wrap items-center gap-1.5">
                                            <span><?= e($c['medicine_name']) ?></span>
                                            <?php if (!empty($c['is_antibiotic'])): ?>
                                                <span class="rounded-full bg-amber-100 text-amber-800 px-2 py-0.5 text-[10px] font-semibold">Antibiotic</span>
                                            <?php endif; ?>
                                            <?php $ey = eyeTargetLabel($c['eye_target'] ?? null); if ($ey !== ''): ?>
                                                <span class="rounded-full bg-sky-100 text-sky-800 px-2 py-0.5 text-[10px] font-semibold"><?= e($ey) ?></span>
                                            <?php endif; ?>
                                        </p>
                                        <p class="mt-0.5 text-xs text-slate-500">
                                            <?= e($c['form_type']) ?> · <?= e(dosePatternLabel($c)) ?> · <?= e($c['timing']) ?> · <?= e($c['family_member_name'] ?: 'Myself') ?>
                                        </p>
                                        <p class="mt-0.5 text-[11px] text-slate-400">
                                            Started <?= e($c['start_date']) ?> · Tracked since <?= e($c['effective_tracking_start']) ?><?= !empty($c['doctor_name']) ? ' · ' . e(doctorLabel($c['doctor_name'])) : '' ?>
                                        </p>
                                    </div>
                                    <span class="self-start sm:self-center shrink-0 rounded-full px-2.5 py-1 text-[11px] font-semibold <?= $dur['is_lifetime'] ? 'bg-teal-50 border border-teal-200 text-teal-800' : ($dur['is_completed'] ? 'bg-emerald-50 text-emerald-700' : 'bg-white border border-slate-200 text-slate-700') ?>">
                                        <?= e($dur['label']) ?>
                                    </span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>
            <?php endif; ?>

            <!-- TAB 3: Purchases -->
            <?php if ($activeTab === 'purchases'): ?>
                <section class="app-card rounded-3xl p-4 sm:p-6">
                    <?php if (empty($purchaseHistory)): ?>
                        <p class="py-8 text-center text-sm text-slate-500">No purchase records in this period.</p>
                    <?php else: ?>
                        <div class="space-y-2.5">
                            <?php foreach ($purchaseHistory as $ph): ?>
                                <div class="rounded-2xl border border-slate-200/80 bg-slate-50/40 p-3.5 flex items-center justify-between gap-3">
                                    <div class="min-w-0">
                                        <p class="text-sm font-bold text-slate-900 truncate"><?= e($ph['medicine_name']) ?></p>
                                        <p class="text-xs text-slate-500 truncate"><?= e($ph['purchase_date']) ?> · <?= e($ph['shop_name']) ?> · Qty <?= (int) $ph['quantity'] ?> (<?= number_format((float) $ph['discount_pct'], 1) ?>% off)</p>
                                    </div>
                                    <p class="text-sm font-bold text-slate-900 tabular-nums shrink-0"><?= number_format((float) $ph['total_price'], 2) ?></p>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
        </div>
    </main>
</div>

<!-- Log Past Dose Modal -->
<div id="past-dose-modal" class="modal-backdrop no-print" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="past-dose-title">
    <div class="modal-panel">
        <div class="mx-auto mb-3 h-1.5 w-10 rounded-full bg-slate-200 md:hidden"></div>
        <div class="flex items-center justify-between mb-4">
            <h2 id="past-dose-title" class="text-lg font-bold text-slate-900">Log past dose</h2>
            <button type="button" data-close-modal="past-dose-modal" class="inline-flex h-9 w-9 items-center justify-center rounded-full bg-slate-100 text-slate-600" aria-label="Close">
                <?= icon('x', 'w-4 h-4') ?>
            </button>
        </div>

        <form class="space-y-3.5" method="post" action="<?= e(appUrl('modules/history/index.php')) ?>">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="log_past_dose">

            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-600">Link inventory (optional)</label>
                    <select id="past-inv-sel" name="inventory_medicine_id" class="app-input">
                        <option value="">None / custom</option>
                        <?php foreach ($invMeds as $im): ?>
                            <option value="<?= (int) $im['id'] ?>" data-name="<?= e($im['medicine_name']) ?>">
                                <?= e($im['medicine_name']) ?><?= !empty($im['is_shared']) ? ' (Shared)' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-600">Medicine name</label>
                    <input id="past-med-name" type="text" name="medication_name" class="app-input" data-catalog-input autocomplete="off" required placeholder="Search or type...">
                </div>
            </div>

            <div class="grid gap-3 sm:grid-cols-3">
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-600">Date</label>
                    <input type="date" name="medication_date" class="app-input" value="<?= e($today->modify('-1 day')->format('Y-m-d')) ?>" max="<?= e($todayStr) ?>" required>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-600">Time period</label>
                    <select id="past-period" name="dose_period" class="app-input">
                        <option value="morning">Morning</option>
                        <option value="afternoon">Noon</option>
                        <option value="evening">Night</option>
                        <option value="time">Set time</option>
                    </select>
                    <input id="past-time" type="time" name="dose_time" class="app-input mt-2 hidden" aria-label="Time of the dose">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-600">For</label>
                    <select name="family_member_id" class="app-input">
                        <option value="">Myself</option>
                        <?php foreach ($familyMembers as $m): ?>
                            <option value="<?= (int) $m['id'] ?>"><?= e($m['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="grid gap-3 sm:grid-cols-2 items-end">
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-600">Qty taken</label>
                    <input type="number" min="1" name="deduct_qty" value="1" class="app-input tabular-nums">
                </div>
                <label class="flex items-center gap-2 rounded-xl border border-slate-200 bg-slate-50 px-3 min-h-[46px] text-xs font-medium text-slate-700 cursor-pointer">
                    <input type="checkbox" name="deduct_stock" value="1" class="h-4 w-4 accent-teal-700">
                    <span>Also minus from stock</span>
                </label>
            </div>

            <input type="hidden" name="status" value="taken">
            <div>
                <label class="mb-1 block text-xs font-medium text-slate-600">Notes (optional)</label>
                <input type="text" name="notes" class="app-input" placeholder="e.g. Took before joining app">
            </div>

            <div class="flex gap-2.5 pt-1">
                <button type="button" data-close-modal="past-dose-modal" class="btn-secondary flex-1">Cancel</button>
                <button type="submit" class="btn-primary flex-1">Save Record</button>
            </div>
        </form>
    </div>
</div>
<script>
(function () {
  var period = document.getElementById('past-period');
  var time = document.getElementById('past-time');
  period.addEventListener('change', function () {
    time.classList.toggle('hidden', period.value !== 'time');
    time.required = period.value === 'time';
  });
  var sel = document.getElementById('past-inv-sel');
  var nm = document.getElementById('past-med-name');
  if (sel && nm) {
    sel.addEventListener('change', function () {
      var opt = sel.options[sel.selectedIndex];
      if (opt && opt.getAttribute('data-name')) nm.value = opt.getAttribute('data-name');
    });
  }
})();
</script>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
