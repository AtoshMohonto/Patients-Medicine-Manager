<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/schedule.php';

function getAllMedicines(int $userId): array
{
    $pdo = getDbConnection();
    $stmt = $pdo->prepare(
        'SELECT m.*, fm.name AS family_member_name
         FROM medicines m
         LEFT JOIN family_members fm ON fm.id = m.family_member_id
         WHERE m.user_id = ?
         ORDER BY m.created_at DESC'
    );
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

function getMedicineById(int $id, int $userId): ?array
{
    $pdo = getDbConnection();
    $stmt = $pdo->prepare(
        'SELECT m.*, fm.name AS family_member_name, p.medication_name AS prescription_name
         FROM medicines m
         LEFT JOIN family_members fm ON fm.id = m.family_member_id
         LEFT JOIN prescriptions p ON p.id = m.prescription_id
         WHERE m.id = ? AND m.user_id = ?'
    );
    $stmt->execute([$id, $userId]);
    $medicine = $stmt->fetch();
    return $medicine === false ? null : $medicine;
}

function createMedicine(int $userId, array $data): int
{
    $pdo = getDbConnection();
    $stmt = $pdo->prepare(
        'INSERT INTO medicines (user_id, medicine_name, form_type, dosage_strength, intake_frequency, stock_quantity, low_stock_limit, pack_size, unit_price, expiry_date, start_date, duration_value, duration_unit, is_lifetime, is_shared, deduct_on_take, opened_date, open_shelf_days, eye_target, family_member_id, prescription_id, special_instructions)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $userId,
        $data['medicine_name'],
        $data['form_type'],
        $data['dosage_strength'],
        $data['intake_frequency'],
        $data['stock_quantity'],
        $data['low_stock_limit'] ?? null,
        $data['pack_size'] ?? null,
        $data['unit_price'] ?? null,
        $data['expiry_date'],
        $data['start_date'] ?? null,
        $data['duration_value'] ?? null,
        $data['duration_unit'] ?? 'lifetime',
        !empty($data['is_lifetime']) ? 1 : 0,
        !empty($data['is_shared']) ? 1 : 0,
        isset($data['deduct_on_take']) ? (!empty($data['deduct_on_take']) ? 1 : 0) : 1,
        !empty($data['opened_date']) ? $data['opened_date'] : null,
        !empty($data['open_shelf_days']) ? (int) $data['open_shelf_days'] : null,
        !empty($data['eye_target']) ? $data['eye_target'] : null,
        $data['family_member_id'],
        $data['prescription_id'],
        $data['special_instructions'],
    ]);
    return (int) $pdo->lastInsertId();
}

function updateMedicine(int $id, int $userId, array $data): void
{
    $pdo = getDbConnection();
    $stmt = $pdo->prepare(
        'UPDATE medicines
         SET medicine_name = ?, form_type = ?, dosage_strength = ?, intake_frequency = ?,
             stock_quantity = ?, low_stock_limit = ?, pack_size = ?, unit_price = ?, expiry_date = ?, start_date = ?, duration_value = ?,
             duration_unit = ?, is_lifetime = ?, is_shared = ?, deduct_on_take = ?,
             opened_date = ?, open_shelf_days = ?, eye_target = ?,
             family_member_id = ?, prescription_id = ?, special_instructions = ?
         WHERE id = ? AND user_id = ?'
    );
    $stmt->execute([
        $data['medicine_name'],
        $data['form_type'],
        $data['dosage_strength'],
        $data['intake_frequency'],
        $data['stock_quantity'],
        $data['low_stock_limit'] ?? null,
        $data['pack_size'] ?? null,
        $data['unit_price'] ?? null,
        $data['expiry_date'],
        $data['start_date'] ?? null,
        $data['duration_value'] ?? null,
        $data['duration_unit'] ?? 'lifetime',
        !empty($data['is_lifetime']) ? 1 : 0,
        !empty($data['is_shared']) ? 1 : 0,
        isset($data['deduct_on_take']) ? (!empty($data['deduct_on_take']) ? 1 : 0) : 1,
        !empty($data['opened_date']) ? $data['opened_date'] : null,
        !empty($data['open_shelf_days']) ? (int) $data['open_shelf_days'] : null,
        !empty($data['eye_target']) ? $data['eye_target'] : null,
        $data['family_member_id'],
        $data['prescription_id'],
        $data['special_instructions'],
        $id,
        $userId,
    ]);
}

/** "Tablet", "500mg": what is known about the medicine itself */
function medicineFacts(array $medicine): array
{
    return array_filter([$medicine['form_type'], $medicine['dosage_strength']], static fn ($fact): bool => $fact !== '' && $fact !== 'Not specified');
}

function markBottleOpenedToday(int $id, int $userId, int $defaultShelfDays = 28): void
{
    $pdo = getDbConnection();
    $stmt = $pdo->prepare('UPDATE medicines SET opened_date = ?, open_shelf_days = COALESCE(NULLIF(open_shelf_days, 0), ?) WHERE id = ? AND user_id = ?');
    $stmt->execute([date('Y-m-d'), max(1, $defaultShelfDays), $id, $userId]);
}

function adjustMedicineStock(int $id, int $userId, int $delta): void
{
    $pdo = getDbConnection();
    $stmt = $pdo->prepare('UPDATE medicines SET stock_quantity = GREATEST(0, stock_quantity + ?) WHERE id = ? AND user_id = ?');
    $stmt->execute([$delta, $id, $userId]);
}

function deleteMedicine(int $id, int $userId): void
{
    $pdo = getDbConnection();
    $stmt = $pdo->prepare('DELETE FROM medicines WHERE id = ? AND user_id = ?');
    $stmt->execute([$id, $userId]);
}

function medicineIsExpired(?string $expiryDate): bool
{
    return $expiryDate !== null
        && $expiryDate !== ''
        && $expiryDate < date('Y-m-d');
}
