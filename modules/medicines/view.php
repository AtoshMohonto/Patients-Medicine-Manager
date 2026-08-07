<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/medicine_db.php';

requireAuth();

$userId = (int) $_SESSION['user_id'];
$success = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'delete') {
        $deleteId = (int) ($_POST['medicine_id'] ?? 0);
        if ($deleteId > 0) {
            deleteMedicine($deleteId, $userId);
            $success = 'Medicine deleted successfully.';
        }
    }
}

$medicines = getAllMedicines($userId);

$totalCount = count($medicines);
$lowStockCount = 0;
$expiredCount = 0;

foreach ($medicines as $medicine) {
    if (medicineIsLowStock((int) $medicine['stock_quantity'])) {
        $lowStockCount++;
    }
    if (medicineIsExpired($medicine['expiry_date'])) {
        $expiredCount++;
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>
<div class="flex-1 flex bg-slate-50">
    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>
    <main class="flex-1 p-6 lg:p-10">
        <div class="max-w-6xl mx-auto space-y-6">
            <div class="flex flex-wrap gap-3">
                <a href="<?= appBaseUrl() ?>/modules/medicines/add.php" class="rounded-full border border-slate-300 bg-white px-5 py-2.5 text-sm font-semibold text-slate-700">Add Medicine</a>
                <a href="<?= appBaseUrl() ?>/modules/medicines/view.php" class="rounded-full bg-teal-600 px-5 py-2.5 text-sm font-semibold text-white">View Medicines</a>
            </div>

            <section class="card-sheen rounded-3xl p-6">
                <h1 class="text-2xl font-semibold text-slate-900">Medicine inventory</h1>
                <p class="mt-2 text-sm text-slate-600">Track current stock, expiry dates, and instructions for every saved medicine.</p>

                <?php if ($success !== null): ?>
                    <div class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700"><?= htmlspecialchars($success) ?></div>
                <?php endif; ?>

                <div class="mt-6 grid gap-4 md:grid-cols-3">
                    <div class="rounded-2xl border border-slate-200 bg-white p-5">
                        <p class="text-sm text-slate-500">Total medicines</p>
                        <p class="mt-2 text-3xl font-semibold text-slate-900"><?= $totalCount ?></p>
                    </div>
                    <div class="rounded-2xl border border-slate-200 bg-white p-5">
                        <p class="text-sm text-slate-500">Low stock (&lt; 10)</p>
                        <p class="mt-2 text-3xl font-semibold <?= $lowStockCount > 0 ? 'text-amber-600' : 'text-slate-900' ?>"><?= $lowStockCount ?></p>
                    </div>
                    <div class="rounded-2xl border border-slate-200 bg-white p-5">
                        <p class="text-sm text-slate-500">Expired</p>
                        <p class="mt-2 text-3xl font-semibold <?= $expiredCount > 0 ? 'text-red-600' : 'text-slate-900' ?>"><?= $expiredCount ?></p>
                    </div>
                </div>

                <?php if (count($medicines) === 0): ?>
                    <div class="mt-6 rounded-3xl border border-dashed border-slate-300 p-10 text-center">
                        <p class="text-sm text-slate-500">No medicines saved yet.</p>
                        <a href="<?= appBaseUrl() ?>/modules/medicines/add.php" class="mt-4 inline-block rounded-full bg-teal-600 px-6 py-3 font-semibold text-white">Add your first medicine</a>
                    </div>
                <?php else: ?>
                    <div class="mt-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <p class="text-sm text-slate-500"><?= $totalCount ?> medicine<?= $totalCount === 1 ? '' : 's' ?> on record</p>
                        <input type="search" id="medicine-search" placeholder="Search medicines..." class="w-full rounded-xl border border-slate-300 px-4 py-2 text-sm sm:max-w-xs">
                    </div>
                    <div class="mt-4 overflow-x-auto">
                        <table class="w-full min-w-[900px] text-left text-sm" id="medicines-table">
                            <thead>
                                <tr class="text-xs uppercase tracking-wider text-slate-500">
                                    <th class="px-3 py-3">Medicine</th>
                                    <th class="px-3 py-3">Form</th>
                                    <th class="px-3 py-3">Dosage</th>
                                    <th class="px-3 py-3">Frequency</th>
                                    <th class="px-3 py-3">Stock</th>
                                    <th class="px-3 py-3">Expiry</th>
                                    <th class="px-3 py-3">For</th>
                                    <th class="px-3 py-3">Status</th>
                                    <th class="px-3 py-3">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php foreach ($medicines as $medicine): ?>
                                    <?php $isExpired = medicineIsExpired($medicine['expiry_date']); ?>
                                    <?php $isLowStock = medicineIsLowStock((int) $medicine['stock_quantity']); ?>
                                    <tr class="<?= $isExpired ? 'bg-red-50/50' : 'bg-white' ?>">
                                        <td class="px-3 py-4">
                                            <p class="font-semibold text-slate-800"><?= htmlspecialchars($medicine['medicine_name']) ?></p>
                                            <?php if (!empty($medicine['special_instructions'])): ?>
                                                <p class="text-xs text-slate-500"><?= htmlspecialchars($medicine['special_instructions']) ?></p>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-3 py-4 text-slate-600"><?= htmlspecialchars($medicine['form_type']) ?></td>
                                        <td class="px-3 py-4 text-slate-600"><?= htmlspecialchars($medicine['dosage_strength']) ?></td>
                                        <td class="px-3 py-4 text-slate-600"><?= htmlspecialchars($medicine['intake_frequency']) ?></td>
                                        <td class="px-3 py-4 text-slate-600">
                                            <?= (int) $medicine['stock_quantity'] ?>
                                            <?php if ($isLowStock): ?>
                                                <span class="ml-1 rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-medium text-amber-700">Low stock</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-3 py-4 text-slate-600">
                                            <?php if ($medicine['expiry_date'] !== null): ?>
                                                <?= htmlspecialchars($medicine['expiry_date']) ?>
                                                <?php if ($isExpired): ?>
                                                    <span class="ml-1 rounded-full bg-red-50 px-2.5 py-0.5 text-xs font-medium text-red-700">Expired</span>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-500">No expiry</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-3 py-4 text-slate-600"><?= htmlspecialchars($medicine['family_member_name'] ?: 'Myself') ?></td>
                                        <td class="px-3 py-4">
                                            <?php if ($isExpired): ?>
                                                <span class="rounded-full bg-red-50 px-2.5 py-0.5 text-xs font-medium text-red-700">Expired</span>
                                            <?php elseif ($isLowStock): ?>
                                                <span class="rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-medium text-amber-700">Low stock</span>
                                            <?php else: ?>
                                                <span class="rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-medium text-emerald-700">In stock</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-3 py-4">
                                            <div class="flex flex-wrap gap-2">
                                                <a href="<?= appBaseUrl() ?>/modules/medicines/edit.php?id=<?= (int) $medicine['id'] ?>" class="rounded-full border border-slate-300 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100">Edit</a>
                                                <form method="post" action="<?= appBaseUrl() ?>/modules/medicines/view.php" onsubmit="return confirm('Are you sure you want to delete this medicine?');" class="inline">
                                                    <input type="hidden" name="action" value="delete">
                                                    <input type="hidden" name="medicine_id" value="<?= (int) $medicine['id'] ?>">
                                                    <button type="submit" class="rounded-full border border-red-200 px-3 py-1.5 text-xs font-semibold text-red-600 hover:bg-red-50">Delete</button>
                                                </form>
                                            </div>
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
<script src="<?= appBaseUrl() ?>/assets/js/medicines.js"></script>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
