<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/vitals.php';
requireAuth();

$pdo = getDbConnection();
$userId = (int) $_SESSION['user_id'];
$error = null;

$stmt = $pdo->prepare('SELECT id, name FROM family_members WHERE user_id = ? ORDER BY name');
$stmt->execute([$userId]);
$familyMembers = array_column($stmt->fetchAll(), 'name', 'id');

$member = (int) ($_GET['member'] ?? 0);
$memberId = isset($familyMembers[$member]) ? $member : null;
$days = in_array($_GET['days'] ?? '', ['7', '30', '90', '365'], true) ? (int) $_GET['days'] : 30;
$old = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf()) {
        $error = 'Your session expired. Please submit the form again.';
    } elseif (($_POST['action'] ?? '') === 'delete') {
        $pdo->prepare('DELETE FROM vital_readings WHERE id = ? AND user_id = ?')->execute([(int) ($_POST['reading_id'] ?? 0), $userId]);
        setFlash('success', 'Reading deleted.');
        header('Location: ' . appUrl('modules/vitals/index.php?' . http_build_query(['member' => $memberId ?? '', 'days' => $days])));
        exit;
    } else {
        $old = array_map(static fn ($v): string => is_string($v) ? trim($v) : '', $_POST);
        $isBp = ($old['kind'] ?? '') !== 'sugar';
        $unit = $isBp ? 'mmHg' : (($old['unit'] ?? '') === 'mg/dL' ? 'mg/dL' : 'mmol/L');
        // Bangla digits, and a comma as decimal sign, come from many phone keyboards
        $number = static function (string $field, string $limit) use ($old): ?float {
            $text = str_replace([',', '০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'], ['.', ...array_map('strval', range(0, 9))], $old[$field] ?? '');
            [$min, $max] = VITAL_LIMITS[$limit];
            return is_numeric($text) && (float) $text >= $min && (float) $text <= $max ? (float) $text : null;
        };
        $value1 = $isBp ? $number('systolic', 'systolic') : $number('sugar', $unit);
        $value2 = $isBp ? $number('diastolic', 'diastolic') : null;
        $pulse = $isBp && ($old['pulse'] ?? '') !== '' ? $number('pulse', 'pulse') : null;
        $at = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $old['measured_at'] ?? '');
        $newMember = (int) ($old['family_member_id'] ?? 0);
        $newMemberId = isset($familyMembers[$newMember]) ? $newMember : null;

        if ($value1 === null || ($isBp && ($value2 === null || $value2 >= $value1))) {
            $error = $isBp ? 'Please check the blood pressure numbers. The upper one comes first, such as 120 and 80.' : 'Please check the sugar value and its unit.';
        } elseif ($isBp && ($old['pulse'] ?? '') !== '' && $pulse === null) {
            $error = 'Please check the pulse.';
        } elseif (!$at || $at->format('Y-m-d\TH:i') !== $old['measured_at'] || $at->getTimestamp() > time() + 3600 || $at->format('Y') < '2000') {
            $error = 'Please choose a valid date and time that is not in the future.';
        } else {
            try {
                $pdo->prepare('INSERT INTO vital_readings (user_id, family_member_id, kind, value1, value2, pulse, unit, context, measured_at, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                    ->execute([$userId, $newMemberId, $isBp ? 'bp' : 'sugar', $value1, $value2, $pulse === null ? null : (int) $pulse, $unit,
                        $isBp ? null : (isset(SUGAR_CONTEXTS[$old['context'] ?? '']) ? $old['context'] : 'random'), $at->format('Y-m-d H:i:s'), ($old['notes'] ?? '') !== '' ? $old['notes'] : null]);
                setFlash('success', 'Reading saved.');
                header('Location: ' . appUrl('modules/vitals/index.php?' . http_build_query(['member' => $newMemberId ?? '', 'days' => $days])));
                exit;
            } catch (PDOException $exception) {
                $error = userSafeError($exception, 'Could not save the reading. Please try again.');
            }
        }
    }
}

$fromDate = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));
$readings = vitalReadings($pdo, $userId, $memberId, $fromDate);

// Start the form with the unit this account used last
$stmt = $pdo->prepare('SELECT unit FROM vital_readings WHERE user_id = ? AND kind = "sugar" ORDER BY id DESC LIMIT 1');
$stmt->execute([$userId]);
$unit = $old['unit'] ?? ($stmt->fetchColumn() ?: 'mmol/L');
$isSugar = ($old['kind'] ?? '') === 'sugar';
$formMember = $old['family_member_id'] ?? (string) $memberId;

$pageTitle = 'BP & Sugar';
require_once __DIR__ . '/../../includes/header.php';
?>
<div class="flex-1 flex">
    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>
    <main class="flex-1 min-w-0 p-4 sm:p-6 lg:p-8 mobile-nav-spacer">
        <div class="max-w-4xl mx-auto space-y-5">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-slate-900">Blood pressure &amp; sugar</h1>
                    <p class="mt-0.5 text-sm text-slate-500">Write down your readings and show the chart to your doctor.</p>
                </div>
                <a href="<?= e(appUrl('modules/reports/index.php?member=' . $memberId)) ?>" class="btn-secondary"><?= icon('share', 'w-4 h-4') ?> <span>Doctor Report</span></a>
            </div>

            <?php if ($error !== null): ?>
                <div class="flex items-start gap-2.5 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-700" role="alert">
                    <?= icon('alert-circle', 'w-4 h-4 shrink-0 mt-0.5') ?>
                    <span><?= e($error) ?></span>
                </div>
            <?php endif; ?>

            <form method="post" action="<?= e(appUrl('modules/vitals/index.php?' . http_build_query(['member' => $memberId ?? '', 'days' => $days]))) ?>" class="app-card rounded-3xl p-5 sm:p-6 space-y-4" id="vital-form">
                <div class="grid grid-cols-2 gap-2">
                    <?php foreach (['bp' => 'Blood pressure', 'sugar' => 'Blood sugar'] as $value => $label): ?>
                        <label class="flex items-center gap-2.5 rounded-2xl border border-slate-200 bg-slate-50 px-3 min-h-[48px] text-sm font-semibold text-slate-800 cursor-pointer">
                            <input type="radio" name="kind" value="<?= $value ?>" class="h-5 w-5 shrink-0 accent-teal-700" <?= $isSugar === ($value === 'sugar') ? 'checked' : '' ?>>
                            <span><?= $label ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
                <div class="grid grid-cols-3 gap-3 <?= $isSugar ? 'hidden' : '' ?>" data-kind="bp">
                    <?php foreach (['systolic' => ['Upper', '120'], 'diastolic' => ['Lower', '80'], 'pulse' => ['Pulse', '72']] as $field => [$label, $example]): ?>
                        <div>
                            <label for="v-<?= $field ?>" class="mb-1.5 block text-sm font-medium text-slate-700"><?= $label ?></label>
                            <input id="v-<?= $field ?>" name="<?= $field ?>" type="text" inputmode="numeric" maxlength="3" class="app-input tabular-nums" placeholder="<?= $example ?>" value="<?= e($old[$field] ?? '') ?>" <?= $field !== 'pulse' ? 'data-required' : '' ?>>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-3 <?= $isSugar ? '' : 'hidden' ?>" data-kind="sugar">
                    <div>
                        <label for="v-sugar" class="mb-1.5 block text-sm font-medium text-slate-700">Sugar value</label>
                        <input id="v-sugar" name="sugar" type="text" inputmode="decimal" maxlength="6" class="app-input tabular-nums" value="<?= e($old['sugar'] ?? '') ?>" data-required>
                    </div>
                    <div>
                        <label for="v-unit" class="mb-1.5 block text-sm font-medium text-slate-700">Unit</label>
                        <select id="v-unit" name="unit" class="app-input">
                            <option value="mmol/L" <?= $unit === 'mmol/L' ? 'selected' : '' ?>>mmol/L</option>
                            <option value="mg/dL" <?= $unit === 'mg/dL' ? 'selected' : '' ?>>mg/dL</option>
                        </select>
                    </div>
                    <div class="col-span-2 sm:col-span-1">
                        <label for="v-context" class="mb-1.5 block text-sm font-medium text-slate-700">Measured</label>
                        <select id="v-context" name="context" class="app-input">
                            <?php foreach (SUGAR_CONTEXTS as $value => $label): ?>
                                <option value="<?= $value ?>" <?= ($old['context'] ?? 'fasting') === $value ? 'selected' : '' ?>><?= $label ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="grid sm:grid-cols-3 gap-3">
                    <div>
                        <label for="v-at" class="mb-1.5 block text-sm font-medium text-slate-700">Date and time</label>
                        <input id="v-at" name="measured_at" type="datetime-local" class="app-input" value="<?= e($old['measured_at'] ?? date('Y-m-d\TH:i')) ?>" required>
                    </div>
                    <div>
                        <label for="v-member" class="mb-1.5 block text-sm font-medium text-slate-700">For</label>
                        <select id="v-member" name="family_member_id" class="app-input">
                            <option value="">Myself</option>
                            <?php foreach ($familyMembers as $id => $name): ?>
                                <option value="<?= (int) $id ?>" <?= (string) $id === $formMember ? 'selected' : '' ?>><?= e($name) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="v-notes" class="mb-1.5 block text-sm font-medium text-slate-700">Notes (optional)</label>
                        <input id="v-notes" name="notes" type="text" maxlength="255" class="app-input" value="<?= e($old['notes'] ?? '') ?>">
                    </div>
                </div>
                <button type="submit" class="btn-primary w-full sm:w-auto sm:px-8"><?= icon('check', 'w-4 h-4') ?> <span>Save reading</span></button>
                <?= csrfField() ?>
            </form>

            <form method="get" class="grid grid-cols-2 gap-2.5">
                <select name="member" aria-label="Person" onchange="this.form.submit()" class="app-input text-sm font-semibold">
                    <option value="">Myself</option>
                    <?php foreach ($familyMembers as $id => $name): ?>
                        <option value="<?= (int) $id ?>" <?= $id === $memberId ? 'selected' : '' ?>><?= e($name) ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="days" aria-label="Period" onchange="this.form.submit()" class="app-input text-sm font-semibold">
                    <?php foreach ([7, 30, 90, 365] as $option): ?>
                        <option value="<?= $option ?>" <?= $days === $option ? 'selected' : '' ?>>Last <?= $option ?> days</option>
                    <?php endforeach; ?>
                </select>
            </form>

            <?php if (!$readings): ?>
                <section class="app-card rounded-3xl p-8 text-center text-sm text-slate-500">No readings in this period yet.</section>
            <?php else: ?>
                <?php renderVitals($readings, $fromDate); ?>
                <section class="app-card rounded-3xl p-4 sm:p-6">
                    <h2 class="mb-3 text-base font-bold text-slate-900">All readings</h2>
                    <?php renderVitalTable($readings, true); ?>
                </section>
            <?php endif; ?>
            <p class="text-xs text-slate-500">The app only records readings. It does not tell you whether a value is good or bad. Ask your doctor.</p>
        </div>
    </main>
</div>
<script>
(function () {
  var form = document.getElementById('vital-form');
  function sync() {
    var kind = form.querySelector('[name="kind"]:checked').value;
    form.querySelectorAll('[data-kind]').forEach(function (box) {
      var on = box.getAttribute('data-kind') === kind;
      box.classList.toggle('hidden', !on);
      box.querySelectorAll('[data-required]').forEach(function (i) { i.required = on; });
    });
  }
  form.addEventListener('change', sync);
  sync();
})();
</script>
<script src="<?= e(assetUrl('assets/js/charts.js')) ?>"></script>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
