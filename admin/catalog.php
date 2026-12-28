<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/catalog_seed.php';
requireAuth('admin');

$pdo = getDbConnection();
seedMedicineCatalogIfEmpty($pdo);

$error = null;
$success = null;

function mapHeaderIndex(array $headers, array $candidates): ?int
{
    $normalized = [];
    foreach ($headers as $idx => $raw) {
        $normalized[$idx] = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '_', (string) $raw) ?? '', '_'));
    }
    // Exact names win, so "generic_name" is never mistaken for "name"
    foreach ($candidates as $cand) {
        $idx = array_search($cand, $normalized, true);
        if ($idx !== false) {
            return $idx;
        }
    }
    foreach ($candidates as $cand) {
        foreach ($normalized as $idx => $norm) {
            if ($cand !== 'name' && str_contains($norm, $cand)) {
                return $idx;
            }
        }
    }
    return null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf()) {
        $error = 'Your session expired. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');

        if ($action === 'add_single') {
            $brand = trim((string) ($_POST['brand_name'] ?? ''));
            $generic = trim((string) ($_POST['generic_name'] ?? ''));
            $strength = trim((string) ($_POST['strength'] ?? ''));
            $form = trim((string) ($_POST['form_type'] ?? 'Tablet'));
            $mfr = trim((string) ($_POST['manufacturer'] ?? ''));
            $mrpRaw = trim((string) ($_POST['unit_mrp'] ?? ''));
            $mrp = $mrpRaw !== '' ? max(0.0, (float) $mrpRaw) : null;
            $pack = trim((string) ($_POST['pack_info'] ?? ''));

            if ($brand === '') {
                $error = 'Brand name is required.';
            } else {
                $ins = $pdo->prepare(
                    'INSERT INTO medicine_catalog (brand_name, generic_name, strength, form_type, manufacturer, unit_mrp, pack_info)
                     VALUES (?, ?, ?, ?, ?, ?, ?)'
                );
                $ins->execute([
                    $brand,
                    $generic !== '' ? $generic : null,
                    $strength !== '' ? $strength : null,
                    $form !== '' ? $form : 'Tablet',
                    $mfr !== '' ? $mfr : null,
                    $mrp,
                    $pack !== '' ? $pack : null,
                ]);
                $success = 'Medicine added to catalog.';
            }
        } elseif ($action === 'import_csv') {
            if (empty($_FILES['csv_file']['name']) || (int) ($_FILES['csv_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                $error = 'Please upload a valid CSV file.';
            } else {
                $ext = strtolower(pathinfo((string) $_FILES['csv_file']['name'], PATHINFO_EXTENSION));
                if ($ext !== 'csv') {
                    $error = 'Only .csv files are supported.';
                } else {
                    $handle = fopen((string) $_FILES['csv_file']['tmp_name'], 'r');
                    if (!$handle) {
                        $error = 'Could not read the uploaded CSV file.';
                    } else {
                        $headers = fgetcsv($handle, null, ',', '"', '');
                        if (!is_array($headers)) {
                            $error = 'CSV file appears empty.';
                        } else {
                            // Strip UTF-8 BOM from first header if present
                            $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $headers[0]) ?? (string) $headers[0];

                            $iBrand = mapHeaderIndex($headers, ['brand_name', 'medicine_name', 'brand', 'name']);
                            $iGeneric = mapHeaderIndex($headers, ['generic_name', 'generic']);
                            $iStrength = mapHeaderIndex($headers, ['strength', 'dosage_strength', 'dosage']);
                            $iForm = mapHeaderIndex($headers, ['form_type', 'dosage_form', 'form', 'type']);
                            $iMfr = mapHeaderIndex($headers, ['manufacturer', 'company', 'pharma']);
                            $iPrice = mapHeaderIndex($headers, ['unit_mrp', 'unit_price', 'mrp', 'price', 'package_price']);
                            $iPack = mapHeaderIndex($headers, ['pack_info', 'package_size', 'pack', 'package']);

                            if ($iBrand === null) {
                                $error = 'CSV must contain a "brand_name" or "name" column.';
                            } else {
                                $ins = $pdo->prepare(
                                    'INSERT INTO medicine_catalog (brand_name, generic_name, strength, form_type, manufacturer, unit_mrp, pack_info)
                                     VALUES (?, ?, ?, ?, ?, ?, ?)'
                                );
                                $imported = 0;
                                $pdo->beginTransaction();
                                try {
                                    if (!empty($_POST['replace_existing'])) {
                                        // Not TRUNCATE: MySQL auto-commits it, so a failed import could not be rolled back
                                        $pdo->exec('DELETE FROM medicine_catalog');
                                    }
                                    while (($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
                                        $brand = trim((string) ($row[$iBrand] ?? ''));
                                        if ($brand === '') continue;

                                        $priceStr = $iPrice !== null ? trim((string) ($row[$iPrice] ?? '')) : '';
                                        $cleanPrice = null;
                                        if ($priceStr !== '' && preg_match('/([0-9]+(?:\.[0-9]+)?)/', str_replace(',', '', $priceStr), $pm)) {
                                            $cleanPrice = (float) $pm[1];
                                        }

                                        $formRaw = $iForm !== null ? trim((string) ($row[$iForm] ?? 'Tablet')) : 'Tablet';
                                        $ins->execute([
                                            mb_substr($brand, 0, 150),
                                            $iGeneric !== null ? mb_substr(trim((string) ($row[$iGeneric] ?? '')), 0, 150) ?: null : null,
                                            $iStrength !== null ? mb_substr(trim((string) ($row[$iStrength] ?? '')), 0, 80) ?: null : null,
                                            mb_substr($formRaw !== '' ? $formRaw : 'Tablet', 0, 50),
                                            $iMfr !== null ? mb_substr(trim((string) ($row[$iMfr] ?? '')), 0, 150) ?: null : null,
                                            $cleanPrice,
                                            $iPack !== null ? mb_substr(trim((string) ($row[$iPack] ?? '')), 0, 100) ?: null : null,
                                        ]);
                                        $imported++;
                                    }
                                    $pdo->commit();
                                    $success = "Imported {$imported} medicines into the search catalog.";
                                } catch (Throwable $e) {
                                    $pdo->rollBack();
                                    $error = userSafeError($e, 'Import failed. Please check the CSV format.');
                                }
                            }
                        }
                        fclose($handle);
                    }
                }
            }
        } elseif ($action === 'delete_entry') {
            $id = (int) ($_POST['id'] ?? 0);
            if ($id > 0) {
                $pdo->prepare('DELETE FROM medicine_catalog WHERE id = ?')->execute([$id]);
                $success = 'Entry deleted.';
            }
        }
    }
}

$totalCatalog = (int) $pdo->query('SELECT COUNT(*) FROM medicine_catalog')->fetchColumn();
$q = trim((string) ($_GET['q'] ?? ''));
if ($q !== '') {
    $stmt = $pdo->prepare('SELECT * FROM medicine_catalog WHERE brand_name LIKE ? OR generic_name LIKE ? ORDER BY brand_name ASC LIMIT 60');
    $stmt->execute(['%' . $q . '%', '%' . $q . '%']);
    $entries = $stmt->fetchAll();
} else {
    $entries = $pdo->query('SELECT * FROM medicine_catalog ORDER BY brand_name ASC LIMIT 50')->fetchAll();
}

$pageTitle = 'Medicine Catalog';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="flex-1 flex">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <main class="flex-1 min-w-0 p-4 sm:p-6 lg:p-8 mobile-nav-spacer">
        <div class="max-w-5xl mx-auto space-y-5 sm:space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-slate-900">Medicine Catalog</h1>
                    <p class="mt-0.5 text-sm text-slate-500"><?= number_format($totalCatalog) ?> searchable items powering autocomplete suggestions and reference MRPs.</p>
                </div>
                <div class="flex gap-2 sm:shrink-0">
                    <a href="<?= e(appUrl('modules/data/export.php?type=catalog')) ?>" class="btn-secondary flex-1 sm:flex-none">
                        <?= icon('download', 'w-4 h-4') ?>
                        <span>Export CSV</span>
                    </a>
                    <button type="button" data-open-modal="csv-import-modal" class="btn-primary flex-1 sm:flex-none">
                        <?= icon('upload', 'w-4 h-4') ?>
                        <span>Import CSV</span>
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

            <!-- Quick Add Single Entry -->
            <section class="app-card rounded-3xl p-5">
                <h2 class="text-sm font-bold text-slate-900 mb-3">Add single reference medicine</h2>
                <form method="post" action="<?= e(appUrl('admin/catalog.php')) ?>" class="grid gap-3 sm:grid-cols-4">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="add_single">
                    <input type="text" name="brand_name" maxlength="150" class="app-input" placeholder="Brand name *" required>
                    <input type="text" name="generic_name" maxlength="150" class="app-input" placeholder="Generic name">
                    <input type="text" name="strength" maxlength="80" class="app-input" placeholder="Strength (500mg)">
                    <select name="form_type" aria-label="Form" class="app-input">
                        <option>Tablet</option><option>Capsule</option><option>Syrup</option><option>Drops</option><option>Inhaler</option><option>Injection</option><option>Ointment</option>
                    </select>
                    <input type="text" name="manufacturer" maxlength="150" class="app-input" placeholder="Company">
                    <input type="number" step="0.01" min="0" name="unit_mrp" class="app-input tabular-nums" placeholder="Unit MRP">
                    <input type="text" name="pack_info" maxlength="100" class="app-input" placeholder="Pack (Per tablet)">
                    <button type="submit" class="btn-primary">Add to Catalog</button>
                </form>
            </section>

            <!-- Browse / Search -->
            <section class="app-card rounded-3xl p-4 sm:p-6">
                <form method="get" action="<?= e(appUrl('admin/catalog.php')) ?>" class="flex gap-2 mb-4">
                    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search catalog by brand or generic..." class="app-input flex-1">
                    <button type="submit" class="btn-secondary">Search</button>
                </form>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead>
                            <tr class="border-b border-slate-200 text-xs font-semibold uppercase tracking-wider text-slate-500">
                                <th class="pb-3 pr-3">Brand</th>
                                <th class="pb-3 px-3 hidden md:table-cell">Generic</th>
                                <th class="pb-3 px-3 hidden md:table-cell">Form</th>
                                <th class="pb-3 px-3 hidden md:table-cell">Company</th>
                                <th class="pb-3 px-3">MRP</th>
                                <th class="pb-3 pl-3 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php foreach ($entries as $item): ?>
                                <tr class="hover:bg-slate-50/70">
                                    <td class="py-2.5 pr-3 font-semibold text-slate-900"><?= e($item['brand_name']) ?> <span class="text-xs font-normal text-slate-500"><?= e($item['strength']) ?></span>
                                        <span class="block md:hidden text-xs font-normal text-slate-500"><?= e(implode(' · ', array_filter([$item['generic_name'], $item['form_type'], $item['manufacturer']]))) ?></span></td>
                                    <td class="py-2.5 px-3 text-slate-600 hidden md:table-cell"><?= e($item['generic_name'] ?: '—') ?></td>
                                    <td class="py-2.5 px-3 text-slate-600 hidden md:table-cell"><?= e($item['form_type']) ?></td>
                                    <td class="py-2.5 px-3 text-slate-500 hidden md:table-cell"><?= e($item['manufacturer'] ?: '—') ?></td>
                                    <td class="py-2.5 px-3 font-semibold text-teal-800 tabular-nums"><?= $item['unit_mrp'] !== null ? number_format((float) $item['unit_mrp'], 2) : '—' ?></td>
                                    <td class="py-2.5 pl-3 text-right">
                                        <form method="post" action="<?= e(appUrl('admin/catalog.php')) ?>" class="inline" data-confirm="Delete <?= e($item['brand_name']) ?> from the catalog?" data-confirm-title="Delete catalog entry">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="delete_entry">
                                            <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                                            <button type="submit" class="inline-flex h-10 w-10 items-center justify-center rounded-xl border border-rose-200 bg-white text-rose-600 hover:bg-rose-50 cursor-pointer" title="Delete">
                                                <?= icon('trash', 'w-3.5 h-3.5') ?>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </main>
</div>

<!-- CSV Import Modal -->
<div id="csv-import-modal" class="modal-backdrop no-print" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="csv-modal-title">
    <div class="modal-panel">
        <div class="mx-auto mb-3 h-1.5 w-10 rounded-full bg-slate-200 md:hidden"></div>
        <div class="flex items-center justify-between mb-3">
            <h2 id="csv-modal-title" class="text-lg font-bold text-slate-900">Import CSV catalog</h2>
            <button type="button" data-close-modal="csv-import-modal" class="inline-flex h-9 w-9 items-center justify-center rounded-full bg-slate-100 text-slate-600" aria-label="Close">
                <?= icon('x', 'w-4 h-4') ?>
            </button>
        </div>
        <p class="text-xs text-slate-600 leading-relaxed mb-4">
            Upload any CSV file (e.g. from Kaggle's <em>All Medicine Data of Bangladesh</em> or DGDA exports). Columns are matched automatically: <code>brand_name</code>, <code>generic</code>, <code>strength</code>, <code>dosage_form</code>, <code>manufacturer</code>, <code>price</code> / <code>mrp</code>.
        </p>
        <form method="post" action="<?= e(appUrl('admin/catalog.php')) ?>" enctype="multipart/form-data" class="space-y-4">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="import_csv">
            <input type="file" name="csv_file" accept=".csv" required class="block w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-teal-50 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-teal-800">
            <label class="flex items-center gap-2 text-xs text-slate-700 cursor-pointer">
                <input type="checkbox" name="replace_existing" value="1" class="h-4 w-4 accent-teal-700">
                <span>Replace existing catalog before importing</span>
            </label>
            <div class="flex gap-2.5 pt-1">
                <button type="button" data-close-modal="csv-import-modal" class="btn-secondary flex-1">Cancel</button>
                <button type="submit" class="btn-primary flex-1">Start Import</button>
            </div>
        </form>
    </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
