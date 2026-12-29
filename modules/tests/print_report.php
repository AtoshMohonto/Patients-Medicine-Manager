<?php
require_once __DIR__ . '/../../includes/auth.php';
requireAuth();

$pdo = getDbConnection();
$userId = (int) $_SESSION['user_id'];
$error = null;
$success = null;

$stmt = $pdo->prepare('SELECT id, name FROM family_members WHERE user_id = ? ORDER BY name');
$stmt->execute([$userId]);
$familyMembers = $stmt->fetchAll();
$allowedFamilyIds = array_map('intval', array_column($familyMembers, 'id'));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf()) {
        $error = 'Your session expired. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? 'create');

        if ($action === 'delete') {
            $resultId = (int) ($_POST['result_id'] ?? 0);
            if ($resultId > 0) {
                $del = $pdo->prepare('DELETE FROM test_results WHERE id = ? AND user_id = ?');
                $del->execute([$resultId, $userId]);
                // Drop the parent test once it has no results left
                $pdo->prepare('DELETE FROM medical_tests WHERE user_id = ? AND id NOT IN (SELECT medical_test_id FROM test_results WHERE user_id = ?)')
                    ->execute([$userId, $userId]);
                $success = 'Test result deleted.';
            }
        } elseif ($action === 'create') {
            $testName = trim((string) ($_POST['test_name'] ?? ''));
            $resultName = trim((string) ($_POST['result_name'] ?? ''));
            $resultValue = trim((string) ($_POST['result_value'] ?? ''));
            $unit = trim((string) ($_POST['unit'] ?? ''));
            $refRange = trim((string) ($_POST['reference_range'] ?? ''));
            $resultDate = trim((string) ($_POST['result_date'] ?? date('Y-m-d')));
            $notes = trim((string) ($_POST['notes'] ?? ''));
            $fmRaw = (string) ($_POST['family_member_id'] ?? '');
            $familyMemberId = $fmRaw === '' ? null : (int) $fmRaw;

            if ($familyMemberId !== null && !in_array($familyMemberId, $allowedFamilyIds, true)) {
                $familyMemberId = null;
            }

            if ($testName === '' || $resultName === '' || $resultValue === '') {
                $error = 'Test group, parameter name, and result value are required.';
            } elseif (validDate($resultDate) === null) {
                $error = 'Please choose a valid result date.';
            } else {
                $pdo->beginTransaction();
                try {
                    $mt = $pdo->prepare('INSERT INTO medical_tests (user_id, family_member_id, test_name, test_date, notes) VALUES (?, ?, ?, ?, ?)');
                    $mt->execute([$userId, $familyMemberId, $testName, $resultDate, $notes !== '' ? $notes : null]);
                    $medicalTestId = (int) $pdo->lastInsertId();

                    $tr = $pdo->prepare(
                        'INSERT INTO test_results (user_id, family_member_id, medical_test_id, result_name, result_value, unit, reference_range, result_date, notes)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
                    );
                    $tr->execute([
                        $userId,
                        $familyMemberId,
                        $medicalTestId,
                        $resultName,
                        $resultValue,
                        $unit !== '' ? $unit : null,
                        $refRange !== '' ? $refRange : null,
                        $resultDate,
                        $notes !== '' ? $notes : null,
                    ]);
                    $pdo->commit();
                    setFlash('success', 'Test result recorded.');
                    header('Location: ' . appUrl('modules/tests/print_report.php'));
                    exit;
                } catch (Throwable $e) {
                    $pdo->rollBack();
                    $error = userSafeError($e, 'Could not save test result. Please try again.');
                }
            }
        }
    }
}

$stmt = $pdo->prepare(
    'SELECT tr.id, tr.result_name, tr.result_value, tr.unit, tr.reference_range, tr.result_date, tr.notes,
            mt.test_name, f.name AS family_member_name
     FROM test_results tr
     LEFT JOIN medical_tests mt ON mt.id = tr.medical_test_id
     LEFT JOIN family_members f ON f.id = tr.family_member_id
     WHERE tr.user_id = ?
     ORDER BY tr.result_date DESC, tr.created_at DESC'
);
$stmt->execute([$userId]);
$results = $stmt->fetchAll();

$pageTitle = 'Test Reports';
require_once __DIR__ . '/../../includes/header.php';
?>
<div class="flex-1 flex">
    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>
    <main class="flex-1 min-w-0 p-4 sm:p-6 lg:p-8 mobile-nav-spacer">
        <div class="max-w-4xl mx-auto space-y-5">

            <div class="no-print flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-slate-900">Test Reports</h1>
                    <p class="mt-0.5 text-sm text-slate-500">Record lab results and print a clean A4 summary.</p>
                </div>
                <div class="flex gap-2.5">
                    <button type="button" data-open-modal="add-test-modal" class="btn-secondary flex-1 sm:flex-none">
                        <?= icon('plus', 'w-4 h-4') ?>
                        <span>Add Result</span>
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

            <section class="app-card rounded-3xl p-5 sm:p-8">
                <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-4 pb-5 border-b border-slate-200">
                    <div>
                        <p class="text-[11px] font-semibold uppercase tracking-widest text-teal-700"><?= e(appName()) ?></p>
                        <h2 class="mt-1 text-2xl font-bold tracking-tight text-slate-900">Medical Test Report</h2>
                        <p class="mt-1 text-sm text-slate-500">Prepared for <?= e($_SESSION['name'] ?? 'Patient') ?></p>
                    </div>
                    <div class="rounded-2xl bg-slate-50 border border-slate-200/70 px-4 py-3 text-xs text-slate-600 space-y-0.5 tabular-nums">
                        <p><strong class="text-slate-800">Date:</strong> <?= e(date('Y-m-d')) ?></p>
                        <p><strong class="text-slate-800">Generated:</strong> <?= e(date('H:i')) ?></p>
                    </div>
                </div>

                <?php if (empty($results)): ?>
                    <div class="py-10 text-center">
                        <span class="inline-flex h-12 w-12 items-center justify-center rounded-2xl bg-slate-100 text-slate-500">
                            <?= icon('activity', 'w-6 h-6') ?>
                        </span>
                        <h3 class="mt-4 text-base font-bold text-slate-900">No lab results recorded</h3>
                        <p class="mt-1 text-sm text-slate-500">Add a medical test result to generate your printable summary.</p>
                    </div>
                <?php else: ?>
                    <div class="mt-5 space-y-3.5">
                        <?php foreach ($results as $result): ?>
                            <article class="rounded-2xl border border-slate-200 bg-slate-50/50 p-4 sm:p-5">
                                <div class="flex flex-wrap items-start justify-between gap-2">
                                    <div>
                                        <h3 class="text-base font-bold text-slate-900"><?= e($result['test_name'] ?: 'Medical Test') ?></h3>
                                        <p class="text-xs text-slate-500 mt-0.5">Patient: <?= e($result['family_member_name'] ?: 'Myself') ?> · Date: <span class="tabular-nums"><?= e($result['result_date']) ?></span></p>
                                    </div>
                                    <form method="post" action="<?= e(appUrl('modules/tests/print_report.php')) ?>" class="no-print" data-confirm="Delete this test result?" data-confirm-title="Delete result">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="result_id" value="<?= (int) $result['id'] ?>">
                                        <button type="submit" class="inline-flex h-9 w-9 items-center justify-center rounded-xl border border-rose-200 bg-white text-rose-600 hover:bg-rose-50 cursor-pointer" title="Delete">
                                            <?= icon('trash', 'w-4 h-4') ?>
                                        </button>
                                    </form>
                                </div>

                                <div class="mt-3.5 grid gap-2.5 sm:grid-cols-3">
                                    <div class="rounded-xl border border-slate-200/80 bg-white p-3">
                                        <p class="text-[11px] font-medium uppercase tracking-wider text-slate-400">Parameter</p>
                                        <p class="mt-0.5 text-sm font-semibold text-slate-900"><?= e($result['result_name']) ?></p>
                                    </div>
                                    <div class="rounded-xl border border-slate-200/80 bg-white p-3">
                                        <p class="text-[11px] font-medium uppercase tracking-wider text-slate-400">Value</p>
                                        <p class="mt-0.5 text-sm font-bold text-teal-800 tabular-nums"><?= e($result['result_value']) ?> <?= e($result['unit'] ?: '') ?></p>
                                    </div>
                                    <div class="rounded-xl border border-slate-200/80 bg-white p-3">
                                        <p class="text-[11px] font-medium uppercase tracking-wider text-slate-400">Reference</p>
                                        <p class="mt-0.5 text-sm font-medium text-slate-700 tabular-nums"><?= e($result['reference_range'] ?: '—') ?></p>
                                    </div>
                                </div>

                                <?php if (!empty($result['notes'])): ?>
                                    <p class="mt-3 text-xs text-slate-600 bg-white rounded-xl border border-slate-100 p-3"><strong>Notes:</strong> <?= e($result['notes']) ?></p>
                                <?php endif; ?>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        </div>
    </main>
</div>

<!-- Add Test Result Modal -->
<div id="add-test-modal" class="modal-backdrop no-print" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="add-test-title">
    <div class="modal-panel">
        <div class="mx-auto mb-3 h-1.5 w-10 rounded-full bg-slate-200 md:hidden"></div>
        <div class="flex items-center justify-between mb-4">
            <h2 id="add-test-title" class="text-lg font-bold text-slate-900">Add test result</h2>
            <button type="button" data-close-modal="add-test-modal" class="inline-flex h-9 w-9 items-center justify-center rounded-full bg-slate-100 text-slate-600" aria-label="Close">
                <?= icon('x', 'w-4 h-4') ?>
            </button>
        </div>
        <form class="space-y-3.5" method="post" action="<?= e(appUrl('modules/tests/print_report.php')) ?>">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="create">
            <div>
                <label class="mb-1 block text-sm font-medium text-slate-700">Test category</label>
                <input type="text" name="test_name" maxlength="150" class="app-input" placeholder="e.g. Complete Blood Count (CBC)" required>
            </div>
            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="mb-1 block text-sm font-medium text-slate-700">Parameter</label>
                    <input type="text" name="result_name" maxlength="150" class="app-input" placeholder="e.g. Hemoglobin" required>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium text-slate-700">Value</label>
                    <input type="text" name="result_value" maxlength="150" class="app-input tabular-nums" placeholder="e.g. 13.8" required>
                </div>
            </div>
            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="mb-1 block text-sm font-medium text-slate-700">Unit</label>
                    <input type="text" name="unit" maxlength="50" class="app-input" placeholder="e.g. g/dL">
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium text-slate-700">Reference range</label>
                    <input type="text" name="reference_range" maxlength="100" class="app-input" placeholder="e.g. 12.0 - 16.0">
                </div>
            </div>
            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="mb-1 block text-sm font-medium text-slate-700">Result date</label>
                    <input type="date" name="result_date" class="app-input" value="<?= e(date('Y-m-d')) ?>" required>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium text-slate-700">For</label>
                    <select name="family_member_id" class="app-input">
                        <option value="">Myself</option>
                        <?php foreach ($familyMembers as $m): ?>
                            <option value="<?= (int) $m['id'] ?>"><?= e($m['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium text-slate-700">Notes</label>
                <textarea name="notes" rows="2" class="app-input" placeholder="Lab name or observations"></textarea>
            </div>
            <div class="pt-2 flex gap-2.5">
                <button type="button" data-close-modal="add-test-modal" class="btn-secondary flex-1">Cancel</button>
                <button type="submit" class="btn-primary flex-1">Save Result</button>
            </div>
        </form>
    </div>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
