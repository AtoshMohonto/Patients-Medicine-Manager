<?php
/** Emails a link for choosing a new password. The answer never tells whether the address has an account. */
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/login_guard.php';
require_once __DIR__ . '/../../includes/mailer.php';

const RESET_VALID_SECONDS = 3600;
const RESET_MAX_MAILS = 3; // per account and hour

$error = null;
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && mailReady()) {
    $email = trim((string) ($_POST['email'] ?? ''));
    if (!verifyCsrf()) {
        $error = 'Your session expired. Please submit the form again.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } else {
        $pdo = getDbConnection();
        ensureCurrentSchema($pdo);
        if (loginGuardAttempt($pdo, 'reset:' . $email) > 0) {
            $error = 'Too many requests. Please try again in 15 minutes.';
        } else {
            setFlash('success', 'If this address has an account, an email with a link is on its way. Look in the spam folder too.');
            header('Location: ' . appUrl('modules/auth/login.php'));
            finishResponse();

            $pdo->prepare('DELETE FROM password_resets WHERE created_at < ?')->execute([time() - RESET_VALID_SECONDS]);
            $stmt = $pdo->prepare('SELECT u.id, u.email, u.language, (SELECT COUNT(*) FROM password_resets r WHERE r.user_id = u.id) AS sent FROM users u WHERE u.email = ? AND u.is_active = 1');
            $stmt->execute([$email]);
            $user = $stmt->fetch();
            if ($user && (int) $user['sent'] < RESET_MAX_MAILS) {
                $token = bin2hex(random_bytes(32));
                $pdo->prepare('INSERT INTO password_resets (token_hash, user_id, created_at) VALUES (?, ?, ?)')->execute([hash('sha256', $token), $user['id'], time()]);
                $t = static fn (string $text): string => translateText($text, (string) $user['language']);
                sendAppMail((string) $user['email'], $t('Choose a new password') . ' - ' . appShortName((string) $user['language']),
                    $t('Open this link to choose a new password. It works once, for 1 hour:') . "\r\n\r\n"
                    . siteUrl('modules/auth/reset_password.php?token=' . $token) . "\r\n\r\n"
                    . $t('If you did not ask for this, ignore this email. Your password stays the same.') . "\r\n");
            }
            exit;
        }
    }
}

$pageTitle = 'Forgot password';
require_once __DIR__ . '/../../includes/header.php';
?>
<main class="flex-1 flex items-center justify-center px-4 py-10 sm:py-16">
    <div class="w-full max-w-md app-card rounded-3xl p-6 sm:p-8 space-y-5">
        <h1 class="text-xl font-bold tracking-tight text-slate-900">Forgot password</h1>
        <?php if ($error !== null): ?>
            <div class="flex items-start gap-2.5 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700" role="alert">
                <span class="shrink-0 mt-0.5"><?= icon('alert-circle', 'w-4 h-4') ?></span>
                <span><?= e($error) ?></span>
            </div>
        <?php endif; ?>
        <?php if (mailReady()): ?>
            <p class="text-sm text-slate-600">Enter the email address of your account. We will send you a link for choosing a new password.</p>
            <form class="space-y-4" method="post" action="<?= e(appUrl('modules/auth/forgot_password.php')) ?>" novalidate>
                <?= csrfField() ?>
                <div>
                    <label for="fp-email" class="mb-1.5 block text-sm font-medium text-slate-700">Email address</label>
                    <input id="fp-email" type="email" name="email" value="<?= e($email) ?>" autocomplete="email" inputmode="email" class="app-input" placeholder="you@example.com" required>
                </div>
                <button type="submit" class="btn-primary w-full"><?= icon('mail', 'w-4 h-4') ?> <span>Send the link</span></button>
            </form>
        <?php else: ?>
            <p class="rounded-2xl bg-slate-50 border border-slate-200 px-4 py-3 text-sm text-slate-700">Please ask the administrator of this site to set a new password for you.</p>
            <?php if (APP_CONTACT_EMAIL !== ''): ?><p class="text-sm"><a href="mailto:<?= e(APP_CONTACT_EMAIL) ?>" class="font-semibold text-teal-700 underline"><?= e(APP_CONTACT_EMAIL) ?></a></p><?php endif; ?>
        <?php endif; ?>
        <p class="text-center text-sm"><a href="<?= e(appUrl('modules/auth/login.php')) ?>" class="inline-flex items-center min-h-[40px] font-semibold text-teal-700 hover:underline">Back to sign in</a></p>
    </div>
</main>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
