<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/data_transfer.php';

requireAuth();

$pdo = getDbConnection();
$userId = (int) $_SESSION['user_id'];
$error = null;
$pageUrl = appUrl('modules/data/index.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $upload = $_FILES['csv_file'] ?? null;
    $uploadError = is_array($upload) ? (int) $upload['error'] : UPLOAD_ERR_NO_FILE;

    // An upload over post_max_size arrives with an empty $_POST, so check that before the token
    if (empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        $error = 'The file is too large for this server.';
    } elseif (!verifyCsrf()) {
        $error = 'Your session expired. Please refresh and try again.';
    } elseif ($uploadError === UPLOAD_ERR_NO_FILE) {
        $error = 'Please choose a CSV file first.';
    } elseif ($uploadError !== UPLOAD_ERR_OK) {
        $error = 'The file could not be uploaded. It may be too large for this server.';
    } elseif (strtolower(pathinfo((string) $upload['name'], PATHINFO_EXTENSION)) !== 'csv') {
        $error = 'Only .csv files can be imported. In Excel, use Save As and choose "CSV UTF-8".';
    } else {
        try {
            @set_time_limit(300);
            $_SESSION['import_result'] = importUserCsv($pdo, $userId, (string) $upload['tmp_name'], ($_POST['mode'] ?? '') === 'update');
            header('Location: ' . $pageUrl);
            exit;
        } catch (InvalidArgumentException $e) {
            $error = $e->getMessage();
        } catch (Throwable $e) {
            $error = userSafeError($e, 'Import failed, nothing was changed. Please check the file and try again.');
        }
    }
}

$result = $_SESSION['import_result'] ?? null;
unset($_SESSION['import_result']);
$schema = transferSchema();

$pageTitle = 'Import & Export';
require_once __DIR__ . '/../../includes/header.php';
?>
<div class="flex-1 flex">
    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>
    <main class="flex-1 min-w-0 p-4 sm:p-6 lg:p-8 mobile-nav-spacer">
        <div class="max-w-4xl mx-auto space-y-5 sm:space-y-6">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">Import &amp; Export</h1>
                <p class="mt-0.5 text-sm text-slate-500">Download your data as CSV, or upload a CSV to use it here again.</p>
            </div>

            <?php if ($error !== null): ?>
                <div class="flex items-start gap-2.5 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-700" role="alert">
                    <?= icon('alert-circle', 'w-4 h-4 shrink-0 mt-0.5') ?>
                    <span><?= e($error) ?></span>
                </div>
            <?php endif; ?>

            <?php if ($result !== null): ?>
                <section class="app-card rounded-3xl p-5 sm:p-6" role="status">
                    <h2 class="flex items-center gap-2 text-base font-bold text-slate-900">
                        <?= icon('check-circle', 'w-5 h-5 text-emerald-600') ?> Import finished
                    </h2>
                    <?php if (empty($result['types'])): ?>
                        <p class="mt-2 text-sm text-slate-600">No records were imported.</p>
                    <?php else: ?>
                        <div class="mt-3 overflow-x-auto">
                            <table class="w-full text-left text-sm">
                                <thead>
                                    <tr class="border-b border-slate-200 text-xs font-semibold text-slate-500">
                                        <th class="py-2 pr-3">Data</th>
                                        <th class="py-2 px-3 text-right">Added</th>
                                        <th class="py-2 px-3 text-right">Updated</th>
                                        <th class="py-2 pl-3 text-right">Already here</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 tabular-nums">
                                    <?php foreach ($result['types'] as $type => $counts): ?>
                                        <tr>
                                            <td class="py-2 pr-3 font-medium text-slate-900"><?= e($schema[$type]['label']) ?></td>
                                            <td class="py-2 px-3 text-right"><?= (int) $counts['added'] ?></td>
                                            <td class="py-2 px-3 text-right"><?= (int) $counts['updated'] ?></td>
                                            <td class="py-2 pl-3 text-right"><?= (int) $counts['unchanged'] ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($result['errors'])): ?>
                        <div class="mt-4 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                            <p class="font-semibold"><?= count($result['errors']) ?> row<?= count($result['errors']) === 1 ? ' was' : 's were' ?> skipped. Fix and import the file again; rows already added will not be repeated.</p>
                            <ul class="mt-2 list-disc pl-5 space-y-1 text-xs">
                                <?php foreach (array_slice($result['errors'], 0, 30) as $problem): ?>
                                    <li><?= e($problem) ?></li>
                                <?php endforeach; ?>
                                <?php if (count($result['errors']) > 30): ?>
                                    <li>and <?= count($result['errors']) - 30 ?> more</li>
                                <?php endif; ?>
                            </ul>
                        </div>
                    <?php endif; ?>
                </section>
            <?php endif; ?>

            <section class="app-card rounded-3xl p-5 sm:p-6">
                <h2 class="text-base font-bold text-slate-900">Export</h2>
                <div class="mt-4 grid gap-5 sm:grid-cols-2">
                    <div class="flex flex-col gap-3">
                        <div>
                            <h3 class="text-sm font-semibold text-slate-900">Full backup</h3>
                            <p class="mt-1 text-sm text-slate-600">Everything in your account: medicines, prescriptions, family, doctors, dose history, readings, purchases, reminders and test results. Use this to move to another server.</p>
                        </div>
                        <a href="<?= e(appUrl('modules/data/export.php?type=backup')) ?>" class="btn-primary mt-auto">
                            <?= icon('download', 'w-4 h-4') ?>
                            <span>Download full backup</span>
                        </a>
                    </div>
                    <div class="flex flex-col gap-3">
                        <div>
                            <h3 class="text-sm font-semibold text-slate-900">Medicine list</h3>
                            <p class="mt-1 text-sm text-slate-600">Only your medicine inventory, one medicine per row. Easy to read and edit in Excel or Google Sheets.</p>
                        </div>
                        <a href="<?= e(appUrl('modules/data/export.php?type=medicines')) ?>" class="btn-secondary mt-auto">
                            <?= icon('download', 'w-4 h-4') ?>
                            <span>Download medicine list</span>
                        </a>
                    </div>
                </div>
                <p class="mt-4 text-xs text-slate-500">These files contain private health information. Prescription photos and PDFs are not inside the CSV; copy the <strong>uploads</strong> folder separately when you change servers.</p>
            </section>

            <section class="app-card rounded-3xl p-5 sm:p-6">
                <h2 class="text-base font-bold text-slate-900">Import</h2>
                <p class="mt-1 text-sm text-slate-600">Choose a full backup or a medicine list. The type is recognised automatically and the data goes into your account only.</p>

                <form method="post" action="<?= e($pageUrl) ?>" enctype="multipart/form-data" class="mt-4 space-y-4">
                    <?= csrfField() ?>
                    <div>
                        <label for="csv-file" class="mb-1.5 block text-sm font-medium text-slate-700">CSV file</label>
                        <input id="csv-file" type="file" name="csv_file" accept=".csv" required class="block w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-teal-50 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-teal-800">
                    </div>
                    <fieldset>
                        <legend class="mb-1.5 text-sm font-medium text-slate-700">If a record is already in your account</legend>
                        <div class="space-y-1">
                            <label class="flex items-center gap-2.5 min-h-[40px] text-sm text-slate-700 cursor-pointer">
                                <input type="radio" name="mode" value="skip" checked class="h-4 w-4 accent-teal-700">
                                <span>Keep what is here and add only new records</span>
                            </label>
                            <label class="flex items-center gap-2.5 min-h-[40px] text-sm text-slate-700 cursor-pointer">
                                <input type="radio" name="mode" value="update" class="h-4 w-4 accent-teal-700">
                                <span>Replace it with the values from the file (stock too)</span>
                            </label>
                        </div>
                    </fieldset>
                    <button type="submit" class="btn-primary w-full sm:w-auto sm:px-8">
                        <?= icon('upload', 'w-4 h-4') ?>
                        <span>Import CSV</span>
                    </button>
                </form>

                <div class="mt-5 pt-4 border-t border-slate-100 text-sm text-slate-600">
                    <p>Making your own medicine file? Only <strong>medicine_name</strong> is required. Write dates as YYYY-MM-DD and save from Excel as "CSV UTF-8".</p>
                    <a href="<?= e(appUrl('modules/data/export.php?type=sample')) ?>" class="mt-2 inline-flex items-center gap-1.5 min-h-[40px] font-semibold text-teal-700 hover:underline">
                        <?= icon('file-text', 'w-4 h-4') ?> Download sample file
                    </a>
                </div>
            </section>

            <p class="px-1 text-sm"><a href="<?= e(appUrl('modules/settings/reset.php')) ?>" class="inline-flex items-center gap-2 min-h-[40px] font-semibold text-rose-700 hover:underline"><?= icon('repeat', 'w-4 h-4') ?> Reset data</a></p>
        </div>
    </main>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
