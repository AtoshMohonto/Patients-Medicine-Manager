<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/medicine_db.php';

requireAuth();

$userId = (int) $_SESSION['user_id'];
$error = null;
$success = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf()) {
        $error = 'Your session expired. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'delete') {
            $deleteId = (int) ($_POST['medicine_id'] ?? 0);
            if ($deleteId > 0) {
                deleteMedicine($deleteId, $userId);
                $success = 'Medicine removed from inventory.';
            }
        } elseif ($action === 'mark_opened') {
            $medId = (int) ($_POST['medicine_id'] ?? 0);
            if ($medId > 0) {
                markBottleOpenedToday($medId, $userId, 28);
                $success = 'Bottle marked opened today (discard countdown started).';
            }
        }
    }
}

$medicines = getAllMedicines($userId);
$scheduleItems = dailyScheduleItems(getDbConnection(), $userId);
$daysLeft = stockDaysLeft($scheduleItems, $medicines);
$takers = medicineTakers($scheduleItems, $medicines);

// Whose medicine it is: everyone who takes it, or the person it was added for
$people = ['self' => ['name' => 'Myself', 'count' => 0, 'pieces' => 0]];
foreach ($medicines as &$medicine) {
    $medicine['people'] = [];
    foreach ($takers[(int) $medicine['id']] ?? [$medicine] as $person) {
        $key = $person['family_member_id'] === null ? 'self' : (string) $person['family_member_id'];
        $people[$key] ??= ['name' => (string) $person['family_member_name'], 'count' => 0, 'pieces' => 0];
        if (!isset($medicine['people'][$key])) {
            $medicine['people'][$key] = $people[$key]['name'];
            $people[$key]['count']++;
            $people[$key]['pieces'] += !empty($medicine['deduct_on_take']) ? (int) $medicine['stock_quantity'] : 0;
        }
    }
    $medicine['patterns'] = array_unique(array_map('dosePatternLabel', $takers[(int) $medicine['id']] ?? []))
        ?: ($medicine['intake_frequency'] === 'Not specified' ? [] : [$medicine['intake_frequency']]);
}
unset($medicine);
$activePerson = (string) ($_GET['member'] ?? 'all');
$activePerson = isset($people[$activePerson]) ? $activePerson : 'all';

$totalCount = count($medicines);
$lowStockCount = 0;
$expiredCount = 0;

foreach ($medicines as $medicine) {
    if (medicineIsLowStock($medicine)) {
        $lowStockCount++;
    }
    if (medicineIsExpired($medicine['expiry_date']) || (computeOpenedStatus($medicine)['is_expired'] ?? false)) {
        $expiredCount++;
    }
}

$pageTitle = 'Medicine Inventory';
require_once __DIR__ . '/../../includes/header.php';
?>
<div class="flex-1 flex">
    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>
    <main class="flex-1 min-w-0 p-4 sm:p-6 lg:p-8 mobile-nav-spacer">
        <div class="max-w-5xl mx-auto space-y-5 sm:space-y-6">

            <!-- Page Header -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-slate-900">Medicines</h1>
                    <p class="mt-0.5 text-sm text-slate-500">Stock levels, course duration, lifetime meds, and expiry status.</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <a href="<?= e(appUrl('modules/data/index.php')) ?>" class="btn-secondary w-full sm:w-auto">
                        <?= icon('upload', 'w-4 h-4') ?>
                        <span>Import / Export CSV</span>
                    </a>
                    <a href="<?= e(appUrl('modules/purchases/index.php')) ?>" class="btn-secondary flex-1 sm:flex-none">
                        <?= icon('shopping-bag', 'w-4 h-4') ?>
                        <span>Log Buy</span>
                    </a>
                    <a href="<?= e(appUrl('modules/medicines/add.php')) ?>" class="btn-primary flex-1 sm:flex-none">
                        <?= icon('plus', 'w-4 h-4') ?>
                        <span>Add Medicines</span>
                    </a>
                </div>
            </div>

            <?php if ($success !== null): ?>
                <div class="flex items-center gap-2.5 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">
                    <?= icon('check-circle', 'w-4 h-4 shrink-0') ?>
                    <span><?= e($success) ?></span>
                </div>
            <?php endif; ?>
            <?php if ($error !== null): ?>
                <div class="flex items-center gap-2.5 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-700" role="alert">
                    <?= icon('alert-circle', 'w-4 h-4 shrink-0') ?>
                    <span><?= e($error) ?></span>
                </div>
            <?php endif; ?>

            <!-- Glance KPIs -->
            <section class="grid grid-cols-3 gap-3 sm:gap-4">
                <div class="app-card rounded-2xl p-4 sm:p-5">
                    <p class="text-xs font-medium text-slate-500">Total</p>
                    <p class="mt-1 text-2xl sm:text-3xl font-bold text-slate-900 tabular-nums"><?= $totalCount ?></p>
                </div>
                <div class="app-card rounded-2xl p-4 sm:p-5">
                    <p class="text-xs font-medium text-slate-500">Low Stock</p>
                    <p class="mt-1 text-2xl sm:text-3xl font-bold tabular-nums <?= $lowStockCount > 0 ? 'text-amber-600' : 'text-slate-900' ?>"><?= $lowStockCount ?></p>
                </div>
                <div class="app-card rounded-2xl p-4 sm:p-5">
                    <p class="text-xs font-medium text-slate-500">Expired</p>
                    <p class="mt-1 text-2xl sm:text-3xl font-bold tabular-nums <?= $expiredCount > 0 ? 'text-rose-600' : 'text-slate-900' ?>"><?= $expiredCount ?></p>
                </div>
            </section>

            <section class="app-card rounded-3xl p-4 sm:p-6">
                <?php if ($totalCount === 0): ?>
                    <div class="py-10 text-center">
                        <span class="inline-flex h-12 w-12 items-center justify-center rounded-2xl bg-teal-50 text-teal-700">
                            <?= icon('package', 'w-6 h-6') ?>
                        </span>
                        <h2 class="mt-4 text-base font-bold text-slate-900">No medicines in inventory</h2>
                        <p class="mt-1 text-sm text-slate-500">Add one or multiple medicines to track stock and durations.</p>
                        <a href="<?= e(appUrl('modules/medicines/add.php')) ?>" class="btn-primary mt-5">
                            <?= icon('plus', 'w-4 h-4') ?>
                            <span>Add medicines</span>
                        </a>
                    </div>
                <?php else: ?>
                    <?php if (count($people) > 1): ?>
                        <!-- Who has how much -->
                        <div class="flex gap-2 overflow-x-auto no-scrollbar pb-1 mb-4" role="group" aria-label="Filter by family member">
                            <?php foreach (['all' => ['name' => 'Everyone', 'count' => $totalCount, 'pieces' => null]] + $people as $key => $person): ?>
                                <button type="button" data-med-person="<?= e($key) ?>" aria-pressed="<?= (string) $key === $activePerson ? 'true' : 'false' ?>" class="person-chip shrink-0 rounded-2xl px-4 py-2 text-left min-h-[56px]">
                                    <span class="block text-sm font-semibold"><?= e($person['name']) ?></span>
                                    <span class="block text-[11px] tabular-nums"><span><?= $person['count'] ?> medicine<?= $person['count'] === 1 ? '' : 's' ?></span><?php if ($person['pieces'] !== null): ?> · <span><?= $person['pieces'] ?> pieces</span><?php endif; ?></span>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <!-- Search & Status Filter Chips -->
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-5">
                        <div class="relative flex-1 sm:max-w-xs">
                            <span class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400">
                                <?= icon('search', 'w-4 h-4') ?>
                            </span>
                            <input type="search" id="medicine-search" placeholder="Search medicine, person, form..." class="app-input pl-10">
                        </div>
                        <div class="flex items-center gap-2 overflow-x-auto no-scrollbar pb-0.5">
                            <button type="button" data-med-filter="all" class="shrink-0 rounded-full border border-slate-900 bg-slate-900 px-3.5 py-1.5 text-xs font-semibold text-white min-h-[36px] cursor-pointer">All</button>
                            <button type="button" data-med-filter="lifetime" class="shrink-0 rounded-full border border-slate-200 bg-white px-3.5 py-1.5 text-xs font-semibold text-slate-600 min-h-[36px] cursor-pointer">Lifetime</button>
                            <button type="button" data-med-filter="low-stock" class="shrink-0 rounded-full border border-slate-200 bg-white px-3.5 py-1.5 text-xs font-semibold text-slate-600 min-h-[36px] cursor-pointer">Low Stock</button>
                            <button type="button" data-med-filter="expired" class="shrink-0 rounded-full border border-slate-200 bg-white px-3.5 py-1.5 text-xs font-semibold text-slate-600 min-h-[36px] cursor-pointer">Expired</button>
                        </div>
                    </div>

                    <!-- Mobile Card List (< 768px) -->
                    <div class="md:hidden space-y-3">
                        <?php foreach ($medicines as $medicine):
                            $isExpired = medicineIsExpired($medicine['expiry_date']);
                            $isLowStock = medicineIsLowStock($medicine);
                            $dur = computeCourseDuration($medicine);
                            $openStatus = computeOpenedStatus($medicine);
                            $eyeLabel = eyeTargetLabel($medicine['eye_target'] ?? null);
                            $statusTokens = [];
                            if ($isExpired || ($openStatus && $openStatus['is_expired'])) $statusTokens[] = 'expired';
                            if ($isLowStock) $statusTokens[] = 'low-stock';
                            if ($dur['is_lifetime']) $statusTokens[] = 'lifetime';
                            if (!$isExpired && !$isLowStock) $statusTokens[] = 'in-stock';
                            $searchBlob = implode(' ', [
                                $medicine['medicine_name'],
                                $medicine['form_type'],
                                $medicine['dosage_strength'],
                                $medicine['intake_frequency'],
                                implode(' ', $medicine['people']),
                            ]);
                            ?>
                            <article class="rounded-2xl border p-4 <?= $isExpired ? 'border-rose-200 bg-rose-50/40' : 'border-slate-200/90 bg-slate-50/40' ?>"
                                     data-med-item
                                     data-med-status="<?= e(implode(' ', $statusTokens)) ?>"
                                     data-med-people="<?= e(implode(' ', array_keys($medicine['people']))) ?>"
                                     data-med-search="<?= e($searchBlob) ?>">
                                <div class="flex items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <a href="<?= e(appUrl('modules/medicines/profile.php?id=' . (int) $medicine['id'])) ?>" class="block min-h-[44px]">
                                            <h3 class="flex items-center gap-1 text-[15px] font-bold text-slate-900"><span class="truncate"><?= e($medicine['medicine_name']) ?></span><?= icon('chevron-right', 'w-4 h-4 shrink-0 text-teal-700') ?></h3>
                                            <p class="mt-0.5 text-xs text-slate-500"><?php foreach ([...medicineFacts($medicine), ...$medicine['patterns']] as $i => $fact): ?><?= $i ? ' · ' : '' ?><span><?= e($fact) ?></span><?php endforeach; ?></p>
                                            <p class="mt-0.5 flex items-center gap-1 text-xs font-medium text-slate-700"><?= icon('user', 'w-3 h-3 shrink-0') ?><span><?php foreach (array_values($medicine['people']) as $i => $name): ?><?= $i ? ', ' : '' ?><span><?= e($name) ?></span><?php endforeach; ?></span></p>
                                        </a>
                                        <div class="mt-1.5 flex flex-wrap gap-1.5">
                                            <?php if (!empty($medicine['is_shared'])): ?>
                                                <span class="inline-flex items-center gap-1 rounded-full bg-indigo-50 border border-indigo-200 px-2 py-0.5 text-[10px] font-semibold text-indigo-700"><?= icon('users', 'w-3 h-3') ?> Shared Stock</span>
                                            <?php endif; ?>
                                            <?php if ($eyeLabel !== ''): ?>
                                                <span class="inline-flex items-center gap-1 rounded-full bg-sky-50 border border-sky-200 px-2 py-0.5 text-[10px] font-semibold text-sky-800"><?= icon('droplet', 'w-3 h-3') ?> <?= e($eyeLabel) ?></span>
                                            <?php endif; ?>
                                            <?php if ($openStatus !== null): ?>
                                                <span class="rounded-full px-2 py-0.5 text-[10px] font-semibold <?= $openStatus['is_expired'] ? 'bg-rose-100 text-rose-700' : ($openStatus['is_soon'] ? 'bg-amber-100 text-amber-800' : 'bg-sky-100 text-sky-800') ?>"><?= e($openStatus['label']) ?></span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <?php if ($isExpired): ?>
                                        <span class="shrink-0 rounded-full bg-rose-100 px-2.5 py-1 text-[11px] font-semibold text-rose-700">Expired</span>
                                    <?php elseif ($isLowStock): ?>
                                        <span class="shrink-0 rounded-full bg-amber-100 px-2.5 py-1 text-[11px] font-semibold text-amber-800">Low stock</span>
                                    <?php else: ?>
                                        <span class="shrink-0 rounded-full bg-emerald-100 px-2.5 py-1 text-[11px] font-semibold text-emerald-800">In stock</span>
                                    <?php endif; ?>
                                </div>

                                <div class="mt-3 grid grid-cols-3 gap-2 text-xs">
                                    <div class="rounded-xl bg-white border border-slate-200/70 p-2.5">
                                        <p class="text-slate-400">Stock</p>
                                        <p class="mt-0.5 font-bold text-slate-900 tabular-nums"><?= (int) $medicine['stock_quantity'] ?></p>
                                        <?php if ((int) $medicine['stock_quantity'] === 0): ?><a href="<?= e(appUrl('modules/medicines/profile.php?id=' . (int) $medicine['id'] . '#stock')) ?>" class="inline-flex items-center min-h-[32px] font-semibold text-teal-700 underline">Add stock</a><?php endif; ?>
                                        <?php if (isset($daysLeft[(int) $medicine['id']])): ?><p class="mt-0.5 text-[11px] text-slate-500"><?= e(stockDaysLabel($daysLeft[(int) $medicine['id']])) ?></p><?php endif; ?>
                                    </div>
                                    <div class="rounded-xl bg-white border border-slate-200/70 p-2.5">
                                        <p class="text-slate-400">Duration</p>
                                        <p class="mt-0.5 font-semibold <?= $dur['is_lifetime'] ? 'text-teal-700' : ($dur['is_ending_soon'] ? 'text-amber-700' : 'text-slate-800') ?> truncate"><?= e($dur['label']) ?></p>
                                    </div>
                                    <div class="rounded-xl bg-white border border-slate-200/70 p-2.5">
                                        <p class="text-slate-400">Expiry</p>
                                        <p class="mt-0.5 font-semibold text-slate-800 tabular-nums truncate"><?= e($medicine['expiry_date'] ?: 'None') ?></p>
                                    </div>
                                </div>

                                <?php if (!empty($medicine['special_instructions'])): ?>
                                    <p class="mt-2.5 text-xs text-slate-600 bg-white rounded-xl border border-slate-100 px-3 py-2"><?= e($medicine['special_instructions']) ?></p>
                                <?php endif; ?>

                                <?php if ($medicine['form_type'] === 'Drops' && empty($medicine['opened_date'])): ?>
                                    <form method="post" action="<?= e(appUrl('modules/medicines/view.php')) ?>" class="mt-2.5">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="mark_opened">
                                        <input type="hidden" name="medicine_id" value="<?= (int) $medicine['id'] ?>">
                                        <button type="submit" class="w-full inline-flex items-center justify-center gap-1.5 rounded-xl border border-sky-200 bg-sky-50 px-3 py-2 text-xs font-semibold text-sky-800 min-h-[40px] cursor-pointer">
                                            <?= icon('droplet', 'w-3.5 h-3.5') ?> Mark Bottle Opened Today (28d timer)
                                        </button>
                                    </form>
                                <?php endif; ?>

                                <div class="mt-3 grid grid-cols-3 gap-2 pt-3 border-t border-slate-200/60">
                                    <a href="<?= e(appUrl('modules/purchases/index.php?medicine_id=' . (int) $medicine['id'])) ?>" class="inline-flex items-center justify-center gap-1 rounded-xl border border-teal-200 bg-teal-50 px-2.5 py-2.5 text-xs font-semibold text-teal-800 min-h-[44px]">
                                        <?= icon('shopping-bag', 'w-3.5 h-3.5') ?> Buy
                                    </a>
                                    <a href="<?= e(appUrl('modules/medicines/edit.php?id=' . (int) $medicine['id'])) ?>" class="inline-flex items-center justify-center gap-1 rounded-xl border border-slate-300 bg-white px-2.5 py-2.5 text-xs font-semibold text-slate-700 min-h-[44px]">
                                        <?= icon('edit', 'w-3.5 h-3.5') ?> Edit
                                    </a>
                                    <form method="post" action="<?= e(appUrl('modules/medicines/view.php')) ?>" data-confirm="Remove <?= e($medicine['medicine_name']) ?> from your inventory?" data-confirm-title="Delete medicine">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="medicine_id" value="<?= (int) $medicine['id'] ?>">
                                        <button type="submit" class="w-full inline-flex items-center justify-center gap-1 rounded-xl border border-rose-200 bg-white px-2.5 py-2.5 text-xs font-semibold text-rose-600 min-h-[44px] cursor-pointer">
                                            <?= icon('trash', 'w-3.5 h-3.5') ?> Del
                                        </button>
                                    </form>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>

                    <!-- Desktop Table (>= 768px) -->
                    <div class="hidden md:block overflow-x-auto -mx-2 px-2">
                        <table class="w-full text-left text-sm" id="medicines-table">
                            <thead>
                                <tr class="border-b border-slate-200 text-xs font-semibold uppercase tracking-wider text-slate-500">
                                    <th class="pb-3 pr-4">Medicine</th>
                                    <th class="pb-3 px-3">Frequency</th>
                                    <th class="pb-3 px-3">Duration</th>
                                    <th class="pb-3 px-3">Stock</th>
                                    <th class="pb-3 px-3">Expiry</th>
                                    <th class="pb-3 px-3">Status</th>
                                    <th class="pb-3 pl-3 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php foreach ($medicines as $medicine):
                                    $isExpired = medicineIsExpired($medicine['expiry_date']);
                                    $isLowStock = medicineIsLowStock($medicine);
                                    $dur = computeCourseDuration($medicine);
                                    $statusTokens = [];
                                    $dOpen = computeOpenedStatus($medicine);
                                    if ($isExpired || ($dOpen && $dOpen['is_expired'])) $statusTokens[] = 'expired';
                                    if ($isLowStock) $statusTokens[] = 'low-stock';
                                    if ($dur['is_lifetime']) $statusTokens[] = 'lifetime';
                                    if (!$isExpired && !$isLowStock) $statusTokens[] = 'in-stock';
                                    $searchBlob = implode(' ', [
                                        $medicine['medicine_name'],
                                        $medicine['form_type'],
                                        $medicine['dosage_strength'],
                                        $medicine['intake_frequency'],
                                        implode(' ', $medicine['people']),
                                    ]);
                                    ?>
                                    <tr class="hover:bg-slate-50/70 transition <?= $isExpired ? 'bg-rose-50/30' : '' ?>"
                                        data-med-item
                                        data-med-status="<?= e(implode(' ', $statusTokens)) ?>"
                                        data-med-people="<?= e(implode(' ', array_keys($medicine['people']))) ?>"
                                        data-med-search="<?= e($searchBlob) ?>">
                                        <td class="py-3.5 pr-4">
                                            <p class="font-semibold text-slate-900 flex items-center flex-wrap gap-1.5">
                                                <a href="<?= e(appUrl('modules/medicines/profile.php?id=' . (int) $medicine['id'])) ?>" class="py-1 text-teal-800 hover:underline"><?= e($medicine['medicine_name']) ?></a>
                                                <?php if (!empty($medicine['is_shared'])): ?>
                                                    <span class="rounded-full bg-indigo-50 border border-indigo-200 px-1.5 py-0.5 text-[10px] font-semibold text-indigo-700">Shared</span>
                                                <?php endif; ?>
                                            </p>
                                            <p class="text-xs text-slate-500">
                                                <?php foreach ([...medicineFacts($medicine), ...array_values($medicine['people'])] as $i => $fact): ?><?= $i ? ' · ' : '' ?><span><?= e($fact) ?></span><?php endforeach; ?>
                                                <?php $desktopEye = eyeTargetLabel($medicine['eye_target'] ?? null); if ($desktopEye !== ''): ?> · <span class="text-sky-700 font-medium"><?= e($desktopEye) ?></span><?php endif; ?>
                                            </p>
                                            <?php if ($dOpen !== null): ?>
                                                <p class="mt-0.5 text-[11px] font-semibold <?= $dOpen['is_expired'] ? 'text-rose-600' : ($dOpen['is_soon'] ? 'text-amber-700' : 'text-sky-700') ?>"><?= e($dOpen['label']) ?></p>
                                            <?php elseif ($medicine['form_type'] === 'Drops'): ?>
                                                <form method="post" action="<?= e(appUrl('modules/medicines/view.php')) ?>" class="inline">
                                                    <?= csrfField() ?>
                                                    <input type="hidden" name="action" value="mark_opened">
                                                    <input type="hidden" name="medicine_id" value="<?= (int) $medicine['id'] ?>">
                                                    <button type="submit" class="mt-0.5 text-[11px] font-semibold text-sky-700 hover:underline cursor-pointer">Mark opened today</button>
                                                </form>
                                            <?php endif; ?>
                                        </td>
                                        <td class="py-3.5 px-3 text-slate-600"><?php foreach (array_values($medicine['patterns']) as $i => $pattern): ?><?= $i ? ', ' : '' ?><span><?= e($pattern) ?></span><?php endforeach; ?></td>
                                        <td class="py-3.5 px-3 whitespace-nowrap">
                                            <?php if ($dur['is_lifetime']): ?>
                                                <span class="inline-flex items-center gap-1 rounded-full bg-teal-50 border border-teal-200 px-2.5 py-0.5 text-xs font-semibold text-teal-800">
                                                    <?= icon('infinity', 'w-3 h-3') ?> Lifetime
                                                </span>
                                            <?php elseif ($dur['is_ending_soon']): ?>
                                                <span class="rounded-full bg-amber-50 border border-amber-200 px-2.5 py-0.5 text-xs font-semibold text-amber-800 tabular-nums"><?= e($dur['label']) ?></span>
                                            <?php else: ?>
                                                <span class="text-xs font-medium text-slate-700 tabular-nums"><?= e($dur['label']) ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="py-3.5 px-3 font-semibold text-slate-900 tabular-nums"><?= (int) $medicine['stock_quantity'] ?><?php if ((int) $medicine['stock_quantity'] === 0): ?> <a href="<?= e(appUrl('modules/medicines/profile.php?id=' . (int) $medicine['id'] . '#stock')) ?>" class="inline-flex items-center min-h-[32px] text-xs font-semibold text-teal-700 underline">Add stock</a><?php endif; ?><?php if (isset($daysLeft[(int) $medicine['id']])): ?><span class="block text-[11px] font-normal text-slate-500 whitespace-nowrap"><?= e(stockDaysLabel($daysLeft[(int) $medicine['id']])) ?></span><?php endif; ?></td>
                                        <td class="py-3.5 px-3 text-slate-600 tabular-nums whitespace-nowrap"><?= e($medicine['expiry_date'] ?: '—') ?></td>
                                        <td class="py-3.5 px-3 whitespace-nowrap">
                                            <?php if ($isExpired): ?>
                                                <span class="rounded-full bg-rose-50 border border-rose-200 px-2.5 py-0.5 text-xs font-semibold text-rose-700">Expired</span>
                                            <?php elseif ($isLowStock): ?>
                                                <span class="rounded-full bg-amber-50 border border-amber-200 px-2.5 py-0.5 text-xs font-semibold text-amber-800">Low stock</span>
                                            <?php else: ?>
                                                <span class="rounded-full bg-emerald-50 border border-emerald-200 px-2.5 py-0.5 text-xs font-semibold text-emerald-700">In stock</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="py-3.5 pl-3 text-right whitespace-nowrap">
                                            <div class="inline-flex items-center gap-1.5">
                                                <a href="<?= e(appUrl('modules/purchases/index.php?medicine_id=' . (int) $medicine['id'])) ?>" class="inline-flex h-9 w-9 items-center justify-center rounded-xl border border-teal-200 bg-teal-50 text-teal-700 hover:bg-teal-100 transition" title="Log purchase">
                                                    <?= icon('shopping-bag', 'w-4 h-4') ?>
                                                </a>
                                                <a href="<?= e(appUrl('modules/medicines/edit.php?id=' . (int) $medicine['id'])) ?>" class="inline-flex h-9 w-9 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-600 hover:text-slate-900 hover:bg-slate-50 transition" title="Edit">
                                                    <?= icon('edit', 'w-4 h-4') ?>
                                                </a>
                                                <form method="post" action="<?= e(appUrl('modules/medicines/view.php')) ?>" data-confirm="Remove <?= e($medicine['medicine_name']) ?> from your inventory?" data-confirm-title="Delete medicine" class="inline">
                                                    <?= csrfField() ?>
                                                    <input type="hidden" name="action" value="delete">
                                                    <input type="hidden" name="medicine_id" value="<?= (int) $medicine['id'] ?>">
                                                    <button type="submit" class="inline-flex h-9 w-9 items-center justify-center rounded-xl border border-rose-200 bg-white text-rose-600 hover:bg-rose-50 transition cursor-pointer" title="Delete">
                                                        <?= icon('trash', 'w-4 h-4') ?>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <p id="medicine-filter-empty" class="hidden py-8 text-center text-sm text-slate-500">No medicines match your current search or filter.</p>
                <?php endif; ?>
            </section>
        </div>
    </main>
</div>
<script src="<?= e(assetUrl('assets/js/medicines.js')) ?>"></script>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
