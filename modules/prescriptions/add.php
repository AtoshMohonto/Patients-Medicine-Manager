<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/alarms.php';
requireAuth();

$pdo = getDbConnection();
$userId = (int) $_SESSION['user_id'];

$success = null;
$error = null;

// The prescription being edited, with its medicines
$isUpdate = $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update';
$editing = null;
$editingItems = [];
$editId = (int) ($isUpdate ? ($_POST['prescription_id'] ?? 0) : ($_GET['edit'] ?? 0));
if ($editId > 0) {
    $stmt = $pdo->prepare('SELECT * FROM prescriptions WHERE id = ? AND user_id = ?');
    $stmt->execute([$editId, $userId]);
    $editing = $stmt->fetch() ?: null;
    if ($editing) {
        $stmt = $pdo->prepare('SELECT * FROM prescription_items WHERE prescription_id = ? AND user_id = ? ORDER BY id');
        $stmt->execute([$editId, $userId]);
        $editingItems = array_column($stmt->fetchAll(), null, 'id');
    }
}
$editTracking = $editingItems ? min(array_map(static fn (array $it): string => (string) ($it['tracking_start_date'] ?: substr((string) $it['created_at'], 0, 10)), $editingItems)) : date('Y-m-d');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf()) {
        $error = 'Your session expired. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? 'create');

        if ($action === 'delete') {
            $deleteId = (int) ($_POST['prescription_id'] ?? 0);
            if ($deleteId > 0) {
                $files = prescriptionFiles($pdo, 'id = ? AND user_id = ?', [$deleteId, $userId]);
                $del = $pdo->prepare('DELETE FROM prescriptions WHERE id = ? AND user_id = ?');
                $del->execute([$deleteId, $userId]);
                deleteUploadedFiles($files);
                if ($del->rowCount() > 0) {
                    $success = 'Prescription deleted.';
                }
            }
        } elseif ($action === 'stop_item') {
            $stmt = $pdo->prepare('SELECT id, start_date FROM prescription_items WHERE id = ? AND user_id = ? LIMIT 1');
            $stmt->execute([(int) ($_POST['item_id'] ?? 0), $userId]);
            if ($item = $stmt->fetch()) {
                $daysTaken = (int) (new DateTimeImmutable((string) $item['start_date']))->diff(new DateTimeImmutable('today'))->format('%r%a');
                if ($daysTaken > 0) {
                    // Ends the course yesterday: it leaves Today and the alarms, the history stays
                    $pdo->prepare('UPDATE prescription_items SET duration_unit = "days", duration_value = ?, duration_days = ?, is_lifetime = 0 WHERE id = ?')
                        ->execute([$daysTaken, $daysTaken, $item['id']]);
                } else {
                    $pdo->prepare('DELETE FROM prescription_items WHERE id = ?')->execute([$item['id']]);
                }
                $success = 'Medicine stopped. It is no longer on Today or in the alarms.';
            }
        } elseif ($isUpdate && $editing === null) {
            $error = 'This prescription no longer exists.';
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
            } elseif (validDate($startDate) === null) {
                $error = 'A valid start date is required.';
            } elseif (array_filter($medicineRows, static fn ($row): bool => is_array($row) && in_array($row['dose_mode'] ?? '', ['times', 'both'], true) && !parseDoseTimes((string) ($row['dose_times'] ?? '')))) {
                $error = 'Add at least one time for each medicine with set times.';
            } else {
                $medNames = [];
                $dosages = [];
                $frequencies = [];
                foreach ($medicineRows as $row) {
                    $mName = trim((string) ($row['medicine_name'] ?? ''));
                    if ($mName !== '') {
                        $medNames[] = $mName;
                        $mTimes = in_array($row['dose_mode'] ?? '', ['times', 'both'], true) ? (string) ($row['dose_times'] ?? '') : null;
                        $mPeriods = ($row['dose_mode'] ?? '') === 'times' ? [] : ['morning_dose' => $row['morning_dose'] ?? '', 'noon_dose' => $row['noon_dose'] ?? '', 'night_dose' => $row['night_dose'] ?? ''];
                        $mDose = dosePatternLabel($mPeriods + ['dose_times' => $mTimes, 'times_dose' => $row['times_dose'] ?? '']);
                        $dosages[] = $mDose;
                        $frequencies[] = trim((string) ($row['timing'] ?? 'Any Time'));
                    }
                }

                $summaryMedName = !empty($medNames) ? implode(', ', $medNames) : 'General Prescription';
                $summaryDosage = !empty($dosages) ? implode('; ', array_unique($dosages)) : 'As prescribed';
                $summaryFreq = !empty($frequencies) ? implode('; ', array_unique($frequencies)) : 'Daily';
                // These are only headline summaries; the full list lives in prescription_items.
                $summaryMedName = mb_strimwidth($summaryMedName, 0, 150, '…', 'UTF-8');
                $summaryDosage = mb_strimwidth($summaryDosage, 0, 100, '…', 'UTF-8');
                $summaryFreq = mb_strimwidth($summaryFreq, 0, 100, '…', 'UTF-8');

                $pdo->beginTransaction();
                try {
                    if ($editing && $uploadPath === null && empty($_POST['remove_attachment'])) {
                        $keptPath = $editing['file_path'];
                        $keptType = $editing['file_type'];
                    } else {
                        $keptPath = $uploadPath;
                        $keptType = $fileType;
                    }
                    $stmt = $pdo->prepare($editing
                        ? 'UPDATE prescriptions SET family_member_id = ?, doctor_id = ?, doctor_name = ?, medication_name = ?, dosage = ?, frequency = ?, start_date = ?, end_date = ?, notes = ?, file_path = ?, file_type = ? WHERE id = ? AND user_id = ?'
                        : 'INSERT INTO prescriptions (family_member_id, doctor_id, doctor_name, medication_name, dosage, frequency, start_date, end_date, notes, file_path, file_type, user_id)
                           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                    $stmt->execute(array_merge([
                        $familyMemberId,
                        $doctorId,
                        $doctorName !== '' ? $doctorName : null,
                        $summaryMedName,
                        $summaryDosage,
                        $summaryFreq,
                        $startDate,
                        validDate($endDate),
                        $notes !== '' ? $notes : null,
                        $keptPath,
                        $keptType,
                    ], $editing ? [$editId, $userId] : [$userId]));
                    $prescriptionId = $editing ? $editId : (int) $pdo->lastInsertId();
                    $keptItemIds = [];

                    $allowedForms = ['Tablet', 'Capsule', 'Syrup', 'Drops', 'Inhaler', 'Injection', 'Ointment'];
                    $allowedTimings = ['Before Meal', 'After Meal', 'Any Time'];
                    $trackingStartDate = validDate((string) ($_POST['tracking_start_date'] ?? '')) ?? date('Y-m-d');

                    // Validate inventory medicine ownership
                    $invCheck = $pdo->prepare('SELECT id FROM medicines WHERE user_id = ?');
                    $invCheck->execute([$userId]);
                    $allowedInvIds = array_map('intval', array_column($invCheck->fetchAll(), 'id'));

                    // Every prescribed medicine has a stock entry; empty boxes in the form leave it as it is
                    $saveStock = static function (array $row, array $item, bool $isNew) use ($pdo, $userId): void {
                        $boxId = ensureStockRecord($pdo, $userId, $item + ['prescription_id' => null, 'created_at' => date('Y-m-d H:i:s')], $isNew);
                        $new = [
                            'stock_quantity' => trim((string) ($row['stock_now'] ?? '')) === '' ? null : max(0, min(1000000, (int) $row['stock_now'])),
                            'pack_size' => parsePackSize($row['pack_size'] ?? ''),
                            'unit_price' => parsePrice($row['unit_price'] ?? ''),
                        ];
                        $new = array_filter($new, static fn ($value): bool => $value !== null);
                        if ($boxId !== null && $new) {
                            $pdo->prepare('UPDATE medicines SET ' . implode(' = ?, ', array_keys($new)) . ' = ? WHERE id = ? AND user_id = ?')
                                ->execute([...array_values($new), $boxId, $userId]);
                        }
                    };

                    foreach ($medicineRows as $row) {
                        $medicineName = trim((string) ($row['medicine_name'] ?? ''));
                        if ($medicineName === '') {
                            continue;
                        }
                        $formType = in_array($row['form_type'] ?? '', $allowedForms, true) ? $row['form_type'] : 'Tablet';
                        $timing = in_array($row['timing'] ?? '', $allowedTimings, true) ? $row['timing'] : 'Any Time';
                        $morningDose = trim((string) ($row['morning_dose'] ?? '')) ?: '0';
                        $noonDose = trim((string) ($row['noon_dose'] ?? '')) ?: '0';
                        $doseTimes = null;
                        $timesDose = null;
                        $nightDose = trim((string) ($row['night_dose'] ?? '')) ?: '0';
                        if (in_array($row['dose_mode'] ?? '', ['times', 'both'], true)) {
                            $doseTimes = implode(',', parseDoseTimes((string) ($row['dose_times'] ?? '')));
                            $timesDose = trim((string) ($row['times_dose'] ?? '')) ?: '1';
                        }
                        if (($row['dose_mode'] ?? '') === 'times') {
                            $morningDose = $noonDose = $nightDose = '0';
                        }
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

                        // An existing medicine keeps its own dates unless the person changed them in the form
                        $before = $editingItems[(int) ($row['item_id'] ?? 0)] ?? null;
                        $itemStart = $startDate;
                        $itemTracking = $trackingStartDate;
                        if ($before) {
                            if ($startDate === $editing['start_date'] || $before['start_date'] !== $editing['start_date']) {
                                $itemStart = $before['start_date'];
                            }
                            if ($trackingStartDate === $editTracking) {
                                $itemTracking = $before['tracking_start_date'];
                            }
                        } elseif ($editing) {
                            $itemStart = max($startDate, date('Y-m-d'));
                            $itemTracking = $itemStart;
                        }
                        $values = [
                            'family_member_id' => $familyMemberId,
                            'medicine_name' => $medicineName,
                            'form_type' => $formType,
                            'morning_dose' => $morningDose,
                            'noon_dose' => $noonDose,
                            'night_dose' => $nightDose,
                            'dose_times' => $doseTimes,
                            'times_dose' => $timesDose,
                            'timing' => $timing,
                            'duration_days' => $durationDays,
                            'duration_value' => $durationValue,
                            'duration_unit' => $durationUnit,
                            'is_lifetime' => $isLifetime,
                            'start_date' => $itemStart,
                            'tracking_start_date' => $itemTracking,
                            'inventory_medicine_id' => $invMedId,
                            'eye_target' => $eyeTarget,
                            'is_antibiotic' => $isAntibiotic,
                            'notes' => $notes !== '' ? $notes : null,
                        ];
                        if (!$before) {
                            $values += ['user_id' => $userId, 'prescription_id' => $prescriptionId];
                            $pdo->prepare('INSERT INTO prescription_items (' . implode(', ', array_keys($values)) . ') VALUES (' . implode(', ', array_fill(0, count($values), '?')) . ')')
                                ->execute(array_values($values));
                            $saveStock($row, ['id' => (int) $pdo->lastInsertId()] + $values, true);
                            continue;
                        }
                        $keptItemIds[] = (int) $before['id'];
                        $pdo->prepare('UPDATE prescription_items SET ' . implode(' = ?, ', array_keys($values)) . ' = ? WHERE id = ? AND user_id = ?')
                            ->execute([...array_values($values), $before['id'], $userId]);
                        if ($before['medicine_name'] !== $medicineName || (int) $before['family_member_id'] !== (int) $familyMemberId) {
                            // The dose history follows a corrected name or person, unless another medicine still uses the old one
                            $other = $pdo->prepare('SELECT COUNT(*) FROM prescription_items WHERE user_id = ? AND medicine_name = ? AND family_member_id <=> ?');
                            $other->execute([$userId, $before['medicine_name'], $before['family_member_id']]);
                            if ((int) $other->fetchColumn() === 0) {
                                $pdo->prepare('UPDATE IGNORE daily_medications SET medication_name = ?, family_member_id = ? WHERE user_id = ? AND medication_name = ? AND family_member_id <=> ?')
                                    ->execute([$medicineName, $familyMemberId, $userId, $before['medicine_name'], $before['family_member_id']]);
                            }
                            // So does the stock entry that was made for this medicine alone
                            $pdo->prepare('UPDATE medicines SET medicine_name = ?, family_member_id = ? WHERE id = ? AND user_id = ? AND medicine_name = ? AND family_member_id <=> ? AND is_shared = 0 AND intake_frequency = ?
                                           AND (SELECT COUNT(*) FROM prescription_items WHERE inventory_medicine_id = medicines.id) <= 1')
                                ->execute([$medicineName, $familyMemberId, $invMedId, $userId, $before['medicine_name'], $before['family_member_id'], FREQUENCY_FROM_PRESCRIPTION]);
                        }
                        if (itemDoses($values) != itemDoses($before)) {
                            carryTodaysTicks($pdo, $userId, $familyMemberId, $medicineName, itemDoses($values));
                        }
                        $saveStock($row, ['id' => (int) $before['id'], 'prescription_id' => $editId] + $values, false);
                    }
                    foreach (array_diff(array_keys($editingItems), $keptItemIds) as $removedId) {
                        $pdo->prepare('DELETE FROM prescription_items WHERE id = ? AND user_id = ?')->execute([$removedId, $userId]);
                    }

                    $pdo->commit();
                    if ($editing && $editing['file_path'] && $editing['file_path'] !== $keptPath) {
                        deleteUploadedFiles([$editing['file_path']]);
                    }
                    setFlash('success', $editing ? 'Prescription updated.' : 'Prescription saved and added to your daily schedule.');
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

$page = max(1, min(100000, (int) ($_GET['page'] ?? 1)));
$stmt = $pdo->prepare(
    'SELECT p.*, f.name AS family_member_name
     FROM prescriptions p
     LEFT JOIN family_members f ON f.id = p.family_member_id
     WHERE p.user_id = ?
     ORDER BY p.created_at DESC, p.id DESC LIMIT 21 OFFSET ' . (($page - 1) * 20)
);
$stmt->execute([$userId]);
$prescriptions = $stmt->fetchAll();
$hasOlder = count($prescriptions) > 20;
$prescriptions = array_slice($prescriptions, 0, 20);

// After a failed save, put everything the person typed back into the form
$old = $error !== null && in_array($_POST['action'] ?? '', ['create', 'update'], true) ? array_diff_key($_POST, ['csrf_token' => 1, 'action' => 1]) : null;
if ($editing && $old === null) {
    $old = [
        'doctor_id' => (string) $editing['doctor_id'],
        'doctor_name' => $editing['doctor_id'] ? '' : (string) $editing['doctor_name'],
        'family_member_id' => (string) $editing['family_member_id'],
        'start_date' => (string) $editing['start_date'],
        'tracking_start_date' => $editTracking,
        'end_date' => (string) $editing['end_date'],
        'notes' => (string) $editing['notes'],
        'medicines' => [],
    ];
    foreach ($editingItems as $it) {
        $row = ['item_id' => (string) $it['id'], 'dose_mode' => !$it['dose_times'] ? 'periods' : (array_intersect_key(itemDoses($it), DAY_PERIODS) ? 'both' : 'times')];
        foreach (['medicine_name', 'form_type', 'eye_target', 'inventory_medicine_id', 'dose_times', 'times_dose', 'morning_dose', 'noon_dose', 'night_dose', 'timing'] as $field) {
            $row[$field] = (string) $it[$field];
        }
        $row['duration_unit'] = $it['is_lifetime'] ? 'lifetime' : (string) ($it['duration_unit'] ?: 'days');
        $row['duration_value'] = (string) ($it['duration_value'] ?? ($it['duration_days'] ?: 7));
        if ($it['is_antibiotic']) {
            $row['is_antibiotic'] = '1';
        }
        $old['medicines'][] = $row;
    }
}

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
                <?php if (!$editing): ?>
                    <button type="button" id="toggleRxFormBtn" class="btn-primary sm:shrink-0">
                        <?= icon('plus', 'w-4 h-4') ?>
                        <span>New Prescription</span>
                    </button>
                <?php endif; ?>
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
            <section id="rxFormSection" class="app-card rounded-3xl p-5 sm:p-7 <?= ($error === null && !$editing && (!empty($prescriptions) || $page > 1)) ? 'hidden' : '' ?>">
                <div class="flex items-center justify-between mb-5">
                    <div>
                        <h2 class="text-lg font-bold text-slate-900"><?= $editing ? 'Edit prescription' : 'Add prescription' ?></h2>
                        <p class="text-xs text-slate-500 mt-0.5"><?= $editing ? 'Medicines you add here start today. The dose history is kept.' : 'Scheduled medicines automatically appear on Today.' ?></p>
                    </div>
                    <?php if (!empty($prescriptions) && !$editing): ?>
                        <button type="button" id="closeRxFormBtn" class="inline-flex h-9 w-9 items-center justify-center rounded-full bg-slate-100 text-slate-600" aria-label="Close form">
                            <?= icon('x', 'w-4 h-4') ?>
                        </button>
                    <?php endif; ?>
                </div>

                <form class="space-y-5" method="post" action="<?= e(appUrl('modules/prescriptions/add.php')) ?>" enctype="multipart/form-data">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="<?= $editing ? 'update' : 'create' ?>">
                    <?php if ($editing): ?><input type="hidden" name="prescription_id" value="<?= $editId ?>"><?php endif; ?>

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
                            <input id="rx-doc-name" type="text" name="doctor_name" maxlength="100" class="app-input" placeholder="If not listed above">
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
                            <?php if ($editing && $editing['file_path']): ?>
                                <p class="mb-2 text-xs text-slate-600"><a href="<?= e(attachmentUrl($editId, $editing['file_path'])) ?>" target="_blank" rel="noopener" class="font-semibold text-teal-700 underline">Current file</a> · <span>A new file replaces it.</span></p>
                                <label class="mb-2 flex items-center gap-2 text-xs text-slate-700 min-h-[32px]"><input type="checkbox" name="remove_attachment" value="1" class="h-4 w-4 accent-teal-700"> <span>Remove the current file</span></label>
                            <?php endif; ?>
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

                    <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-2.5 pt-2">
                        <?php if ($editing): ?><a href="<?= e(appUrl('modules/prescriptions/add.php')) ?>" class="btn-secondary">Cancel</a><?php endif; ?>
                        <button type="submit" id="rx-save" class="btn-primary w-full sm:w-auto sm:px-8"><?= $editing ? 'Save changes' : 'Save prescription' ?></button>
                    </div>
                </form>
            </section>

            <!-- Saved Prescriptions List -->
            <section class="app-card rounded-3xl p-4 sm:p-6">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="text-base font-bold text-slate-900">Recent prescriptions</h2>
                    <?php if ($page > 1): ?><span class="text-xs font-medium text-slate-500">Page <?= $page ?></span><?php endif; ?>
                </div>

                <?php if (empty($prescriptions)): ?>
                    <p class="py-6 text-center text-sm text-slate-500">No prescriptions recorded yet.</p>
                <?php else: ?>
                    <div class="space-y-3">
                        <?php foreach ($prescriptions as $prescription):
                            $rxId = (int) $prescription['id'];
                            $rxItems = $itemsByRx[$rxId] ?? [];
                            $attachUrl = attachmentUrl($rxId, $prescription['file_path']);
                            $modalData = json_encode([
                                'title' => (string) ($prescription['medication_name'] ?: 'Prescription Record'),
                                'doctor' => doctorLabel($prescription['doctor_name']),
                                'patient' => (string) ($prescription['family_member_name'] ?: 'Myself'),
                                'range' => $prescription['start_date'] . ' to ' . ($prescription['end_date'] ?: 'Ongoing'),
                                'notes' => (string) ($prescription['notes'] ?? ''),
                                'attachment' => $attachUrl,
                                'file_type' => strtoupper((string) ($prescription['file_type'] ?? 'FILE')),
                                'items' => array_map(static fn ($it) => [
                                    'id' => (int) $it['id'],
                                    'active' => !computeCourseDuration($it)['is_completed'],
                                    'name' => (string) $it['medicine_name'],
                                    'form' => (string) $it['form_type'],
                                    'doses' => dosePatternLabel($it),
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
                                            <?= e(doctorLabel($prescription['doctor_name'])) ?>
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
                                        <a href="<?= e(appUrl('modules/prescriptions/add.php?edit=' . $rxId)) ?>" class="inline-flex items-center gap-1.5 rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 min-h-[38px]">
                                            <?= icon('edit', 'w-3.5 h-3.5') ?> Edit
                                        </a>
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
                <?php if ($page > 1 || $hasOlder): ?>
                    <nav class="mt-4 flex justify-between gap-3" aria-label="Prescription pages">
                        <?php if ($page > 1): ?><a class="btn-secondary" href="<?= e(appUrl('modules/prescriptions/add.php?page=' . ($page - 1))) ?>">Newer</a><?php else: ?><span></span><?php endif; ?>
                        <?php if ($hasOlder): ?><a class="btn-secondary" href="<?= e(appUrl('modules/prescriptions/add.php?page=' . ($page + 1))) ?>">Older</a><?php endif; ?>
                    </nav>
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

  var CSRF_TOKEN = <?= json_encode(csrfToken()) ?>;
  var OLD = <?= json_encode($old, JSON_HEX_TAG) ?>;
  var INV_MEDS = <?= json_encode($inventoryMedicines, JSON_HEX_TAG) ?>;
  var TIME_PICKS = <?= json_encode(DOSE_TIME_PICKS) ?>;
  var EDITING = <?= $editing ? 'true' : 'false' ?>;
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
        '<input type="hidden" name="medicines[' + medicineIndex + '][item_id]">' +
        '<div class="flex items-center justify-between mb-3">' +
          '<h4 class="text-xs font-bold uppercase tracking-wider text-slate-500">Medicine ' + (medicineIndex + 1) + '</h4>' +
          '<button type="button" class="remove-row text-xs font-semibold text-rose-600 hover:underline min-h-[32px] px-2 cursor-pointer">Remove</button>' +
        '</div>' +
        '<div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">' +
          '<div class="sm:col-span-2 lg:col-span-2">' +
            '<label class="mb-1 block text-xs font-medium text-slate-600">Name</label>' +
            '<input type="text" name="medicines[' + medicineIndex + '][medicine_name]" maxlength="150" class="app-input" data-catalog-input autocomplete="off" required placeholder="Search brand or generic...">' +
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
          [['stock_now', 'How many do you have now?', 'min="0" inputmode="numeric"'], ['pack_size', 'Pieces in one strip', 'min="1" inputmode="numeric"'], ['unit_price', 'Price of one piece', 'min="0" step="0.01" inputmode="decimal"']].map(function (f) {
            return '<div><label class="mb-1 block text-xs font-medium text-slate-600">' + f[1] + '</label>' +
              '<input type="number" ' + f[2] + ' name="medicines[' + medicineIndex + '][' + f[0] + ']" class="app-input tabular-nums" placeholder="' + (EDITING ? 'Empty = no change' : 'Optional') + '"></div>';
          }).join('') +
          '<div class="sm:col-span-2 lg:col-span-3">' +
            '<label class="mb-1 block text-xs font-medium text-slate-600">When</label>' +
            '<select name="medicines[' + medicineIndex + '][dose_mode]" class="app-input rx-dose-mode">' +
              '<option value="periods">Morning, noon, night</option><option value="both">Morning, noon, night and also the afternoon or another time</option><option value="times">Set times (every 6 or 8 hours...)</option>' +
            '</select>' +
          '</div>' +
          '<div class="rx-times-wrap hidden sm:col-span-2 lg:col-span-3 rounded-xl border border-slate-200 bg-white p-3">' +
            '<input type="hidden" name="medicines[' + medicineIndex + '][dose_times]" class="rx-dose-times">' +
            '<div class="rx-times-picks mb-3">' +
              '<div class="flex flex-wrap gap-2">' +
                Object.keys(TIME_PICKS).map(function (label) {
                  return '<button type="button" class="rx-times-quick rounded-full border border-teal-200 bg-teal-50 px-3 min-h-[36px] text-xs font-semibold text-teal-800 cursor-pointer" data-times="' + TIME_PICKS[label] + '">' + label + '</button>';
                }).join('') +
              '</div>' +
              '<p class="mt-2 text-xs text-slate-500">Choose &quot;day and night&quot; only if the doctor said that doses are needed at night too.</p>' +
            '</div>' +
            '<div class="rx-times-list flex flex-wrap items-center gap-2"></div>' +
            '<button type="button" class="rx-times-add mt-2 min-h-[40px] text-xs font-semibold text-teal-700 cursor-pointer">+ Add a time</button>' +
            '<label class="mt-2 mb-1 block text-xs font-medium text-slate-600">Dose each time</label>' +
            '<input type="text" name="medicines[' + medicineIndex + '][times_dose]" maxlength="50" class="app-input" placeholder="1 tab">' +
          '</div>' +
          '<div class="rx-period">' +
            '<label class="mb-1 block text-xs font-medium text-slate-600">Morning</label>' +
            '<input type="text" name="medicines[' + medicineIndex + '][morning_dose]" maxlength="50" class="app-input" placeholder="1 tab or 0">' +
          '</div>' +
          '<div class="rx-period">' +
            '<label class="mb-1 block text-xs font-medium text-slate-600">Noon</label>' +
            '<input type="text" name="medicines[' + medicineIndex + '][noon_dose]" maxlength="50" class="app-input" placeholder="0">' +
          '</div>' +
          '<div class="rx-period">' +
            '<label class="mb-1 block text-xs font-medium text-slate-600">Night</label>' +
            '<input type="text" name="medicines[' + medicineIndex + '][night_dose]" maxlength="50" class="app-input" placeholder="1 tab or 0">' +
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

  // ── Doses at set times ─────────────────────────────────────────────────────
  // The time boxes are only for choosing; a hidden field carries them as "06:00,14:00"
  function addTimeBox(row, value) {
    var box = document.createElement('span');
    box.className = 'inline-flex items-center rounded-xl border border-slate-300 bg-white';
    box.innerHTML = '<input type="time" aria-label="Time of the dose" class="rx-time bg-white rounded-xl px-2.5 min-h-[44px] text-base text-slate-900">' +
      '<button type="button" class="rx-time-remove px-2.5 min-h-[44px] text-rose-600 cursor-pointer" aria-label="Remove time">&times;</button>';
    box.firstChild.value = value;
    row.querySelector('.rx-times-list').appendChild(box);
  }
  function saveTimes(row) {
    var times = [].map.call(row.querySelectorAll('.rx-time'), function (i) { return i.value; });
    row.querySelector('.rx-dose-times').value = times.filter(Boolean).join(',');
  }
  function showTimes(row, times) {
    row.querySelector('.rx-times-list').innerHTML = '';
    times.split(',').forEach(function (t) { addTimeBox(row, t); });
    saveTimes(row);
  }

  document.addEventListener('click', function (e) {
    var timeBtn = e.target.closest('.rx-times-quick, .rx-times-add, .rx-time-remove');
    if (timeBtn) {
      var timeRow = timeBtn.closest('.medicine-row');
      if (timeBtn.classList.contains('rx-times-quick')) showTimes(timeRow, timeBtn.getAttribute('data-times'));
      else if (timeBtn.classList.contains('rx-times-add')) addTimeBox(timeRow, '');
      else { timeBtn.parentNode.remove(); saveTimes(timeRow); }
      return;
    }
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
        document.getElementById('view-rx-meta').textContent = d.doctor +' · ' + d.patient;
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
            if (it.active) {
              var form = document.createElement('form');
              form.method = 'post';
              form.setAttribute('data-confirm', 'Stop ' + it.name + ' from today? Its history is kept.');
              form.setAttribute('data-confirm-title', 'Stop medicine');
              form.setAttribute('data-confirm-button', 'Stop');
              [['csrf_token', CSRF_TOKEN], ['action', 'stop_item'], ['item_id', it.id]].forEach(function (f) {
                var input = document.createElement('input');
                input.type = 'hidden';
                input.name = f[0];
                input.value = f[1];
                form.appendChild(input);
              });
              var stop = document.createElement('button');
              stop.type = 'submit';
              stop.className = 'mt-2 inline-flex items-center rounded-xl border border-rose-200 bg-white px-3 min-h-[40px] text-xs font-semibold text-rose-600 cursor-pointer';
              stop.textContent = 'Stop this medicine';
              form.appendChild(stop);
              card.appendChild(form);
            }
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
    var rxRow = e.target.closest('.medicine-row');
    if (e.target.classList.contains('rx-dose-mode')) {
      var mode = e.target.value;
      rxRow.querySelector('.rx-times-wrap').classList.toggle('hidden', mode === 'periods');
      rxRow.querySelector('.rx-times-picks').classList.toggle('hidden', mode === 'both');
      rxRow.querySelectorAll('.rx-period').forEach(function (p) { p.classList.toggle('hidden', mode === 'times'); });
      if (mode !== 'periods') showTimes(rxRow, mode === 'both' ? '17:00' : '06:00,14:00,22:00');
    }
    if (e.target.classList.contains('rx-time')) saveTimes(rxRow);
    if (e.target.classList.contains('rx-dose-times') && e.target.value) showTimes(rxRow, e.target.value);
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
    var priceInput = row.querySelector('input[name$="[unit_price]"]');
    if (priceInput && priceInput.value === '' && item.unit_mrp !== null && !isNaN(item.unit_mrp)) priceInput.value = Number(item.unit_mrp).toFixed(2);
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

  if (OLD) {
    var fill = function (name, value) {
      var el = document.querySelector('#rxFormSection [name="' + name + '"]');
      if (!el) return;
      if (el.type === 'checkbox') el.checked = true;
      else if (el.type !== 'file') el.value = value;
      el.dispatchEvent(new Event('change', { bubbles: true }));
    };
    Object.keys(OLD).forEach(function (key) {
      if (typeof OLD[key] === 'string' && key !== 'prescription_id') fill(key, OLD[key]);
    });
    Object.keys(OLD.medicines || {}).forEach(function (key, i) {
      if (i > 0) addMedicineRow();
      Object.keys(OLD.medicines[key]).forEach(function (field) {
        fill('medicines[' + i + '][' + field + ']', OLD.medicines[key][field]);
      });
    });
  }

  // Phone photos are often 5-10 MB: make them smaller here, before the upload
  function shrinkPhoto(file) {
    if (!/^image\/(jpeg|png|webp)$/.test(file.type) || file.size < 400 * 1024 || !window.createImageBitmap || !window.DataTransfer) {
      return Promise.resolve(file);
    }
    return createImageBitmap(file, { imageOrientation: 'from-image' }).then(function (img) {
      var scale = Math.min(1, 2000 / Math.max(img.width, img.height));
      var canvas = document.createElement('canvas');
      canvas.width = Math.round(img.width * scale);
      canvas.height = Math.round(img.height * scale);
      var ctx = canvas.getContext('2d');
      ctx.fillStyle = '#fff';
      ctx.fillRect(0, 0, canvas.width, canvas.height);
      ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
      return new Promise(function (done) { canvas.toBlob(done, 'image/jpeg', 0.85); });
    }).then(function (blob) {
      return blob && blob.size < file.size ? new File([blob], file.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }) : file;
    }).catch(function () { return file; });
  }

  document.getElementById('rx-file').addEventListener('change', function () {
    var input = this;
    var file = input.files[0];
    if (!file) return;
    var save = document.getElementById('rx-save');
    save.disabled = true;
    shrinkPhoto(file).then(function (small) {
      if (small.size > 5 * 1024 * 1024) {
        input.value = '';
        window.mmToast('This file is over 5MB. Take a smaller photo or a screenshot of it.', 'error');
      } else if (small !== file) {
        var data = new DataTransfer();
        data.items.add(small);
        input.files = data.files;
      }
    }).finally(function () { save.disabled = false; });
  });
})();
</script>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
