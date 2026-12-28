<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/login_guard.php';

requireAuth();

$pdo = getDbConnection();
$userId = (int) $_SESSION['user_id'];
$mustChange = !empty($_SESSION['must_change_password']);
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $current = (string) ($_POST['current_password'] ?? '');
    $new = (string) ($_POST['new_password'] ?? '');
    $confirm = (string) ($_POST['confirm_password'] ?? '');

    if (!verifyCsrf()) {
        $error = 'Your session expired. Please submit the form again.';
    } elseif ($current === '' || $new === '' || $confirm === '') {
        $error = 'Please complete all fields.';
    } elseif (strlen($new) < 8) {
        $error = 'The new password must be at least 8 characters long.';
    } elseif ($new !== $confirm) {
        $error = 'The new passwords do not match.';
    } elseif ($new === $current) {
        $error = 'Please choose a password different from the current one.';
    } else {
        try {
            $stmt = $pdo->prepare('SELECT email, password_hash FROM users WHERE id = ? LIMIT 1');
            $stmt->execute([$userId]);
            $user = $stmt->fetch();

            $wait = loginGuardAttempt($pdo, (string) $user['email']);
            if ($wait > 0) {
                $error = loginGuardMessage($wait);
            } elseif (!password_verify($current, (string) $user['password_hash'])) {
                $error = 'The current password is not correct.';
            } else {
                $hash = password_hash($new, PASSWORD_DEFAULT);
                $pdo->prepare('UPDATE users SET password_hash = ?, must_change_password = 0 WHERE id = ?')->execute([$hash, $userId]);
                loginGuardClear($pdo, (string) $user['email']);
                session_regenerate_id(true);
                // Keeps this device signed in; every other session no longer matches
                $_SESSION['password_mark'] = passwordMark($hash);
                unset($_SESSION['must_change_password']);
                setFlash('success', 'Password changed. Other devices have been signed out.');
                header('Location: ' . appUrl('modules/dashboard/index.php'));
                exit;
            }
        } catch (Throwable $exception) {
            $error = userSafeError($exception, 'Could not change the password right now. Please try again.');
        }
    }
}

$pageTitle = 'Change Password';
require_once __DIR__ . '/../../includes/header.php';
?>
<div class="flex-1 flex">
    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>
    <main class="flex-1 min-w-0 p-4 sm:p-6 lg:p-8 mobile-nav-spacer">
        <div class="max-w-md mx-auto space-y-5">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">Change password</h1>
                <p class="mt-0.5 text-sm text-slate-500">This signs you out on all other devices.</p>
            </div>

            <?php if ($mustChange && $error === null): ?>
                <div class="flex items-start gap-2.5 rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-900" role="alert">
                    <?= icon('alert-triangle', 'w-4 h-4 shrink-0 mt-0.5') ?>
                    <span>This account has a temporary or default password. Choose your own to continue.</span>
                </div>
            <?php endif; ?>
            <?php if ($error !== null): ?>
                <div class="flex items-start gap-2.5 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-700" role="alert">
                    <?= icon('alert-circle', 'w-4 h-4 shrink-0 mt-0.5') ?>
                    <span><?= e($error) ?></span>
                </div>
            <?php endif; ?>

            <form method="post" action="<?= e(appUrl('modules/auth/change_password.php')) ?>" class="app-card rounded-3xl p-5 sm:p-6 space-y-4">
                <?= csrfField() ?>
                <div>
                    <label for="cp-current" class="mb-1.5 block text-sm font-medium text-slate-700">Current password</label>
                    <input id="cp-current" type="password" name="current_password" autocomplete="current-password" class="app-input" required>
                </div>
                <div>
                    <label for="cp-new" class="mb-1.5 block text-sm font-medium text-slate-700">New password</label>
                    <input id="cp-new" type="password" name="new_password" autocomplete="new-password" minlength="8" class="app-input" placeholder="Minimum 8 characters" required>
                </div>
                <div>
                    <label for="cp-confirm" class="mb-1.5 block text-sm font-medium text-slate-700">Repeat new password</label>
                    <input id="cp-confirm" type="password" name="confirm_password" autocomplete="new-password" minlength="8" class="app-input" required>
                </div>
                <button type="submit" class="btn-primary w-full">
                    <?= icon('lock', 'w-4 h-4') ?>
                    <span>Change password</span>
                </button>
            </form>

            <?php if (!$mustChange && !isAdmin()): ?>
                <p class="text-center text-sm"><a href="<?= e(appUrl('modules/auth/delete_account.php')) ?>" class="inline-flex items-center min-h-[40px] font-semibold text-rose-600 hover:underline">Delete my account</a></p>
            <?php endif; ?>
        </div>
    </main>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
