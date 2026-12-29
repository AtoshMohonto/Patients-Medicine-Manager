<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/login_guard.php';
require_once __DIR__ . '/../../includes/data_reset.php';

requireAuth();

$pdo = getDbConnection();
$userId = (int) $_SESSION['user_id'];
$pageUrl = appUrl('modules/settings/reset.php');
$error = null;
$chosen = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $all = isset($_POST['all']);
    $posted = is_array($_POST['items'] ?? null) ? $_POST['items'] : [];
    $chosen = $all ? array_keys(RESET_ITEMS) : array_values(array_intersect(array_keys(RESET_ITEMS), array_filter($posted, 'is_string')));
    $password = $_POST['password'] ?? '';
    if (!verifyCsrf()) {
        $error = 'Your session expired. Please submit the form again.';
    } elseif (!$chosen) {
        $error = 'Choose what you want to reset.';
    } else {
        try {
            $stmt = $pdo->prepare('SELECT email, password_hash FROM users WHERE id = ? LIMIT 1');
            $stmt->execute([$userId]);
            $user = $stmt->fetch();
            $wait = loginGuardAttempt($pdo, (string) $user['email']);
            if ($wait > 0) {
                $error = loginGuardMessage($wait);
            } elseif (!is_string($password) || !password_verify($password, (string) $user['password_hash'])) {
                $error = 'The password is not correct.';
            } else {
                loginGuardClear($pdo, (string) $user['email']);
                resetUserData($pdo, $userId, $chosen);
                setFlash('success', $all ? 'Everything was cleared. You can add your medicines again.' : 'Done. What you chose was reset.');
                header('Location: ' . ($all ? appUrl('modules/dashboard/index.php') : $pageUrl));
                exit;
            }
        } catch (Throwable $exception) {
            $error = userSafeError($exception, 'Could not reset right now. Nothing was changed. Please try again.');
        }
    }
}

$counts = resetCounts($pdo, $userId);

$pageTitle = 'Reset data';
require_once __DIR__ . '/../../includes/header.php';
?>
<div class="flex-1 flex">
    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>
    <main class="flex-1 min-w-0 p-4 sm:p-6 lg:p-8 mobile-nav-spacer">
        <div class="max-w-xl mx-auto space-y-5">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">Reset data</h1>
                <p class="mt-0.5 text-sm text-slate-500">Clear everything or only some things, and enter them again. Your account and password stay.</p>
            </div>
            <?php if ($error !== null): ?>
                <div class="flex items-start gap-2.5 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-700" role="alert">
                    <?= icon('alert-circle', 'w-4 h-4 shrink-0 mt-0.5') ?>
                    <span><?= e($error) ?></span>
                </div>
            <?php endif; ?>

            <div class="app-card rounded-3xl p-5 sm:p-6 space-y-3">
                <p class="text-sm text-slate-700">A reset cannot be undone. With a backup you can bring your records back later.</p>
                <a href="<?= e(appUrl('modules/data/export.php?type=backup')) ?>" class="btn-secondary w-full"><?= icon('download', 'w-4 h-4') ?> <span>Download full backup</span></a>
                <p class="text-xs text-slate-500">Prescription photos and PDFs are not in the backup.</p>
            </div>

            <form id="reset-form" method="post" action="<?= e($pageUrl) ?>" class="space-y-5" data-confirm="Reset what you chose? This cannot be undone." data-confirm-title="Reset data" data-confirm-button="Yes, reset">
                <?= csrfField() ?>
                <label class="flex items-start gap-3 rounded-3xl border border-rose-200 bg-rose-50 p-5 cursor-pointer">
                    <input id="reset-all" type="checkbox" name="all" value="1" class="mt-0.5 h-5 w-5 shrink-0 accent-rose-600" <?= isset($_POST['all']) ? 'checked' : '' ?>>
                    <span class="min-w-0">
                        <span class="block text-base font-bold text-rose-700">Everything</span>
                        <span class="block mt-0.5 text-xs text-slate-700">Start again from the beginning, like a new account.</span>
                    </span>
                </label>

                <fieldset class="app-card rounded-3xl p-5 sm:p-6">
                    <legend class="sr-only">Or only some things</legend>
                    <p class="text-base font-bold text-slate-900 mb-1" aria-hidden="true">Or only some things</p>
                    <div class="divide-y divide-slate-100">
                        <?php foreach (RESET_ITEMS as $key => [$name, $hint, $iconName]): ?>
                            <label class="flex items-start gap-3 py-3 min-h-[48px] cursor-pointer">
                                <input type="checkbox" name="items[]" value="<?= e($key) ?>" class="mt-0.5 h-5 w-5 shrink-0 accent-teal-700" data-reset-item <?= in_array($key, $chosen, true) ? 'checked' : '' ?>>
                                <span class="mt-0.5 shrink-0 text-teal-700"><?= icon($iconName, 'w-5 h-5') ?></span>
                                <span class="min-w-0 flex-1">
                                    <span class="block text-sm font-semibold text-slate-900"><?= e($name) ?></span>
                                    <?php if ($hint !== ''): ?><span class="block mt-0.5 text-xs text-slate-500"><?= e($hint) ?></span><?php endif; ?>
                                </span>
                                <?php if ($counts[$key] !== null): ?>
                                    <span class="shrink-0 text-xs font-semibold text-slate-600 tabular-nums"><?= $counts[$key] === 0 ? 'Empty' : $counts[$key] . ($counts[$key] === 1 ? ' entry' : ' entries') ?></span>
                                <?php endif; ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </fieldset>

                <div class="app-card rounded-3xl p-5 sm:p-6 space-y-4">
                    <div>
                        <label for="reset-password" class="mb-1.5 block text-sm font-medium text-slate-700">Your password</label>
                        <input id="reset-password" type="password" name="password" autocomplete="current-password" class="app-input" required>
                    </div>
                    <button type="submit" class="w-full inline-flex items-center justify-center gap-2 min-h-[46px] rounded-xl bg-rose-600 px-4 text-sm font-semibold text-white hover:bg-rose-700 cursor-pointer"><?= icon('trash', 'w-4 h-4') ?> <span>Reset what I chose</span></button>
                </div>
            </form>
        </div>
    </main>
</div>

<script>
(function () {
  'use strict';
  var form = document.getElementById('reset-form');
  var all = document.getElementById('reset-all');
  var items = Array.prototype.slice.call(form.querySelectorAll('[data-reset-item]'));

  form.addEventListener('change', function (e) {
    if (e.target === all) {
      items.forEach(function (box) { box.checked = all.checked; });
    } else if (items.indexOf(e.target) !== -1) {
      // "Everything" is only on when the person ticked it, never as a sum of the others
      all.checked = false;
    }
  });

  // Runs before the confirmation window in app.js, which reads data-confirm
  form.addEventListener('submit', function (e) {
    var count = items.filter(function (box) { return box.checked; }).length;
    if (!all.checked && !count) {
      e.preventDefault();
      e.stopPropagation();
      window.mmToast('Choose what you want to reset.', 'error');
      return;
    }
    form.setAttribute('data-confirm', all.checked
      ? 'Delete everything and start again? This cannot be undone.'
      : 'Reset the ' + count + (count === 1 ? ' thing' : ' things') + ' you chose? This cannot be undone.');
  });
})();
</script>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
