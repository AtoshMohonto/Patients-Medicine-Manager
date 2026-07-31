<?php
require_once __DIR__ . '/../../includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if ($name === '' || $email === '' || $password === '' || $confirmPassword === '') {
        $error = 'All fields are required.';
    } elseif ($password !== $confirmPassword) {
        $error = 'Passwords do not match.';
    } else {
        try {
            $pdo = getDbConnection();
            $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ?');
            $stmt->execute([$email]);
            if ($stmt->fetch()) {
                $error = 'An account with that email already exists.';
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $insert = $pdo->prepare('INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, ?)');
                $insert->execute([$name, $email, $hash, 'patient']);
                $userId = (int) $pdo->lastInsertId();
                $_SESSION['user_id'] = $userId;
                $_SESSION['name'] = $name;
                $_SESSION['role'] = 'patient';
                header('Location: ' . appBaseUrl() . '/modules/dashboard/index.php');
                exit;
            }
        } catch (Throwable $exception) {
            $error = 'Registration failed: ' . $exception->getMessage();
        }
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>
<main class="flex-1 flex items-center justify-center px-4 py-16">
    <div class="w-full max-w-md rounded-3xl border border-slate-200 bg-white p-8 card-sheen">
        <h1 class="text-2xl font-semibold text-slate-900">Create your account</h1>
        <p class="mt-2 text-sm text-slate-600">Start tracking medications and prescriptions for yourself or your family.</p>
        <?php if (!empty($error)): ?>
            <div class="mt-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
        <form class="mt-6 space-y-4" method="post" action="<?= appBaseUrl() ?>/modules/auth/register.php">
            <div>
                <label class="mb-1 block text-sm font-medium text-slate-700">Full name</label>
                <input type="text" name="name" class="w-full rounded-xl border border-slate-300 px-3 py-2" required>
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium text-slate-700">Email</label>
                <input type="email" name="email" class="w-full rounded-xl border border-slate-300 px-3 py-2" required>
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium text-slate-700">Password</label>
                <input type="password" name="password" class="w-full rounded-xl border border-slate-300 px-3 py-2" required>
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium text-slate-700">Confirm password</label>
                <input type="password" name="confirm_password" class="w-full rounded-xl border border-slate-300 px-3 py-2" required>
            </div>
            <button class="w-full rounded-full bg-teal-600 px-4 py-3 font-semibold text-white">Register</button>
        </form>
        <p class="mt-4 text-center text-sm text-slate-600">Already have an account? <a href="<?= appBaseUrl() ?>/modules/auth/login.php" class="font-semibold text-teal-700">Sign in</a></p>
    </div>
</main>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
