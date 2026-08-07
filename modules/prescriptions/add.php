<?php
require_once __DIR__ . '/../../includes/auth.php';
requireAuth();

$pdo = getDbConnection();
$userId = (int) $_SESSION['user_id'];

$success = null;
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'create';

    if ($action === 'delete') {
        $deleteId = (int) ($_POST['prescription_id'] ?? 0);
        if ($deleteId > 0) {
            $stmt = $pdo->prepare('DELETE FROM prescriptions WHERE id = ? AND user_id = ?');
            $stmt->execute([$deleteId, $userId]);
            $success = 'Prescription deleted successfully.';
        }
    } else {
        $doctorId = !empty($_POST['doctor_id']) ? (int) $_POST['doctor_id'] : null;
        $doctorName = trim($_POST['doctor_name'] ?? '');
        $notes = trim($_POST['notes'] ?? '');
        $startDate = trim($_POST['start_date'] ?? '');
        $endDate = trim($_POST['end_date'] ?? '');
        $familyMemberId = !empty($_POST['family_member_id']) ? (int) $_POST['family_member_id'] : null;
        $medicineRows = $_POST['medicines'] ?? [];

        if ($doctorId) {
            $doctorStmt = $pdo->prepare('SELECT name FROM doctors WHERE id = ? AND user_id = ?');
            $doctorStmt->execute([$doctorId, $userId]);
            $doctorRecord = $doctorStmt->fetch();
            if ($doctorRecord) {
                $doctorName = $doctorRecord['name'];
            }
        }

        $uploadPath = null;
        $fileType = null;
        $uploadError = null;

        if (!empty($_FILES['attachment']['name']) && $_FILES['attachment']['error'] === UPLOAD_ERR_OK) {
            $allowedExtensions = ['pdf', 'jpg', 'jpeg', 'png', 'webp'];
            $ext = strtolower(pathinfo($_FILES['attachment']['name'], PATHINFO_EXTENSION));

            if (!in_array($ext, $allowedExtensions, true)) {
                $uploadError = 'Invalid attachment format. Only PDF, JPG, PNG, and WebP files are allowed.';
            } elseif ($_FILES['attachment']['size'] > 5 * 1024 * 1024) {
                $uploadError = 'Attachment size exceeds maximum limit of 5MB.';
            } else {
                $targetDir = __DIR__ . '/../../uploads/';
                if (!is_dir($targetDir)) {
                    mkdir($targetDir, 0777, true);
                }
                $fileName = uniqid('prescription_', true) . '.' . $ext;
                $targetFile = $targetDir . $fileName;
                if (move_uploaded_file($_FILES['attachment']['tmp_name'], $targetFile)) {
                    $uploadPath = appBaseUrl() . '/uploads/' . $fileName;
                    $fileType = $ext;
                }
            }
        }

        if ($uploadError !== null) {
            $error = $uploadError;
        } elseif ($startDate === '') {
            $error = 'Start date is required.';
        } else {
            $medNames = [];
            $dosages = [];
            $frequencies = [];
            foreach ($medicineRows as $row) {
                $mName = trim($row['medicine_name'] ?? '');
                if ($mName !== '') {
                    $medNames[] = $mName;
                    $mDose = trim($row['morning_dose'] ?? '0') . '-' . trim($row['noon_dose'] ?? '0') . '-' . trim($row['night_dose'] ?? '0');
                    $dosages[] = $mDose;
                    $frequencies[] = trim($row['timing'] ?? 'Any Time');
                }
            }

            $summaryMedName = !empty($medNames) ? implode(', ', $medNames) : 'General Prescription';
            $summaryDosage = !empty($dosages) ? implode('; ', array_unique($dosages)) : 'As prescribed';
            $summaryFreq = !empty($frequencies) ? implode('; ', array_unique($frequencies)) : 'Daily';

            $pdo->beginTransaction();
            try {
                $stmt = $pdo->prepare('INSERT INTO prescriptions (user_id, family_member_id, doctor_id, doctor_name, medication_name, dosage, frequency, start_date, end_date, notes, file_path, file_type) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                $stmt->execute([$userId, $familyMemberId, $doctorId, $doctorName, $summaryMedName, $summaryDosage, $summaryFreq, $startDate, $endDate ?: null, $notes, $uploadPath, $fileType]);
                $prescriptionId = (int) $pdo->lastInsertId();

                foreach ($medicineRows as $row) {
                    $medicineName = trim($row['medicine_name'] ?? '');
                    if ($medicineName === '') {
                        continue;
                    }

                    $formType = in_array($row['form_type'] ?? '', ['Tablet','Capsule','Syrup','Drops','Inhaler','Injection','Ointment'], true) ? $row['form_type'] : 'Tablet';
                    $timing = in_array($row['timing'] ?? '', ['Before Meal','After Meal','Any Time'], true) ? $row['timing'] : 'Any Time';
                    $morningDose = trim($row['morning_dose'] ?? '') !== '' ? trim($row['morning_dose']) : '0';
                    $noonDose = trim($row['noon_dose'] ?? '') !== '' ? trim($row['noon_dose']) : '0';
                    $nightDose = trim($row['night_dose'] ?? '') !== '' ? trim($row['night_dose']) : '0';
                    $durationDays = max(1, (int) ($row['duration_days'] ?? 7));
                    $isAntibiotic = !empty($row['is_antibiotic']) ? 1 : 0;

                    $itemStmt = $pdo->prepare('INSERT INTO prescription_items (user_id, family_member_id, prescription_id, medicine_name, form_type, morning_dose, noon_dose, night_dose, timing, duration_days, start_date, is_antibiotic, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                    $itemStmt->execute([$userId, $familyMemberId, $prescriptionId, $medicineName, $formType, $morningDose, $noonDose, $nightDose, $timing, $durationDays, $startDate, $isAntibiotic, $notes]);
                }

                $pdo->commit();
                $success = 'Prescription saved successfully.';
            } catch (Throwable $exception) {
                $pdo->rollBack();
                $error = 'Unable to save prescription: ' . $exception->getMessage();
            }
        }
    }
}

$stmt = $pdo->prepare('SELECT id, name FROM family_members WHERE user_id = ? ORDER BY name');
$stmt->execute([$userId]);
$familyMembers = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT id, name, specialty FROM doctors WHERE user_id = ? ORDER BY name');
$stmt->execute([$userId]);
$doctors = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT * FROM prescriptions WHERE user_id = ? ORDER BY created_at DESC LIMIT 10');
$stmt->execute([$userId]);
$prescriptions = $stmt->fetchAll();

require_once __DIR__ . '/../../includes/header.php';
?>
<div class="flex-1 flex bg-slate-50">
    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>
    <main class="flex-1 p-6 lg:p-10">
        <div class="max-w-6xl mx-auto space-y-6">
            <section class="card-sheen rounded-3xl p-6">
                <h1 class="text-2xl font-semibold text-slate-900">Prescription manager</h1>
                <p class="mt-2 text-sm text-slate-600">Build a detailed treatment plan with doctor selection, multiple medicines, and dose timing.</p>
                <?php if (!empty($success)): ?>
                    <div class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700"><?= htmlspecialchars($success) ?></div>
                <?php endif; ?>
                <?php if (!empty($error)): ?>
                    <div class="mt-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700"><?= htmlspecialchars($error) ?></div>
                <?php endif; ?>

                <form class="mt-6 grid gap-4 lg:grid-cols-2" method="post" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="create">
                    <div>
                        <label class="mb-1 block text-sm font-medium">Doctor</label>
                        <select name="doctor_id" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                            <option value="">Choose a doctor</option>
                            <?php foreach ($doctors as $doctor): ?>
                                <option value="<?= (int) $doctor['id'] ?>"><?= htmlspecialchars($doctor['name']) ?><?= !empty($doctor['specialty']) ? ' — ' . htmlspecialchars($doctor['specialty']) : '' ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Doctor name (fallback)</label>
                        <input type="text" name="doctor_name" class="w-full rounded-xl border border-slate-300 px-3 py-2" placeholder="Enter doctor name if not in the list">
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Family member</label>
                        <select name="family_member_id" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                            <option value="">Myself</option>
                            <?php foreach ($familyMembers as $member): ?>
                                <option value="<?= (int) $member['id'] ?>"><?= htmlspecialchars($member['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Start date</label>
                        <input type="date" name="start_date" class="w-full rounded-xl border border-slate-300 px-3 py-2" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">End date</label>
                        <input type="date" name="end_date" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Attachment (PDF, JPG, PNG, WebP max 5MB)</label>
                        <input type="file" name="attachment" accept=".pdf,.jpg,.jpeg,.png,.webp" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    </div>
                    <div class="lg:col-span-2">
                        <label class="mb-1 block text-sm font-medium">Notes</label>
                        <textarea name="notes" rows="3" class="w-full rounded-xl border border-slate-300 px-3 py-2" placeholder="Prescription notes or diagnosis instructions..."></textarea>
                    </div>

                    <div class="lg:col-span-2">
                        <div class="flex items-center justify-between">
                            <h2 class="text-lg font-semibold text-slate-900">Medicines</h2>
                            <button type="button" id="addMedicineRow" class="rounded-full border border-teal-600 px-4 py-2 text-sm font-semibold text-teal-700 hover:bg-teal-50">Add More Medicine</button>
                        </div>
                        <div id="medicineRows" class="mt-4 space-y-4"></div>
                    </div>

                    <div class="lg:col-span-2">
                        <button class="rounded-full bg-teal-600 px-6 py-3 font-semibold text-white">Save prescription</button>
                    </div>
                </form>
            </section>

            <section class="card-sheen rounded-3xl p-6">
                <h2 class="text-xl font-semibold text-slate-900">Recent prescriptions</h2>
                <?php if (empty($prescriptions)): ?>
                    <p class="mt-4 text-sm text-slate-500">No prescriptions added yet.</p>
                <?php else: ?>
                    <div class="mt-4 space-y-3">
                        <?php foreach ($prescriptions as $prescription): ?>
                            <div class="rounded-2xl border border-slate-200 bg-white p-4">
                                <div class="flex flex-col gap-2 lg:flex-row lg:items-center lg:justify-between">
                                    <div>
                                        <p class="font-semibold text-slate-800"><?= htmlspecialchars($prescription['medication_name'] ?: 'Prescription Record') ?></p>
                                        <p class="text-sm text-slate-600">
                                            <?= !empty($prescription['doctor_name']) ? 'Dr. ' . htmlspecialchars($prescription['doctor_name']) : 'Doctor not specified' ?>
                                            <?= !empty($prescription['dosage']) ? ' • ' . htmlspecialchars($prescription['dosage']) : '' ?>
                                        </p>
                                    </div>
                                    <div class="text-sm text-slate-500">
                                        <?= htmlspecialchars($prescription['start_date']) ?> to <?= htmlspecialchars($prescription['end_date'] ?: 'ongoing') ?>
                                    </div>
                                </div>
                                <?php if (!empty($prescription['notes'])): ?>
                                    <p class="mt-2 text-sm text-slate-600 bg-slate-50 rounded-xl p-2.5"><?= htmlspecialchars($prescription['notes']) ?></p>
                                <?php endif; ?>
                                <div class="mt-3 flex items-center justify-between border-t border-slate-100 pt-3">
                                    <div>
                                        <?php if (!empty($prescription['file_path'])): ?>
                                            <a href="<?= htmlspecialchars($prescription['file_path']) ?>" target="_blank" class="inline-flex items-center gap-1.5 text-xs font-semibold text-teal-700 hover:underline">
                                                <span>📎</span> View Attachment (<?= strtoupper(htmlspecialchars($prescription['file_type'] ?? 'FILE')) ?>)
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                    <form method="post" action="<?= appBaseUrl() ?>/modules/prescriptions/add.php" onsubmit="return confirm('Are you sure you want to delete this prescription?');">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="prescription_id" value="<?= (int) $prescription['id'] ?>">
                                        <button type="submit" class="rounded-full border border-red-200 px-3 py-1 text-xs font-semibold text-red-600 hover:bg-red-50">Delete</button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        </div>
    </main>
</div>

<script>
let medicineIndex = 0;

function removeMedicineRow(button) {
    button.closest('.medicine-row').remove();
}

function addMedicineRow() {
    const container = document.getElementById('medicineRows');
    const template = `
        <div class="medicine-row rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <div class="flex items-center justify-between">
                <h3 class="text-sm font-semibold text-slate-800">Medicine ${medicineIndex + 1}</h3>
                <button type="button" class="text-sm font-medium text-rose-600" onclick="removeMedicineRow(this)">Remove</button>
            </div>
            <div class="mt-4 grid gap-4 lg:grid-cols-2">
                <div>
                    <label class="mb-1 block text-sm font-medium">Medicine Name</label>
                    <input type="text" name="medicines[${medicineIndex}][medicine_name]" class="w-full rounded-xl border border-slate-300 px-3 py-2" required placeholder="e.g. Amoxicillin">
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium">Type</label>
                    <select name="medicines[${medicineIndex}][form_type]" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        <option value="Tablet">Tablet</option>
                        <option value="Capsule">Capsule</option>
                        <option value="Syrup">Syrup</option>
                        <option value="Drops">Drops</option>
                        <option value="Inhaler">Inhaler</option>
                        <option value="Injection">Injection</option>
                        <option value="Ointment">Ointment</option>
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium">Morning Dose</label>
                    <input type="text" name="medicines[${medicineIndex}][morning_dose]" class="w-full rounded-xl border border-slate-300 px-3 py-2" placeholder="1 tablet">
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium">Noon Dose</label>
                    <input type="text" name="medicines[${medicineIndex}][noon_dose]" class="w-full rounded-xl border border-slate-300 px-3 py-2" placeholder="1 tablet">
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium">Night Dose</label>
                    <input type="text" name="medicines[${medicineIndex}][night_dose]" class="w-full rounded-xl border border-slate-300 px-3 py-2" placeholder="1 tablet">
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium">Timing</label>
                    <select name="medicines[${medicineIndex}][timing]" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                        <option value="Before Meal">Before Meal</option>
                        <option value="After Meal">After Meal</option>
                        <option value="Any Time">Any Time</option>
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium">Duration (days)</label>
                    <input type="number" min="1" name="medicines[${medicineIndex}][duration_days]" class="w-full rounded-xl border border-slate-300 px-3 py-2" value="7">
                </div>
                <div class="flex items-end pb-1">
                    <label class="inline-flex items-center gap-2 rounded-xl border border-slate-300 px-3 py-2 text-sm text-slate-700 cursor-pointer">
                        <input type="checkbox" name="medicines[${medicineIndex}][is_antibiotic]" value="1">
                        <span>Antibiotic</span>
                    </label>
                </div>
            </div>
        </div>`;

    container.insertAdjacentHTML('beforeend', template);
    medicineIndex += 1;
}

document.addEventListener('DOMContentLoaded', function () {
    document.getElementById('addMedicineRow').addEventListener('click', addMedicineRow);
    addMedicineRow();
});
</script>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
