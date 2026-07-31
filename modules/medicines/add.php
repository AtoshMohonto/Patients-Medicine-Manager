<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/medicine_db.php';

requireAuth();

$pdo = getDbConnection();
$userId = (int) $_SESSION['user_id'];

$formTypes = ['Tablet', 'Capsule', 'Syrup', 'Drops', 'Inhaler', 'Injection', 'Ointment'];

$stmt = $pdo->prepare('SELECT id, name FROM family_members WHERE user_id = ? ORDER BY name');
$stmt->execute([$userId]);
$familyMembers = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT id, medication_name, doctor_name FROM prescriptions WHERE user_id = ? ORDER BY created_at DESC');
$stmt->execute([$userId]);
$prescriptions = $stmt->fetchAll();

$success = null;
$error = null;

$formData = [
    'medicine_name' => '',
    'form_type' => 'Tablet',
    'dosage_strength' => '',
    'intake_frequency' => '',
    'stock_quantity' => '0',
    'expiry_date' => '',
    'family_member_id' => '',
    'prescription_id' => '',
    'special_instructions' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formData['medicine_name'] = trim($_POST['medicine_name'] ?? '');
    $formData['form_type'] = trim($_POST['form_type'] ?? '');
    $formData['dosage_strength'] = trim($_POST['dosage_strength'] ?? '');
    $formData['intake_frequency'] = trim($_POST['intake_frequency'] ?? '');
    $formData['stock_quantity'] = (string) ((int) ($_POST['stock_quantity'] ?? 0));
    $formData['expiry_date'] = trim($_POST['expiry_date'] ?? '');
    $formData['family_member_id'] = (string) ($_POST['family_member_id'] ?? '');
    $formData['prescription_id'] = (string) ($_POST['prescription_id'] ?? '');
    $formData['special_instructions'] = trim($_POST['special_instructions'] ?? '');

    $errors = [];

    if ($formData['medicine_name'] === '') {
        $errors[] = 'Medicine name is required.';
    }
    if (!in_array($formData['form_type'], $formTypes, true)) {
        $errors[] = 'Please choose a valid form type.';
    }
    if ($formData['dosage_strength'] === '') {
        $errors[] = 'Dosage strength is required.';
    }
    if ($formData['intake_frequency'] === '') {
        $errors[] = 'Intake frequency is required.';
    }

    $stockQuantity = (int) $formData['stock_quantity'];
    if ($stockQuantity < 0) {
        $errors[] = 'Stock quantity cannot be negative.';
    }

    $expiryDate = $formData['expiry_date'];
    if ($expiryDate !== '') {
        $parsed = DateTime::createFromFormat('Y-m-d', $expiryDate);
        if ($parsed === false || $parsed->format('Y-m-d') !== $expiryDate) {
            $errors[] = 'Expiry date must be a valid date.';
        }
    }

    $familyMemberId = $formData['family_member_id'] === '' ? null : (int) $formData['family_member_id'];
    $prescriptionId = $formData['prescription_id'] === '' ? null : (int) $formData['prescription_id'];

    $allowedFamilyIds = array_map('intval', array_column($familyMembers, 'id'));
    if ($familyMemberId !== null && !in_array($familyMemberId, $allowedFamilyIds, true)) {
        $errors[] = 'The selected family member is not valid.';
    }

    $allowedPrescriptionIds = array_map('intval', array_column($prescriptions, 'id'));
    if ($prescriptionId !== null && !in_array($prescriptionId, $allowedPrescriptionIds, true)) {
        $errors[] = 'The selected prescription is not valid.';
    }

    if (count($errors) === 0) {
        try {
            createMedicine($userId, [
                'medicine_name' => $formData['medicine_name'],
                'form_type' => $formData['form_type'],
                'dosage_strength' => $formData['dosage_strength'],
                'intake_frequency' => $formData['intake_frequency'],
                'stock_quantity' => $stockQuantity,
                'expiry_date' => $expiryDate !== '' ? $expiryDate : null,
                'family_member_id' => $familyMemberId,
                'prescription_id' => $prescriptionId,
                'special_instructions' => $formData['special_instructions'],
            ]);
            $success = 'Medicine added successfully.';
            $formData = array_merge($formData, [
                'medicine_name' => '',
                'dosage_strength' => '',
                'intake_frequency' => '',
                'stock_quantity' => '0',
                'expiry_date' => '',
                'family_member_id' => '',
                'prescription_id' => '',
                'special_instructions' => '',
            ]);
        } catch (PDOException $exception) {
            $error = 'Could not save the medicine. Please try again.';
        }
    } else {
        $error = implode(' ', $errors);
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>
<div class="flex-1 flex bg-slate-50">
    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>
    <main class="flex-1 p-6 lg:p-10">
        <div class="max-w-6xl mx-auto space-y-6">
            <div class="flex flex-wrap gap-3">
                <a href="<?= appBaseUrl() ?>/modules/medicines/add.php" class="rounded-full bg-teal-600 px-5 py-2.5 text-sm font-semibold text-white">Add Medicine</a>
                <a href="<?= appBaseUrl() ?>/modules/medicines/view.php" class="rounded-full border border-slate-300 bg-white px-5 py-2.5 text-sm font-semibold text-slate-700">View Medicines</a>
            </div>

            <section class="card-sheen rounded-3xl p-6">
                <h1 class="text-2xl font-semibold text-slate-900">Add medicine</h1>
                <p class="mt-2 text-sm text-slate-600">Record a new medicine, track its stock, and link it to a family member or prescription.</p>

                <?php if ($success !== null): ?>
                    <div class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700"><?= htmlspecialchars($success) ?></div>
                <?php endif; ?>
                <?php if ($error !== null): ?>
                    <div class="mt-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700"><?= htmlspecialchars($error) ?></div>
                <?php endif; ?>

                <form class="mt-6 grid gap-4 lg:grid-cols-2" method="post" action="<?= htmlspecialchars($_SERVER['PHP_SELF']) ?>" novalidate>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Medicine name</label>
                        <input type="text" name="medicine_name" class="w-full rounded-xl border border-slate-300 px-3 py-2" value="<?= htmlspecialchars($formData['medicine_name']) ?>" placeholder="e.g. Paracetamol" required>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Form type</label>
                        <select name="form_type" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                            <?php foreach ($formTypes as $type): ?>
                                <option value="<?= htmlspecialchars($type) ?>" <?= $formData['form_type'] === $type ? 'selected' : '' ?>><?= htmlspecialchars($type) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Dosage strength</label>
                        <input type="text" name="dosage_strength" class="w-full rounded-xl border border-slate-300 px-3 py-2" value="<?= htmlspecialchars($formData['dosage_strength']) ?>" placeholder="e.g. 500mg, 10ml" required>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Intake frequency</label>
                        <input type="text" name="intake_frequency" class="w-full rounded-xl border border-slate-300 px-3 py-2" value="<?= htmlspecialchars($formData['intake_frequency']) ?>" placeholder="e.g. 1-0-1, Every 8 hours" required>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Stock quantity</label>
                        <input type="number" name="stock_quantity" min="0" class="w-full rounded-xl border border-slate-300 px-3 py-2" value="<?= htmlspecialchars($formData['stock_quantity']) ?>">
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Expiry date</label>
                        <input type="date" name="expiry_date" class="w-full rounded-xl border border-slate-300 px-3 py-2" value="<?= htmlspecialchars($formData['expiry_date']) ?>">
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Family member</label>
                        <select name="family_member_id" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                            <option value="">Myself</option>
                            <?php foreach ($familyMembers as $member): ?>
                                <option value="<?= (int) $member['id'] ?>" <?= (string) $member['id'] === $formData['family_member_id'] ? 'selected' : '' ?>><?= htmlspecialchars($member['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Linked prescription</label>
                        <select name="prescription_id" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                            <option value="">None</option>
                            <?php foreach ($prescriptions as $prescription): ?>
                                <option value="<?= (int) $prescription['id'] ?>" <?= (string) $prescription['id'] === $formData['prescription_id'] ? 'selected' : '' ?>><?= htmlspecialchars($prescription['medication_name']) ?><?= !empty($prescription['doctor_name']) ? ' — Dr. ' . htmlspecialchars($prescription['doctor_name']) : '' ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="lg:col-span-2">
                        <label class="mb-1 block text-sm font-medium">Special instructions</label>
                        <textarea name="special_instructions" rows="4" class="w-full rounded-xl border border-slate-300 px-3 py-2" placeholder="e.g. Take after food, Keep refrigerated"><?= htmlspecialchars($formData['special_instructions']) ?></textarea>
                    </div>
                    <div class="lg:col-span-2">
                        <button class="rounded-full bg-teal-600 px-6 py-3 font-semibold text-white">Save medicine</button>
                    </div>
                </form>
            </section>
        </div>
    </main>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
