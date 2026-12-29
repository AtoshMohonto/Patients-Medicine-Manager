<?php
/** One medicine on one page: who takes it, how much is left, price, strip size, purchases and use. */
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/medicine_db.php';

requireAuth();

$pdo = getDbConnection();
$userId = (int) $_SESSION['user_id'];
$medicineId = (int) ($_GET['id'] ?? 0);
$medicine = getMedicineById($medicineId, $userId);
if (!$medicine) {
    header('Location: ' . appUrl('modules/medicines/view.php'));
    exit;
}
$profileUrl = appUrl('modules/medicines/profile.php?id=' . $medicineId);
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $quantity = trim((string) ($_POST['quantity'] ?? ''));
    $action = (string) ($_POST['action'] ?? '');
    if (!verifyCsrf()) {
        $error = 'Your session expired. Please refresh and try again.';
    } elseif (!ctype_digit($quantity) || (int) $quantity > 1000000 || !in_array($action, ['add_stock', 'set_stock'], true)) {
        $error = 'Enter how many pieces, for example 30.';
    } else {
        if ($action === 'add_stock') {
            adjustMedicineStock($medicineId, $userId, (int) $quantity);
        } else {
            $pdo->prepare('UPDATE medicines SET stock_quantity = ? WHERE id = ? AND user_id = ?')->execute([(int) $quantity, $medicineId, $userId]);
        }
        setFlash('success', 'Stock updated.');
        header('Location: ' . $profileUrl);
        exit;
    }
}

$medicines = getAllMedicines($userId);
$scheduleItems = dailyScheduleItems($pdo, $userId);
$takers = medicineTakers($scheduleItems, $medicines)[$medicineId] ?? [];
$daysLeft = stockDaysLeft($scheduleItems, $medicines)[$medicineId] ?? null;

$stock = (int) $medicine['stock_quantity'];
$packSize = $medicine['pack_size'] === null ? null : (int) $medicine['pack_size'];
$price = $medicine['unit_price'] === null ? null : (float) $medicine['unit_price'];
$packLabel = stockPackLabel($stock, $packSize);
$opened = computeOpenedStatus($medicine);
$isExpired = medicineIsExpired($medicine['expiry_date']);

$stmt = $pdo->prepare('SELECT shop_name, quantity, unit_net_price, total_price, purchase_date FROM medicine_purchases WHERE user_id = ? AND medicine_id = ? ORDER BY purchase_date DESC, id DESC LIMIT 5');
$stmt->execute([$userId, $medicineId]);
$purchases = $stmt->fetchAll();

$stmt = $pdo->prepare(
    'SELECT d.medication_date, d.dose_period, d.deduct_qty, d.stock_deducted, f.name AS family_member_name
     FROM daily_medications d
     LEFT JOIN family_members f ON f.id = d.family_member_id
     WHERE d.user_id = ? AND d.inventory_medicine_id = ? AND d.status = "taken"
     ORDER BY d.medication_date DESC, d.updated_at DESC, d.id DESC LIMIT 10'
);
$stmt->execute([$userId, $medicineId]);
$uses = $stmt->fetchAll();

$pageTitle = 'Medicine profile';
require_once __DIR__ . '/../../includes/header.php';
?>
<div class="flex-1 flex">
    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>
    <main class="flex-1 min-w-0 p-4 sm:p-6 lg:p-8 mobile-nav-spacer">
        <div class="max-w-3xl mx-auto space-y-5">
            <div class="flex items-start gap-3">
                <a href="<?= e(appUrl('modules/medicines/view.php')) ?>" class="inline-flex h-10 w-10 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-600 hover:text-slate-900 shrink-0" aria-label="Back to medicines">
                    <?= icon('arrow-left', 'w-4 h-4') ?>
                </a>
                <div class="min-w-0">
                    <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-slate-900 break-words"><?= e($medicine['medicine_name']) ?></h1>
                    <p class="mt-0.5 text-sm text-slate-500"><?php foreach (medicineFacts($medicine) as $i => $fact): ?><?= $i ? ' · ' : '' ?><span><?= e($fact) ?></span><?php endforeach; ?></p>
                    <div class="mt-2 flex flex-wrap gap-1.5 text-[11px] font-semibold">
                        <?php if ($isExpired): ?><span class="rounded-full bg-rose-100 px-2.5 py-1 text-rose-700">Expired</span><?php endif; ?>
                        <?php if (medicineIsLowStock($medicine)): ?><span class="rounded-full bg-amber-100 px-2.5 py-1 text-amber-800">Low stock</span><?php endif; ?>
                        <?php if (!empty($medicine['is_shared'])): ?><span class="rounded-full bg-indigo-50 border border-indigo-200 px-2.5 py-1 text-indigo-700">Shared Stock</span><?php endif; ?>
                        <?php if ($opened !== null): ?><span class="rounded-full px-2.5 py-1 <?= $opened['is_expired'] ? 'bg-rose-100 text-rose-700' : 'bg-sky-100 text-sky-800' ?>"><?= e($opened['label']) ?></span><?php endif; ?>
                    </div>
                </div>
            </div>

            <?php if ($error !== null): ?>
                <div class="flex items-center gap-2.5 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-700" role="alert">
                    <?= icon('alert-circle', 'w-4 h-4 shrink-0') ?>
                    <span><?= e($error) ?></span>
                </div>
            <?php endif; ?>

            <section id="stock" class="app-card rounded-3xl p-5 sm:p-6 scroll-mt-20">
                <h2 class="text-base font-bold text-slate-900">In stock now</h2>
                <p class="mt-1 text-4xl font-bold tabular-nums <?= medicineIsLowStock($medicine) ? 'text-amber-700' : 'text-slate-900' ?>"><?= $stock ?></p>
                <?php if ($packLabel !== ''): ?><p class="text-sm text-slate-600 tabular-nums"><?= e($packLabel) ?></p><?php endif; ?>
                <?php if ($daysLeft !== null): ?><p class="mt-1 text-sm font-medium text-slate-700"><?= e(stockDaysLabel($daysLeft)) ?></p><?php endif; ?>
                <?php if (empty($medicine['deduct_on_take'])): ?><p class="mt-1 text-xs text-slate-500">Taking a dose does not lower this stock. You can turn that on under Edit.</p><?php endif; ?>

                <form method="post" action="<?= e($profileUrl) ?>" class="mt-4 pt-4 border-t border-slate-100">
                    <?= csrfField() ?>
                    <label for="stock-qty" class="mb-1.5 block text-sm font-medium text-slate-700">Number of pieces</label>
                    <input id="stock-qty" type="number" name="quantity" min="0" max="1000000" inputmode="numeric" class="app-input tabular-nums" placeholder="30" required>
                    <div class="mt-2.5 grid gap-2.5 sm:grid-cols-2">
                        <button type="submit" name="action" value="add_stock" class="btn-primary"><?= icon('plus', 'w-4 h-4') ?> <span>Add to stock</span></button>
                        <button type="submit" name="action" value="set_stock" class="btn-secondary">This is the total now</button>
                    </div>
                </form>
            </section>

            <section class="app-card rounded-3xl p-5 sm:p-6">
                <h2 class="text-base font-bold text-slate-900 mb-3">Who takes it</h2>
                <?php if (!$takers): ?>
                    <p class="text-sm text-slate-600"><span><?= e($medicine['family_member_name'] ?: 'Myself') ?></span> · <span><?= e($medicine['intake_frequency']) ?></span></p>
                    <p class="mt-1 text-xs text-slate-500">It has no daily doses on Today, so stock does not go down by itself.</p>
                <?php endif; ?>
                <div class="space-y-2">
                    <?php foreach ($takers as $taker): ?>
                        <div class="rounded-2xl border border-slate-200 bg-slate-50/60 p-3.5">
                            <p class="text-sm font-semibold text-slate-900"><?= e($taker['family_member_name'] ?: 'Myself') ?></p>
                            <p class="mt-0.5 text-xs text-slate-600"><span class="tabular-nums"><?= e(dosePatternLabel($taker)) ?></span> · <span><?= e($taker['timing']) ?></span> · <span><?= e(computeCourseDuration($taker)['label']) ?></span></p>
                            <?php if (!empty($taker['doctor_name'])): ?><p class="mt-0.5 text-xs text-slate-500"><?= e(doctorLabel($taker['doctor_name'])) ?></p><?php endif; ?>
                            <a href="<?= e(appUrl('modules/medicines/times.php?' . ($taker['id'] ? 'item=' . (int) $taker['id'] : 'medicine=' . (int) $taker['inventory_medicine_id']))) ?>" class="btn-secondary mt-2.5"><?= icon('clock', 'w-4 h-4') ?> <span>Change times</span></a>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>

            <section class="app-card rounded-3xl p-5 sm:p-6">
                <h2 class="text-base font-bold text-slate-900 mb-3">Price and pack</h2>
                <dl class="grid grid-cols-2 gap-3 text-sm">
                    <?php foreach ([
                        'Price of one piece' => $price === null ? null : '৳ ' . number_format($price, 2),
                        'Price of one strip' => $price === null || $packSize === null ? null : '৳ ' . number_format($price * $packSize, 2),
                        'Pieces in one strip' => $packSize,
                        'Expiry date' => $medicine['expiry_date'],
                    ] as $label => $value): ?>
                        <div class="rounded-2xl bg-slate-50 p-3">
                            <dt class="text-xs font-medium text-slate-500"><?= e($label) ?></dt>
                            <dd class="mt-0.5 font-bold text-slate-900 tabular-nums"><?= e($value ?? 'Not set') ?></dd>
                        </div>
                    <?php endforeach; ?>
                </dl>
                <?php if (!empty($medicine['special_instructions'])): ?>
                    <p class="mt-3 rounded-2xl bg-slate-50 p-3 text-sm text-slate-700"><?= nl2br(e($medicine['special_instructions'])) ?></p>
                <?php endif; ?>
                <div class="mt-4 grid grid-cols-2 gap-2.5">
                    <a href="<?= e(appUrl('modules/medicines/edit.php?id=' . $medicineId)) ?>" class="btn-secondary"><?= icon('edit', 'w-4 h-4') ?> <span>Edit</span></a>
                    <a href="<?= e(appUrl('modules/purchases/index.php?medicine_id=' . $medicineId)) ?>" class="btn-secondary"><?= icon('shopping-bag', 'w-4 h-4') ?> <span>Buy</span></a>
                </div>
            </section>

            <section class="app-card rounded-3xl p-5 sm:p-6">
                <h2 class="text-base font-bold text-slate-900 mb-3">Last doses taken</h2>
                <?php if (!$uses): ?><p class="text-sm text-slate-500">None yet.</p><?php endif; ?>
                <div class="divide-y divide-slate-100">
                    <?php foreach ($uses as $use): ?>
                        <div class="flex items-center justify-between gap-3 py-2.5 text-sm">
                            <span class="min-w-0"><span class="font-semibold text-slate-900"><?= e($use['family_member_name'] ?: 'Myself') ?></span>
                                <span class="block text-xs text-slate-500 tabular-nums"><span><?= e($use['medication_date']) ?></span> · <span><?= e(dosePeriodLabel((string) $use['dose_period'])) ?></span></span></span>
                            <?php if ($use['stock_deducted']): ?><span class="shrink-0 font-semibold text-slate-700 tabular-nums">−<?= (int) $use['deduct_qty'] ?></span><?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>

            <?php if ($purchases): ?>
                <section class="app-card rounded-3xl p-5 sm:p-6">
                    <h2 class="text-base font-bold text-slate-900 mb-3">Purchase history</h2>
                    <div class="divide-y divide-slate-100">
                        <?php foreach ($purchases as $purchase): ?>
                            <div class="flex items-center justify-between gap-3 py-2.5 text-sm">
                                <span class="min-w-0"><span class="block font-semibold text-slate-900 break-words"><?= e($purchase['shop_name']) ?></span>
                                    <span class="block text-xs text-slate-500 tabular-nums"><?= e($purchase['purchase_date']) ?></span></span>
                                <span class="shrink-0 text-right tabular-nums"><span class="block font-semibold text-slate-900">৳ <?= number_format((float) $purchase['total_price'], 2) ?></span>
                                    <span class="block text-xs text-slate-500"><?= (int) $purchase['quantity'] ?> × <?= number_format((float) $purchase['unit_net_price'], 2) ?></span></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>
        </div>
    </main>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
