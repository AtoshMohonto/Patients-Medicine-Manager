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

    // Fill the starter catalog on first use, on live hosting too
    seedMedicineCatalogIfEmpty($pdo);

    // Best matches first, one query each: names that start with the text come straight from an
    // index, and the slow search in the middle of names only runs when those are too few.
    $like = addcslashes($q, '%_\\');
    $items = [];
    foreach ([
        ['brand_name LIKE ?', [$like . '%']],
        ['generic_name LIKE ?', [$like . '%']],
        ['brand_name LIKE ? OR generic_name LIKE ? OR manufacturer LIKE ?', array_fill(0, 3, '%' . $like . '%')],
    ] as [$where, $params]) {
        $stmt = $pdo->prepare(
            "SELECT id, brand_name, generic_name, strength, form_type, manufacturer, unit_mrp, pack_info
             FROM medicine_catalog WHERE {$where} ORDER BY brand_name, strength LIMIT 12"
        );
        $stmt->execute($params);
        foreach ($stmt->fetchAll() as $row) {
            $items[$row['id']] ??= $row;
        }
        if (count($items) >= 12) {
            break;
        }
    }
    $items = array_slice(array_values($items), 0, 12);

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
