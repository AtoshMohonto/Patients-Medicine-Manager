<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/login_guard.php';

if (isset($_GET['logout'])) {
    logoutUser();
}

// "Admin login" on the home page. Same form and checks; an admin lands on the admin dashboard.
$adminLogin = isset($_GET['admin']);

if (isAuthenticated()) {
    header('Location: ' . appUrl($adminLogin && isAdmin() ? 'admin/index.php' : 'modules/dashboard/index.php'));
    exit;
}

if ($adminLogin) {
    $_SESSION['after_login'] = 'admin/index.php';
} elseif ($_SERVER['REQUEST_METHOD'] === 'GET' && str_starts_with((string) ($_SESSION['after_login'] ?? ''), 'admin/')) {
    unset($_SESSION['after_login']);
}

$error = null;
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if (!verifyCsrf()) {
        $error = 'Your session expired. Please try signing in again.';
    } elseif ($email === '' || $password === '') {
        $error = 'Please enter both your email address and password.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } else {
        try {
            $pdo = getDbConnection();
            ensureCurrentSchema($pdo);
            $stmt = $pdo->prepare('SELECT id, name, role, password_hash, is_active, language FROM users WHERE email = ? LIMIT 1');
            $stmt->execute([$email]);
            $user = $stmt->fetch();
            $wait = loginGuardAttempt($pdo, $email);

            $correct = $wait === 0 && $user && password_verify($password, (string) $user['password_hash']);
            if ($correct && (int) $user['is_active'] === 1) {
                loginGuardClear($pdo, $email);
                session_regenerate_id(true);
                $_SESSION['password_mark'] = passwordMark((string) $user['password_hash']);
                // The default admin password is written in the source code, so it must not stay on a live site
                if (isProduction() && $password === 'admin123') {
                    $_SESSION['must_change_password'] = true;
                }
                $_SESSION['user_id'] = (int) $user['id'];
                $_SESSION['name'] = (string) $user['name'];
                $_SESSION['role'] = (string) $user['role'];
                $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([(int) $user['id']]);
                syncLanguage($pdo, (int) $user['id'], (string) $user['language']);
                $target = (string) ($_SESSION['after_login'] ?? '');
                if (str_starts_with($target, 'admin/') && !isAdmin()) {
                    $target = '';
                }
                unset($_SESSION['after_login']);
                header('Location: ' . appUrl($target ?: 'modules/dashboard/index.php'));
                exit;
            }

            if ($correct) {
                $error = 'This account has been blocked. Please contact the administrator.';
            } else {
                $error = $wait > 0 ? loginGuardMessage($wait) : 'Incorrect email address or password.';
            }
        } catch (Throwable $exception) {
            $error = userSafeError($exception, 'Sign in is temporarily unavailable. Please try again.');
        }
    }
}

$pageTitle = $adminLogin ? 'Admin login' : 'Sign in';
require_once __DIR__ . '/../../includes/header.php';
?>
<main class="flex-1 flex items-center justify-center px-4 py-10 sm:py-16">
    <div class="w-full max-w-md app-card rounded-3xl p-6 sm:p-8">
        <div class="flex items-center gap-3 mb-6">
            <img src="<?= e(appUrl('assets/icons/icon-192.png')) ?>" alt="<?= e(appShortName()) ?>" class="h-11 w-11 rounded-2xl shadow-sm">
            <div>
                <h1 class="text-xl font-bold tracking-tight text-slate-900"><?= $adminLogin ? 'Admin login' : 'Sign in' ?></h1>
                <p class="text-sm text-slate-500"><?= $adminLogin ? 'For the person who runs this site' : 'Continue to your care schedule' ?></p>
            </div>
        </div>

        <?php if ($error !== null): ?>
            <div class="mb-5 flex items-start gap-2.5 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700" role="alert">
                <span class="shrink-0 mt-0.5"><?= icon('alert-circle', 'w-4 h-4') ?></span>
                <span><?= e($error) ?></span>
            </div>
        <?php endif; ?>

        <form class="space-y-4" method="post" action="<?= e(appUrl('modules/auth/login.php' . ($adminLogin ? '?admin=1' : ''))) ?>" novalidate>
            <?= csrfField() ?>
            <div>
                <label for="login-email" class="mb-1.5 block text-sm font-medium text-slate-700">Email address</label>
                <input id="login-email" type="email" name="email" value="<?= e($email) ?>" autocomplete="email" inputmode="email" class="app-input" placeholder="you@example.com" required>
            </div>
            <div>
                <label for="login-password" class="mb-1.5 block text-sm font-medium text-slate-700">Password</label>
                <input id="login-password" type="password" name="password" autocomplete="current-password" class="app-input" placeholder="Enter your password" required>
                <a href="<?= e(appUrl('modules/auth/forgot_password.php')) ?>" class="mt-1 inline-flex items-center min-h-[36px] text-sm font-semibold text-teal-700 hover:underline">Forgot password?</a>
            </div>
            <button type="submit" class="btn-primary w-full mt-2">
                <span>Sign in</span>
                <?= icon('arrow-right', 'w-4 h-4') ?>
            </button>
        </form>

        <p class="mt-6 text-center text-sm text-slate-600">
            <?php if ($adminLogin): ?>
                <a href="<?= e(appUrl('modules/auth/login.php')) ?>" class="font-semibold text-teal-700 hover:underline">Not an admin? Sign in here</a>
            <?php else: ?>
                New here?
                <a href="<?= e(appUrl('modules/auth/register.php')) ?>" class="font-semibold text-teal-700 hover:underline">Create an account</a>
            <?php endif; ?>
        </p>
    </div>
</main>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
