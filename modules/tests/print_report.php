<?php
require_once __DIR__ . '/../../includes/auth.php';
requireAuth();

$pdo = getDbConnection();
$userId = (int) $_SESSION['user_id'];

$stmt = $pdo->prepare(
    'SELECT tr.id, tr.result_name, tr.result_value, tr.unit, tr.reference_range, tr.result_date, tr.notes, mt.test_name, f.name AS family_member_name
     FROM test_results tr
     LEFT JOIN medical_tests mt ON mt.id = tr.medical_test_id
     LEFT JOIN family_members f ON f.id = tr.family_member_id
     WHERE tr.user_id = ?
     ORDER BY tr.result_date DESC, tr.created_at DESC'
);
$stmt->execute([$userId]);
$results = $stmt->fetchAll();

require_once __DIR__ . '/../../includes/header.php';
?>
<div class="flex-1 flex bg-slate-50">
    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>
    <main class="flex-1 p-6 lg:p-10">
        <div class="max-w-5xl mx-auto space-y-6">
            <div class="no-print flex items-center justify-between">
                <div>
                    <h1 class="text-2xl font-semibold text-slate-900">Print-ready test report</h1>
                    <p class="mt-2 text-sm text-slate-600">Use the browser print option to generate a clean A4 report.</p>
                </div>
                <button onclick="window.print()" class="rounded-full bg-teal-600 px-4 py-2 text-sm font-semibold text-white">Print Report</button>
            </div>

            <section class="rounded-3xl border border-slate-200 bg-white p-8 shadow-sm">
                <div class="flex flex-col gap-4 border-b border-slate-200 pb-6 md:flex-row md:items-start md:justify-between">
                    <div>
                        <p class="text-sm font-semibold uppercase tracking-[0.3em] text-teal-700">Patient Medicine Manager</p>
                        <h2 class="mt-2 text-3xl font-semibold text-slate-900">Medical Test Report</h2>
                        <p class="mt-2 text-sm text-slate-600">Prepared for <?= htmlspecialchars($_SESSION['name'] ?? 'Patient') ?></p>
                    </div>
                    <div class="rounded-2xl bg-slate-50 px-4 py-3 text-sm text-slate-600">
                        <p><strong>Date:</strong> <?= htmlspecialchars(date('Y-m-d')) ?></p>
                        <p><strong>Generated:</strong> <?= htmlspecialchars(date('H:i')) ?></p>
                    </div>
                </div>

                <?php if (empty($results)): ?>
                    <div class="mt-6 rounded-2xl border border-dashed border-slate-300 bg-slate-50 p-6 text-sm text-slate-600">
                        No medical test results have been recorded yet.
                    </div>
                <?php else: ?>
                    <div class="mt-6 space-y-4">
                        <?php foreach ($results as $result): ?>
                            <div class="rounded-2xl border border-slate-200 bg-slate-50 p-5">
                                <div class="flex flex-col gap-2 md:flex-row md:items-center md:justify-between">
                                    <div>
                                        <h3 class="text-lg font-semibold text-slate-900"><?= htmlspecialchars($result['test_name']) ?></h3>
                                        <p class="text-sm text-slate-600">Patient: <?= htmlspecialchars($result['family_member_name'] ?: 'Self') ?></p>
                                    </div>
                                    <div class="text-sm text-slate-600">
                                        <p><strong>Result Date:</strong> <?= htmlspecialchars($result['result_date']) ?></p>
                                    </div>
                                </div>
                                <div class="mt-4 grid gap-4 md:grid-cols-3">
                                    <div class="rounded-xl border border-slate-200 bg-white p-4">
                                        <p class="text-xs font-semibold uppercase tracking-[0.25em] text-slate-500">Test</p>
                                        <p class="mt-1 font-semibold text-slate-800"><?= htmlspecialchars($result['result_name']) ?></p>
                                    </div>
                                    <div class="rounded-xl border border-slate-200 bg-white p-4">
                                        <p class="text-xs font-semibold uppercase tracking-[0.25em] text-slate-500">Value</p>
                                        <p class="mt-1 font-semibold text-slate-800"><?= htmlspecialchars($result['result_value']) ?> <?= htmlspecialchars($result['unit'] ?: '') ?></p>
                                    </div>
                                    <div class="rounded-xl border border-slate-200 bg-white p-4">
                                        <p class="text-xs font-semibold uppercase tracking-[0.25em] text-slate-500">Reference Range</p>
                                        <p class="mt-1 font-semibold text-slate-800"><?= htmlspecialchars($result['reference_range'] ?: 'Not provided') ?></p>
                                    </div>
                                </div>
                                <?php if (!empty($result['notes'])): ?>
                                    <div class="mt-4 rounded-xl border border-slate-200 bg-white p-4 text-sm text-slate-600">
                                        <strong>Notes:</strong> <?= htmlspecialchars($result['notes']) ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        </div>
    </main>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>