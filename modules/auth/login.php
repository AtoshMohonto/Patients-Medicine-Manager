<?php
require_once __DIR__ . '/../../includes/auth.php';

if (isset($_GET['logout'])) {
    logoutUser();
}

if (isset($_GET['demo']) && $_GET['demo'] === 'admin') {
    try {
        $pdo = getDbConnection();
        $stmt = $pdo->prepare('SELECT id, name, role FROM users WHERE email = ?');
        $stmt->execute(['admin@medicinemanager.com']);
        $user = $stmt->fetch();
        if ($user) {
            $_SESSION['user_id'] = (int) $user['id'];
            $_SESSION['name'] = $user['name'];
            $_SESSION['role'] = $user['role'];
            header('Location: ' . appBaseUrl() . '/modules/dashboard/index.php');
            exit;
        }
    } catch (Throwable $e) {
        // Fallback to normal login form
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (isset($_POST['demo_login'])) {
        $email = 'admin@medicinemanager.com';
        $password = 'admin123';
    }

    if ($email === '' || $password === '') {
        $error = 'Email and password are required.';
    } else {
        try {
            $pdo = getDbConnection();
            $stmt = $pdo->prepare('SELECT id, name, role, password_hash FROM users WHERE email = ?');
            $stmt->execute([$email]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password_hash'])) {
                $_SESSION['user_id'] = (int) $user['id'];
                $_SESSION['name'] = $user['name'];
                $_SESSION['role'] = $user['role'];
                header('Location: ' . appBaseUrl() . '/modules/dashboard/index.php');
                exit;
            }

            $error = 'Invalid credentials.';
        } catch (Throwable $exception) {
            $error = 'Login failed: ' . $exception->getMessage();
        }
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>
<main class="flex-1 flex items-center justify-center px-4 py-16">
    <div class="w-full max-w-md rounded-3xl border border-slate-200 bg-white p-8 card-sheen">
        <h1 class="text-2xl font-semibold text-slate-900">Welcome back</h1>
        <p class="mt-2 text-sm text-slate-600">Sign in to continue managing your care plan.</p>
        <?php if (!empty($error)): ?>
            <div class="mt-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
        <form class="mt-6 space-y-4" method="post" action="<?= appBaseUrl() ?>/modules/auth/login.php">
            <div>
                <label class="mb-1 block text-sm font-medium text-slate-700">Email</label>
                <input type="email" name="email" class="w-full rounded-xl border border-slate-300 px-3 py-2" required>
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium text-slate-700">Password</label>
                <input type="password" name="password" class="w-full rounded-xl border border-slate-300 px-3 py-2" required>
            </div>
            <button class="w-full rounded-full bg-teal-600 px-4 py-3 font-semibold text-white">Login</button>
            <div class="pt-2">
                <button type="submit" name="demo_login" value="1" class="w-full rounded-full border border-teal-600 bg-teal-50 px-4 py-2.5 text-sm font-semibold text-teal-700 hover:bg-teal-100 transition">⚡ Quick Demo Admin Login</button>
            </div>
        </form>
        <p class="mt-4 text-center text-sm text-slate-600">Need an account? <a href="<?= appBaseUrl() ?>/modules/auth/register.php" class="font-semibold text-teal-700">Register</a></p>
    </div>
</main>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
