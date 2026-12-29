<?php
/** Change when one medicine is taken: ?item= a prescribed medicine, ?medicine= one from the medicine list. */
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/alarms.php';

requireAuth();

$pdo = getDbConnection();
$userId = (int) $_SESSION['user_id'];
$itemId = (int) ($_GET['item'] ?? 0);
$medicineId = (int) ($_GET['medicine'] ?? 0);
$todayUrl = appUrl('modules/dashboard/index.php');

$target = null; // not $item: the menu uses that name
foreach (dailyScheduleItems($pdo, $userId) as $row) {
    if ($itemId > 0 ? (int) $row['id'] === $itemId : ((int) $row['id'] === 0 && (int) $row['inventory_medicine_id'] === $medicineId)) {
        $target = $row;
        break;
    }
}
if ($target === null) {
    header('Location: ' . $todayUrl);
    exit;
}

const DOSE_FIELDS = ['morning' => 'morning_dose', 'afternoon' => 'noon_dose', 'evening' => 'night_dose'];
const MAX_OWN_TIMES = 8;

$settings = alarmSettings($pdo, $userId);
$error = null;
$form = array_intersect_key($target, array_flip([...DOSE_FIELDS, 'dose_times', 'times_dose']));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $bangla = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];
    $amount = static fn (string $field): string => mb_substr(trim(str_replace($bangla, range(0, 9), is_string($_POST[$field] ?? null) ? $_POST[$field] : '')), 0, 50);
    foreach (DOSE_FIELDS as $field) {
        $form[$field] = $amount($field) ?: '0';
    }
    $sentTimes = is_array($_POST['times'] ?? null) ? array_filter($_POST['times'], 'is_string') : [];
    $form['dose_times'] = implode(',', parseDoseTimes(implode(',', $sentTimes), MAX_OWN_TIMES)) ?: null;
    $form['times_dose'] = $form['dose_times'] === null ? null : ($amount('times_dose') ?: '1');

    $doses = itemDoses($form);
    // The medicine list keeps the doses as one text such as "1-0-1 + 1 × 17:00", so only numbers fit there
    $numbers = array_filter($doses, static fn (string $dose): bool => preg_match('~^\d{1,3}([./]\d{1,2})?$~', $dose) === 1 && (float) $dose > 0);
    if (!verifyCsrf()) {
        $error = 'Your session expired. Please submit the form again.';
    } elseif (!$doses) {
        $error = 'Choose at least one time.';
    } elseif ($itemId <= 0 && count($numbers) !== count($doses)) {
        $error = 'Write how many as a number, for example 1 or 1/2.';
    } else {
        $pdo->beginTransaction();
        try {
            if ($itemId > 0) {
                $pdo->prepare('UPDATE prescription_items SET morning_dose = ?, noon_dose = ?, night_dose = ?, dose_times = ?, times_dose = ? WHERE id = ? AND user_id = ?')
                    ->execute([$form['morning_dose'], $form['noon_dose'], $form['night_dose'], $form['dose_times'], $form['times_dose'], $itemId, $userId]);
            } else {
                // Another box of the same medicine takes over when this one is empty, so it gets the same times
                $pdo->prepare(
                    'UPDATE medicines m JOIN medicines this ON this.id = ? AND this.user_id = m.user_id
                     SET m.intake_frequency = ?
                     WHERE m.user_id = ? AND (m.id = this.id OR (m.medicine_name = this.medicine_name AND m.dosage_strength = this.dosage_strength
                       AND m.family_member_id <=> this.family_member_id AND m.intake_frequency = this.intake_frequency))'
                )->execute([$medicineId, dosePatternLabel($form), $userId]);
            }
            carryTodaysTicks($pdo, $userId, $target['family_member_id'] === null ? null : (int) $target['family_member_id'], (string) $target['medicine_name'], $doses);
            $pdo->commit();
            setFlash('success', 'Dose times saved.');
            header('Location: ' . $todayUrl);
            exit;
        } catch (Throwable $exception) {
            $pdo->rollBack();
            $error = userSafeError($exception, 'Could not save the times. Please try again.');
        }
    }
}

$renderTime = static function (string $time): void { ?>
    <span class="time-box inline-flex items-center rounded-xl border border-slate-300 bg-white">
        <input type="time" name="times[]" value="<?= e($time) ?>" aria-label="Time of the dose" class="bg-white rounded-xl px-2.5 min-h-[44px] text-base text-slate-900">
        <button type="button" data-remove-time class="px-3 min-h-[44px] text-rose-600 cursor-pointer" aria-label="Remove time">&times;</button>
    </span>
<?php };

$pageTitle = 'Change dose times';
require_once __DIR__ . '/../../includes/header.php';
?>
<div class="flex-1 flex">
    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>
    <main class="flex-1 min-w-0 p-4 sm:p-6 lg:p-8 mobile-nav-spacer">
        <div class="max-w-xl mx-auto space-y-5">
            <div class="flex items-start gap-3">
                <a href="<?= e($todayUrl) ?>" class="inline-flex h-10 w-10 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-600 hover:text-slate-900 shrink-0" aria-label="Back to Today">
                    <?= icon('arrow-left', 'w-4 h-4') ?>
                </a>
                <div class="min-w-0">
                    <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-slate-900">Change dose times</h1>
                    <p class="mt-0.5 text-sm text-slate-600 break-words"><span class="font-semibold"><?= e($target['medicine_name']) ?></span> · <span><?= e($target['family_member_name'] ?: 'Myself') ?></span></p>
                </div>
            </div>

            <?php if ($error !== null): ?>
                <div class="flex items-start gap-2.5 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-700" role="alert">
                    <?= icon('alert-circle', 'w-4 h-4 shrink-0 mt-0.5') ?>
                    <span><?= e($error) ?></span>
                </div>
            <?php endif; ?>

            <form id="times-form" method="post" action="<?= e(appUrl('modules/medicines/times.php?' . ($itemId > 0 ? "item={$itemId}" : "medicine={$medicineId}"))) ?>" class="space-y-5">
                <?= csrfField() ?>
                <section class="app-card rounded-3xl p-5 sm:p-6">
                    <h2 class="text-base font-bold text-slate-900">How many, and when</h2>
                    <p class="mt-0.5 text-xs text-slate-500">Write 0 where nothing is taken.</p>
                    <div class="mt-3 space-y-3">
                        <?php
                        $icons = ['morning' => 'sunrise', 'afternoon' => 'sun', 'evening' => 'moon'];
                        foreach (DOSE_FIELDS as $period => $field): ?>
                            <div class="flex items-center justify-between gap-4">
                                <label for="dose-<?= e($period) ?>" class="flex items-center gap-3 min-w-0">
                                    <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-teal-50 text-teal-700 shrink-0"><?= icon($icons[$period], 'w-4 h-4') ?></span>
                                    <span class="min-w-0">
                                        <span class="block text-sm font-semibold text-slate-900"><?= e(DAY_PERIODS[$period]) ?></span>
                                        <span class="block text-xs text-slate-500 tabular-nums"><?= e(dosePeriodLabel(doseClock($settings, $period))) ?></span>
                                    </span>
                                </label>
                                <div class="w-24 shrink-0">
                                    <input id="dose-<?= e($period) ?>" type="text" name="<?= e($field) ?>" maxlength="50" value="<?= e($form[$field] ?: '0') ?>" class="app-input text-center tabular-nums" data-period-dose>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <a href="<?= e(appUrl('modules/alarms/index.php')) ?>" class="mt-2 inline-flex items-center min-h-[40px] text-xs font-semibold text-teal-800 hover:underline">Change what time morning, noon and night are</a>
                </section>

                <section class="app-card rounded-3xl p-5 sm:p-6">
                    <h2 class="text-base font-bold text-slate-900">Afternoon or another time</h2>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <button type="button" data-add-time="17:00" class="inline-flex items-center gap-1.5 rounded-full border border-teal-200 bg-teal-50 px-3.5 min-h-[40px] text-xs font-semibold text-teal-800 cursor-pointer"><?= icon('sunset', 'w-4 h-4') ?> <span>Afternoon</span></button>
                        <button type="button" data-add-time="" class="inline-flex items-center gap-1.5 rounded-full border border-teal-200 bg-teal-50 px-3.5 min-h-[40px] text-xs font-semibold text-teal-800 cursor-pointer"><?= icon('clock', 'w-4 h-4') ?> <span>Another time</span></button>
                    </div>
                    <div id="time-list" class="mt-3 flex flex-wrap items-center gap-2"><?php array_map($renderTime, parseDoseTimes((string) $form['dose_times'])); ?></div>
                    <div id="time-amount" class="mt-3 flex items-center justify-between gap-4 <?= $form['dose_times'] ? '' : 'hidden' ?>">
                        <label for="times-dose" class="text-sm font-medium text-slate-700">Dose each time</label>
                        <div class="w-24 shrink-0"><input id="times-dose" type="text" name="times_dose" maxlength="50" value="<?= e($form['times_dose'] ?: '1') ?>" class="app-input text-center tabular-nums"></div>
                    </div>
                </section>

                <section class="app-card rounded-3xl p-5 sm:p-6">
                    <h2 class="text-base font-bold text-slate-900">Or by the hour</h2>
                    <div class="mt-3 grid gap-2">
                        <?php foreach (DOSE_TIME_PICKS as $label => $times): ?>
                            <button type="button" data-pick="<?= e($times) ?>" class="flex flex-wrap items-center justify-between gap-x-3 rounded-2xl border border-slate-200 bg-slate-50 px-4 py-2.5 min-h-[48px] text-left cursor-pointer">
                                <span class="text-sm font-semibold text-slate-900"><?= e($label) ?></span>
                                <span class="text-xs text-slate-600 tabular-nums"><?php foreach (parseDoseTimes($times) as $i => $time): ?><?= $i ? ' · ' : '' ?><span><?= e(dosePeriodLabel($time)) ?></span><?php endforeach; ?></span>
                            </button>
                        <?php endforeach; ?>
                    </div>
                    <p class="mt-3 text-xs text-slate-500">Choose &quot;day and night&quot; only if the doctor said that doses are needed at night too.</p>
                </section>

                <p class="px-1 text-xs text-slate-600">Keep to the number of doses your doctor gave. If you are not sure about the times, ask the doctor or a pharmacist.</p>
                <button type="submit" class="btn-primary w-full"><?= icon('check', 'w-4 h-4') ?> <span>Save times</span></button>
            </form>
        </div>
    </main>
</div>
<template id="time-template"><?php $renderTime(''); ?></template>

<script>
(function () {
  'use strict';
  var form = document.getElementById('times-form');
  var list = document.getElementById('time-list');

  function refresh() {
    document.getElementById('time-amount').classList.toggle('hidden', !list.children.length);
  }
  function addTime(value) {
    if (list.children.length >= <?= MAX_OWN_TIMES ?>) return null;
    var box = document.getElementById('time-template').content.querySelector('.time-box').cloneNode(true);
    box.querySelector('input').value = value;
    list.appendChild(box);
    refresh();
    return box.querySelector('input');
  }

  form.addEventListener('click', function (e) {
    var add = e.target.closest('[data-add-time]');
    var pick = e.target.closest('[data-pick]');
    var remove = e.target.closest('[data-remove-time]');
    if (add) {
      var input = addTime(add.getAttribute('data-add-time'));
      if (input) input.focus();
    } else if (pick) {
      form.querySelectorAll('[data-period-dose]').forEach(function (dose) { dose.value = '0'; });
      list.textContent = '';
      pick.getAttribute('data-pick').split(',').forEach(addTime);
      list.scrollIntoView({ behavior: 'smooth', block: 'center' });
    } else if (remove) {
      remove.closest('.time-box').remove();
      refresh();
    }
  });
})();
</script>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
