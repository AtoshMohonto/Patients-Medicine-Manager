<?php
/** Opened from the "Forgot password" email. */
require_once __DIR__ . '/../../includes/auth.php';

header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');

$token = $_POST['token'] ?? $_GET['token'] ?? '';
$hash = is_string($token) ? hash('sha256', $token) : '';
$pdo = getDbConnection();
ensureCurrentSchema($pdo);

$stmt = $pdo->prepare('SELECT r.user_id FROM password_resets r JOIN users u ON u.id = r.user_id AND u.is_active = 1 WHERE r.token_hash = ? AND r.created_at > ?');
$stmt->execute([$hash, time() - 3600]);
$resetUserId = $stmt->fetchColumn();
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $resetUserId !== false) {
    $new = (string) ($_POST['new_password'] ?? '');
    if (!verifyCsrf()) {
        $error = 'Your session expired. Please submit the form again.';
    } elseif (strlen($new) < 8) {
        $error = 'The new password must be at least 8 characters long.';
    } elseif ($new !== (string) ($_POST['confirm_password'] ?? '')) {
        $error = 'The new passwords do not match.';
    } else {
        // Deleting the link first means it cannot be used twice, even at the same moment
        $used = $pdo->prepare('DELETE FROM password_resets WHERE token_hash = ?');
        $used->execute([$hash]);
        if ($used->rowCount() === 1) {
            // A changed password also ends every open session of this account
            $pdo->prepare('UPDATE users SET password_hash = ?, must_change_password = 0 WHERE id = ?')->execute([password_hash($new, PASSWORD_DEFAULT), $resetUserId]);
            $pdo->prepare('DELETE FROM password_resets WHERE user_id = ?')->execute([$resetUserId]);
            setFlash('success', 'Password changed. You can sign in now.');
            header('Location: ' . appUrl('modules/auth/login.php'));
            exit;
        }
        $resetUserId = false;
    }
}

$pageTitle = 'Choose a new password';
require_once __DIR__ . '/../../includes/header.php';
?>
<main class="flex-1 flex items-center justify-center px-4 py-10 sm:py-16">
    <div class="w-full max-w-md app-card rounded-3xl p-6 sm:p-8 space-y-5">
        <h1 class="text-xl font-bold tracking-tight text-slate-900">Choose a new password</h1>
        <?php if ($resetUserId === false): ?>
            <p class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700" role="alert">This link has expired or was already used.</p>
            <a href="<?= e(appUrl('modules/auth/forgot_password.php')) ?>" class="btn-primary w-full">Ask for a new link</a>
        <?php else: ?>
            <?php if ($error !== null): ?>
                <p class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700" role="alert"><?= e($error) ?></p>
            <?php endif; ?>
            <form class="space-y-4" method="post" action="<?= e(appUrl('modules/auth/reset_password.php')) ?>">
                <?= csrfField() ?>
                <input type="hidden" name="token" value="<?= e($token) ?>">
                <div>
                    <label for="rp-new" class="mb-1.5 block text-sm font-medium text-slate-700">New password</label>
                    <input id="rp-new" type="password" name="new_password" autocomplete="new-password" minlength="8" class="app-input" placeholder="Minimum 8 characters" required>
                </div>
                <div>
                    <label for="rp-confirm" class="mb-1.5 block text-sm font-medium text-slate-700">Repeat new password</label>
                    <input id="rp-confirm" type="password" name="confirm_password" autocomplete="new-password" minlength="8" class="app-input" required>
                </div>
                <button type="submit" class="btn-primary w-full"><?= icon('lock', 'w-4 h-4') ?> <span>Save new password</span></button>
            </form>
        <?php endif; ?>
    </div>
</main>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
