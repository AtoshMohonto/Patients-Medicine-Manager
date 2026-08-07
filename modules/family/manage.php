<?php
require_once __DIR__ . '/../../includes/auth.php';
requireAuth();

$pdo = getDbConnection();
$userId = (int) $_SESSION['user_id'];

$editMember = null;
$success = null;
$error = null;

if (isset($_GET['edit'])) {
    $editId = (int) $_GET['edit'];
    $stmt = $pdo->prepare('SELECT * FROM family_members WHERE id = ? AND user_id = ?');
    $stmt->execute([$editId, $userId]);
    $editMember = $stmt->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'create';

    if ($action === 'delete') {
        $deleteId = (int) ($_POST['member_id'] ?? 0);
        if ($deleteId > 0) {
            $stmt = $pdo->prepare('DELETE FROM family_members WHERE id = ? AND user_id = ?');
            $stmt->execute([$deleteId, $userId]);
            $success = 'Family member deleted.';
        }
    } elseif ($action === 'update') {
        $memberId = (int) ($_POST['member_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $relationship = trim($_POST['relationship'] ?? '');
        $dateOfBirth = trim($_POST['date_of_birth'] ?? '');
        $notes = trim($_POST['notes'] ?? '');

        if ($memberId > 0 && $name !== '' && $relationship !== '') {
            $stmt = $pdo->prepare('UPDATE family_members SET name = ?, relationship = ?, date_of_birth = ?, notes = ? WHERE id = ? AND user_id = ?');
            $stmt->execute([$name, $relationship, $dateOfBirth ?: null, $notes ?: null, $memberId, $userId]);
            $success = 'Family member updated.';
            $editMember = null;
        } else {
            $error = 'Name and relationship are required.';
        }
    } else {
        $name = trim($_POST['name'] ?? '');
        $relationship = trim($_POST['relationship'] ?? '');
        $dateOfBirth = trim($_POST['date_of_birth'] ?? '');
        $notes = trim($_POST['notes'] ?? '');

        if ($name !== '' && $relationship !== '') {
            $stmt = $pdo->prepare('INSERT INTO family_members (user_id, name, relationship, date_of_birth, notes) VALUES (?, ?, ?, ?, ?)');
            $stmt->execute([$userId, $name, $relationship, $dateOfBirth ?: null, $notes ?: null]);
            $success = 'Family member added.';
        } else {
            $error = 'Name and relationship are required.';
        }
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
                <div class="flex items-center justify-between">
                    <div>
                        <h1 class="text-2xl font-semibold text-slate-900"><?= $editMember ? 'Edit Family Member' : 'Family Hub' ?></h1>
                        <p class="mt-1 text-sm text-slate-600">Add family members so you can manage medicines and prescriptions for your loved ones in one place.</p>
                    </div>
                    <?php if ($editMember): ?>
                        <a href="<?= appBaseUrl() ?>/modules/family/manage.php" class="rounded-full border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700">Cancel Edit</a>
                    <?php endif; ?>
                </div>

                <?php if (!empty($success)): ?>
                    <div class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700"><?= htmlspecialchars($success) ?></div>
                <?php endif; ?>
                <?php if (!empty($error)): ?>
                    <div class="mt-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700"><?= htmlspecialchars($error) ?></div>
                <?php endif; ?>

                <form class="mt-6 grid gap-4 lg:grid-cols-2" method="post" action="<?= appBaseUrl() ?>/modules/family/manage.php">
                    <?php if ($editMember): ?>
                        <input type="hidden" name="action" value="update">
                        <input type="hidden" name="member_id" value="<?= (int) $editMember['id'] ?>">
                    <?php else: ?>
                        <input type="hidden" name="action" value="create">
                    <?php endif; ?>

                    <div>
                        <label class="mb-1 block text-sm font-medium">Name</label>
                        <input type="text" name="name" class="w-full rounded-xl border border-slate-300 px-3 py-2" value="<?= htmlspecialchars($editMember['name'] ?? '') ?>" required>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Relationship</label>
                        <input type="text" name="relationship" class="w-full rounded-xl border border-slate-300 px-3 py-2" value="<?= htmlspecialchars($editMember['relationship'] ?? '') ?>" required placeholder="e.g. Spouse, Child, Parent">
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Date of birth</label>
                        <input type="date" name="date_of_birth" class="w-full rounded-xl border border-slate-300 px-3 py-2" value="<?= htmlspecialchars($editMember['date_of_birth'] ?? '') ?>">
                    </div>
                    <div class="lg:col-span-2">
                        <label class="mb-1 block text-sm font-medium">Notes</label>
                        <textarea name="notes" rows="3" class="w-full rounded-xl border border-slate-300 px-3 py-2"><?= htmlspecialchars($editMember['notes'] ?? '') ?></textarea>
                    </div>
                    <div class="lg:col-span-2">
                        <button class="rounded-full bg-teal-600 px-6 py-3 font-semibold text-white"><?= $editMember ? 'Update Family Member' : 'Add Family Member' ?></button>
                    </div>
                </form>
            </section>

            <section class="card-sheen rounded-3xl p-6">
                <h2 class="text-xl font-semibold text-slate-900">Managed dependents</h2>
                <?php if (empty($familyMembers)): ?>
                    <p class="mt-4 text-sm text-slate-500">No family members added yet.</p>
                <?php else: ?>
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
                                    <p class="mt-3 text-sm text-slate-600 bg-slate-50 rounded-xl p-3"><?= htmlspecialchars($familyMember['notes']) ?></p>
                                <?php endif; ?>
                                <div class="mt-4 flex gap-2 border-t border-slate-100 pt-3">
                                    <a href="<?= appBaseUrl() ?>/modules/family/manage.php?edit=<?= (int) $familyMember['id'] ?>" class="rounded-full border border-slate-300 px-3 py-1.5 text-xs font-semibold text-slate-700">Edit</a>
                                    <form method="post" action="<?= appBaseUrl() ?>/modules/family/manage.php" onsubmit="return confirm('Are you sure you want to delete this family member?');">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="member_id" value="<?= (int) $familyMember['id'] ?>">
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
