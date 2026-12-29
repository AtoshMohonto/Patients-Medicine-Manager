<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/data_transfer.php';

requireAuth();

$pdo = getDbConnection();
$userId = (int) $_SESSION['user_id'];
$today = date('Y-m-d');
$type = (string) ($_GET['type'] ?? '');

if ($type === 'medicines') {
    sendCsv("my_medicines_{$today}.csv", medicineCsvColumns(), medicineCsvRows($pdo, $userId));
}

if ($type === 'backup') {
    sendCsv("medmanager_backup_{$today}.csv", backupCsvColumns(), backupCsvRows($pdo, $userId));
}

if ($type === 'sample') {
    sendCsv('medicine_import_sample.csv', medicineCsvColumns(), [
        ['Napa', 'Tablet', '500mg', '1-0-1 (Morning & Night)', '30', '10', '10', '1.20', '2028-12-31', '', 'lifetime', '', '', '0', '1', '', '', '', 'Example row, delete before importing'],
        ['Zimax', 'Tablet', '500mg', '1-0-0 (Once daily - Morning)', '6', '2', '6', '', '2028-06-30', $today, 'days', '6', 'Father', '0', '1', '', '', '', 'Example row, delete before importing'],
    ]);
}

if ($type === 'catalog' && isAdmin()) {
    $columns = ['brand_name', 'generic_name', 'strength', 'form_type', 'manufacturer', 'unit_mrp', 'pack_info'];
    $rows = $pdo->query('SELECT ' . implode(', ', $columns) . ' FROM medicine_catalog ORDER BY brand_name, id');
    sendCsv("medicine_catalog_{$today}.csv", $columns, $rows);
}

header('Location: ' . appUrl('modules/data/index.php'));
exit;
