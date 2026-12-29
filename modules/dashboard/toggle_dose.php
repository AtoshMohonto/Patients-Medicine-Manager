<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/alarms.php';

/** Marks one dose as taken or pending and keeps the stock in step. Needs an open transaction. */
function setDoseStatus(PDO $pdo, int $userId, array $dose, string $status, string $medicationDate, array $settings): array
{
    $medicationName = trim((string) ($dose['medication_name'] ?? ''));
    $dosePeriod = (string) ($dose['dose_period'] ?? '');
    if ($medicationName === '' || !isDosePeriod($dosePeriod)) {
        throw new InvalidArgumentException('Invalid dose details.', 400);
    }
    $familyMemberId = (int) ($dose['family_member_id'] ?? 0) ?: null;
    $explicitInvId = !empty($dose['inventory_medicine_id']) ? (int) $dose['inventory_medicine_id'] : null;
    $deductQty = parseDoseCount(trim((string) ($dose['dose_label'] ?? '1')));

    // Verify ownership of family_member_id if provided
    if ($familyMemberId !== null) {
        $checkMember = $pdo->prepare('SELECT id FROM family_members WHERE id = ? AND user_id = ? LIMIT 1');
        $checkMember->execute([$familyMemberId, $userId]);
        if (!$checkMember->fetch()) {
            throw new InvalidArgumentException('Invalid family member.', 403);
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

    if ($status === 'taken' && ($existingRow['status'] ?? '') !== 'taken') {
        $opens = doseOpensAt($settings, $dosePeriod, new DateTimeImmutable($medicationDate));
        if ($opens > new DateTimeImmutable()) {
            throw new InvalidArgumentException('Not time for this dose yet. You can mark it from ' . $opens->format('g:i A') . '.', 409);
        }
    }

    $wasDeducted = $existingRow && (int) $existingRow['stock_deducted'] === 1;
    // Undoing a deducted dose must refill the same medicine it was taken from, never a lookalike.
    $isRestore = $status === 'pending' && $wasDeducted;

    // Resolve matching inventory medicine (explicit link -> shared name match -> member name match)
    $invRow = null;
    $targetInvId = (!$isRestore && $explicitInvId) ? $explicitInvId : ($existingRow && !empty($existingRow['inventory_medicine_id']) ? (int) $existingRow['inventory_medicine_id'] : null);

    if ($targetInvId !== null) {
        $st = $pdo->prepare('SELECT id, medicine_name, stock_quantity, is_shared, deduct_on_take, form_type FROM medicines WHERE id = ? AND user_id = ? LIMIT 1 FOR UPDATE');
        $st->execute([$targetInvId, $userId]);
        $invRow = $st->fetch() ?: null;
    }

    if ($invRow === null && !$isRestore) {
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

    $prevDeductQty = $existingRow ? max(1, (int) $existingRow['deduct_qty']) : $deductQty;
    $newStockDeducted = $wasDeducted ? 1 : 0;
    $finalInvId = $invRow ? (int) $invRow['id'] : null;
    $newStock = $invRow ? (int) $invRow['stock_quantity'] : null;
    $stockChanged = false;

    // Deduct stock when transitioning to TAKEN (only if deduct_on_take=1 and not already deducted)
    if ($status === 'taken' && !$wasDeducted && $invRow && (int) $invRow['deduct_on_take'] === 1 && (int) $invRow['stock_quantity'] > 0) {
        // Remember what was really removed, so undo cannot create stock that never existed.
        $deductQty = min($deductQty, (int) $invRow['stock_quantity']);
        $newStock = (int) $invRow['stock_quantity'] - $deductQty;
        $pdo->prepare('UPDATE medicines SET stock_quantity = ? WHERE id = ? AND user_id = ?')
            ->execute([$newStock, $finalInvId, $userId]);
        $newStockDeducted = 1;
        $stockChanged = true;
    }

    // Restore stock when toggling back to PENDING (only if previously deducted)
    if ($isRestore) {
        $newStockDeducted = 0;
        if ($invRow) {
            $newStock = (int) $invRow['stock_quantity'] + $prevDeductQty;
            $pdo->prepare('UPDATE medicines SET stock_quantity = ? WHERE id = ? AND user_id = ?')
                ->execute([$newStock, $finalInvId, $userId]);
            $stockChanged = true;
        }
    }

    if ($existingRow) {
        $update = $pdo->prepare(
            'UPDATE daily_medications
             SET status = ?, inventory_medicine_id = ?, deduct_qty = ?, stock_deducted = ?
             WHERE id = ? AND user_id = ?'
        );
        $update->execute([
            $status,
            // While stock is still deducted, keep pointing at the medicine it came from.
            $wasDeducted && !$isRestore ? $existingRow['inventory_medicine_id'] : $finalInvId,
            $status === 'taken' && !$wasDeducted ? $deductQty : $prevDeductQty,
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

    return [
        'stock_changed' => $stockChanged,
        'inventory_id' => $finalInvId,
        'new_stock' => $newStock,
        'stock_med_name' => $invRow ? (string) $invRow['medicine_name'] : null,
        'is_shared' => $invRow ? ((int) $invRow['is_shared'] === 1) : false,
        'deduct_on_take' => $invRow ? ((int) $invRow['deduct_on_take'] === 1) : false,
    ];
}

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
$status = (string) ($payload['status'] ?? '');
// "doses" is a list (mark all taken); without it the payload itself is the one dose
$doses = $payload['doses'] ?? [$payload];
$medicationDate = trim((string) ($payload['medication_date'] ?? date('Y-m-d')));
if (validDate($medicationDate) === null) {
    $medicationDate = date('Y-m-d');
}

try {
    if (!in_array($status, ['pending', 'taken'], true) || !is_array($doses) || !$doses || count($doses) > 200 || count(array_filter($doses, 'is_array')) !== count($doses)) {
        throw new InvalidArgumentException('Invalid dose details.', 400);
    }
    $pdo = getDbConnection();
    $pdo->beginTransaction();
    // One dose change at a time per account, so a double tap or two phones cannot log or deduct twice
    $pdo->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE')->execute([$userId]);
    $settings = alarmSettings($pdo, $userId);
    $results = [];
    foreach ($doses as $dose) {
        $results[] = setDoseStatus($pdo, $userId, $dose, $status, $medicationDate, $settings);
    }
    $pdo->commit();

    echo json_encode(['ok' => true, 'status' => $status, 'date' => $medicationDate, 'results' => $results] + $results[0]);
} catch (Throwable $e) {
    // Nothing is saved unless every dose could be saved
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $invalid = $e instanceof InvalidArgumentException;
    if (!$invalid) {
        error_log('[MedManager Dose Toggle] ' . $e->getMessage());
    }
    http_response_code($invalid ? $e->getCode() : 500);
    echo json_encode(['ok' => false, 'error' => $invalid ? $e->getMessage() : 'Could not update dose status.']);
}
