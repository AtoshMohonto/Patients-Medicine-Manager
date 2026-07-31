<?php
require_once __DIR__ . '/../../includes/auth.php';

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

function createMedicine(int $userId, array $data): void
{
    $pdo = getDbConnection();
    $stmt = $pdo->prepare(
        'INSERT INTO medicines (user_id, medicine_name, form_type, dosage_strength, intake_frequency, stock_quantity, expiry_date, family_member_id, prescription_id, special_instructions)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $userId,
        $data['medicine_name'],
        $data['form_type'],
        $data['dosage_strength'],
        $data['intake_frequency'],
        $data['stock_quantity'],
        $data['expiry_date'],
        $data['family_member_id'],
        $data['prescription_id'],
        $data['special_instructions'],
    ]);
}

function updateMedicine(int $id, int $userId, array $data): void
{
    $pdo = getDbConnection();
    $stmt = $pdo->prepare(
        'UPDATE medicines
         SET medicine_name = ?, form_type = ?, dosage_strength = ?, intake_frequency = ?,
             stock_quantity = ?, expiry_date = ?, family_member_id = ?, prescription_id = ?,
             special_instructions = ?
         WHERE id = ? AND user_id = ?'
    );
    $stmt->execute([
        $data['medicine_name'],
        $data['form_type'],
        $data['dosage_strength'],
        $data['intake_frequency'],
        $data['stock_quantity'],
        $data['expiry_date'],
        $data['family_member_id'],
        $data['prescription_id'],
        $data['special_instructions'],
        $id,
        $userId,
    ]);
}

function deleteMedicine(int $id, int $userId): void
{
    $pdo = getDbConnection();
    $stmt = $pdo->prepare('DELETE FROM medicines WHERE id = ? AND user_id = ?');
    $stmt->execute([$id, $userId]);
}

function medicineIsLowStock(int $stockQuantity): bool
{
    return $stockQuantity < 10;
}

function medicineIsExpired(?string $expiryDate): bool
{
    return $expiryDate !== null
        && $expiryDate !== ''
        && $expiryDate < date('Y-m-d');
}
