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
    $stmt = $pdo->prepare('SELECT * FROM family_members WHERE id = ? AND user_id = ? LIMIT 1');
    $stmt->execute([$editId, $userId]);
    $editMember = $stmt->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf()) {
        $error = 'Your session expired. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? 'create');

        if ($action === 'delete') {
            $deleteId = (int) ($_POST['member_id'] ?? 0);
            if ($deleteId > 0) {
                $files = prescriptionFiles($pdo, 'family_member_id = ? AND user_id = ?', [$deleteId, $userId]);
                $stmt = $pdo->prepare('DELETE FROM family_members WHERE id = ? AND user_id = ?');
                $stmt->execute([$deleteId, $userId]);
                deleteUploadedFiles($files);
                $success = 'Family member removed.';
            }
        } elseif ($action === 'update') {
            $memberId = (int) ($_POST['member_id'] ?? 0);
            $name = trim((string) ($_POST['name'] ?? ''));
            $relationship = trim((string) ($_POST['relationship'] ?? ''));
            $dateOfBirth = trim((string) ($_POST['date_of_birth'] ?? ''));
            $notes = trim((string) ($_POST['notes'] ?? ''));

            if ($memberId > 0 && $name !== '' && $relationship !== '') {
                $stmt = $pdo->prepare('UPDATE family_members SET name = ?, relationship = ?, date_of_birth = ?, notes = ? WHERE id = ? AND user_id = ?');
                $stmt->execute([$name, $relationship, validDate($dateOfBirth), $notes !== '' ? $notes : null, $memberId, $userId]);
                setFlash('success', 'Profile updated.');
                header('Location: ' . appUrl('modules/family/manage.php'));
                exit;
            }
            $error = 'Name and relationship are required.';
        } else {
            $name = trim((string) ($_POST['name'] ?? ''));
            $relationship = trim((string) ($_POST['relationship'] ?? ''));
            $dateOfBirth = trim((string) ($_POST['date_of_birth'] ?? ''));
            $notes = trim((string) ($_POST['notes'] ?? ''));

            if ($name !== '' && $relationship !== '') {
                $stmt = $pdo->prepare('INSERT INTO family_members (user_id, name, relationship, date_of_birth, notes) VALUES (?, ?, ?, ?, ?)');
                $stmt->execute([$userId, $name, $relationship, validDate($dateOfBirth), $notes !== '' ? $notes : null]);
                setFlash('success', 'Family member added.');
                header('Location: ' . appUrl('modules/family/manage.php'));
                exit;
            }
            $error = 'Name and relationship are required.';
        }
    }
}

$stmt = $pdo->prepare('SELECT * FROM family_members WHERE user_id = ? ORDER BY created_at DESC');
$stmt->execute([$userId]);
$familyMembers = $stmt->fetchAll();

$pageTitle = 'Family Hub';
require_once __DIR__ . '/../../includes/header.php';
?>
<div class="flex-1 flex">
    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>
    <main class="flex-1 min-w-0 p-4 sm:p-6 lg:p-8 mobile-nav-spacer">
        <div class="max-w-5xl mx-auto space-y-5 sm:space-y-6">

            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-slate-900">Family Hub</h1>
                    <p class="mt-0.5 text-sm text-slate-500">Manage schedules and prescriptions for dependents.</p>
                </div>
                <?php if (!$editMember): ?>
                    <button type="button" data-open-modal="family-form-modal" class="btn-primary sm:shrink-0">
                        <?= icon('plus', 'w-4 h-4') ?>
                        <span>Add Member</span>
                    </button>
                <?php else: ?>
                    <a href="<?= e(appUrl('modules/family/manage.php')) ?>" class="btn-secondary sm:shrink-0">Cancel edit</a>
                <?php endif; ?>
            </div>

            <?php if ($success !== null): ?>
                <div class="flex items-center gap-2.5 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">
                    <?= icon('check-circle', 'w-4 h-4 shrink-0') ?>
                    <span><?= e($success) ?></span>
                </div>
            <?php endif; ?>
            <?php if ($error !== null): ?>
                <div class="flex items-center gap-2.5 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-700" role="alert">
                    <?= icon('alert-circle', 'w-4 h-4 shrink-0') ?>
                    <span><?= e($error) ?></span>
                </div>
            <?php endif; ?>

            <?php if ($editMember): ?>
                <section class="app-card rounded-3xl p-5 sm:p-6">
                    <h2 class="text-base font-bold text-slate-900 mb-4">Edit family member</h2>
                    <form class="grid gap-4 sm:grid-cols-2" method="post" action="<?= e(appUrl('modules/family/manage.php')) ?>">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="update">
                        <input type="hidden" name="member_id" value="<?= (int) $editMember['id'] ?>">
                        <div>
                            <label class="mb-1.5 block text-sm font-medium text-slate-700">Name</label>
                            <input type="text" name="name" maxlength="100" class="app-input" value="<?= e($editMember['name']) ?>" required>
                        </div>
                        <div>
                            <label class="mb-1.5 block text-sm font-medium text-slate-700">Relationship</label>
                            <input type="text" name="relationship" maxlength="50" class="app-input" value="<?= e($editMember['relationship']) ?>" required>
                        </div>
                        <div>
                            <label class="mb-1.5 block text-sm font-medium text-slate-700">Date of birth</label>
                            <input type="date" name="date_of_birth" class="app-input" value="<?= e($editMember['date_of_birth']) ?>">
                        </div>
                        <div class="sm:col-span-2">
                            <label class="mb-1.5 block text-sm font-medium text-slate-700">Notes</label>
                            <textarea name="notes" rows="2" class="app-input"><?= e($editMember['notes']) ?></textarea>
                        </div>
                        <div class="sm:col-span-2 flex gap-2.5">
                            <a href="<?= e(appUrl('modules/family/manage.php')) ?>" class="btn-secondary">Cancel</a>
                            <button type="submit" class="btn-primary flex-1 sm:flex-none sm:px-8">Save changes</button>
                        </div>
                    </form>
                </section>
            <?php endif; ?>

            <section class="app-card rounded-3xl p-4 sm:p-6">
                <?php if (empty($familyMembers)): ?>
                    <div class="py-10 text-center">
                        <span class="inline-flex h-12 w-12 items-center justify-center rounded-2xl bg-indigo-50 text-indigo-700">
                            <?= icon('users', 'w-6 h-6') ?>
                        </span>
                        <h2 class="mt-4 text-base font-bold text-slate-900">No family profiles yet</h2>
                        <p class="mt-1 text-sm text-slate-500">Add a spouse, parent, or child to separate their medications.</p>
                        <button type="button" data-open-modal="family-form-modal" class="btn-primary mt-5">
                            <?= icon('plus', 'w-4 h-4') ?>
                            <span>Add Member</span>
                        </button>
                    </div>
                <?php else: ?>
                    <div class="grid gap-3.5 sm:grid-cols-2">
                        <?php foreach ($familyMembers as $fm): ?>
                            <article class="rounded-2xl border border-slate-200/90 bg-slate-50/40 p-4 flex flex-col">
                                <div class="flex items-start gap-3">
                                    <span class="inline-flex h-11 w-11 items-center justify-center rounded-full bg-teal-50 border border-teal-200 text-sm font-bold text-teal-800 shrink-0">
                                        <?= e(mb_strtoupper(mb_substr((string) $fm['name'], 0, 1))) ?>
                                    </span>
                                    <div class="min-w-0 flex-1">
                                        <h3 class="text-[15px] font-bold text-slate-900 truncate"><?= e($fm['name']) ?></h3>
                                        <p class="text-xs font-medium text-slate-500"><?= e($fm['relationship']) ?><?= !empty($fm['date_of_birth']) ? ' · DOB ' . e($fm['date_of_birth']) : '' ?></p>
                                    </div>
                                </div>

                                <?php if (!empty($fm['notes'])): ?>
                                    <p class="mt-3 text-xs text-slate-600 bg-white rounded-xl border border-slate-100 p-2.5"><?= e($fm['notes']) ?></p>
                                <?php endif; ?>

                                <div class="mt-auto pt-3 mt-3 border-t border-slate-200/60 flex flex-wrap items-center gap-2">
                                    <a href="<?= e(appUrl('modules/dashboard/index.php?member=' . (int) $fm['id'])) ?>" class="inline-flex items-center justify-center gap-1.5 rounded-xl border border-teal-200 bg-teal-50 px-3 py-2 text-xs font-semibold text-teal-800 min-h-[40px]">
                                        Today
                                    </a>
                                    <a href="<?= e(appUrl('modules/medicines/view.php?member=' . (int) $fm['id'])) ?>" class="inline-flex items-center justify-center gap-1.5 rounded-xl border border-teal-200 bg-teal-50 px-3 py-2 text-xs font-semibold text-teal-800 min-h-[40px]">
                                        Medicines
                                    </a>
                                    <a href="<?= e(appUrl('modules/family/manage.php?edit=' . (int) $fm['id'])) ?>" class="flex-1 inline-flex items-center justify-center gap-1.5 rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 min-h-[40px]">
                                        <?= icon('edit', 'w-3.5 h-3.5') ?> Edit
                                    </a>
                                    <form method="post" action="<?= e(appUrl('modules/family/manage.php')) ?>" data-confirm="Remove <?= e($fm['name']) ?> and all their medicines, prescriptions and dose history?" data-confirm-title="Delete family member">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="member_id" value="<?= (int) $fm['id'] ?>">
                                        <button type="submit" class="inline-flex h-10 w-10 items-center justify-center rounded-xl border border-rose-200 bg-white text-rose-600 hover:bg-rose-50 cursor-pointer" title="Delete">
                                            <?= icon('trash', 'w-4 h-4') ?>
                                        </button>
                                    </form>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        </div>
    </main>
</div>

<!-- Add Member Modal -->
<div id="family-form-modal" class="modal-backdrop no-print" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="family-modal-title">
    <div class="modal-panel">
        <div class="mx-auto mb-3 h-1.5 w-10 rounded-full bg-slate-200 md:hidden"></div>
        <div class="flex items-center justify-between mb-4">
            <h2 id="family-modal-title" class="text-lg font-bold text-slate-900">Add family member</h2>
            <button type="button" data-close-modal="family-form-modal" class="inline-flex h-9 w-9 items-center justify-center rounded-full bg-slate-100 text-slate-600" aria-label="Close">
                <?= icon('x', 'w-4 h-4') ?>
            </button>
        </div>
        <form class="space-y-3.5" method="post" action="<?= e(appUrl('modules/family/manage.php')) ?>">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="create">
            <div>
                <label class="mb-1 block text-sm font-medium text-slate-700">Full name</label>
                <input type="text" name="name" maxlength="100" class="app-input" placeholder="e.g. Ayesha Rahman" required>
            </div>
            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="mb-1 block text-sm font-medium text-slate-700">Relationship</label>
                    <input type="text" name="relationship" maxlength="50" class="app-input" placeholder="Spouse, Parent, Child" required>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium text-slate-700">Date of birth</label>
                    <input type="date" name="date_of_birth" class="app-input">
                </div>
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium text-slate-700">Allergies / Notes</label>
                <textarea name="notes" rows="2" class="app-input" placeholder="Optional health notes"></textarea>
            </div>
            <div class="pt-2 flex gap-2.5">
                <button type="button" data-close-modal="family-form-modal" class="btn-secondary flex-1">Cancel</button>
                <button type="submit" class="btn-primary flex-1">Add Member</button>
            </div>
        </form>
    </div>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
