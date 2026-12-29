<?php
require_once __DIR__ . '/../../includes/auth.php';

if (isAuthenticated()) {
    header('Location: ' . appUrl('modules/dashboard/index.php'));
    exit;
}

$pdo = getDbConnection();
ensureCurrentSchema($pdo);
$hasUsers = $pdo->query('SELECT 1 FROM users LIMIT 1')->fetchColumn() !== false;
// The admin can close sign-up; the first account of a new installation is always allowed
$closed = $hasUsers && appSetting($pdo, 'registration_open', '1') !== '1';

$error = null;
$name = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim((string) ($_POST['name'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

    if (!verifyCsrf()) {
        $error = 'Your session expired. Please submit the form again.';
    } elseif ($closed) {
        $error = 'New sign-ups are closed.';
    } elseif ($name === '' || $email === '' || $password === '' || $confirmPassword === '') {
        $error = 'Please complete all required fields.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif (strlen($password) < 8) {
        $error = 'Password must be at least 8 characters long.';
    } elseif ($password !== $confirmPassword) {
        $error = 'Passwords do not match.';
    } else {
        try {
            $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
            $stmt->execute([$email]);
            if ($stmt->fetch()) {
                $error = 'An account with that email address already exists.';
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                // The very first account on a fresh installation becomes the admin.
                $role = $hasUsers ? 'patient' : 'admin';
                $insert = $pdo->prepare('INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, ?)');
                $insert->execute([$name, $email, $hash, $role]);
                session_regenerate_id(true);
                $_SESSION['user_id'] = (int) $pdo->lastInsertId();
                $_SESSION['password_mark'] = passwordMark($hash);
                $_SESSION['name'] = $name;
                $_SESSION['role'] = $role;
                setFlash('success', $role === 'admin' ? 'Your admin account is ready.' : 'Your account is ready.');
                syncLanguage($pdo, (int) $_SESSION['user_id'], 'en');
                // An invitation to family alerts leads back there
                $target = (string) ($_SESSION['after_login'] ?? '');
                unset($_SESSION['after_login']);
                header('Location: ' . appUrl($target !== '' && !str_starts_with($target, 'admin/') ? $target : 'modules/dashboard/index.php'));
                exit;
            }
        } catch (Throwable $exception) {
            $error = userSafeError($exception, 'Could not create your account right now. Please try again.');
        }
    }
}

$pageTitle = 'Create a Free Account';
$pageDescription = 'Create a free account to track medicines, doses, stock and prescriptions for yourself and your family.';
$pagePath = 'modules/auth/register.php';
require_once __DIR__ . '/../../includes/header.php';
?>
<main class="flex-1 flex items-center justify-center px-4 py-10 sm:py-16">
    <div class="w-full max-w-md app-card rounded-3xl p-6 sm:p-8">
        <div class="flex items-center gap-3 mb-6">
            <img src="<?= e(appUrl('assets/icons/icon-192.png')) ?>" alt="<?= e(appShortName()) ?>" class="h-11 w-11 rounded-2xl shadow-sm">
            <div>
                <h1 class="text-xl font-bold tracking-tight text-slate-900">Create account</h1>
                <p class="text-sm text-slate-500">Organize medicines for yourself or family</p>
            </div>
        </div>

        <?php if ($error !== null): ?>
            <div class="mb-5 flex items-start gap-2.5 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700" role="alert">
                <span class="shrink-0 mt-0.5"><?= icon('alert-circle', 'w-4 h-4') ?></span>
                <span><?= e($error) ?></span>
            </div>
        <?php endif; ?>

        <?php if ($closed): ?>
            <p class="rounded-2xl bg-slate-50 border border-slate-200 px-4 py-3 text-sm text-slate-700">New sign-ups are closed. Ask the administrator to create an account for you.</p>
        <?php else: ?>
        <form class="space-y-4" method="post" action="<?= e(appUrl('modules/auth/register.php')) ?>" novalidate>
            <?= csrfField() ?>
            <div>
                <label for="reg-name" class="mb-1.5 block text-sm font-medium text-slate-700">Full name</label>
                <input id="reg-name" type="text" name="name" maxlength="100" value="<?= e($name) ?>" autocomplete="name" class="app-input" placeholder="Your full name" required>
            </div>
            <div>
                <label for="reg-email" class="mb-1.5 block text-sm font-medium text-slate-700">Email address</label>
                <input id="reg-email" type="email" name="email" maxlength="150" value="<?= e($email) ?>" autocomplete="email" inputmode="email" class="app-input" placeholder="you@example.com" required>
            </div>
            <div>
                <label for="reg-password" class="mb-1.5 block text-sm font-medium text-slate-700">Password</label>
                <input id="reg-password" type="password" name="password" autocomplete="new-password" class="app-input" placeholder="Minimum 8 characters" required>
            </div>
            <div>
                <label for="reg-confirm" class="mb-1.5 block text-sm font-medium text-slate-700">Confirm password</label>
                <input id="reg-confirm" type="password" name="confirm_password" autocomplete="new-password" class="app-input" placeholder="Repeat password" required>
            </div>
            <button type="submit" class="btn-primary w-full mt-2">
                <span>Create account</span>
                <?= icon('arrow-right', 'w-4 h-4') ?>
            </button>
            <p class="text-xs text-slate-500 text-center">
                By creating an account you accept the <a href="<?= e(appUrl('terms.php')) ?>" class="font-semibold text-teal-700 underline">Terms</a>
                and agree that the health information you enter is stored as described in the <a href="<?= e(appUrl('privacy.php')) ?>" class="font-semibold text-teal-700 underline">Privacy Policy</a>.
            </p>
        </form>
        <?php endif; ?>

        <p class="mt-6 text-center text-sm text-slate-600">
            Already have an account?
            <a href="<?= e(appUrl('modules/auth/login.php')) ?>" class="font-semibold text-teal-700 hover:underline">Sign in</a>
        </p>
    </div>
</main>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
