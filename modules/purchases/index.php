<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../medicines/medicine_db.php';
require_once __DIR__ . '/../../includes/reminders.php';

requireAuth();

$pdo = getDbConnection();
$userId = (int) $_SESSION['user_id'];
$error = null;
$success = null;

// Load saved medicines and shops for dropdowns
$medicines = getAllMedicines($userId);
$medById = [];
foreach ($medicines as $m) {
    $medById[(int) $m['id']] = $m;
}

$stmt = $pdo->prepare('SELECT * FROM shops WHERE user_id = ? ORDER BY name ASC');
$stmt->execute([$userId]);
$shops = $stmt->fetchAll();
$shopById = [];
foreach ($shops as $s) {
    $shopById[(int) $s['id']] = $s;
}

$preselectMedId = isset($_GET['medicine_id']) ? (int) $_GET['medicine_id'] : 0;
$preselectShopName = trim((string) ($_GET['shop'] ?? ''));
$preselectName = isset($medById[$preselectMedId]) ? (string) $medById[$preselectMedId]['medicine_name'] : '';

// Opened from a buy reminder: fill in what it knows, and complete it when the purchase is saved
$reminderId = 0;
if (isset($_GET['reminder'])) {
    $stmt = $pdo->prepare('SELECT id, medicine_id, medicine_name, preferred_shop FROM medicine_reminders WHERE id = ? AND user_id = ? AND status = "pending" LIMIT 1');
    $stmt->execute([(int) $_GET['reminder'], $userId]);
    if ($reminder = $stmt->fetch()) {
        $reminderId = (int) $reminder['id'];
        $preselectMedId = (int) $reminder['medicine_id'];
        $preselectName = (string) $reminder['medicine_name'];
        $preselectShopName = (string) $reminder['preferred_shop'];
    }
}
$openBuyForm = $preselectMedId > 0 || $preselectShopName !== '' || $reminderId > 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf()) {
        $error = 'Your session expired. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? 'create_purchase');

        if ($action === 'create_shop') {
            $name = trim((string) ($_POST['shop_name'] ?? ''));
            $phone = trim((string) ($_POST['phone'] ?? ''));
            $location = trim((string) ($_POST['location'] ?? ''));
            $defaultDisc = max(0.0, min(100.0, (float) ($_POST['default_discount_pct'] ?? 0)));
            $notes = trim((string) ($_POST['notes'] ?? ''));

            if ($name === '') {
                $error = 'Shop / pharmacy name is required.';
            } else {
                $ins = $pdo->prepare('INSERT INTO shops (user_id, name, phone, location, default_discount_pct, notes) VALUES (?, ?, ?, ?, ?, ?)');
                $ins->execute([$userId, $name, $phone !== '' ? $phone : null, $location !== '' ? $location : null, $defaultDisc, $notes !== '' ? $notes : null]);
                setFlash('success', 'Pharmacy saved.');
                header('Location: ' . appUrl('modules/purchases/index.php'));
                exit;
            }
        } elseif ($action === 'delete_shop') {
            $shopId = (int) ($_POST['shop_id'] ?? 0);
            if ($shopId > 0) {
                $del = $pdo->prepare('DELETE FROM shops WHERE id = ? AND user_id = ?');
                $del->execute([$shopId, $userId]);
                $success = 'Pharmacy removed.';
            }
        } elseif ($action === 'delete_purchase') {
            $purchaseId = (int) ($_POST['purchase_id'] ?? 0);
            if ($purchaseId > 0) {
                $pdo->beginTransaction();
                try {
                    $st = $pdo->prepare('SELECT medicine_id, quantity, added_to_stock FROM medicine_purchases WHERE id = ? AND user_id = ? LIMIT 1');
                    $st->execute([$purchaseId, $userId]);
                    $pRow = $st->fetch();
                    if ($pRow) {
                        if (!empty($pRow['added_to_stock']) && !empty($pRow['medicine_id'])) {
                            adjustMedicineStock((int) $pRow['medicine_id'], $userId, -((int) $pRow['quantity']));
                        }
                        $del = $pdo->prepare('DELETE FROM medicine_purchases WHERE id = ? AND user_id = ?');
                        $del->execute([$purchaseId, $userId]);
                    }
                    $pdo->commit();
                    $success = 'Purchase record deleted.';
                } catch (Throwable $e) {
                    $pdo->rollBack();
                    $error = userSafeError($e, 'Could not delete purchase.');
                }
            }
        } elseif ($action === 'create_purchase') {
            $medIdRaw = trim((string) ($_POST['medicine_id'] ?? ''));
            $medicineId = $medIdRaw !== '' ? (int) $medIdRaw : null;
            $medicineName = trim((string) ($_POST['medicine_name'] ?? ''));

            if ($medicineId !== null && isset($medById[$medicineId])) {
                if ($medicineName === '') {
                    $medicineName = (string) $medById[$medicineId]['medicine_name'];
                }
            } else {
                $medicineId = null;
            }

            $shopIdRaw = trim((string) ($_POST['shop_id'] ?? ''));
            $shopId = $shopIdRaw !== '' ? (int) $shopIdRaw : null;
            $shopName = trim((string) ($_POST['shop_name'] ?? ''));

            if ($shopId !== null && isset($shopById[$shopId])) {
                if ($shopName === '') {
                    $shopName = (string) $shopById[$shopId]['name'];
                }
            } else {
                $shopId = null;
            }

            $quantity = max(1, (int) ($_POST['quantity'] ?? 1));
            $unitMrp = max(0.0, (float) ($_POST['unit_mrp'] ?? 0));
            $discountPct = max(0.0, min(100.0, (float) ($_POST['discount_pct'] ?? 0)));
            $discountFlat = max(0.0, (float) ($_POST['discount_flat'] ?? 0));
            $purchaseDate = trim((string) ($_POST['purchase_date'] ?? date('Y-m-d')));
            $addToStock = !empty($_POST['add_to_stock']) ? 1 : 0;
            $notes = trim((string) ($_POST['notes'] ?? ''));

            $grossTotal = $unitMrp * $quantity;
            $pctDiscountAmt = $grossTotal * ($discountPct / 100.0);
            $totalPrice = max(0.0, round($grossTotal - $pctDiscountAmt - $discountFlat, 2));
            $unitNetPrice = $quantity > 0 ? round($totalPrice / $quantity, 2) : 0.0;

            if ($medicineName === '') {
                $error = 'Please choose or enter a medicine name.';
            } elseif ($shopName === '') {
                $error = 'Please choose or enter a pharmacy / shop name.';
            } elseif ($unitMrp <= 0) {
                $error = 'Please enter the unit MRP price.';
            } else {
                $pdo->beginTransaction();
                try {
                    // Auto-save new shop name if user typed a new pharmacy
                    if ($shopId === null) {
                        $findShop = $pdo->prepare('SELECT id FROM shops WHERE user_id = ? AND LOWER(name) = LOWER(?) LIMIT 1');
                        $findShop->execute([$userId, $shopName]);
                        $foundShop = $findShop->fetch();
                        if ($foundShop) {
                            $shopId = (int) $foundShop['id'];
                        } else {
                            $newShop = $pdo->prepare('INSERT INTO shops (user_id, name, default_discount_pct) VALUES (?, ?, ?)');
                            $newShop->execute([$userId, $shopName, $discountPct]);
                            $shopId = (int) $pdo->lastInsertId();
                        }
                    }

                    $ins = $pdo->prepare(
                        'INSERT INTO medicine_purchases (user_id, medicine_id, medicine_name, shop_id, shop_name, quantity, unit_mrp, discount_pct, discount_flat, total_price, unit_net_price, purchase_date, added_to_stock, notes)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                    );
                    $ins->execute([
                        $userId,
                        $medicineId,
                        $medicineName,
                        $shopId,
                        $shopName,
                        $quantity,
                        $unitMrp,
                        $discountPct,
                        $discountFlat,
                        $totalPrice,
                        $unitNetPrice,
                        validDate($purchaseDate) ?? date('Y-m-d'),
                        $addToStock,
                        $notes !== '' ? $notes : null,
                    ]);

                    if ($addToStock && $medicineId !== null) {
                        adjustMedicineStock($medicineId, $userId, $quantity);
                    }
                    if ($medicineId !== null) {
                        $pdo->prepare('UPDATE medicines SET unit_price = ? WHERE id = ? AND user_id = ?')->execute([$unitMrp, $medicineId, $userId]);
                    }

                    $reminderNote = completeReminder($pdo, $userId, (int) ($_POST['reminder_id'] ?? 0));
                    $pdo->commit();
                    setFlash('success', ($addToStock && $medicineId !== null ? 'Purchase logged and stock updated.' : 'Purchase logged.') . ($reminderNote !== null ? ' ' . $reminderNote : ''));
                    header('Location: ' . appUrl('modules/purchases/index.php'));
                    exit;
                } catch (Throwable $e) {
                    $pdo->rollBack();
                    $error = userSafeError($e, 'Could not save purchase. Please try again.');
                }
            }
        }
    }
}

// Refresh shops & purchases
$stmt = $pdo->prepare('SELECT * FROM shops WHERE user_id = ? ORDER BY name ASC');
$stmt->execute([$userId]);
$shops = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT * FROM medicine_purchases WHERE user_id = ? ORDER BY purchase_date DESC, created_at DESC LIMIT 100');
$stmt->execute([$userId]);
$purchases = $stmt->fetchAll();

// Monthly stats
// Summed in SQL because $purchases only holds the latest 100 rows
$stmt = $pdo->prepare(
    'SELECT COALESCE(SUM(CASE WHEN purchase_date >= ? THEN total_price ELSE 0 END), 0) AS monthly,
            COALESCE(SUM(GREATEST(0, unit_mrp * quantity - total_price)), 0) AS saved
     FROM medicine_purchases WHERE user_id = ?'
);
$stmt->execute([date('Y-m-01'), $userId]);
$totals = $stmt->fetch();
$monthlySpent = (float) $totals['monthly'];
$totalSaved = (float) $totals['saved'];

// Build shop comparison map grouped by medicine name (case-insensitive)
$comparison = [];
foreach ($purchases as $p) {
    $medKey = mb_strtolower(trim((string) $p['medicine_name']));
    $shopKey = mb_strtolower(trim((string) $p['shop_name']));
    if (!isset($comparison[$medKey])) {
        $comparison[$medKey] = [
            'medicine_name' => (string) $p['medicine_name'],
            'shops' => [],
        ];
    }
    if (!isset($comparison[$medKey]['shops'][$shopKey])) {
        $comparison[$medKey]['shops'][$shopKey] = [
            'shop_name' => (string) $p['shop_name'],
            'best_unit_net' => (float) $p['unit_net_price'],
            'last_mrp' => (float) $p['unit_mrp'],
            'best_discount_pct' => (float) $p['discount_pct'],
            'last_date' => (string) $p['purchase_date'],
            'count' => 1,
        ];
    } else {
        $entry = &$comparison[$medKey]['shops'][$shopKey];
        $entry['count']++;
        if ((float) $p['unit_net_price'] < $entry['best_unit_net']) {
            $entry['best_unit_net'] = (float) $p['unit_net_price'];
            $entry['best_discount_pct'] = (float) $p['discount_pct'];
        }
        if ($p['purchase_date'] > $entry['last_date']) {
            $entry['last_date'] = (string) $p['purchase_date'];
        }
        unset($entry);
    }
}

// Sort shops inside each medicine by cheapest unit net price
foreach ($comparison as &$group) {
    usort($group['shops'], static fn ($a, $b) => $a['best_unit_net'] <=> $b['best_unit_net']);
}
unset($group);

$pageTitle = 'Buying & Shop Comparison';
require_once __DIR__ . '/../../includes/header.php';
?>
<div class="flex-1 flex">
    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>
    <main class="flex-1 min-w-0 p-4 sm:p-6 lg:p-8 mobile-nav-spacer">
        <div class="max-w-5xl mx-auto space-y-5 sm:space-y-6">

            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-slate-900">Buying &amp; Prices</h1>
                    <p class="mt-0.5 text-sm text-slate-500">Log purchases, auto-update stock, and compare pharmacy discounts.</p>
                </div>
                <div class="flex gap-2">
                    <button type="button" data-open-modal="shops-modal" class="btn-secondary flex-1 sm:flex-none">
                        <?= icon('store', 'w-4 h-4') ?>
                        <span>Shops</span>
                    </button>
                    <button type="button" data-open-modal="buy-modal" class="btn-primary flex-1 sm:flex-none">
                        <?= icon('plus', 'w-4 h-4') ?>
                        <span>Log Purchase</span>
                    </button>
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
                    <p class="text-xs font-medium text-slate-500">This Month</p>
                    <p class="mt-1 text-xl sm:text-2xl font-bold text-slate-900 tabular-nums"><?= number_format($monthlySpent, 0) ?></p>
                </div>
                <div class="app-card rounded-2xl p-4 sm:p-5">
                    <p class="text-xs font-medium text-slate-500">Saved</p>
                    <p class="mt-1 text-xl sm:text-2xl font-bold text-emerald-700 tabular-nums"><?= number_format($totalSaved, 0) ?></p>
                </div>
                <div class="app-card rounded-2xl p-4 sm:p-5">
                    <p class="text-xs font-medium text-slate-500">Pharmacies</p>
                    <p class="mt-1 text-xl sm:text-2xl font-bold text-slate-900 tabular-nums"><?= count($shops) ?></p>
                </div>
            </section>

            <!-- Shop Price & Discount Comparison -->
            <section class="app-card rounded-3xl p-4 sm:p-6">
                <div class="flex items-center justify-between mb-4">
                    <div class="flex items-center gap-2">
                        <span class="inline-flex h-8 w-8 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700">
                            <?= icon('trending-down', 'w-4 h-4') ?>
                        </span>
                        <h2 class="text-base font-bold text-slate-900">Best Shop Comparison</h2>
                    </div>
                    <span class="text-xs font-medium text-slate-400">Sorted lowest price first</span>
                </div>

                <?php if (empty($comparison)): ?>
                    <p class="py-6 text-center text-sm text-slate-500">Log purchases from one or more pharmacies to compare discounts and find the lowest price.</p>
                <?php else: ?>
                    <div class="grid gap-3.5 sm:grid-cols-2">
                        <?php foreach ($comparison as $group):
                            $bestShop = $group['shops'][0];
                            $highestNet = $group['shops'][count($group['shops']) - 1]['best_unit_net'];
                            $savingsPerUnit = max(0.0, $highestNet - $bestShop['best_unit_net']);
                            ?>
                            <article class="rounded-2xl border border-slate-200/90 bg-slate-50/40 p-4">
                                <div class="flex items-start justify-between gap-2 mb-3">
                                    <h3 class="text-[15px] font-bold text-slate-900 truncate"><?= e($group['medicine_name']) ?></h3>
                                    <?php if (count($group['shops']) > 1 && $savingsPerUnit > 0): ?>
                                        <span class="shrink-0 rounded-full bg-emerald-100 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-800 tabular-nums">
                                            Save <?= number_format($savingsPerUnit, 2) ?>/u
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <div class="space-y-2">
                                    <?php foreach ($group['shops'] as $rank => $sh):
                                        $isBest = $rank === 0;
                                        ?>
                                        <div class="flex items-center justify-between gap-3 rounded-xl border p-2.5 text-xs <?= $isBest ? 'border-emerald-200 bg-emerald-50/70' : 'border-slate-200/70 bg-white' ?>">
                                            <div class="min-w-0">
                                                <p class="font-semibold text-slate-900 truncate flex items-center gap-1.5">
                                                    <span><?= e($sh['shop_name']) ?></span>
                                                    <?php if ($isBest && count($group['shops']) > 1): ?>
                                                        <span class="rounded-full bg-emerald-600 text-white px-1.5 py-0.5 text-[9px] font-bold uppercase tracking-wide">Best</span>
                                                    <?php endif; ?>
                                                </p>
                                                <p class="text-slate-500 mt-0.5 tabular-nums">
                                                    MRP <?= number_format($sh['last_mrp'], 2) ?> · Disc <?= number_format($sh['best_discount_pct'], 1) ?>%
                                                </p>
                                            </div>
                                            <div class="text-right shrink-0">
                                                <p class="text-sm font-bold <?= $isBest ? 'text-emerald-800' : 'text-slate-800' ?> tabular-nums"><?= number_format($sh['best_unit_net'], 2) ?></p>
                                                <p class="text-[10px] text-slate-400">per unit</p>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>

            <!-- Recent Purchases History -->
            <section class="app-card rounded-3xl p-4 sm:p-6">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="text-base font-bold text-slate-900">Purchase history</h2>
                    <span class="text-xs font-medium text-slate-400 tabular-nums"><?= count($purchases) ?></span>
                </div>

                <?php if (empty($purchases)): ?>
                    <p class="py-6 text-center text-sm text-slate-500">No purchases logged yet.</p>
                <?php else: ?>
                    <!-- Mobile Cards -->
                    <div class="md:hidden space-y-2.5">
                        <?php foreach ($purchases as $p): ?>
                            <article class="rounded-2xl border border-slate-200/80 bg-slate-50/40 p-3.5">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <p class="text-sm font-bold text-slate-900 truncate"><?= e($p['medicine_name']) ?></p>
                                        <p class="text-xs text-slate-500 truncate"><?= e($p['shop_name']) ?> · <?= e($p['purchase_date']) ?></p>
                                    </div>
                                    <p class="text-sm font-bold text-slate-900 tabular-nums shrink-0"><?= number_format((float) $p['total_price'], 2) ?></p>
                                </div>
                                <div class="mt-2.5 flex items-center justify-between gap-2 text-xs text-slate-600 pt-2.5 border-t border-slate-200/60">
                                    <span class="tabular-nums">Qty <?= (int) $p['quantity'] ?> · Net <?= number_format((float) $p['unit_net_price'], 2) ?>/u (<?= number_format((float) $p['discount_pct'], 1) ?>% off)</span>
                                    <form method="post" action="<?= e(appUrl('modules/purchases/index.php')) ?>" data-confirm="Delete this purchase record? If added to stock, quantity will be adjusted." data-confirm-title="Delete purchase">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="delete_purchase">
                                        <input type="hidden" name="purchase_id" value="<?= (int) $p['id'] ?>">
                                        <button type="submit" class="inline-flex h-10 w-10 items-center justify-center rounded-xl border border-rose-200 bg-white text-rose-600 cursor-pointer" title="Delete">
                                            <?= icon('trash', 'w-3.5 h-3.5') ?>
                                        </button>
                                    </form>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>

                    <!-- Desktop Table -->
                    <div class="hidden md:block overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead>
                                <tr class="border-b border-slate-200 text-xs font-semibold uppercase tracking-wider text-slate-500">
                                    <th class="pb-3 pr-3">Date</th>
                                    <th class="pb-3 px-3">Medicine</th>
                                    <th class="pb-3 px-3">Shop</th>
                                    <th class="pb-3 px-3">Qty</th>
                                    <th class="pb-3 px-3">MRP</th>
                                    <th class="pb-3 px-3">Discount</th>
                                    <th class="pb-3 px-3">Net/Unit</th>
                                    <th class="pb-3 px-3">Total Paid</th>
                                    <th class="pb-3 pl-3 text-right">Action</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php foreach ($purchases as $p): ?>
                                    <tr class="hover:bg-slate-50/70">
                                        <td class="py-3 pr-3 text-slate-500 tabular-nums whitespace-nowrap"><?= e($p['purchase_date']) ?></td>
                                        <td class="py-3 px-3 font-semibold text-slate-900">
                                            <?= e($p['medicine_name']) ?>
                                            <?php if (!empty($p['added_to_stock']) && !empty($p['medicine_id'])): ?>
                                                <span class="ml-1 rounded-full bg-teal-50 text-teal-700 px-1.5 py-0.5 text-[10px] font-semibold">+Stock</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="py-3 px-3 text-slate-600"><?= e($p['shop_name']) ?></td>
                                        <td class="py-3 px-3 tabular-nums"><?= (int) $p['quantity'] ?></td>
                                        <td class="py-3 px-3 tabular-nums text-slate-500"><?= number_format((float) $p['unit_mrp'], 2) ?></td>
                                        <td class="py-3 px-3 tabular-nums text-emerald-700 font-medium">
                                            <?= number_format((float) $p['discount_pct'], 1) ?>%<?= (float) $p['discount_flat'] > 0 ? ' + ' . number_format((float) $p['discount_flat'], 0) : '' ?>
                                        </td>
                                        <td class="py-3 px-3 tabular-nums font-semibold text-slate-900"><?= number_format((float) $p['unit_net_price'], 2) ?></td>
                                        <td class="py-3 px-3 tabular-nums font-bold text-slate-900"><?= number_format((float) $p['total_price'], 2) ?></td>
                                        <td class="py-3 pl-3 text-right">
                                            <form method="post" action="<?= e(appUrl('modules/purchases/index.php')) ?>" data-confirm="Delete this purchase record? If added to stock, quantity will be adjusted." data-confirm-title="Delete purchase" class="inline">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="action" value="delete_purchase">
                                                <input type="hidden" name="purchase_id" value="<?= (int) $p['id'] ?>">
                                                <button type="submit" class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-rose-200 bg-white text-rose-600 hover:bg-rose-50 cursor-pointer" title="Delete">
                                                    <?= icon('trash', 'w-3.5 h-3.5') ?>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
        </div>
    </main>
</div>

<!-- Log Purchase Modal -->
<div id="buy-modal" class="modal-backdrop no-print <?= $openBuyForm ? 'is-open' : '' ?>" aria-hidden="<?= $openBuyForm ? 'false' : 'true' ?>" role="dialog" aria-modal="true" aria-labelledby="buy-modal-title">
    <div class="modal-panel max-w-lg">
        <div class="mx-auto mb-3 h-1.5 w-10 rounded-full bg-slate-200 md:hidden"></div>
        <div class="flex items-center justify-between mb-4">
            <h2 id="buy-modal-title" class="text-lg font-bold text-slate-900">Log purchase</h2>
            <button type="button" data-close-modal="buy-modal" class="inline-flex h-9 w-9 items-center justify-center rounded-full bg-slate-100 text-slate-600" aria-label="Close">
                <?= icon('x', 'w-4 h-4') ?>
            </button>
        </div>

        <form class="space-y-3.5" method="post" action="<?= e(appUrl('modules/purchases/index.php')) ?>">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="create_purchase">
            <input type="hidden" name="reminder_id" value="<?= $reminderId ?>">

            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-600">Select inventory medicine</label>
                    <select id="buy-med-select" name="medicine_id" class="app-input">
                        <option value="">Custom / not in inventory</option>
                        <?php foreach ($medicines as $m): ?>
                            <option value="<?= (int) $m['id'] ?>" data-name="<?= e($m['medicine_name']) ?>" <?= $preselectMedId === (int) $m['id'] ? 'selected' : '' ?>>
                                <?= e($m['medicine_name']) ?> (stock: <?= (int) $m['stock_quantity'] ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-600">Medicine name</label>
                    <input id="buy-med-name" type="text" name="medicine_name" class="app-input" data-catalog-input autocomplete="off" maxlength="150" value="<?= e($preselectName) ?>" placeholder="Search medicine or type..." required>
                </div>
            </div>

            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-600">Saved pharmacy</label>
                    <select id="buy-shop-select" name="shop_id" class="app-input">
                        <option value="">New pharmacy...</option>
                        <?php foreach ($shops as $s): ?>
                            <option value="<?= (int) $s['id'] ?>" data-name="<?= e($s['name']) ?>" data-disc="<?= e($s['default_discount_pct']) ?>" <?= $preselectShopName !== '' && strcasecmp($preselectShopName, (string) $s['name']) === 0 ? 'selected' : '' ?>>
                                <?= e($s['name']) ?><?= (float) $s['default_discount_pct'] > 0 ? ' (' . number_format((float) $s['default_discount_pct'], 0) . '%)' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-600">Shop / Pharmacy name</label>
                    <input id="buy-shop-name" type="text" name="shop_name" maxlength="120" class="app-input" value="<?= e($preselectShopName) ?>" placeholder="e.g. Lazz Pharma" required>
                </div>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-600">Quantity</label>
                    <input id="buy-qty" type="number" min="1" inputmode="numeric" name="quantity" class="app-input tabular-nums" value="1" required>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-600">Unit MRP</label>
                    <input id="buy-mrp" type="number" min="0" step="0.01" inputmode="decimal" name="unit_mrp" class="app-input tabular-nums" placeholder="0.00" required>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-600">Disc %</label>
                    <input id="buy-disc-pct" type="number" min="0" max="100" step="0.1" inputmode="decimal" name="discount_pct" class="app-input tabular-nums" value="0">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-600">Flat Off</label>
                    <input id="buy-disc-flat" type="number" min="0" step="0.01" inputmode="decimal" name="discount_flat" class="app-input tabular-nums" value="0">
                </div>
            </div>

            <!-- Live price preview -->
            <div class="rounded-2xl bg-teal-50/80 border border-teal-200/70 p-3.5 flex items-center justify-between text-sm">
                <div>
                    <p class="text-[11px] font-medium text-teal-800">Total Payable</p>
                    <p id="buy-preview-total" class="text-lg font-bold text-teal-900 tabular-nums">0.00</p>
                </div>
                <div class="text-right">
                    <p class="text-[11px] font-medium text-teal-800">Net Price / Unit</p>
                    <p id="buy-preview-unit" class="text-base font-bold text-emerald-700 tabular-nums">0.00</p>
                </div>
            </div>

            <div class="grid gap-3 sm:grid-cols-2 items-end">
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-600">Purchase date</label>
                    <input type="date" name="purchase_date" class="app-input" value="<?= e(date('Y-m-d')) ?>">
                </div>
                <label class="flex items-center gap-2 rounded-xl border border-slate-200 bg-slate-50 px-3.5 min-h-[46px] text-sm font-medium text-slate-700 cursor-pointer">
                    <input type="checkbox" name="add_to_stock" value="1" checked class="h-4 w-4 accent-teal-700">
                    <span>Add qty to stock</span>
                </label>
            </div>

            <div>
                <label class="mb-1 block text-xs font-medium text-slate-600">Notes (optional)</label>
                <input type="text" name="notes" class="app-input" placeholder="Batch, strip size, or promo note">
            </div>

            <div class="pt-2 flex gap-2.5">
                <button type="button" data-close-modal="buy-modal" class="btn-secondary flex-1">Cancel</button>
                <button type="submit" class="btn-primary flex-1">Save Purchase</button>
            </div>
        </form>
    </div>
</div>

<!-- Manage Shops Modal -->
<div id="shops-modal" class="modal-backdrop no-print" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="shops-modal-title">
    <div class="modal-panel max-w-lg">
        <div class="mx-auto mb-3 h-1.5 w-10 rounded-full bg-slate-200 md:hidden"></div>
        <div class="flex items-center justify-between mb-4">
            <h2 id="shops-modal-title" class="text-lg font-bold text-slate-900">Saved pharmacies</h2>
            <button type="button" data-close-modal="shops-modal" class="inline-flex h-9 w-9 items-center justify-center rounded-full bg-slate-100 text-slate-600" aria-label="Close">
                <?= icon('x', 'w-4 h-4') ?>
            </button>
        </div>

        <form class="space-y-3 pb-4 border-b border-slate-100" method="post" action="<?= e(appUrl('modules/purchases/index.php')) ?>">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="create_shop">
            <div class="grid gap-2.5 sm:grid-cols-2">
                <input type="text" name="shop_name" maxlength="120" class="app-input" placeholder="Pharmacy name" required>
                <input type="number" min="0" max="100" step="0.1" name="default_discount_pct" class="app-input tabular-nums" placeholder="Typical discount %">
            </div>
            <div class="grid gap-2.5 sm:grid-cols-2">
                <input type="tel" name="phone" maxlength="40" class="app-input" placeholder="Phone (optional)">
                <input type="text" name="location" maxlength="180" class="app-input" placeholder="Location (optional)">
            </div>
            <button type="submit" class="btn-primary w-full">Add Pharmacy</button>
        </form>

        <div class="mt-4 space-y-2 max-h-60 overflow-y-auto">
            <?php if (empty($shops)): ?>
                <p class="text-sm text-slate-500 text-center py-4">No pharmacies saved yet.</p>
            <?php else: ?>
                <?php foreach ($shops as $s): ?>
                    <div class="flex items-center justify-between gap-3 rounded-2xl border border-slate-200/80 bg-slate-50/70 p-3">
                        <div class="min-w-0">
                            <p class="text-sm font-semibold text-slate-900 truncate"><?= e($s['name']) ?></p>
                            <p class="text-xs text-slate-500 truncate">
                                Disc <?= number_format((float) $s['default_discount_pct'], 1) ?>%<?= !empty($s['location']) ? ' · ' . e($s['location']) : '' ?><?= !empty($s['phone']) ? ' · ' . e($s['phone']) : '' ?>
                            </p>
                        </div>
                        <form method="post" action="<?= e(appUrl('modules/purchases/index.php')) ?>" data-confirm="Remove <?= e($s['name']) ?>?" data-confirm-title="Delete pharmacy">
                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="delete_shop">
                            <input type="hidden" name="shop_id" value="<?= (int) $s['id'] ?>">
                            <button type="submit" class="inline-flex h-9 w-9 items-center justify-center rounded-xl border border-rose-200 bg-white text-rose-600 cursor-pointer" title="Delete">
                                <?= icon('trash', 'w-4 h-4') ?>
                            </button>
                        </form>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
(function () {
  'use strict';
  var medSelect = document.getElementById('buy-med-select');
  var medName = document.getElementById('buy-med-name');
  var shopSelect = document.getElementById('buy-shop-select');
  var shopName = document.getElementById('buy-shop-name');
  var qtyEl = document.getElementById('buy-qty');
  var mrpEl = document.getElementById('buy-mrp');
  var discPctEl = document.getElementById('buy-disc-pct');
  var discFlatEl = document.getElementById('buy-disc-flat');
  var totalEl = document.getElementById('buy-preview-total');
  var unitEl = document.getElementById('buy-preview-unit');

  function calc() {
    var q = Math.max(1, parseInt(qtyEl.value || '1', 10) || 1);
    var m = Math.max(0, parseFloat(mrpEl.value || '0') || 0);
    var dp = Math.min(100, Math.max(0, parseFloat(discPctEl.value || '0') || 0));
    var df = Math.max(0, parseFloat(discFlatEl.value || '0') || 0);
    var gross = q * m;
    var net = Math.max(0, gross - (gross * dp / 100) - df);
    totalEl.textContent = net.toFixed(2);
    unitEl.textContent = (net / q).toFixed(2);
  }

  if (medSelect) {
    medSelect.addEventListener('change', function () {
      var opt = medSelect.options[medSelect.selectedIndex];
      if (opt && opt.getAttribute('data-name')) medName.value = opt.getAttribute('data-name');
    });
  }
  if (shopSelect) {
    shopSelect.addEventListener('change', function () {
      var opt = shopSelect.options[shopSelect.selectedIndex];
      if (opt && opt.getAttribute('data-name')) {
        shopName.value = opt.getAttribute('data-name');
        var d = opt.getAttribute('data-disc');
        if (d !== null && d !== '') discPctEl.value = d;
        calc();
      }
    });
  }
  if (medName) {
    medName.addEventListener('catalog:select', function (e) {
      var item = e.detail;
      if (!item) return;
      if (item.unit_mrp !== null && !isNaN(item.unit_mrp) && Number(item.unit_mrp) > 0) {
        mrpEl.value = Number(item.unit_mrp).toFixed(2);
        calc();
        window.mmToast('Loaded MRP ' + Number(item.unit_mrp).toFixed(2) + (item.pack_info ? ' (' + item.pack_info + ')' : ''), 'success');
      }
    });
  }
  [qtyEl, mrpEl, discPctEl, discFlatEl].forEach(function (el) {
    if (el) el.addEventListener('input', calc);
  });
  calc();
})();
</script>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
