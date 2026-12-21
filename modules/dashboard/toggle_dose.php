<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';

header('Content-Type: application/json; charset=utf-8');

if (!isAuthenticated()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Please sign in again.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed.']);
    exit;
}

$raw = file_get_contents('php://input');
$payload = json_decode($raw ?: '', true);
if (!is_array($payload)) {
    $payload = $_POST;
}

$csrf = (string) ($payload['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
if (!verifyCsrf($csrf)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Security token expired. Please refresh the page.']);
    exit;
}

$userId = (int) $_SESSION['user_id'];
$medicationName = trim((string) ($payload['medication_name'] ?? ''));
$dosePeriod = (string) ($payload['dose_period'] ?? '');
$status = (string) ($payload['status'] ?? '');
$doseLabel = trim((string) ($payload['dose_label'] ?? '1'));
$familyMemberIdRaw = $payload['family_member_id'] ?? null;
$familyMemberId = ($familyMemberIdRaw === null || $familyMemberIdRaw === '' || (int) $familyMemberIdRaw === 0)
    ? null
    : (int) $familyMemberIdRaw;
$explicitInvId = !empty($payload['inventory_medicine_id']) ? (int) $payload['inventory_medicine_id'] : null;
$medicationDate = trim((string) ($payload['medication_date'] ?? date('Y-m-d')));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $medicationDate)) {
    $medicationDate = date('Y-m-d');
}

$allowedPeriods = ['morning', 'afternoon', 'evening'];
$allowedStatuses = ['pending', 'taken'];

if ($medicationName === '' || !in_array($dosePeriod, $allowedPeriods, true) || !in_array($status, $allowedStatuses, true)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid dose details.']);
    exit;
}

$deductQty = parseDoseCount($doseLabel);

try {
    $pdo = getDbConnection();
    $pdo->beginTransaction();

    // Verify ownership of family_member_id if provided
    if ($familyMemberId !== null) {
        $checkMember = $pdo->prepare('SELECT id FROM family_members WHERE id = ? AND user_id = ? LIMIT 1');
        $checkMember->execute([$familyMemberId, $userId]);
        if (!$checkMember->fetch()) {
            $pdo->rollBack();
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Invalid family member.']);
            exit;
        }
    }

    // Locate existing daily_medications row (null-safe on family_member_id)
    $existingStmt = $pdo->prepare(
        'SELECT id, status, stock_deducted, deduct_qty, inventory_medicine_id
         FROM daily_medications
         WHERE user_id = ?
           AND family_member_id <=> ?
           AND medication_name = ?
           AND dose_period = ?
           AND medication_date = ?
         LIMIT 1 FOR UPDATE'
    );
    $existingStmt->execute([$userId, $familyMemberId, $medicationName, $dosePeriod, $medicationDate]);
    $existingRow = $existingStmt->fetch();

    // Resolve matching inventory medicine (explicit link -> shared name match -> member name match)
    $invRow = null;
    $targetInvId = $explicitInvId ?: ($existingRow && !empty($existingRow['inventory_medicine_id']) ? (int) $existingRow['inventory_medicine_id'] : null);

    if ($targetInvId !== null) {
        $st = $pdo->prepare('SELECT id, medicine_name, stock_quantity, is_shared, deduct_on_take, form_type FROM medicines WHERE id = ? AND user_id = ? LIMIT 1 FOR UPDATE');
        $st->execute([$targetInvId, $userId]);
        $invRow = $st->fetch() ?: null;
    }

    if ($invRow === null) {
        // Fallback smart match: prefers shared family stock (e.g. Father & Mother sharing gas tablet)
        $cleanName = mb_strtolower($medicationName);
        $st = $pdo->prepare(
            'SELECT id, medicine_name, stock_quantity, is_shared, deduct_on_take, form_type
             FROM medicines
             WHERE user_id = ?
               AND (LOWER(medicine_name) = ? OR ? LIKE CONCAT(LOWER(medicine_name), " %"))
             ORDER BY
               is_shared DESC,
               (family_member_id <=> ?) DESC,
               deduct_on_take DESC,
               id ASC
             LIMIT 1 FOR UPDATE'
        );
        $st->execute([$userId, $cleanName, $cleanName, $familyMemberId]);
        $invRow = $st->fetch() ?: null;
    }

    $wasDeducted = $existingRow ? ((int) $existingRow['stock_deducted'] === 1) : false;
    $prevDeductQty = $existingRow ? max(1, (int) $existingRow['deduct_qty']) : $deductQty;
    $newStockDeducted = $wasDeducted ? 1 : 0;
    $finalInvId = $invRow ? (int) $invRow['id'] : null;
    $newStock = $invRow ? (int) $invRow['stock_quantity'] : null;
    $stockChanged = false;

    // Deduct stock when transitioning to TAKEN (only if deduct_on_take=1 and not already deducted)
    if ($status === 'taken' && !$wasDeducted && $invRow && (int) $invRow['deduct_on_take'] === 1) {
        $newStock = max(0, (int) $invRow['stock_quantity'] - $deductQty);
        $pdo->prepare('UPDATE medicines SET stock_quantity = ? WHERE id = ? AND user_id = ?')
            ->execute([$newStock, $finalInvId, $userId]);
        $newStockDeducted = 1;
        $stockChanged = true;
    }

    // Restore stock when toggling back to PENDING (only if previously deducted)
    if ($status === 'pending' && $wasDeducted && $invRow) {
        $newStock = (int) $invRow['stock_quantity'] + $prevDeductQty;
        $pdo->prepare('UPDATE medicines SET stock_quantity = ? WHERE id = ? AND user_id = ?')
            ->execute([$newStock, $finalInvId, $userId]);
        $newStockDeducted = 0;
        $stockChanged = true;
    }

    if ($existingRow) {
        $update = $pdo->prepare(
            'UPDATE daily_medications
             SET status = ?, inventory_medicine_id = ?, deduct_qty = ?, stock_deducted = ?
             WHERE id = ? AND user_id = ?'
        );
        $update->execute([
            $status,
            $finalInvId,
            $status === 'taken' ? $deductQty : $prevDeductQty,
            $newStockDeducted,
            (int) $existingRow['id'],
            $userId,
        ]);
    } else {
        $insert = $pdo->prepare(
            'INSERT INTO daily_medications (user_id, family_member_id, inventory_medicine_id, medication_name, dose_period, medication_date, status, deduct_qty, stock_deducted)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $insert->execute([
            $userId,
            $familyMemberId,
            $finalInvId,
            $medicationName,
            $dosePeriod,
            $medicationDate,
            $status,
            $deductQty,
            $newStockDeducted,
        ]);
    }

    $pdo->commit();

    echo json_encode([
        'ok' => true,
        'status' => $status,
        'date' => $medicationDate,
        'stock_changed' => $stockChanged,
        'inventory_id' => $finalInvId,
        'new_stock' => $newStock,
        'stock_med_name' => $invRow ? (string) $invRow['medicine_name'] : null,
        'is_shared' => $invRow ? ((int) $invRow['is_shared'] === 1) : false,
        'deduct_on_take' => $invRow ? ((int) $invRow['deduct_on_take'] === 1) : false,
    ]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[MedManager Dose Toggle] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Could not update dose status.']);
}
