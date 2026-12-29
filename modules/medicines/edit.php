<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/medicine_db.php';
require_once __DIR__ . '/../../includes/alarms.php';

requireAuth();

$pdo = getDbConnection();
$userId = (int) $_SESSION['user_id'];

$formTypes = ['Tablet', 'Capsule', 'Syrup', 'Drops', 'Inhaler', 'Injection', 'Ointment'];
$durationUnits = ['lifetime', 'days', 'months'];
$freqPresets = frequencyPresets();

$medicineId = (int) ($_GET['id'] ?? 0);
$medicine = getMedicineById($medicineId, $userId);

if (!$medicine) {
    header('Location: ' . appUrl('modules/medicines/view.php'));
    exit;
}

$stmt = $pdo->prepare('SELECT id, name FROM family_members WHERE user_id = ? ORDER BY name');
$stmt->execute([$userId]);
$familyMembers = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT id, medication_name, doctor_name FROM prescriptions WHERE user_id = ? ORDER BY created_at DESC, id DESC');
$stmt->execute([$userId]);
$prescriptions = $stmt->fetchAll();

$error = null;

$formData = [
    'medicine_name' => (string) $medicine['medicine_name'],
    'form_type' => (string) $medicine['form_type'],
    'dosage_strength' => (string) $medicine['dosage_strength'],
    'intake_frequency' => (string) $medicine['intake_frequency'],
    'stock_quantity' => (string) $medicine['stock_quantity'],
    'low_stock_limit' => (string) ($medicine['low_stock_limit'] ?? ''),
    'pack_size' => (string) ($medicine['pack_size'] ?? ''),
    'unit_price' => (string) ($medicine['unit_price'] ?? ''),
    'expiry_date' => (string) ($medicine['expiry_date'] ?? ''),
    'start_date' => (string) ($medicine['start_date'] ?? date('Y-m-d')),
    'duration_value' => (string) ($medicine['duration_value'] ?? ''),
    'duration_unit' => !empty($medicine['is_lifetime']) ? 'lifetime' : (string) ($medicine['duration_unit'] ?? 'lifetime'),
    'is_shared' => !empty($medicine['is_shared']) ? 1 : 0,
    'deduct_on_take' => isset($medicine['deduct_on_take']) ? (int) $medicine['deduct_on_take'] : 1,
    'opened_date' => (string) ($medicine['opened_date'] ?? ''),
    'open_shelf_days' => (string) ($medicine['open_shelf_days'] ?? '28'),
    'eye_target' => (string) ($medicine['eye_target'] ?? 'both'),
    'family_member_id' => (string) ($medicine['family_member_id'] ?? ''),
    'prescription_id' => (string) ($medicine['prescription_id'] ?? ''),
    'special_instructions' => (string) ($medicine['special_instructions'] ?? ''),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf()) {
        $error = 'Your session expired. Please submit the form again.';
    } else {
        $formData['medicine_name'] = trim((string) ($_POST['medicine_name'] ?? ''));
        $formData['form_type'] = trim((string) ($_POST['form_type'] ?? ''));
        $formData['dosage_strength'] = trim((string) ($_POST['dosage_strength'] ?? ''));
        $formData['intake_frequency'] = trim((string) ($_POST['intake_frequency'] ?? ''));
        $formData['stock_quantity'] = (string) ((int) ($_POST['stock_quantity'] ?? 0));
        $formData['low_stock_limit'] = trim((string) ($_POST['low_stock_limit'] ?? ''));
        $formData['pack_size'] = trim((string) ($_POST['pack_size'] ?? ''));
        $formData['unit_price'] = trim((string) ($_POST['unit_price'] ?? ''));
        $formData['expiry_date'] = trim((string) ($_POST['expiry_date'] ?? ''));
        $formData['start_date'] = trim((string) ($_POST['start_date'] ?? ''));
        $formData['duration_unit'] = trim((string) ($_POST['duration_unit'] ?? 'lifetime'));
        $formData['duration_value'] = trim((string) ($_POST['duration_value'] ?? ''));
        $formData['is_shared'] = !empty($_POST['is_shared']) ? 1 : 0;
        $formData['deduct_on_take'] = !empty($_POST['deduct_on_take']) ? 1 : 0;
        $formData['opened_date'] = trim((string) ($_POST['opened_date'] ?? ''));
        $formData['open_shelf_days'] = trim((string) ($_POST['open_shelf_days'] ?? '28'));
        $formData['eye_target'] = in_array($_POST['eye_target'] ?? '', ['both', 'left', 'right'], true) ? (string) $_POST['eye_target'] : 'both';
        $formData['family_member_id'] = (string) ($_POST['family_member_id'] ?? '');
        $formData['prescription_id'] = (string) ($_POST['prescription_id'] ?? '');
        $formData['special_instructions'] = trim((string) ($_POST['special_instructions'] ?? ''));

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

        foreach (['start_date' => 'Start date', 'opened_date' => 'Opened date'] as $dateField => $dateLabel) {
            if ($formData[$dateField] !== '' && validDate($formData[$dateField]) === null) {
                $errors[] = $dateLabel . ' must be a valid date.';
            }
        }

        if (!in_array($formData['duration_unit'], $durationUnits, true)) {
            $formData['duration_unit'] = 'lifetime';
        }
        $isLifetime = $formData['duration_unit'] === 'lifetime' ? 1 : 0;
        $durationValue = $isLifetime ? null : max(1, (int) $formData['duration_value']);
        $startDate = $formData['start_date'] !== '' ? $formData['start_date'] : ($isLifetime ? null : date('Y-m-d'));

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
                updateMedicine($medicineId, $userId, [
                    'medicine_name' => $formData['medicine_name'],
                    'form_type' => $formData['form_type'],
                    'dosage_strength' => $formData['dosage_strength'],
                    'intake_frequency' => $formData['intake_frequency'],
                    'stock_quantity' => $stockQuantity,
                    'low_stock_limit' => $formData['low_stock_limit'] === '' ? null : max(0, min(100000, (int) $formData['low_stock_limit'])),
                    'pack_size' => parsePackSize($formData['pack_size']),
                    'unit_price' => parsePrice($formData['unit_price']),
                    'expiry_date' => $expiryDate !== '' ? $expiryDate : null,
                    'start_date' => $startDate,
                    'duration_value' => $durationValue,
                    'duration_unit' => $formData['duration_unit'],
                    'is_lifetime' => $isLifetime,
                    'is_shared' => $formData['is_shared'],
                    'deduct_on_take' => $formData['deduct_on_take'],
                    'opened_date' => $formData['opened_date'] !== '' ? $formData['opened_date'] : null,
                    'open_shelf_days' => $formData['open_shelf_days'] !== '' ? max(1, (int) $formData['open_shelf_days']) : ($formData['form_type'] === 'Drops' ? 28 : null),
                    'eye_target' => $formData['form_type'] === 'Drops' ? $formData['eye_target'] : null,
                    'family_member_id' => $familyMemberId,
                    'prescription_id' => $prescriptionId,
                    'special_instructions' => $formData['special_instructions'],
                ]);
                if ($formData['intake_frequency'] !== $medicine['intake_frequency'] && ($doses = frequencyDoses($formData['intake_frequency']))) {
                    carryTodaysTicks($pdo, $userId, $familyMemberId, inventoryDoseName($formData), itemDoses($doses));
                }
                setFlash('success', 'Medicine updated.');
                header('Location: ' . appUrl('modules/medicines/profile.php?id=' . $medicineId));
                exit;
            } catch (PDOException $exception) {
                $error = userSafeError($exception, 'Could not update medicine. Please try again.');
            }
        } else {
            $error = implode(' ', $errors);
        }
    }
}

$isFiniteDuration = $formData['duration_unit'] !== 'lifetime';
$pageTitle = 'Edit Medicine';
require_once __DIR__ . '/../../includes/header.php';
?>
<div class="flex-1 flex">
    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>
    <main class="flex-1 min-w-0 p-4 sm:p-6 lg:p-8 mobile-nav-spacer">
        <div class="max-w-3xl mx-auto space-y-5">
            <div class="flex items-center gap-3">
                <a href="<?= e(appUrl('modules/medicines/view.php')) ?>" class="inline-flex h-10 w-10 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-600 hover:text-slate-900" aria-label="Back to medicines">
                    <?= icon('arrow-left', 'w-4 h-4') ?>
                </a>
                <div>
                    <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-slate-900">Edit medicine</h1>
                    <p class="text-sm text-slate-500">Update stock, frequency, duration, or instructions.</p>
                </div>
            </div>

            <datalist id="frequency-presets">
                <?php foreach ($freqPresets as $preset): ?>
                    <option value="<?= e($preset) ?>"></option>
                <?php endforeach; ?>
            </datalist>

            <section class="app-card rounded-3xl p-5 sm:p-7">
                <?php if ($error !== null): ?>
                    <div class="mb-5 flex items-start gap-2.5 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700" role="alert">
                        <?= icon('alert-circle', 'w-4 h-4 shrink-0 mt-0.5') ?>
                        <span><?= e($error) ?></span>
                    </div>
                <?php endif; ?>

                <form class="grid gap-4 sm:grid-cols-2" method="post" action="<?= e(appUrl('modules/medicines/edit.php?id=' . $medicineId)) ?>" novalidate>
                    <?= csrfField() ?>
                    <div>
                        <label for="med-name" class="mb-1.5 block text-sm font-medium text-slate-700">Medicine name</label>
                        <input id="med-name" type="text" name="medicine_name" maxlength="150" class="app-input" value="<?= e($formData['medicine_name']) ?>" required>
                    </div>
                    <div>
                        <label for="med-form" class="mb-1.5 block text-sm font-medium text-slate-700">Form</label>
                        <select id="med-form" name="form_type" class="app-input">
                            <?php foreach ($formTypes as $type): ?>
                                <option value="<?= e($type) ?>" <?= $formData['form_type'] === $type ? 'selected' : '' ?>><?= e($type) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="med-strength" class="mb-1.5 block text-sm font-medium text-slate-700">Dosage strength</label>
                        <input id="med-strength" type="text" name="dosage_strength" maxlength="50" class="app-input" value="<?= e($formData['dosage_strength']) ?>" required>
                    </div>
                    <div>
                        <label for="med-freq" class="mb-1.5 block text-sm font-medium text-slate-700">Intake frequency <span class="text-xs font-normal text-slate-400">(select or type)</span></label>
                        <input id="med-freq" type="text" list="frequency-presets" name="intake_frequency" maxlength="100" class="app-input" value="<?= e($formData['intake_frequency']) ?>" required>
                        <div class="mt-2 flex flex-wrap gap-1.5">
                            <?php foreach (['1-0-1', '1-1-1', '1-0-0', '0-0-1', 'Every 6 hours', 'Every 8 hours', 'As needed (PRN)', 'Once a month'] as $chip): ?>
                                <button type="button" data-freq-val="<?= e($chip) ?>" onclick="document.getElementById('med-freq').value=this.getAttribute('data-freq-val')" class="freq-chip rounded-full border border-slate-200 bg-slate-50 px-2.5 py-1 text-[11px] font-medium text-slate-600 hover:border-teal-300 hover:bg-teal-50 hover:text-teal-800 cursor-pointer"><?= e($chip) ?></button>
                            <?php endforeach; ?>
                        </div>
                        <p class="mt-1.5 text-[11px] text-slate-500">&quot;Every 6 hours&quot; means 6 AM, 12 noon, 6 PM and 10 PM. If the doctor wants doses at night too, choose &quot;Every 6 hours, day and night&quot;.</p>
                        <p class="mt-1.5 text-[11px] text-slate-500">Morning-noon-night such as 1-0-1, &quot;Every 8 hours&quot;, or times such as 06:00, 14:00 put it on Today and in the alarms. For anything else, use a prescription or a reminder.</p>
                    </div>

                    <div class="sm:col-span-2 rounded-2xl border border-slate-200/80 bg-slate-50/70 p-4">
                        <label class="block text-sm font-medium text-slate-700 mb-2">Course duration</label>
                        <div class="grid gap-3 sm:grid-cols-3">
                            <div>
                                <select id="edit-duration-unit" name="duration_unit" class="app-input">
                                    <option value="lifetime" <?= $formData['duration_unit'] === 'lifetime' ? 'selected' : '' ?>>Lifetime / Ongoing</option>
                                    <option value="days" <?= $formData['duration_unit'] === 'days' ? 'selected' : '' ?>>For specific days</option>
                                    <option value="months" <?= $formData['duration_unit'] === 'months' ? 'selected' : '' ?>>For specific months</option>
                                </select>
                            </div>
                            <div id="edit-duration-value-wrap" class="<?= $isFiniteDuration ? '' : 'hidden' ?>">
                                <input type="number" min="1" inputmode="numeric" name="duration_value" class="app-input tabular-nums" value="<?= e($formData['duration_value'] ?: '7') ?>" placeholder="How many?">
                            </div>
                            <div id="edit-duration-start-wrap" class="<?= $isFiniteDuration ? '' : 'hidden' ?>">
                                <input type="date" name="start_date" class="app-input" value="<?= e($formData['start_date'] ?: date('Y-m-d')) ?>" title="Start date">
                            </div>
                        </div>
                    </div>

                    <div>
                        <label for="med-stock" class="mb-1.5 block text-sm font-medium text-slate-700">Stock quantity</label>
                        <input id="med-stock" type="number" name="stock_quantity" min="0" inputmode="numeric" class="app-input tabular-nums" value="<?= e($formData['stock_quantity']) ?>">
                    </div>
                    <div>
                        <label for="med-pack" class="mb-1.5 block text-sm font-medium text-slate-700">Pieces in one strip</label>
                        <input id="med-pack" type="number" name="pack_size" min="1" inputmode="numeric" class="app-input tabular-nums" value="<?= e($formData['pack_size']) ?>" placeholder="Optional">
                    </div>
                    <div>
                        <label for="med-price" class="mb-1.5 block text-sm font-medium text-slate-700">Price of one piece</label>
                        <input id="med-price" type="number" name="unit_price" min="0" step="0.01" inputmode="decimal" class="app-input tabular-nums" value="<?= e($formData['unit_price']) ?>" placeholder="Optional">
                    </div>
                    <div>
                        <label for="med-low" class="mb-1.5 block text-sm font-medium text-slate-700">Low stock alert below</label>
                        <input id="med-low" type="number" name="low_stock_limit" min="0" inputmode="numeric" class="app-input tabular-nums" value="<?= e($formData['low_stock_limit']) ?>" placeholder="<?= LOW_STOCK_DEFAULT ?>">
                    </div>
                    <div>
                        <label for="med-expiry" class="mb-1.5 block text-sm font-medium text-slate-700">Expiry date</label>
                        <input id="med-expiry" type="date" name="expiry_date" class="app-input" value="<?= e($formData['expiry_date']) ?>">
                    </div>
                    <div>
                        <label for="med-member" class="mb-1.5 block text-sm font-medium text-slate-700">For</label>
                        <select id="med-member" name="family_member_id" class="app-input">
                            <option value="">Myself</option>
                            <?php foreach ($familyMembers as $member): ?>
                                <option value="<?= (int) $member['id'] ?>" <?= (string) $member['id'] === $formData['family_member_id'] ? 'selected' : '' ?>><?= e($member['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="med-rx" class="mb-1.5 block text-sm font-medium text-slate-700">Linked prescription</label>
                        <select id="med-rx" name="prescription_id" class="app-input">
                            <option value="">None</option>
                            <?php foreach ($prescriptions as $prescription): ?>
                                <option value="<?= (int) $prescription['id'] ?>" <?= (string) $prescription['id'] === $formData['prescription_id'] ? 'selected' : '' ?>>
                                    <?= e($prescription['medication_name'] ?: 'Prescription #' . (int) $prescription['id']) ?><?= !empty($prescription['doctor_name']) ? ' — ' . e(doctorLabel($prescription['doctor_name'])) : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="sm:col-span-2 grid gap-2.5 sm:grid-cols-2">
                        <label class="flex items-start gap-2.5 rounded-2xl border border-slate-200 bg-slate-50/70 p-3 cursor-pointer">
                            <input type="checkbox" name="is_shared" value="1" class="mt-0.5 h-4 w-4 accent-teal-700" <?= !empty($formData['is_shared']) ? 'checked' : '' ?>>
                            <span>
                                <span class="block text-xs font-semibold text-slate-800">Shared family stock</span>
                                <span class="block text-[11px] text-slate-500">Father, mother, or others subtract from this same stock.</span>
                            </span>
                        </label>
                        <label class="flex items-start gap-2.5 rounded-2xl border border-slate-200 bg-slate-50/70 p-3 cursor-pointer">
                            <input type="hidden" name="deduct_on_take" value="0">
                            <input type="checkbox" name="deduct_on_take" value="1" class="mt-0.5 h-4 w-4 accent-teal-700" <?= !empty($formData['deduct_on_take']) ? 'checked' : '' ?>>
                            <span>
                                <span class="block text-xs font-semibold text-slate-800">Auto-minus stock when taken</span>
                                <span class="block text-[11px] text-slate-500">On for tablets/capsules; off for drops/syrup bottles.</span>
                            </span>
                        </label>
                    </div>

                    <div id="edit-drops-panel" class="sm:col-span-2 rounded-2xl border border-sky-200/80 bg-sky-50/60 p-4 <?= $formData['form_type'] === 'Drops' ? '' : 'hidden' ?>">
                        <p class="text-xs font-bold text-sky-900 mb-2.5">Eye Drop Settings</p>
                        <div class="grid gap-3 sm:grid-cols-3">
                            <div>
                                <label class="mb-1 block text-[11px] font-medium text-sky-800">Which eye?</label>
                                <select name="eye_target" class="app-input">
                                    <option value="both" <?= $formData['eye_target'] === 'both' ? 'selected' : '' ?>>Both Eyes</option>
                                    <option value="left" <?= $formData['eye_target'] === 'left' ? 'selected' : '' ?>>Left Eye</option>
                                    <option value="right" <?= $formData['eye_target'] === 'right' ? 'selected' : '' ?>>Right Eye</option>
                                </select>
                            </div>
                            <div>
                                <label class="mb-1 block text-[11px] font-medium text-sky-800">Bottle opened date</label>
                                <input type="date" name="opened_date" class="app-input" value="<?= e($formData['opened_date']) ?>">
                            </div>
                            <div>
                                <label class="mb-1 block text-[11px] font-medium text-sky-800">Discard after (days)</label>
                                <input type="number" min="1" name="open_shelf_days" class="app-input tabular-nums" value="<?= e($formData['open_shelf_days'] ?: '28') ?>">
                            </div>
                        </div>
                    </div>

                    <div class="sm:col-span-2">
                        <label for="med-notes" class="mb-1.5 block text-sm font-medium text-slate-700">Special instructions</label>
                        <textarea id="med-notes" name="special_instructions" rows="3" class="app-input"><?= e($formData['special_instructions']) ?></textarea>
                    </div>
                    <div class="sm:col-span-2 flex flex-col-reverse sm:flex-row gap-2.5 pt-2">
                        <a href="<?= e(appUrl('modules/medicines/view.php')) ?>" class="btn-secondary sm:w-auto">Cancel</a>
                        <button type="submit" class="btn-primary flex-1 sm:flex-none sm:px-8">Update medicine</button>
                    </div>
                </form>
            </section>
        </div>
    </main>
</div>
<script>
document.getElementById('edit-duration-unit').addEventListener('change', function () {
  var finite = this.value !== 'lifetime';
  document.getElementById('edit-duration-value-wrap').classList.toggle('hidden', !finite);
  document.getElementById('edit-duration-start-wrap').classList.toggle('hidden', !finite);
});
document.getElementById('med-form').addEventListener('change', function () {
  document.getElementById('edit-drops-panel').classList.toggle('hidden', this.value !== 'Drops');
});
</script>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
