<?php
require_once __DIR__ . '/../../includes/auth.php';
requireAuth();

$pdo = getDbConnection();
$userId = (int) $_SESSION['user_id'];

$success = null;
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf()) {
        $error = 'Your session expired. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? 'create');

        if ($action === 'delete') {
            $deleteId = (int) ($_POST['prescription_id'] ?? 0);
            if ($deleteId > 0) {
                $stmt = $pdo->prepare('SELECT file_path FROM prescriptions WHERE id = ? AND user_id = ? LIMIT 1');
                $stmt->execute([$deleteId, $userId]);
                $existing = $stmt->fetch();

                if ($existing) {
                    $del = $pdo->prepare('DELETE FROM prescriptions WHERE id = ? AND user_id = ?');
                    $del->execute([$deleteId, $userId]);

                    // Clean up local uploaded file safely
                    $fp = (string) ($existing['file_path'] ?? '');
                    if ($fp !== '' && str_contains($fp, 'uploads/')) {
                        $filename = basename($fp);
                        $fullPath = dirname(__DIR__, 2) . '/uploads/' . $filename;
                        if (is_file($fullPath)) {
                            @unlink($fullPath);
                        }
                    }
                    $success = 'Prescription deleted.';
                }
            }
        } else {
            $doctorId = !empty($_POST['doctor_id']) ? (int) $_POST['doctor_id'] : null;
            $doctorName = trim((string) ($_POST['doctor_name'] ?? ''));
            $notes = trim((string) ($_POST['notes'] ?? ''));
            $startDate = trim((string) ($_POST['start_date'] ?? ''));
            $endDate = trim((string) ($_POST['end_date'] ?? ''));
            $familyMemberId = !empty($_POST['family_member_id']) ? (int) $_POST['family_member_id'] : null;
            $medicineRows = is_array($_POST['medicines'] ?? null) ? $_POST['medicines'] : [];

            if ($doctorId) {
                $doctorStmt = $pdo->prepare('SELECT name FROM doctors WHERE id = ? AND user_id = ? LIMIT 1');
                $doctorStmt->execute([$doctorId, $userId]);
                $doctorRecord = $doctorStmt->fetch();
                if ($doctorRecord) {
                    $doctorName = (string) $doctorRecord['name'];
                } else {
                    $doctorId = null;
                }
            }

            if ($familyMemberId !== null) {
                $fmStmt = $pdo->prepare('SELECT id FROM family_members WHERE id = ? AND user_id = ? LIMIT 1');
                $fmStmt->execute([$familyMemberId, $userId]);
                if (!$fmStmt->fetch()) {
                    $familyMemberId = null;
                }
            }

            $uploadPath = null;
            $fileType = null;
            $uploadError = null;

            if (!empty($_FILES['attachment']['name']) && (int) ($_FILES['attachment']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $fileErr = (int) $_FILES['attachment']['error'];
                if ($fileErr !== UPLOAD_ERR_OK) {
                    $uploadError = 'Attachment upload failed. Please try a smaller file.';
                } else {
                    $allowedExtensions = [
                        'pdf' => ['application/pdf'],
                        'jpg' => ['image/jpeg'],
                        'jpeg' => ['image/jpeg'],
                        'png' => ['image/png'],
                        'webp' => ['image/webp'],
                    ];
                    $ext = strtolower(pathinfo((string) $_FILES['attachment']['name'], PATHINFO_EXTENSION));
                    $size = (int) ($_FILES['attachment']['size'] ?? 0);
                    $tmpName = (string) $_FILES['attachment']['tmp_name'];

                    if (!array_key_exists($ext, $allowedExtensions)) {
                        $uploadError = 'Only PDF, JPG, PNG, and WebP files are allowed.';
                    } elseif ($size > 5 * 1024 * 1024) {
                        $uploadError = 'Attachment size must be 5MB or less.';
                    } else {
                        $finfo = class_exists('finfo') ? new finfo(FILEINFO_MIME_TYPE) : null;
                        $mime = $finfo ? (string) $finfo->file($tmpName) : '';
                        if ($mime !== '' && !in_array($mime, $allowedExtensions[$ext], true)) {
                            $uploadError = 'The uploaded file content does not match its extension.';
                        } else {
                            $targetDir = dirname(__DIR__, 2) . '/uploads/';
                            if (!is_dir($targetDir)) {
                                mkdir($targetDir, 0755, true);
                            }
                            $fileName = 'rx_' . bin2hex(random_bytes(8)) . '.' . $ext;
                            $targetFile = $targetDir . $fileName;
                            if (move_uploaded_file($tmpName, $targetFile)) {
                                @chmod($targetFile, 0644);
                                // Store portable relative path (independent of localhost vs Hostinger folder)
                                $uploadPath = 'uploads/' . $fileName;
                                $fileType = $ext;
                            } else {
                                $uploadError = 'Could not save the uploaded file.';
                            }
                        }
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
                    $mName = trim((string) ($row['medicine_name'] ?? ''));
                    if ($mName !== '') {
                        $medNames[] = $mName;
                        $mDose = (trim((string) ($row['morning_dose'] ?? '')) ?: '0') . '-'
                               . (trim((string) ($row['noon_dose'] ?? '')) ?: '0') . '-'
                               . (trim((string) ($row['night_dose'] ?? '')) ?: '0');
                        $dosages[] = $mDose;
                        $frequencies[] = trim((string) ($row['timing'] ?? 'Any Time'));
                    }
                }

                $summaryMedName = !empty($medNames) ? implode(', ', $medNames) : 'General Prescription';
                $summaryDosage = !empty($dosages) ? implode('; ', array_unique($dosages)) : 'As prescribed';
                $summaryFreq = !empty($frequencies) ? implode('; ', array_unique($frequencies)) : 'Daily';

                $pdo->beginTransaction();
                try {
                    $stmt = $pdo->prepare(
                        'INSERT INTO prescriptions (user_id, family_member_id, doctor_id, doctor_name, medication_name, dosage, frequency, start_date, end_date, notes, file_path, file_type)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                    );
                    $stmt->execute([
                        $userId,
                        $familyMemberId,
                        $doctorId,
                        $doctorName !== '' ? $doctorName : null,
                        $summaryMedName,
                        $summaryDosage,
                        $summaryFreq,
                        $startDate,
                        $endDate !== '' ? $endDate : null,
                        $notes !== '' ? $notes : null,
                        $uploadPath,
                        $fileType,
                    ]);
                    $prescriptionId = (int) $pdo->lastInsertId();

                    $allowedForms = ['Tablet', 'Capsule', 'Syrup', 'Drops', 'Inhaler', 'Injection', 'Ointment'];
                    $allowedTimings = ['Before Meal', 'After Meal', 'Any Time'];
                    $trackingStartDate = trim((string) ($_POST['tracking_start_date'] ?? ''));
                    if ($trackingStartDate === '') {
                        $trackingStartDate = date('Y-m-d');
                    }

                    // Validate inventory medicine ownership
                    $invCheck = $pdo->prepare('SELECT id FROM medicines WHERE user_id = ?');
                    $invCheck->execute([$userId]);
                    $allowedInvIds = array_map('intval', array_column($invCheck->fetchAll(), 'id'));

                    foreach ($medicineRows as $row) {
                        $medicineName = trim((string) ($row['medicine_name'] ?? ''));
                        if ($medicineName === '') {
                            continue;
                        }
                        $formType = in_array($row['form_type'] ?? '', $allowedForms, true) ? $row['form_type'] : 'Tablet';
                        $timing = in_array($row['timing'] ?? '', $allowedTimings, true) ? $row['timing'] : 'Any Time';
                        $morningDose = trim((string) ($row['morning_dose'] ?? '')) ?: '0';
                        $noonDose = trim((string) ($row['noon_dose'] ?? '')) ?: '0';
                        $nightDose = trim((string) ($row['night_dose'] ?? '')) ?: '0';
                        $durationUnit = in_array($row['duration_unit'] ?? '', ['days', 'months', 'lifetime'], true) ? $row['duration_unit'] : 'days';
                        $isLifetime = $durationUnit === 'lifetime' ? 1 : 0;
                        $durationValue = $isLifetime ? null : max(1, (int) ($row['duration_value'] ?? ($row['duration_days'] ?? 7)));
                        $durationDays = $isLifetime ? 0 : ($durationUnit === 'months' ? $durationValue * 30 : $durationValue);
                        $invMedId = !empty($row['inventory_medicine_id']) ? (int) $row['inventory_medicine_id'] : null;
                        if ($invMedId !== null && !in_array($invMedId, $allowedInvIds, true)) {
                            $invMedId = null;
                        }
                        $eyeTarget = $formType === 'Drops' && in_array($row['eye_target'] ?? '', ['both', 'left', 'right'], true) ? (string) $row['eye_target'] : ($formType === 'Drops' ? 'both' : null);
                        $isAntibiotic = !empty($row['is_antibiotic']) ? 1 : 0;

                        $itemStmt = $pdo->prepare(
                            'INSERT INTO prescription_items (user_id, family_member_id, prescription_id, medicine_name, form_type, morning_dose, noon_dose, night_dose, timing, duration_days, duration_value, duration_unit, is_lifetime, start_date, tracking_start_date, inventory_medicine_id, eye_target, is_antibiotic, notes)
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                        );
                        $itemStmt->execute([
                            $userId,
                            $familyMemberId,
                            $prescriptionId,
                            $medicineName,
                            $formType,
                            $morningDose,
                            $noonDose,
                            $nightDose,
                            $timing,
                            $durationDays,
                            $durationValue,
                            $durationUnit,
                            $isLifetime,
                            $startDate,
                            $trackingStartDate,
                            $invMedId,
                            $eyeTarget,
                            $isAntibiotic,
                            $notes !== '' ? $notes : null,
                        ]);
                    }

                    $pdo->commit();
                    setFlash('success', 'Prescription saved and added to your daily schedule.');
                    header('Location: ' . appUrl('modules/prescriptions/add.php'));
                    exit;
                } catch (Throwable $exception) {
                    $pdo->rollBack();
                    if ($uploadPath !== null) {
                        @unlink(dirname(__DIR__, 2) . '/' . $uploadPath);
                    }
                    $error = userSafeError($exception, 'Unable to save prescription. Please try again.');
                }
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

$stmt = $pdo->prepare('SELECT id, medicine_name, stock_quantity, is_shared, form_type FROM medicines WHERE user_id = ? ORDER BY is_shared DESC, medicine_name ASC');
$stmt->execute([$userId]);
$inventoryMedicines = $stmt->fetchAll();

$stmt = $pdo->prepare(
    'SELECT p.*, f.name AS family_member_name
     FROM prescriptions p
     LEFT JOIN family_members f ON f.id = p.family_member_id
     WHERE p.user_id = ?
     ORDER BY p.created_at DESC LIMIT 20'
);
$stmt->execute([$userId]);
$prescriptions = $stmt->fetchAll();

// Fetch items per prescription for the View Details modal
$itemsByRx = [];
if (!empty($prescriptions)) {
    $rxIds = array_map(static fn ($r) => (int) $r['id'], $prescriptions);
    $placeholders = implode(',', array_fill(0, count($rxIds), '?'));
    $stmt = $pdo->prepare("SELECT * FROM prescription_items WHERE user_id = ? AND prescription_id IN ({$placeholders}) ORDER BY id ASC");
    $stmt->execute(array_merge([$userId], $rxIds));
    foreach ($stmt->fetchAll() as $it) {
        $itemsByRx[(int) $it['prescription_id']][] = $it;
    }
}

$pageTitle = 'Prescriptions';
require_once __DIR__ . '/../../includes/header.php';
?>
<div class="flex-1 flex">
    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>
    <main class="flex-1 min-w-0 p-4 sm:p-6 lg:p-8 mobile-nav-spacer">
        <div class="max-w-5xl mx-auto space-y-5 sm:space-y-6">

            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-slate-900">Prescriptions</h1>
                    <p class="mt-0.5 text-sm text-slate-500">Log treatment plans, doses, and prescription attachments.</p>
                </div>
                <button type="button" id="toggleRxFormBtn" class="btn-primary sm:shrink-0">
                    <?= icon('plus', 'w-4 h-4') ?>
                    <span>New Prescription</span>
                </button>
            </div>

            <?php if ($success !== null): ?>
                <div class="flex items-center gap-2.5 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">
                    <?= icon('check-circle', 'w-4 h-4 shrink-0') ?>
                    <span><?= e($success) ?></span>
                </div>
            <?php endif; ?>
            <?php if ($error !== null): ?>
                <div class="flex items-center gap-2.5 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-700" role="alert">
                    <?= icon('alert-circle', 'w-4 h-4 shrink-0') ?>
                    <span><?= e($error) ?></span>
                </div>
            <?php endif; ?>

            <!-- New Prescription Form Panel -->
            <section id="rxFormSection" class="app-card rounded-3xl p-5 sm:p-7 <?= ($error === null && !empty($prescriptions)) ? 'hidden' : '' ?>">
                <div class="flex items-center justify-between mb-5">
                    <div>
                        <h2 class="text-lg font-bold text-slate-900">Add prescription</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Scheduled medicines automatically appear on Today.</p>
                    </div>
                    <?php if (!empty($prescriptions)): ?>
                        <button type="button" id="closeRxFormBtn" class="inline-flex h-9 w-9 items-center justify-center rounded-full bg-slate-100 text-slate-600" aria-label="Close form">
                            <?= icon('x', 'w-4 h-4') ?>
                        </button>
                    <?php endif; ?>
                </div>

                <form class="space-y-5" method="post" action="<?= e(appUrl('modules/prescriptions/add.php')) ?>" enctype="multipart/form-data">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="create">

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="rx-doc" class="mb-1.5 block text-sm font-medium text-slate-700">Doctor</label>
                            <select id="rx-doc" name="doctor_id" class="app-input">
                                <option value="">Choose saved doctor</option>
                                <?php foreach ($doctors as $doctor): ?>
                                    <option value="<?= (int) $doctor['id'] ?>"><?= e($doctor['name']) ?><?= !empty($doctor['specialty']) ? ' — ' . e($doctor['specialty']) : '' ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label for="rx-doc-name" class="mb-1.5 block text-sm font-medium text-slate-700">Doctor name (optional)</label>
                            <input id="rx-doc-name" type="text" name="doctor_name" class="app-input" placeholder="If not listed above">
                        </div>
                        <div>
                            <label for="rx-member" class="mb-1.5 block text-sm font-medium text-slate-700">For</label>
                            <select id="rx-member" name="family_member_id" class="app-input">
                                <option value="">Myself</option>
                                <?php foreach ($familyMembers as $member): ?>
                                    <option value="<?= (int) $member['id'] ?>"><?= e($member['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label for="rx-start" class="mb-1.5 block text-sm font-medium text-slate-700">Medicine start date <span class="text-xs font-normal text-slate-400">(actual date begun)</span></label>
                            <input id="rx-start" type="date" name="start_date" class="app-input" value="<?= e(date('Y-m-d')) ?>" required>
                        </div>
                        <div>
                            <label for="rx-track-start" class="mb-1.5 block text-sm font-medium text-slate-700">App tracking start <span class="text-xs font-normal text-slate-400">(defaults today)</span></label>
                            <input id="rx-track-start" type="date" name="tracking_start_date" class="app-input" value="<?= e(date('Y-m-d')) ?>">
                            <p class="mt-1 text-[11px] text-slate-500">Started taking earlier? Past days won't count as missed.</p>
                        </div>
                        <div>
                            <label for="rx-end" class="mb-1.5 block text-sm font-medium text-slate-700">End date (optional)</label>
                            <input id="rx-end" type="date" name="end_date" class="app-input">
                        </div>
                        <div>
                            <label for="rx-file" class="mb-1.5 block text-sm font-medium text-slate-700">Attachment (PDF or image, max 5MB)</label>
                            <input id="rx-file" type="file" name="attachment" accept=".pdf,.jpg,.jpeg,.png,.webp" class="block w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-teal-50 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-teal-800 hover:file:bg-teal-100">
                        </div>
                        <div class="sm:col-span-2">
                            <label for="rx-notes" class="mb-1.5 block text-sm font-medium text-slate-700">Notes</label>
                            <textarea id="rx-notes" name="notes" rows="2" class="app-input" placeholder="Diagnosis or consultation instructions"></textarea>
                        </div>
                    </div>

                    <div class="pt-4 border-t border-slate-100">
                        <div class="flex items-center justify-between gap-3 mb-3">
                            <h3 class="text-sm font-bold text-slate-900">Medicines in this prescription</h3>
                            <button type="button" id="addMedicineRow" class="inline-flex items-center gap-1.5 rounded-xl border border-teal-200 bg-teal-50 px-3.5 py-2 text-xs font-semibold text-teal-800 hover:bg-teal-100 transition min-h-[40px] cursor-pointer">
                                <?= icon('plus', 'w-3.5 h-3.5') ?>
                                <span>Add Row</span>
                            </button>
                        </div>
                        <div id="medicineRows" class="space-y-3"></div>
                    </div>

                    <div class="flex justify-end pt-2">
                        <button type="submit" class="btn-primary w-full sm:w-auto sm:px-8">Save prescription</button>
                    </div>
                </form>
            </section>

            <!-- Saved Prescriptions List -->
            <section class="app-card rounded-3xl p-4 sm:p-6">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="text-base font-bold text-slate-900">Recent prescriptions</h2>
                    <span class="text-xs font-medium text-slate-400 tabular-nums"><?= count($prescriptions) ?></span>
                </div>

                <?php if (empty($prescriptions)): ?>
                    <p class="py-6 text-center text-sm text-slate-500">No prescriptions recorded yet.</p>
                <?php else: ?>
                    <div class="space-y-3">
                        <?php foreach ($prescriptions as $prescription):
                            $rxId = (int) $prescription['id'];
                            $rxItems = $itemsByRx[$rxId] ?? [];
                            $attachUrl = formatAttachmentUrl($prescription['file_path'] ?? '');
                            $modalData = json_encode([
                                'title' => (string) ($prescription['medication_name'] ?: 'Prescription Record'),
                                'doctor' => (string) ($prescription['doctor_name'] ?: 'Not specified'),
                                'patient' => (string) ($prescription['family_member_name'] ?: 'Myself'),
                                'range' => $prescription['start_date'] . ' to ' . ($prescription['end_date'] ?: 'Ongoing'),
                                'notes' => (string) ($prescription['notes'] ?? ''),
                                'attachment' => $attachUrl,
                                'file_type' => strtoupper((string) ($prescription['file_type'] ?? 'FILE')),
                                'items' => array_map(static fn ($it) => [
                                    'name' => (string) $it['medicine_name'],
                                    'form' => (string) $it['form_type'],
                                    'doses' => $it['morning_dose'] . ' - ' . $it['noon_dose'] . ' - ' . $it['night_dose'],
                                    'timing' => (string) $it['timing'],
                                    'duration' => !empty($it['is_lifetime']) || ($it['duration_unit'] ?? '') === 'lifetime'
                                        ? 'Lifetime'
                                        : (($it['duration_unit'] ?? 'days') === 'months'
                                            ? max(1, (int) ($it['duration_value'] ?? 1)) . ' months'
                                            : max(1, (int) ($it['duration_value'] ?? $it['duration_days'] ?? 7)) . ' days'),
                                    'antibiotic' => !empty($it['is_antibiotic']),
                                ], $rxItems),
                            ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
                            ?>
                            <article class="rounded-2xl border border-slate-200/90 bg-slate-50/40 p-4">
                                <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <p class="text-[15px] font-bold text-slate-900 truncate"><?= e($prescription['medication_name'] ?: 'Prescription Record') ?></p>
                                        <p class="mt-0.5 text-xs text-slate-500">
                                            <?= !empty($prescription['doctor_name']) ? 'Dr. ' . e($prescription['doctor_name']) : 'Doctor unlisted' ?>
                                            · <?= e($prescription['family_member_name'] ?: 'Myself') ?>
                                        </p>
                                    </div>
                                    <span class="self-start shrink-0 rounded-full bg-white border border-slate-200 px-2.5 py-1 text-[11px] font-medium text-slate-600 tabular-nums">
                                        <?= e($prescription['start_date']) ?><?= !empty($prescription['end_date']) ? ' → ' . e($prescription['end_date']) : '' ?>
                                    </span>
                                </div>

                                <?php if (!empty($prescription['notes'])): ?>
                                    <p class="mt-2.5 text-xs text-slate-600 bg-white rounded-xl border border-slate-100 px-3 py-2"><?= e($prescription['notes']) ?></p>
                                <?php endif; ?>

                                <div class="mt-3 pt-3 border-t border-slate-200/60 flex flex-wrap items-center justify-between gap-2">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <button type="button" data-open-rx='<?= $modalData ?>' class="inline-flex items-center gap-1.5 rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 min-h-[38px] cursor-pointer">
                                            <?= icon('eye', 'w-3.5 h-3.5') ?> Details
                                        </button>
                                        <?php if ($attachUrl !== ''): ?>
                                            <a href="<?= e($attachUrl) ?>" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 rounded-xl border border-teal-200 bg-teal-50 px-3 py-2 text-xs font-semibold text-teal-800 hover:bg-teal-100 min-h-[38px]">
                                                <?= icon('paperclip', 'w-3.5 h-3.5') ?> <?= e(strtoupper((string) ($prescription['file_type'] ?: 'File'))) ?>
                                            </a>
                                        <?php endif; ?>
                                    </div>

                                    <form method="post" action="<?= e(appUrl('modules/prescriptions/add.php')) ?>" data-confirm="Delete this prescription and its scheduled medicines?" data-confirm-title="Delete prescription">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="prescription_id" value="<?= $rxId ?>">
                                        <button type="submit" class="inline-flex items-center gap-1.5 rounded-xl border border-rose-200 bg-white px-3 py-2 text-xs font-semibold text-rose-600 hover:bg-rose-50 min-h-[38px] cursor-pointer">
                                            <?= icon('trash', 'w-3.5 h-3.5') ?> Delete
                                        </button>
                                    </form>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        </div>
    </main>
</div>

<!-- View Prescription Details Modal -->
<div id="view-rx-modal" class="modal-backdrop no-print" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="view-rx-title">
    <div class="modal-panel">
        <div class="mx-auto mb-3 h-1.5 w-10 rounded-full bg-slate-200 md:hidden"></div>
        <div class="flex items-start justify-between gap-3 mb-4">
            <div class="min-w-0">
                <p id="view-rx-meta" class="text-xs font-medium text-teal-700"></p>
                <h2 id="view-rx-title" class="text-lg font-bold text-slate-900"></h2>
            </div>
            <button type="button" data-close-modal="view-rx-modal" class="inline-flex h-9 w-9 items-center justify-center rounded-full bg-slate-100 text-slate-600 shrink-0" aria-label="Close">
                <?= icon('x', 'w-4 h-4') ?>
            </button>
        </div>

        <p id="view-rx-range" class="text-xs text-slate-500 mb-3"></p>
        <div id="view-rx-items" class="space-y-2 mb-4"></div>
        <div id="view-rx-notes-wrap" class="hidden rounded-2xl bg-slate-50 p-3.5 text-xs text-slate-600 mb-4"></div>

        <div class="flex flex-col sm:flex-row gap-2.5">
            <a id="view-rx-attach" href="#" target="_blank" rel="noopener" class="hidden btn-secondary flex-1">
                <?= icon('paperclip', 'w-4 h-4') ?>
                <span>Open Attachment</span>
            </a>
            <button type="button" data-close-modal="view-rx-modal" class="btn-primary flex-1">Close</button>
        </div>
    </div>
</div>

<script>
(function () {
  'use strict';

  var formSection = document.getElementById('rxFormSection');
  var toggleBtn = document.getElementById('toggleRxFormBtn');
  var closeBtn = document.getElementById('closeRxFormBtn');
  if (toggleBtn && formSection) {
    toggleBtn.addEventListener('click', function () {
      formSection.classList.toggle('hidden');
      if (!formSection.classList.contains('hidden')) {
        formSection.scrollIntoView({ behavior: 'smooth', block: 'start' });
      }
    });
  }
  if (closeBtn && formSection) {
    closeBtn.addEventListener('click', function () {
      formSection.classList.add('hidden');
    });
  }

  var INV_MEDS = <?= json_encode($inventoryMedicines) ?>;
  var medicineIndex = 0;
  function escOpt(v) {
    return String(v == null ? '' : v).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  }
  function addMedicineRow() {
    var container = document.getElementById('medicineRows');
    if (!container) return;
    var invOpts = '<option value="">Auto-match by name / none</option>' + INV_MEDS.map(function (m) {
      var lbl = m.medicine_name + ' (stock: ' + m.stock_quantity + (Number(m.is_shared) === 1 ? ' · Shared' : '') + ')';
      return '<option value="' + m.id + '">' + escOpt(lbl) + '</option>';
    }).join('');
    var rowHtml =
      '<div class="medicine-row rounded-2xl border border-slate-200 bg-slate-50/60 p-4">' +
        '<div class="flex items-center justify-between mb-3">' +
          '<h4 class="text-xs font-bold uppercase tracking-wider text-slate-500">Medicine ' + (medicineIndex + 1) + '</h4>' +
          '<button type="button" class="remove-row text-xs font-semibold text-rose-600 hover:underline min-h-[32px] px-2 cursor-pointer">Remove</button>' +
        '</div>' +
        '<div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">' +
          '<div class="sm:col-span-2 lg:col-span-2">' +
            '<label class="mb-1 block text-xs font-medium text-slate-600">Name</label>' +
            '<input type="text" name="medicines[' + medicineIndex + '][medicine_name]" class="app-input" data-catalog-input autocomplete="off" required placeholder="Search brand or generic...">' +
          '</div>' +
          '<div>' +
            '<label class="mb-1 block text-xs font-medium text-slate-600">Form</label>' +
            '<select name="medicines[' + medicineIndex + '][form_type]" class="app-input rx-form-type">' +
              '<option>Tablet</option><option>Capsule</option><option>Syrup</option><option>Drops</option><option>Inhaler</option><option>Injection</option><option>Ointment</option>' +
            '</select>' +
          '</div>' +
          '<div class="rx-eye-wrap hidden sm:col-span-2 lg:col-span-1">' +
            '<label class="mb-1 block text-xs font-medium text-sky-700">Which eye?</label>' +
            '<select name="medicines[' + medicineIndex + '][eye_target]" class="app-input">' +
              '<option value="both">Both Eyes</option><option value="left">Left Eye</option><option value="right">Right Eye</option>' +
            '</select>' +
          '</div>' +
          '<div class="sm:col-span-2 lg:col-span-3">' +
            '<label class="mb-1 block text-xs font-medium text-slate-600">Deduct stock from <span class="text-slate-400 font-normal">(link shared stock for Father &amp; Mother)</span></label>' +
            '<select name="medicines[' + medicineIndex + '][inventory_medicine_id]" class="app-input">' + invOpts + '</select>' +
          '</div>' +
          '<div>' +
            '<label class="mb-1 block text-xs font-medium text-slate-600">Morning</label>' +
            '<input type="text" name="medicines[' + medicineIndex + '][morning_dose]" class="app-input" placeholder="1 tab or 0">' +
          '</div>' +
          '<div>' +
            '<label class="mb-1 block text-xs font-medium text-slate-600">Noon</label>' +
            '<input type="text" name="medicines[' + medicineIndex + '][noon_dose]" class="app-input" placeholder="0">' +
          '</div>' +
          '<div>' +
            '<label class="mb-1 block text-xs font-medium text-slate-600">Night</label>' +
            '<input type="text" name="medicines[' + medicineIndex + '][night_dose]" class="app-input" placeholder="1 tab or 0">' +
          '</div>' +
          '<div>' +
            '<label class="mb-1 block text-xs font-medium text-slate-600">Meal Timing</label>' +
            '<select name="medicines[' + medicineIndex + '][timing]" class="app-input">' +
              '<option>Before Meal</option><option selected>After Meal</option><option>Any Time</option>' +
            '</select>' +
          '</div>' +
          '<div>' +
            '<label class="mb-1 block text-xs font-medium text-slate-600">Duration type</label>' +
            '<select name="medicines[' + medicineIndex + '][duration_unit]" class="app-input rx-dur-unit">' +
              '<option value="days" selected>Days</option><option value="months">Months</option><option value="lifetime">Lifetime</option>' +
            '</select>' +
          '</div>' +
          '<div class="rx-dur-val-wrap">' +
            '<label class="mb-1 block text-xs font-medium text-slate-600">How many?</label>' +
            '<input type="number" min="1" name="medicines[' + medicineIndex + '][duration_value]" class="app-input tabular-nums" value="7">' +
          '</div>' +
          '<div class="flex items-end">' +
            '<label class="w-full flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-3.5 min-h-[46px] text-sm text-slate-700 cursor-pointer">' +
              '<input type="checkbox" name="medicines[' + medicineIndex + '][is_antibiotic]" value="1" class="h-4 w-4 accent-teal-700">' +
              '<span>Antibiotic</span>' +
            '</label>' +
          '</div>' +
        '</div>' +
      '</div>';
    container.insertAdjacentHTML('beforeend', rowHtml);
    medicineIndex++;
  }

  document.addEventListener('click', function (e) {
    var rm = e.target.closest('.remove-row');
    if (rm) {
      var rows = document.querySelectorAll('.medicine-row');
      if (rows.length > 1) rm.closest('.medicine-row').remove();
      else window.mmToast('Keep at least one medicine row', '');
      return;
    }

    var trigger = e.target.closest('[data-open-rx]');
    if (trigger) {
      try {
        var d = JSON.parse(trigger.getAttribute('data-open-rx'));
        document.getElementById('view-rx-meta').textContent = 'Dr. ' + d.doctor + ' · ' + d.patient;
        document.getElementById('view-rx-title').textContent = d.title;
        document.getElementById('view-rx-range').textContent = 'Schedule: ' + d.range;

        var list = document.getElementById('view-rx-items');
        list.innerHTML = '';
        if (d.items && d.items.length > 0) {
          d.items.forEach(function (it) {
            var card = document.createElement('div');
            card.className = 'rounded-2xl border border-slate-200 bg-slate-50/70 p-3';
            var title = document.createElement('p');
            title.className = 'text-sm font-semibold text-slate-900';
            title.textContent = it.name + (it.antibiotic ? ' (Antibiotic)' : '');
            var sub = document.createElement('p');
            sub.className = 'text-xs text-slate-500 mt-0.5';
            sub.textContent = it.form + ' · ' + it.doses + ' · ' + it.timing + ' · ' + it.duration;
            card.appendChild(title);
            card.appendChild(sub);
            list.appendChild(card);
          });
        } else {
          var empty = document.createElement('p');
          empty.className = 'text-sm text-slate-500';
          empty.textContent = 'No individual medicines listed.';
          list.appendChild(empty);
        }

        var nw = document.getElementById('view-rx-notes-wrap');
        if (d.notes && d.notes.trim() !== '') {
          nw.textContent = d.notes;
          nw.classList.remove('hidden');
        } else {
          nw.classList.add('hidden');
        }

        var att = document.getElementById('view-rx-attach');
        if (d.attachment && d.attachment.trim() !== '') {
          att.href = d.attachment;
          att.classList.remove('hidden');
        } else {
          att.classList.add('hidden');
        }

        window.mmOpenModal('view-rx-modal');
      } catch (err) {}
    }
  });

  document.addEventListener('change', function (e) {
    if (e.target.classList.contains('rx-dur-unit')) {
      var row = e.target.closest('.medicine-row');
      if (row) {
        var wrap = row.querySelector('.rx-dur-val-wrap');
        if (wrap) wrap.classList.toggle('hidden', e.target.value === 'lifetime');
      }
    }
    if (e.target.classList.contains('rx-form-type')) {
      var row2 = e.target.closest('.medicine-row');
      if (row2) {
        var eyeWrap = row2.querySelector('.rx-eye-wrap');
        if (eyeWrap) eyeWrap.classList.toggle('hidden', e.target.value !== 'Drops');
      }
    }
  });

  document.addEventListener('catalog:select', function (e) {
    var row = e.target.closest('.medicine-row');
    if (!row || !e.detail) return;
    var item = e.detail;
    var nameInput = row.querySelector('input[name$="[medicine_name]"]');
    if (nameInput && item.strength && nameInput.value.indexOf(item.strength) === -1) {
      nameInput.value = item.brand_name + ' ' + item.strength;
    }
    var formSelect = row.querySelector('select[name$="[form_type]"]');
    if (formSelect && item.form_type) {
      for (var i = 0; i < formSelect.options.length; i++) {
        if (formSelect.options[i].value.toLowerCase() === String(item.form_type).toLowerCase()) {
          formSelect.selectedIndex = i;
          break;
        }
      }
    }
  });

  var addBtn = document.getElementById('addMedicineRow');
  if (addBtn) {
    addBtn.addEventListener('click', addMedicineRow);
    addMedicineRow();
  }
})();
</script>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
