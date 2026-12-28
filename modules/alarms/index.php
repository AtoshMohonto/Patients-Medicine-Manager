<?php
require_once __DIR__ . '/../../includes/alarms.php';
requireAuth();

$pdo = getDbConnection();
$userId = (int) $_SESSION['user_id'];
$error = null;
$settings = alarmSettings($pdo, $userId);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $enabled = !empty($_POST['enabled']) ? 1 : 0;
    $times = [];
    foreach (ALARM_TIME_COLUMNS as $column) {
        $times[$column] = trim((string) ($_POST[$column] ?? ''));
        if (preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $times[$column])) {
            $settings[$column] = substr($times[$column], 0, 5) . ':00';
        } else {
            $error = 'Please enter a valid time for each alarm.';
        }
    }
    $settings['enabled'] = $enabled;

    if (!verifyCsrf()) {
        $error = 'Your session expired. Please submit the form again.';
    } elseif ($error === null && !($settings['morning_time'] < $settings['noon_time'] && $settings['noon_time'] < $settings['night_time'])) {
        $error = 'The times must be in order: morning, then noon, then night.';
    }
    if ($error === null) {
        try {
            $pdo->prepare(
                'INSERT INTO alarm_settings (user_id, enabled, morning_time, noon_time, night_time) VALUES (?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE enabled = VALUES(enabled), morning_time = VALUES(morning_time), noon_time = VALUES(noon_time), night_time = VALUES(night_time)'
            )->execute([$userId, $enabled, $settings['morning_time'], $settings['noon_time'], $settings['night_time']]);
            setFlash('success', $enabled ? 'Dose alarms are on.' : 'Dose alarms are off.');
            header('Location: ' . appUrl('modules/alarms/index.php'));
            exit;
        } catch (Throwable $exception) {
            $error = userSafeError($exception, 'Could not save the alarms. Please try again.');
        }
    }
}

$cronWorking = alarmCronWorking($pdo);
$now = new DateTimeImmutable();

$pageTitle = 'Dose Alarms';
require_once __DIR__ . '/../../includes/header.php';
?>
<div class="flex-1 flex">
    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>
    <main class="flex-1 min-w-0 p-4 sm:p-6 lg:p-8 mobile-nav-spacer">
        <div class="max-w-xl mx-auto space-y-5">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">Dose alarms</h1>
                <p class="mt-0.5 text-sm text-slate-500">Rings for the doses on your Today page, and again after <?= ALARM_REPEAT_MINUTES ?> minutes if they are not marked as taken.</p>
            </div>

            <?php if ($error !== null): ?>
                <div class="flex items-start gap-2.5 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-700" role="alert">
                    <?= icon('alert-circle', 'w-4 h-4 shrink-0 mt-0.5') ?>
                    <span><?= e($error) ?></span>
                </div>
            <?php endif; ?>

            <form method="post" action="<?= e(appUrl('modules/alarms/index.php')) ?>" class="app-card rounded-3xl p-5 sm:p-6 space-y-4">
                <?= csrfField() ?>
                <label class="flex items-center justify-between gap-4 min-h-[44px] cursor-pointer">
                    <span class="text-sm font-semibold text-slate-900">Alarms on</span>
                    <input type="checkbox" name="enabled" value="1" class="h-6 w-6 accent-teal-700" <?= (int) $settings['enabled'] === 1 ? 'checked' : '' ?>>
                </label>
                <?php
                $icons = ['morning' => 'sunrise', 'afternoon' => 'sun', 'evening' => 'moon'];
                foreach (ALARM_TIME_COLUMNS as $period => $column):
                    $label = DAY_PERIODS[$period];
                    $pending = count(pendingDoses($pdo, $userId, $period, $now)); ?>
                    <div class="flex items-center justify-between gap-4">
                        <label for="alarm-<?= e($period) ?>" class="flex items-center gap-3 min-w-0">
                            <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-teal-50 text-teal-700 shrink-0"><?= icon($icons[$period], 'w-4 h-4') ?></span>
                            <span class="min-w-0">
                                <span class="block text-sm font-semibold text-slate-900"><?= e($label) ?></span>
                                <span class="block text-xs text-slate-500"><?= $pending === 0 ? 'Nothing left today' : $pending . ' dose' . ($pending === 1 ? '' : 's') . ' left today' ?></span>
                            </span>
                        </label>
                        <div class="w-36 shrink-0">
                            <input id="alarm-<?= e($period) ?>" type="time" name="<?= e($column) ?>" value="<?= e(substr((string) $settings[$column], 0, 5)) ?>" class="app-input" required>
                        </div>
                    </div>
                <?php endforeach; ?>
                <?php if ($customTimes = customDoseTimes($pdo, $userId)): sort($customTimes); ?>
                    <p class="rounded-2xl bg-slate-50 px-4 py-3 text-xs text-slate-600"><span>Medicines with their own times also ring at:</span> <strong class="tabular-nums"><?= e(implode(', ', array_map('dosePeriodLabel', $customTimes))) ?></strong></p>
                <?php endif; ?>
                <button type="submit" class="btn-primary w-full">
                    <?= icon('check', 'w-4 h-4') ?>
                    <span>Save alarms</span>
                </button>
            </form>

            <section class="app-card rounded-3xl p-5 sm:p-6 space-y-4">
                <div>
                    <h2 class="text-base font-bold text-slate-900">This device</h2>
                    <p id="alarm-device-status" class="mt-1 text-sm text-slate-600"></p>
                </div>
                <div class="flex flex-col sm:flex-row gap-2.5">
                    <button type="button" id="alarm-allow" class="btn-primary flex-1 hidden">
                        <?= icon('bell', 'w-4 h-4') ?>
                        <span>Allow notifications</span>
                    </button>
                    <button type="button" id="alarm-test" class="btn-secondary flex-1">
                        <?= icon('activity', 'w-4 h-4') ?>
                        <span>Test alarm</span>
                    </button>
                </div>
                <div class="flex items-start gap-2.5 rounded-2xl px-4 py-3 text-sm <?= $cronWorking ? 'bg-emerald-50 text-emerald-800' : 'bg-amber-50 text-amber-900' ?>">
                    <?= icon($cronWorking ? 'check-circle' : 'alert-triangle', 'w-4 h-4 shrink-0 mt-0.5') ?>
                    <span>
                        <?php if ($cronWorking): ?>
                            Alarms also arrive while the app is closed, if notifications are allowed.
                        <?php else: ?>
                            Right now alarms ring only while the app is open.
                            <?php if (isAdmin()): ?>
                                <a href="<?= e(appUrl('admin/index.php#alarms')) ?>" class="font-semibold underline">Set up background alarms</a>
                            <?php else: ?>
                                The administrator has to turn on background alarms.
                            <?php endif; ?>
                        <?php endif; ?>
                    </span>
                </div>
                <p class="text-xs text-slate-500">A phone on silent, in battery saving mode, or without internet may delay or mute an alarm. Do not rely on it alone for critical medicines.</p>
            </section>
        </div>
    </main>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
