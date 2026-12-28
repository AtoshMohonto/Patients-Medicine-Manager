<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/login_guard.php';

requireAuth();

$pdo = getDbConnection();
$userId = (int) $_SESSION['user_id'];
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isAdmin()) {
    if (!verifyCsrf()) {
        $error = 'Your session expired. Please submit the form again.';
    } else {
        try {
            $stmt = $pdo->prepare('SELECT email, password_hash FROM users WHERE id = ? LIMIT 1');
            $stmt->execute([$userId]);
            $user = $stmt->fetch();
            $wait = loginGuardAttempt($pdo, (string) $user['email']);
            if ($wait > 0) {
                $error = loginGuardMessage($wait);
            } elseif (!password_verify((string) ($_POST['password'] ?? ''), (string) $user['password_hash'])) {
                $error = 'The password is not correct.';
            } else {
                loginGuardClear($pdo, (string) $user['email']);
                deleteUserAccount($pdo, $userId);
                logoutUser();
            }
        } catch (Throwable $exception) {
            $error = userSafeError($exception, 'Could not delete the account right now. Please try again.');
        }
    }
}

$pageTitle = 'Delete Account';
require_once __DIR__ . '/../../includes/header.php';
?>
<div class="flex-1 flex">
    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>
    <main class="flex-1 min-w-0 p-4 sm:p-6 lg:p-8 mobile-nav-spacer">
        <div class="max-w-md mx-auto space-y-5">
            <h1 class="text-2xl font-bold tracking-tight text-slate-900">Delete account</h1>
            <?php if ($error !== null): ?>
                <div class="flex items-start gap-2.5 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-700" role="alert">
                    <?= icon('alert-circle', 'w-4 h-4 shrink-0 mt-0.5') ?>
                    <span><?= e($error) ?></span>
                </div>
            <?php endif; ?>
            <section class="app-card rounded-3xl p-5 sm:p-6 space-y-4 text-sm text-slate-600">
                <?php if (isAdmin()): ?>
                    <p>An admin account cannot delete itself, so the site always keeps an admin. Another admin can delete it under User Management.</p>
                <?php else: ?>
                    <p>This permanently deletes your account, family profiles, medicines, prescriptions with their files, dose history, purchases, reminders, appointments, readings, shared links and test results. It cannot be undone.</p>
                    <p>Want to keep a copy? <a href="<?= e(appUrl('modules/data/index.php')) ?>" class="font-semibold text-teal-700 hover:underline">Download a full backup</a> first.</p>
                    <form method="post" action="<?= e(appUrl('modules/auth/delete_account.php')) ?>" class="space-y-4" data-confirm="Delete your account and everything in it forever?" data-confirm-title="Delete account">
                        <?= csrfField() ?>
                        <div>
                            <label for="del-password" class="mb-1.5 block text-sm font-medium text-slate-700">Your password</label>
                            <input id="del-password" type="password" name="password" autocomplete="current-password" class="app-input" required>
                        </div>
                        <button type="submit" class="w-full inline-flex items-center justify-center gap-2 min-h-[46px] rounded-xl bg-rose-600 px-4 text-sm font-semibold text-white hover:bg-rose-700 cursor-pointer"><?= icon('trash', 'w-4 h-4') ?> Delete my account</button>
                    </form>
                <?php endif; ?>
            </section>
        </div>
    </main>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
