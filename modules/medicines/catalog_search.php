<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/catalog_seed.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (!isAuthenticated()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'items' => [], 'error' => 'Unauthorized']);
    exit;
}

$q = trim((string) ($_GET['q'] ?? ''));
if (mb_strlen($q) < 2) {
    echo json_encode(['ok' => true, 'items' => []]);
    exit;
}

try {
    $pdo = getDbConnection();

    // Ensure starter catalog exists in local dev if table was just created
    if (!isProduction()) {
        seedMedicineCatalogIfEmpty($pdo);
    }

    $prefix = $q . '%';
    $contains = '%' . $q . '%';

    $stmt = $pdo->prepare(
        'SELECT id, brand_name, generic_name, strength, form_type, manufacturer, unit_mrp, pack_info
         FROM medicine_catalog
         WHERE brand_name LIKE ? OR generic_name LIKE ? OR manufacturer LIKE ?
         ORDER BY
           CASE
             WHEN brand_name LIKE ? THEN 0
             WHEN generic_name LIKE ? THEN 1
             ELSE 2
           END,
           brand_name ASC,
           strength ASC
         LIMIT 12'
    );
    $stmt->execute([$contains, $contains, $contains, $prefix, $prefix]);
    $items = $stmt->fetchAll();

    // Normalize numeric MRP for clean JS handling
    foreach ($items as &$item) {
        $item['id'] = (int) $item['id'];
        $item['unit_mrp'] = $item['unit_mrp'] !== null ? (float) $item['unit_mrp'] : null;
    }
    unset($item);

    echo json_encode([
        'ok' => true,
        'query' => $q,
        'items' => $items,
    ]);
} catch (Throwable $e) {
    error_log('[MedManager Catalog Search] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'items' => []]);
}
