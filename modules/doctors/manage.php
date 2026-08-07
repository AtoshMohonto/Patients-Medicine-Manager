<?php
require_once __DIR__ . '/../../includes/auth.php';
requireAuth();

$pdo = getDbConnection();
$userId = (int) $_SESSION['user_id'];

$editDoctor = null;
$success = null;
$error = null;

if (isset($_GET['edit'])) {
    $editId = (int) $_GET['edit'];
    $stmt = $pdo->prepare('SELECT * FROM doctors WHERE id = ? AND user_id = ?');
    $stmt->execute([$editId, $userId]);
    $editDoctor = $stmt->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'create';

    if ($action === 'delete') {
        $deleteId = (int) ($_POST['doctor_id'] ?? 0);
        if ($deleteId > 0) {
            $stmt = $pdo->prepare('DELETE FROM doctors WHERE id = ? AND user_id = ?');
            $stmt->execute([$deleteId, $userId]);
            $success = 'Doctor deleted successfully.';
        }
    } elseif ($action === 'update') {
        $doctorId = (int) ($_POST['doctor_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $specialty = trim($_POST['specialty'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $notes = trim($_POST['notes'] ?? '');

        if ($doctorId > 0 && $name !== '') {
            $stmt = $pdo->prepare('UPDATE doctors SET name = ?, specialty = ?, phone = ?, email = ?, notes = ? WHERE id = ? AND user_id = ?');
            $stmt->execute([$name, $specialty ?: null, $phone ?: null, $email ?: null, $notes ?: null, $doctorId, $userId]);
            $success = 'Doctor updated successfully.';
            $editDoctor = null;
        } else {
            $error = 'Doctor name is required.';
        }
    } else {
        $name = trim($_POST['name'] ?? '');
        $specialty = trim($_POST['specialty'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $notes = trim($_POST['notes'] ?? '');

        if ($name !== '') {
            $stmt = $pdo->prepare('INSERT INTO doctors (user_id, name, specialty, phone, email, notes) VALUES (?, ?, ?, ?, ?, ?)');
            $stmt->execute([$userId, $name, $specialty ?: null, $phone ?: null, $email ?: null, $notes ?: null]);
            $success = 'Doctor added successfully.';
        } else {
            $error = 'Doctor name is required.';
        }
    }
}

$stmt = $pdo->prepare('SELECT * FROM doctors WHERE user_id = ? ORDER BY created_at DESC');
$stmt->execute([$userId]);
$doctors = $stmt->fetchAll();

require_once __DIR__ . '/../../includes/header.php';
?>
<div class="flex-1 flex bg-slate-50">
    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>
    <main class="flex-1 p-6 lg:p-10">
        <div class="max-w-6xl mx-auto space-y-6">
            <section class="card-sheen rounded-3xl p-6">
                <div class="flex items-center justify-between">
                    <div>
                        <h1 class="text-2xl font-semibold text-slate-900"><?= $editDoctor ? 'Edit Doctor' : 'Doctors Management' ?></h1>
                        <p class="mt-1 text-sm text-slate-600">Keep a list of your doctors so each prescription can be linked to the right professional.</p>
                    </div>
                    <?php if ($editDoctor): ?>
                        <a href="<?= appBaseUrl() ?>/modules/doctors/manage.php" class="rounded-full border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700">Cancel Edit</a>
                    <?php endif; ?>
                </div>

                <?php if (!empty($success)): ?>
                    <div class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700"><?= htmlspecialchars($success) ?></div>
                <?php endif; ?>
                <?php if (!empty($error)): ?>
                    <div class="mt-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700"><?= htmlspecialchars($error) ?></div>
                <?php endif; ?>

                <form class="mt-6 grid gap-4 lg:grid-cols-2" method="post" action="<?= appBaseUrl() ?>/modules/doctors/manage.php">
                    <?php if ($editDoctor): ?>
                        <input type="hidden" name="action" value="update">
                        <input type="hidden" name="doctor_id" value="<?= (int) $editDoctor['id'] ?>">
                    <?php else: ?>
                        <input type="hidden" name="action" value="create">
                    <?php endif; ?>

                    <div>
                        <label class="mb-1 block text-sm font-medium">Doctor name</label>
                        <input type="text" name="name" class="w-full rounded-xl border border-slate-300 px-3 py-2" value="<?= htmlspecialchars($editDoctor['name'] ?? '') ?>" required>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Specialty</label>
                        <input type="text" name="specialty" class="w-full rounded-xl border border-slate-300 px-3 py-2" value="<?= htmlspecialchars($editDoctor['specialty'] ?? '') ?>" placeholder="Cardiologist">
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Phone</label>
                        <input type="text" name="phone" class="w-full rounded-xl border border-slate-300 px-3 py-2" value="<?= htmlspecialchars($editDoctor['phone'] ?? '') ?>" placeholder="+880...">
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Email</label>
                        <input type="email" name="email" class="w-full rounded-xl border border-slate-300 px-3 py-2" value="<?= htmlspecialchars($editDoctor['email'] ?? '') ?>" placeholder="doctor@example.com">
                    </div>
                    <div class="lg:col-span-2">
                        <label class="mb-1 block text-sm font-medium">Notes</label>
                        <textarea name="notes" rows="3" class="w-full rounded-xl border border-slate-300 px-3 py-2"><?= htmlspecialchars($editDoctor['notes'] ?? '') ?></textarea>
                    </div>
                    <div class="lg:col-span-2">
                        <button class="rounded-full bg-teal-600 px-6 py-3 font-semibold text-white"><?= $editDoctor ? 'Update Doctor' : 'Add Doctor' ?></button>
                    </div>
                </form>
            </section>

            <section class="card-sheen rounded-3xl p-6">
                <h2 class="text-xl font-semibold text-slate-900">Saved doctors</h2>
                <?php if (empty($doctors)): ?>
                    <p class="mt-4 text-sm text-slate-500">No doctors saved yet.</p>
                <?php else: ?>
                    <div class="mt-4 space-y-3">
                        <?php foreach ($doctors as $doctor): ?>
                            <div class="rounded-2xl border border-slate-200 bg-white p-4">
                                <div class="flex flex-col gap-2 lg:flex-row lg:items-center lg:justify-between">
                                    <div>
                                        <p class="font-semibold text-slate-800"><?= htmlspecialchars($doctor['name']) ?></p>
                                        <p class="text-sm text-slate-600"><?= htmlspecialchars($doctor['specialty'] ?: 'Specialty not provided') ?></p>
                                    </div>
                                    <div class="flex flex-col gap-1 lg:items-end text-sm text-slate-500">
                                        <p><?= htmlspecialchars($doctor['phone'] ?: 'Phone not provided') ?></p>
                                        <p><?= htmlspecialchars($doctor['email'] ?: 'Email not provided') ?></p>
                                    </div>
                                </div>
                                <?php if (!empty($doctor['notes'])): ?>
                                    <p class="mt-3 text-sm text-slate-600 bg-slate-50 rounded-xl p-3"><?= htmlspecialchars($doctor['notes']) ?></p>
                                <?php endif; ?>
                                <div class="mt-4 flex gap-2 border-t border-slate-100 pt-3">
                                    <a href="<?= appBaseUrl() ?>/modules/doctors/manage.php?edit=<?= (int) $doctor['id'] ?>" class="rounded-full border border-slate-300 px-3 py-1.5 text-xs font-semibold text-slate-700">Edit</a>
                                    <form method="post" action="<?= appBaseUrl() ?>/modules/doctors/manage.php" onsubmit="return confirm('Are you sure you want to delete this doctor?');">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="doctor_id" value="<?= (int) $doctor['id'] ?>">
                                        <button type="submit" class="rounded-full border border-red-200 px-3 py-1.5 text-xs font-semibold text-red-600 hover:bg-red-50">Delete</button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        </div>
    </main>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>