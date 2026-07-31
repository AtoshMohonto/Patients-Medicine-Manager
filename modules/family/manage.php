<?php
require_once __DIR__ . '/../../includes/auth.php';
requireAuth();

$pdo = getDbConnection();
$userId = (int) $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $relationship = trim($_POST['relationship'] ?? '');
    $dateOfBirth = trim($_POST['date_of_birth'] ?? '');
    $notes = trim($_POST['notes'] ?? '');

    if ($name !== '' && $relationship !== '') {
        $stmt = $pdo->prepare('INSERT INTO family_members (user_id, name, relationship, date_of_birth, notes) VALUES (?, ?, ?, ?, ?)');
        $stmt->execute([$userId, $name, $relationship, $dateOfBirth ?: null, $notes]);
        $success = 'Family member added.';
    } else {
        $error = 'Name and relationship are required.';
    }
}

$stmt = $pdo->prepare('SELECT * FROM family_members WHERE user_id = ? ORDER BY created_at DESC');
$stmt->execute([$userId]);
$familyMembers = $stmt->fetchAll();

require_once __DIR__ . '/../../includes/header.php';
?>
<div class="flex-1 flex bg-slate-50">
    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>
    <main class="flex-1 p-6 lg:p-10">
        <div class="max-w-6xl mx-auto space-y-6">
            <section class="card-sheen rounded-3xl p-6">
                <h1 class="text-2xl font-semibold text-slate-900">Family hub</h1>
                <p class="mt-2 text-sm text-slate-600">Add family members so you can manage medicines and prescriptions for your loved ones in one place.</p>
                <?php if (!empty($success)): ?>
                    <div class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700"><?= htmlspecialchars($success) ?></div>
                <?php endif; ?>
                <?php if (!empty($error)): ?>
                    <div class="mt-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700"><?= htmlspecialchars($error) ?></div>
                <?php endif; ?>
                <form class="mt-6 grid gap-4 lg:grid-cols-2" method="post">
                    <div>
                        <label class="mb-1 block text-sm font-medium">Name</label>
                        <input type="text" name="name" class="w-full rounded-xl border border-slate-300 px-3 py-2" required>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Relationship</label>
                        <input type="text" name="relationship" class="w-full rounded-xl border border-slate-300 px-3 py-2" required>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Date of birth</label>
                        <input type="date" name="date_of_birth" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div class="lg:col-span-2">
                        <label class="mb-1 block text-sm font-medium">Notes</label>
                        <textarea name="notes" rows="4" class="w-full rounded-xl border border-slate-300 px-3 py-2"></textarea>
                    </div>
                    <div class="lg:col-span-2">
                        <button class="rounded-full bg-teal-600 px-6 py-3 font-semibold text-white">Add family member</button>
                    </div>
                </form>
            </section>

            <section class="card-sheen rounded-3xl p-6">
                <h2 class="text-xl font-semibold text-slate-900">Managed dependents</h2>
                <div class="mt-4 space-y-3">
                    <?php foreach ($familyMembers as $familyMember): ?>
                        <div class="rounded-2xl border border-slate-200 bg-white p-4">
                            <div class="flex flex-col gap-2 lg:flex-row lg:items-center lg:justify-between">
                                <div>
                                    <p class="font-semibold text-slate-800"><?= htmlspecialchars($familyMember['name']) ?></p>
                                    <p class="text-sm text-slate-600"><?= htmlspecialchars($familyMember['relationship']) ?></p>
                                </div>
                                <p class="text-sm text-slate-500">DOB: <?= htmlspecialchars($familyMember['date_of_birth'] ?: 'Not provided') ?></p>
                            </div>
                            <?php if (!empty($familyMember['notes'])): ?>
                                <p class="mt-3 text-sm text-slate-600"><?= htmlspecialchars($familyMember['notes']) ?></p>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
        </div>
    </main>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
