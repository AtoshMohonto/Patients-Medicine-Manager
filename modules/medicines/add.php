<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/medicine_db.php';

requireAuth();

$pdo = getDbConnection();
$userId = (int) $_SESSION['user_id'];

$formTypes = ['Tablet', 'Capsule', 'Syrup', 'Drops', 'Inhaler', 'Injection', 'Ointment'];
$durationUnits = ['lifetime', 'days', 'months'];
$freqPresets = frequencyPresets();

$stmt = $pdo->prepare('SELECT id, name FROM family_members WHERE user_id = ? ORDER BY name');
$stmt->execute([$userId]);
$familyMembers = $stmt->fetchAll();
$allowedFamilyIds = array_map('intval', array_column($familyMembers, 'id'));

$stmt = $pdo->prepare('SELECT id, medication_name, doctor_name FROM prescriptions WHERE user_id = ? ORDER BY created_at DESC, id DESC');
$stmt->execute([$userId]);
$prescriptions = $stmt->fetchAll();
foreach ($prescriptions as &$rx) {
    $rx['doctor_label'] = doctorLabel($rx['doctor_name'], '');
}
unset($rx);
$allowedPrescriptionIds = array_map('intval', array_column($prescriptions, 'id'));

$error = null;
$submittedRows = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf()) {
        $error = 'Your session expired. Please submit the form again.';
    } else {
        $rawItems = $_POST['items'] ?? null;
        if (!is_array($rawItems) || empty($rawItems)) {
            $rawItems = [$_POST];
        }

        $cleanItems = [];
        $errors = [];

        foreach ($rawItems as $idx => $row) {
            if (!is_array($row)) {
                continue;
            }
            $rowNum = $idx + 1;
            $name = trim((string) ($row['medicine_name'] ?? ''));
            $formType = trim((string) ($row['form_type'] ?? 'Tablet'));
            $strength = trim((string) ($row['dosage_strength'] ?? ''));
            $frequency = trim((string) ($row['intake_frequency'] ?? ''));
            $stockQty = max(0, (int) ($row['stock_quantity'] ?? 0));
            $lowLimit = trim((string) ($row['low_stock_limit'] ?? ''));
            $expiryDate = trim((string) ($row['expiry_date'] ?? ''));
            $startDate = trim((string) ($row['start_date'] ?? date('Y-m-d')));
            $durationUnit = trim((string) ($row['duration_unit'] ?? 'lifetime'));
            $durationValueRaw = trim((string) ($row['duration_value'] ?? ''));
            $familyMemberId = ($row['family_member_id'] ?? '') === '' ? null : (int) $row['family_member_id'];
            $prescriptionId = ($row['prescription_id'] ?? '') === '' ? null : (int) $row['prescription_id'];
            $notes = trim((string) ($row['special_instructions'] ?? ''));
            $isShared = !empty($row['is_shared']) ? 1 : 0;
            $isMultiUseForm = in_array($formType, ['Drops', 'Syrup', 'Inhaler', 'Ointment'], true);
            $deductOnTake = array_key_exists('deduct_on_take', $row) ? (!empty($row['deduct_on_take']) ? 1 : 0) : ($isMultiUseForm ? 0 : 1);
            $openedDate = trim((string) ($row['opened_date'] ?? ''));
            $openShelfDays = trim((string) ($row['open_shelf_days'] ?? ''));
            $eyeTarget = in_array($row['eye_target'] ?? '', ['both', 'left', 'right'], true) ? (string) $row['eye_target'] : null;

            // Skip completely blank extra rows
            if ($name === '' && $strength === '' && $frequency === '' && count($rawItems) > 1) {
                continue;
            }

            if ($name === '') {
                $errors[] = "Medicine #{$rowNum}: name is required.";
            }
            if (!in_array($formType, $formTypes, true)) {
                $formType = 'Tablet';
            }
            if ($strength === '') {
                $errors[] = "Medicine #{$rowNum}: dosage strength is required.";
            }
            if ($frequency === '') {
                $errors[] = "Medicine #{$rowNum}: intake frequency is required.";
            }
            if ($expiryDate !== '') {
                $parsed = DateTime::createFromFormat('Y-m-d', $expiryDate);
                if ($parsed === false || $parsed->format('Y-m-d') !== $expiryDate) {
                    $errors[] = "Medicine #{$rowNum}: expiry date is invalid.";
                }
            }
            if (($startDate !== '' && validDate($startDate) === null) || ($openedDate !== '' && validDate($openedDate) === null)) {
                $errors[] = "Medicine #{$rowNum}: start or opened date is invalid.";
            }
            if (!in_array($durationUnit, $durationUnits, true)) {
                $durationUnit = 'lifetime';
            }

            $isLifetime = $durationUnit === 'lifetime' ? 1 : 0;
            $durationValue = null;
            if (!$isLifetime) {
                $durationValue = max(1, (int) $durationValueRaw);
                if ($startDate === '') {
                    $startDate = date('Y-m-d');
                }
            } else {
                $startDate = $startDate !== '' ? $startDate : null;
            }

            if ($familyMemberId !== null && !in_array($familyMemberId, $allowedFamilyIds, true)) {
                $familyMemberId = null;
            }
            if ($prescriptionId !== null && !in_array($prescriptionId, $allowedPrescriptionIds, true)) {
                $prescriptionId = null;
            }

            $clean = [
                'medicine_name' => $name,
                'form_type' => $formType,
                'dosage_strength' => $strength,
                'intake_frequency' => $frequency,
                'stock_quantity' => $stockQty,
                'low_stock_limit' => $lowLimit === '' ? null : max(0, min(100000, (int) $lowLimit)),
                'pack_size' => parsePackSize($row['pack_size'] ?? ''),
                'unit_price' => parsePrice($row['unit_price'] ?? ''),
                'expiry_date' => $expiryDate !== '' ? $expiryDate : null,
                'start_date' => $startDate !== '' ? $startDate : null,
                'duration_value' => $durationValue,
                'duration_unit' => $durationUnit,
                'is_lifetime' => $isLifetime,
                'is_shared' => $isShared,
                'deduct_on_take' => $deductOnTake,
                'opened_date' => $openedDate !== '' ? $openedDate : null,
                'open_shelf_days' => $openShelfDays !== '' ? max(1, (int) $openShelfDays) : ($formType === 'Drops' ? 28 : null),
                'eye_target' => $formType === 'Drops' ? ($eyeTarget ?: 'both') : null,
                'family_member_id' => $familyMemberId,
                'prescription_id' => $prescriptionId,
                'special_instructions' => $notes,
            ];
            $cleanItems[] = $clean;
            $submittedRows[] = $clean;
        }

        if (empty($cleanItems)) {
            $errors[] = 'Please add at least one medicine.';
        }

        if (empty($errors)) {
            $pdo->beginTransaction();
            try {
                foreach ($cleanItems as $item) {
                    createMedicine($userId, $item);
                }
                $pdo->commit();
                $count = count($cleanItems);
                setFlash('success', $count === 1 ? 'Medicine added to inventory.' : "{$count} medicines added to inventory.");
                header('Location: ' . appUrl('modules/medicines/view.php'));
                exit;
            } catch (Throwable $exception) {
                $pdo->rollBack();
                $error = userSafeError($exception, 'Could not save medicines. Please try again.');
            }
        } else {
            $error = implode(' ', $errors);
        }
    }
}

$pageTitle = 'Add Medicines';
require_once __DIR__ . '/../../includes/header.php';
?>
<div class="flex-1 flex">
    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>
    <main class="flex-1 min-w-0 p-4 sm:p-6 lg:p-8 mobile-nav-spacer">
        <div class="max-w-4xl mx-auto space-y-5">
            <div class="flex items-center justify-between gap-3">
                <div class="flex items-center gap-3 min-w-0">
                    <a href="<?= e(appUrl('modules/medicines/view.php')) ?>" class="inline-flex h-10 w-10 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-600 hover:text-slate-900 shrink-0" aria-label="Back to medicines">
                        <?= icon('arrow-left', 'w-4 h-4') ?>
                    </a>
                    <div class="min-w-0">
                        <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-slate-900 truncate">Add medicines</h1>
                        <p class="text-sm text-slate-500">Add one or multiple items with lifetime or finite durations.</p>
                    </div>
                </div>
            </div>

            <?php if ($error !== null): ?>
                <div class="flex items-start gap-2.5 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700" role="alert">
                    <?= icon('alert-circle', 'w-4 h-4 shrink-0 mt-0.5') ?>
                    <span><?= e($error) ?></span>
                </div>
            <?php endif; ?>

            <!-- Shared writable frequency datalist -->
            <datalist id="frequency-presets">
                <?php foreach ($freqPresets as $preset): ?>
                    <option value="<?= e($preset) ?>"></option>
                <?php endforeach; ?>
            </datalist>

            <form method="post" action="<?= e(appUrl('modules/medicines/add.php')) ?>" class="space-y-4" novalidate>
                <?= csrfField() ?>

                <div id="medRowsContainer" class="space-y-4"></div>

                <button type="button" id="addAnotherMedBtn" class="btn-secondary w-full sm:w-auto">
                    <?= icon('plus-circle', 'w-4 h-4 text-teal-700') ?>
                    <span>Add another medicine</span>
                </button>

                <div class="save-bar">
                    <a href="<?= e(appUrl('modules/medicines/view.php')) ?>" class="btn-secondary flex-1 sm:flex-none">Cancel</a>
                    <button type="submit" class="btn-primary flex-1 sm:flex-none sm:px-8" id="saveMedsBtn">
                        Save medicine
                    </button>
                </div>
            </form>
        </div>
    </main>
</div>

<script>
(function () {
  'use strict';

  var FORM_TYPES = <?= json_encode($formTypes) ?>;
  var FAMILY_MEMBERS = <?= json_encode($familyMembers, JSON_HEX_TAG) ?>;
  var PRESCRIPTIONS = <?= json_encode($prescriptions, JSON_HEX_TAG) ?>;
  var TODAY = <?= json_encode(date('Y-m-d')) ?>;
  var QUICK_FREQS = ['1-0-1', '1-1-1', '1-0-0', '0-0-1', 'Every 6 hours', 'Every 8 hours', 'As needed (PRN)', 'Once a month'];
  var INITIAL_ROWS = <?= json_encode($submittedRows, JSON_HEX_TAG) ?>;

  var container = document.getElementById('medRowsContainer');
  var addBtn = document.getElementById('addAnotherMedBtn');
  var saveBtn = document.getElementById('saveMedsBtn');
  var rowIndex = 0;

  function esc(val) {
    return String(val == null ? '' : val)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function updateRowLabels() {
    var rows = container.querySelectorAll('.med-entry-card');
    rows.forEach(function (card, i) {
      var label = card.querySelector('.med-entry-title');
      if (label) label.textContent = 'Medicine ' + (i + 1);
      var rm = card.querySelector('.remove-med-entry');
      if (rm) rm.classList.toggle('hidden', rows.length === 1);
    });
    if (saveBtn) {
      saveBtn.textContent = rows.length > 1 ? 'Save ' + rows.length + ' medicines' : 'Save medicine';
    }
  }

  function addRow(data) {
    data = data || {};
    var idx = rowIndex++;
    var durationUnit = data.duration_unit || 'lifetime';
    var isFinite = durationUnit !== 'lifetime';

    var formOpts = FORM_TYPES.map(function (t) {
      return '<option value="' + esc(t) + '"' + ((data.form_type || 'Tablet') === t ? ' selected' : '') + '>' + esc(t) + '</option>';
    }).join('');

    var memberOpts = '<option value="">Myself</option>' + FAMILY_MEMBERS.map(function (m) {
      return '<option value="' + m.id + '"' + (String(data.family_member_id || '') === String(m.id) ? ' selected' : '') + '>' + esc(m.name) + '</option>';
    }).join('');

    var rxOpts = '<option value="">None</option>' + PRESCRIPTIONS.map(function (p) {
      var label = (p.medication_name || ('Prescription #' + p.id)) + (p.doctor_label ? ' — ' + p.doctor_label : '');
      return '<option value="' + p.id + '"' + (String(data.prescription_id || '') === String(p.id) ? ' selected' : '') + '>' + esc(label) + '</option>';
    }).join('');

    var freqChips = QUICK_FREQS.map(function (f) {
      return '<button type="button" class="freq-chip rounded-full border border-slate-200 bg-slate-50 px-2.5 py-1 text-[11px] font-medium text-slate-600 hover:border-teal-300 hover:bg-teal-50 hover:text-teal-800 transition cursor-pointer" data-freq-val="' + esc(f) + '">' + esc(f) + '</button>';
    }).join('');

    var card = document.createElement('section');
    card.className = 'med-entry-card app-card rounded-3xl p-5 sm:p-6';
    card.innerHTML =
      '<div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-100">' +
        '<h2 class="med-entry-title text-sm font-bold uppercase tracking-wider text-teal-800">Medicine</h2>' +
        '<button type="button" class="remove-med-entry text-xs font-semibold text-rose-600 hover:underline min-h-[34px] px-2 cursor-pointer">Remove</button>' +
      '</div>' +
      '<div class="grid gap-4 sm:grid-cols-2">' +
        '<div>' +
          '<label class="mb-1.5 block text-sm font-medium text-slate-700">Medicine name</label>' +
          '<input type="text" name="items[' + idx + '][medicine_name]" maxlength="150" class="app-input" data-catalog-input autocomplete="off" value="' + esc(data.medicine_name) + '" placeholder="Search brand or generic..." required>' +
        '</div>' +
        '<div>' +
          '<label class="mb-1.5 block text-sm font-medium text-slate-700">Form</label>' +
          '<select name="items[' + idx + '][form_type]" class="app-input">' + formOpts + '</select>' +
        '</div>' +
        '<div>' +
          '<label class="mb-1.5 block text-sm font-medium text-slate-700">Dosage strength</label>' +
          '<input type="text" name="items[' + idx + '][dosage_strength]" maxlength="50" class="app-input" value="' + esc(data.dosage_strength) + '" placeholder="e.g. 500mg, 10ml, 100 IU" required>' +
        '</div>' +
        '<div>' +
          '<label class="mb-1.5 block text-sm font-medium text-slate-700">Intake frequency <span class="text-xs font-normal text-slate-400">(select or type)</span></label>' +
          '<input type="text" list="frequency-presets" name="items[' + idx + '][intake_frequency]" maxlength="100" class="app-input freq-input" value="' + esc(data.intake_frequency) + '" placeholder="Choose or write custom..." required>' +
          '<div class="mt-2 flex flex-wrap gap-1.5">' + freqChips + '</div>' +
          '<p class="mt-1.5 text-[11px] text-slate-500">&quot;Every 6 hours&quot; means 6 AM, 12 noon, 6 PM and 10 PM. If the doctor wants doses at night too, choose &quot;Every 6 hours, day and night&quot;.</p>' +
          '<p class="mt-1.5 text-[11px] text-slate-500">Morning-noon-night such as 1-0-1, &quot;Every 8 hours&quot;, or times such as 06:00, 14:00 put it on Today and in the alarms. For anything else, use a prescription or a reminder.</p>' +
        '</div>' +

        // Duration Type (Lifetime / Days / Months)
        '<div class="sm:col-span-2 rounded-2xl border border-slate-200/80 bg-slate-50/70 p-4">' +
          '<label class="block text-sm font-medium text-slate-700 mb-2">Course duration</label>' +
          '<div class="grid gap-3 sm:grid-cols-3">' +
            '<div>' +
              '<select name="items[' + idx + '][duration_unit]" class="app-input duration-unit-select">' +
                '<option value="lifetime"' + (durationUnit === 'lifetime' ? ' selected' : '') + '>Lifetime / Ongoing</option>' +
                '<option value="days"' + (durationUnit === 'days' ? ' selected' : '') + '>For specific days</option>' +
                '<option value="months"' + (durationUnit === 'months' ? ' selected' : '') + '>For specific months</option>' +
              '</select>' +
            '</div>' +
            '<div class="duration-value-wrap ' + (isFinite ? '' : 'hidden') + '">' +
              '<input type="number" min="1" inputmode="numeric" name="items[' + idx + '][duration_value]" class="app-input tabular-nums" value="' + esc(data.duration_value || (durationUnit === 'months' ? '1' : '7')) + '" placeholder="How many?">' +
            '</div>' +
            '<div class="duration-start-wrap ' + (isFinite ? '' : 'hidden') + '">' +
              '<input type="date" name="items[' + idx + '][start_date]" class="app-input" value="' + esc(data.start_date || TODAY) + '" title="Start date">' +
            '</div>' +
          '</div>' +
        '</div>' +

        '<div>' +
          '<label class="mb-1.5 block text-sm font-medium text-slate-700">Current stock quantity</label>' +
          '<input type="number" min="0" inputmode="numeric" name="items[' + idx + '][stock_quantity]" class="app-input tabular-nums" value="' + esc(data.stock_quantity != null ? data.stock_quantity : '0') + '">' +
          '<p class="mt-1.5 text-[11px] text-slate-500">Count single pieces: 3 strips of 10 is 30.</p>' +
        '</div>' +
        '<div>' +
          '<label class="mb-1.5 block text-sm font-medium text-slate-700">Pieces in one strip</label>' +
          '<input type="number" min="1" inputmode="numeric" name="items[' + idx + '][pack_size]" class="app-input tabular-nums" value="' + esc(data.pack_size) + '" placeholder="Optional">' +
        '</div>' +
        '<div>' +
          '<label class="mb-1.5 block text-sm font-medium text-slate-700">Price of one piece</label>' +
          '<input type="number" min="0" step="0.01" inputmode="decimal" name="items[' + idx + '][unit_price]" class="app-input tabular-nums" value="' + esc(data.unit_price) + '" placeholder="Optional">' +
        '</div>' +
        '<div>' +
          '<label class="mb-1.5 block text-sm font-medium text-slate-700">Low stock alert below</label>' +
          '<input type="number" min="0" inputmode="numeric" name="items[' + idx + '][low_stock_limit]" class="app-input tabular-nums" value="' + esc(data.low_stock_limit) + '" placeholder="10">' +
        '</div>' +
        '<div>' +
          '<label class="mb-1.5 block text-sm font-medium text-slate-700">Expiry date</label>' +
          '<input type="date" name="items[' + idx + '][expiry_date]" class="app-input" value="' + esc(data.expiry_date) + '">' +
        '</div>' +
        '<div>' +
          '<label class="mb-1.5 block text-sm font-medium text-slate-700">For</label>' +
          '<select name="items[' + idx + '][family_member_id]" class="app-input">' + memberOpts + '</select>' +
        '</div>' +
        '<div>' +
          '<label class="mb-1.5 block text-sm font-medium text-slate-700">Linked prescription</label>' +
          '<select name="items[' + idx + '][prescription_id]" class="app-input">' + rxOpts + '</select>' +
        '</div>' +

        // Shared Stock & Auto-deduct Options
        '<div class="sm:col-span-2 grid gap-2.5 sm:grid-cols-2">' +
          '<label class="flex items-start gap-2.5 rounded-2xl border border-slate-200 bg-slate-50/70 p-3 cursor-pointer">' +
            '<input type="checkbox" name="items[' + idx + '][is_shared]" value="1" class="mt-0.5 h-4 w-4 accent-teal-700"' + (data.is_shared ? ' checked' : '') + '>' +
            '<span>' +
              '<span class="block text-xs font-semibold text-slate-800">Shared family stock</span>' +
              '<span class="block text-[11px] text-slate-500">Multiple members (e.g. Father &amp; Mother) subtract from this same stock.</span>' +
            '</span>' +
          '</label>' +
          '<label class="flex items-start gap-2.5 rounded-2xl border border-slate-200 bg-slate-50/70 p-3 cursor-pointer">' +
            '<input type="hidden" name="items[' + idx + '][deduct_on_take]" value="0">' +
            '<input type="checkbox" name="items[' + idx + '][deduct_on_take]" value="1" class="deduct-toggle mt-0.5 h-4 w-4 accent-teal-700"' + (data.deduct_on_take === 0 ? '' : ' checked') + '>' +
            '<span>' +
              '<span class="block text-xs font-semibold text-slate-800">Auto-minus stock when taken</span>' +
              '<span class="block text-[11px] text-slate-500">On for tablets/capsules; off for drops/syrup bottles.</span>' +
            '</span>' +
          '</label>' +
        '</div>' +

        // Eye Drop / Opened Bottle Section
        '<div class="drops-panel sm:col-span-2 rounded-2xl border border-sky-200/80 bg-sky-50/60 p-4 ' + (data.form_type === 'Drops' ? '' : 'hidden') + '">' +
          '<p class="text-xs font-bold text-sky-900 mb-2.5">Eye Drop Settings (discard rule &amp; eye side)</p>' +
          '<div class="grid gap-3 sm:grid-cols-3">' +
            '<div>' +
              '<label class="mb-1 block text-[11px] font-medium text-sky-800">Which eye?</label>' +
              '<select name="items[' + idx + '][eye_target]" class="app-input">' +
                '<option value="both"' + ((data.eye_target || 'both') === 'both' ? ' selected' : '') + '>Both Eyes</option>' +
                '<option value="left"' + (data.eye_target === 'left' ? ' selected' : '') + '>Left Eye</option>' +
                '<option value="right"' + (data.eye_target === 'right' ? ' selected' : '') + '>Right Eye</option>' +
              '</select>' +
            '</div>' +
            '<div>' +
              '<label class="mb-1 block text-[11px] font-medium text-sky-800">Bottle opened date</label>' +
              '<input type="date" name="items[' + idx + '][opened_date]" class="app-input" value="' + esc(data.opened_date) + '">' +
            '</div>' +
            '<div>' +
              '<label class="mb-1 block text-[11px] font-medium text-sky-800">Discard after (days)</label>' +
              '<input type="number" min="1" name="items[' + idx + '][open_shelf_days]" class="app-input tabular-nums" value="' + esc(data.open_shelf_days || '28') + '">' +
            '</div>' +
          '</div>' +
          '<p class="mt-2 text-[11px] text-sky-700">Tip: Most opened eye drops expire 28 days after opening. Wait 5 minutes between different drops.</p>' +
        '</div>' +
        '<div class="sm:col-span-2">' +
          '<label class="mb-1.5 block text-sm font-medium text-slate-700">Special instructions</label>' +
          '<textarea name="items[' + idx + '][special_instructions]" rows="2" class="app-input" placeholder="e.g. Take after food, keep refrigerated">' + esc(data.special_instructions) + '</textarea>' +
        '</div>' +
      '</div>';

    container.appendChild(card);
    updateRowLabels();
  }

  container.addEventListener('click', function (e) {
    var rm = e.target.closest('.remove-med-entry');
    if (rm) {
      rm.closest('.med-entry-card').remove();
      updateRowLabels();
      return;
    }

    var chip = e.target.closest('.freq-chip');
    if (chip) {
      var card = chip.closest('.med-entry-card');
      var input = card.querySelector('.freq-input');
      if (input) {
        input.value = chip.getAttribute('data-freq-val');
        input.focus();
      }
    }
  });

  container.addEventListener('change', function (e) {
    if (e.target.classList.contains('duration-unit-select')) {
      var card = e.target.closest('.med-entry-card');
      var finite = e.target.value !== 'lifetime';
      card.querySelector('.duration-value-wrap').classList.toggle('hidden', !finite);
      card.querySelector('.duration-start-wrap').classList.toggle('hidden', !finite);
      return;
    }
    if (e.target.name && e.target.name.indexOf('[form_type]') !== -1) {
      var card2 = e.target.closest('.med-entry-card');
      var f = e.target.value;
      var dropsPanel = card2.querySelector('.drops-panel');
      if (dropsPanel) dropsPanel.classList.toggle('hidden', f !== 'Drops');
      var deductCb = card2.querySelector('.deduct-toggle');
      if (deductCb) {
        var multiUse = (f === 'Drops' || f === 'Syrup' || f === 'Inhaler' || f === 'Ointment');
        deductCb.checked = !multiUse;
      }
    }
  });

  container.addEventListener('catalog:select', function (e) {
    var card = e.target.closest('.med-entry-card');
    if (!card || !e.detail) return;
    var item = e.detail;
    var strengthInput = card.querySelector('input[name$="[dosage_strength]"]');
    if (strengthInput && item.strength) strengthInput.value = item.strength;
    var formSelect = card.querySelector('select[name$="[form_type]"]');
    if (formSelect && item.form_type) {
      for (var i = 0; i < formSelect.options.length; i++) {
        if (formSelect.options[i].value.toLowerCase() === String(item.form_type).toLowerCase()) {
          formSelect.selectedIndex = i;
          formSelect.dispatchEvent(new Event('change', { bubbles: true }));
          break;
        }
      }
    }
    if (item.unit_mrp !== null && !isNaN(item.unit_mrp)) {
      var priceInput = card.querySelector('input[name$="[unit_price]"]');
      if (priceInput && priceInput.value === '') priceInput.value = Number(item.unit_mrp).toFixed(2);
      window.mmToast('Selected ' + item.brand_name + ' · Ref MRP ' + Number(item.unit_mrp).toFixed(2), 'success');
    }
  });

  if (addBtn) {
    addBtn.addEventListener('click', function () {
      addRow();
      var cards = container.querySelectorAll('.med-entry-card');
      var last = cards[cards.length - 1];
      if (last) last.scrollIntoView({ behavior: 'smooth', block: 'center' });
    });
  }

  if (INITIAL_ROWS && INITIAL_ROWS.length > 0) {
    INITIAL_ROWS.forEach(addRow);
  } else {
    addRow();
  }
})();
</script>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
