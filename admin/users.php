<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/login_guard.php';
requireAuth('admin');

$pdo = getDbConnection();
$adminId = (int) $_SESSION['user_id'];
$error = null;

function findUser(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare(
        'SELECT u.*,
                (SELECT COUNT(*) FROM medicines WHERE user_id = u.id) AS medicines,
                (SELECT COUNT(*) FROM prescriptions WHERE user_id = u.id) AS prescriptions,
                (SELECT COUNT(*) FROM family_members WHERE user_id = u.id) AS family
         FROM users u WHERE u.id = ? LIMIT 1'
    );
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

/** Shared checks for the create and edit forms. Returns an error message or null. */
function userFormError(PDO $pdo, string $name, string $email, string $role, int $ignoreId = 0): ?string
{
    if ($name === '' || mb_strlen($name) > 100) {
        return 'Please enter a name of up to 100 characters.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
        return 'Please enter a valid email address.';
    }
    if (!in_array($role, ['admin', 'patient'], true)) {
        return 'Please choose a valid role.';
    }
    $stmt = $pdo->prepare('SELECT 1 FROM users WHERE email = ? AND id <> ? LIMIT 1');
    $stmt->execute([$email, $ignoreId]);
    return $stmt->fetchColumn() !== false ? 'Another account already uses that email address.' : null;
}

$form = ['name' => '', 'email' => '', 'role' => 'patient'];
$selected = isset($_GET['id']) ? findUser($pdo, (int) $_GET['id']) : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    $password = (string) ($_POST['password'] ?? '');
    $form = [
        'name' => trim((string) ($_POST['name'] ?? '')),
        'email' => trim((string) ($_POST['email'] ?? '')),
        'role' => (string) ($_POST['role'] ?? 'patient'),
    ];
    $target = $action === 'create' ? null : findUser($pdo, (int) ($_POST['user_id'] ?? 0));
    $selected = $target ?? $selected;
    $isSelf = $target !== null && (int) $target['id'] === $adminId;
    $done = null;
    $backTo = 'admin/users.php';

    try {
        if (!verifyCsrf()) {
            $error = 'Your session expired. Please submit the form again.';
        } elseif ($action === 'create') {
            $error = userFormError($pdo, $form['name'], $form['email'], $form['role']);
            if ($error === null && strlen($password) < 8) {
                $error = 'The temporary password must be at least 8 characters long.';
            }
            if ($error === null) {
                $pdo->prepare('INSERT INTO users (name, email, password_hash, role, must_change_password) VALUES (?, ?, ?, ?, 1)')
                    ->execute([$form['name'], $form['email'], password_hash($password, PASSWORD_DEFAULT), $form['role']]);
                $done = 'Account created. The user chooses a new password at the first sign-in.';
            }
        } elseif ($target === null) {
            $error = 'That account no longer exists.';
        } elseif ($action === 'update') {
            $error = userFormError($pdo, $form['name'], $form['email'], $form['role'], (int) $target['id']);
            if ($error === null && $isSelf && $form['role'] !== 'admin') {
                // Admins cannot demote, block or delete themselves, so one admin always remains
                $error = 'You cannot remove your own admin role.';
            }
            if ($error === null) {
                $pdo->prepare('UPDATE users SET name = ?, email = ?, role = ? WHERE id = ?')
                    ->execute([$form['name'], $form['email'], $form['role'], $target['id']]);
                $done = 'Account updated.';
                $backTo .= '?id=' . (int) $target['id'];
            }
        } elseif ($isSelf) {
            $error = $action === 'password'
                ? 'Use Change password for your own account.'
                : 'You cannot do this to your own account.';
        } elseif ($action === 'password') {
            if (strlen($password) < 8) {
                $error = 'The temporary password must be at least 8 characters long.';
            } else {
                $pdo->prepare('UPDATE users SET password_hash = ?, must_change_password = 1 WHERE id = ?')
                    ->execute([password_hash($password, PASSWORD_DEFAULT), $target['id']]);
                ensureLoginAttemptsTable($pdo);
                $pdo->prepare('DELETE FROM login_attempts WHERE email = ?')->execute([mb_strtolower((string) $target['email'])]);
                $done = 'Temporary password set. The user has been signed out everywhere.';
                $backTo .= '?id=' . (int) $target['id'];
            }
        } elseif ($action === 'block' || $action === 'unblock') {
            $pdo->prepare('UPDATE users SET is_active = ? WHERE id = ?')->execute([$action === 'unblock' ? 1 : 0, $target['id']]);
            $done = $action === 'unblock' ? 'Account unblocked.' : 'Account blocked and signed out.';
            $backTo .= '?id=' . (int) $target['id'];
        } elseif ($action === 'delete') {
            deleteUserAccount($pdo, (int) $target['id']);
            $done = 'Account and all its records deleted.';
        } else {
            $error = 'Unknown action.';
        }
    } catch (Throwable $exception) {
        $error = userSafeError($exception, 'Could not save the change. Please try again.');
    }

    if ($done !== null) {
        setFlash('success', $done);
        header('Location: ' . appUrl($backTo));
        exit;
    }
}

$search = trim((string) ($_GET['q'] ?? ''));
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 50;
$like = '%' . addcslashes($search, '%_\\') . '%';
$users = [];
$total = 0;
if ($selected === null) {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE name LIKE ? OR email LIKE ?');
    $stmt->execute([$like, $like]);
    $total = (int) $stmt->fetchColumn();
    $stmt = $pdo->prepare(
        'SELECT u.id, u.name, u.email, u.role, u.is_active, u.created_at, u.last_login_at
         FROM users u WHERE u.name LIKE ? OR u.email LIKE ?
         ORDER BY u.created_at DESC, u.id DESC LIMIT ' . $perPage . ' OFFSET ' . (($page - 1) * $perPage)
    );
    $stmt->execute([$like, $like]);
    $users = $stmt->fetchAll();
}
$pages = max(1, (int) ceil($total / $perPage));
$lastSeen = static fn(?string $at): string => $at ? 'Last sign-in ' . date('M j, Y', (int) strtotime($at)) : 'No sign-in recorded';

/** Name, email and role inputs, shared by the create and edit forms. */
function userFields(array $values, string $prefix): void
{
    ?>
    <div>
        <label for="<?= $prefix ?>-name" class="mb-1.5 block text-sm font-medium text-slate-700">Name</label>
        <input id="<?= $prefix ?>-name" type="text" name="name" value="<?= e($values['name']) ?>" maxlength="100" autocomplete="off" class="app-input" required>
    </div>
    <div>
        <label for="<?= $prefix ?>-email" class="mb-1.5 block text-sm font-medium text-slate-700">Email address</label>
        <input id="<?= $prefix ?>-email" type="email" name="email" value="<?= e($values['email']) ?>" maxlength="150" autocomplete="off" class="app-input" required>
    </div>
    <div>
        <label for="<?= $prefix ?>-role" class="mb-1.5 block text-sm font-medium text-slate-700">Role</label>
        <select id="<?= $prefix ?>-role" name="role" class="app-input">
            <option value="patient" <?= $values['role'] === 'patient' ? 'selected' : '' ?>>User</option>
            <option value="admin" <?= $values['role'] === 'admin' ? 'selected' : '' ?>>Admin</option>
        </select>
    </div>
    <?php
}

$pageTitle = 'User Management';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="flex-1 flex">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <main class="flex-1 min-w-0 p-4 sm:p-6 lg:p-8 mobile-nav-spacer">
        <div class="max-w-3xl mx-auto space-y-5">
            <?php if ($selected !== null): ?>
                <a href="<?= e(appUrl('admin/users.php')) ?>" class="inline-flex items-center gap-1.5 text-sm font-semibold text-teal-700 min-h-[44px]">
                    <?= icon('arrow-left', 'w-4 h-4') ?> All users
                </a>
            <?php endif; ?>
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900 break-words"><?= $selected !== null ? e($selected['name']) : 'User management' ?></h1>
                <p class="mt-0.5 text-sm text-slate-500">
                    <?php if ($selected !== null): ?>
                        Joined <?= e(date('M j, Y', (int) strtotime((string) $selected['created_at']))) ?> · <?= e($lastSeen($selected['last_login_at'])) ?>
                    <?php else: ?>
                        <?= $total ?> account<?= $total === 1 ? '' : 's' ?><?= $search !== '' ? ' found' : '' ?>
                    <?php endif; ?>
                </p>
            </div>

            <?php if ($error !== null): ?>
                <div class="flex items-start gap-2.5 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-700" role="alert">
                    <?= icon('alert-circle', 'w-4 h-4 shrink-0 mt-0.5') ?>
                    <span><?= e($error) ?></span>
                </div>
            <?php endif; ?>

            <?php if ($selected !== null):
                $selectedId = (int) $selected['id'];
                $isSelf = $selectedId === $adminId;
                $isActive = (int) $selected['is_active'] === 1;
                $values = ($_POST['action'] ?? '') === 'update' ? $form : $selected;
                $hidden = csrfField() . '<input type="hidden" name="user_id" value="' . $selectedId . '">';
                $formUrl = appUrl('admin/users.php?id=' . $selectedId);
                ?>
                <?php if (!$isActive): ?>
                    <div class="flex items-start gap-2.5 rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-900">
                        <?= icon('lock', 'w-4 h-4 shrink-0 mt-0.5') ?>
                        <span>This account is blocked and cannot sign in.</span>
                    </div>
                <?php endif; ?>

                <form method="post" action="<?= e($formUrl) ?>" class="app-card rounded-3xl p-5 sm:p-6 space-y-4">
                    <?= $hidden ?>
                    <input type="hidden" name="action" value="update">
                    <h2 class="text-base font-bold text-slate-900">Account</h2>
                    <?php userFields($values, 'edit'); ?>
                    <button type="submit" class="btn-primary w-full sm:w-auto">Save changes</button>
                </form>

                <?php if ($isSelf): ?>
                    <p class="text-sm text-slate-600">This is your own account. <a href="<?= e(appUrl('modules/auth/change_password.php')) ?>" class="font-semibold text-teal-700 hover:underline">Change password</a></p>
                <?php else: ?>
                    <form method="post" action="<?= e($formUrl) ?>" class="app-card rounded-3xl p-5 sm:p-6 space-y-4">
                        <?= $hidden ?>
                        <input type="hidden" name="action" value="password">
                        <div>
                            <h2 class="text-base font-bold text-slate-900">Reset password</h2>
                            <p class="mt-1 text-sm text-slate-500">Set a temporary password and tell it to the user. They must choose their own at the next sign-in.</p>
                        </div>
                        <div>
                            <label for="reset-password" class="mb-1.5 block text-sm font-medium text-slate-700">Temporary password</label>
                            <input id="reset-password" type="text" name="password" minlength="8" autocomplete="off" autocapitalize="none" spellcheck="false" class="app-input" placeholder="Minimum 8 characters" required>
                        </div>
                        <button type="submit" class="btn-secondary w-full sm:w-auto">Set temporary password</button>
                    </form>

                    <section class="app-card rounded-3xl p-5 sm:p-6 space-y-4">
                        <div>
                            <h2 class="text-base font-bold text-slate-900">Access</h2>
                            <p class="mt-1 text-sm text-slate-500">
                                <?= (int) $selected['medicines'] ?> medicines, <?= (int) $selected['prescriptions'] ?> prescriptions and <?= (int) $selected['family'] ?> family profiles are stored in this account. Blocking keeps them, deleting removes them for good.
                            </p>
                        </div>
                        <div class="flex flex-col sm:flex-row gap-2.5">
                            <form method="post" action="<?= e($formUrl) ?>" class="flex-1">
                                <?= $hidden ?>
                                <input type="hidden" name="action" value="<?= $isActive ? 'block' : 'unblock' ?>">
                                <button type="submit" class="btn-secondary w-full"><?= icon('lock', 'w-4 h-4') ?> <?= $isActive ? 'Block account' : 'Unblock account' ?></button>
                            </form>
                            <form method="post" action="<?= e($formUrl) ?>" class="flex-1" data-confirm-title="Delete account?" data-confirm="<?= e('This deletes ' . $selected['name'] . ' with all medicines, prescriptions, files and history. It cannot be undone.') ?>">
                                <?= $hidden ?>
                                <input type="hidden" name="action" value="delete">
                                <button type="submit" class="inline-flex w-full items-center justify-center gap-2 min-h-[46px] rounded-[14px] border border-rose-200 bg-rose-50 px-4 py-2.5 text-[15px] font-semibold text-rose-700 hover:bg-rose-100 transition"><?= icon('trash', 'w-4 h-4') ?> Delete account</button>
                            </form>
                        </div>
                    </section>
                <?php endif; ?>
            <?php else: ?>
                <details class="app-card rounded-3xl p-5 sm:p-6 group" <?= $error !== null ? 'open' : '' ?>>
                    <summary class="flex items-center justify-between cursor-pointer list-none min-h-[32px]">
                        <span class="flex items-center gap-2 text-sm font-bold text-slate-900"><?= icon('plus', 'w-4 h-4 text-teal-700') ?> Add a user</span>
                        <span class="text-slate-400 group-open:rotate-90 transition-transform"><?= icon('chevron-right', 'w-4 h-4') ?></span>
                    </summary>
                    <form method="post" action="<?= e(appUrl('admin/users.php')) ?>" class="mt-4 space-y-4">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="create">
                        <?php userFields($form, 'new'); ?>
                        <div>
                            <label for="new-password" class="mb-1.5 block text-sm font-medium text-slate-700">Temporary password</label>
                            <input id="new-password" type="text" name="password" minlength="8" autocomplete="off" autocapitalize="none" spellcheck="false" class="app-input" placeholder="Minimum 8 characters" required>
                        </div>
                        <button type="submit" class="btn-primary w-full sm:w-auto">Create account</button>
                    </form>
                </details>

                <form method="get" action="<?= e(appUrl('admin/users.php')) ?>" class="flex gap-2.5" role="search">
                    <input type="search" name="q" value="<?= e($search) ?>" class="app-input" placeholder="Search name or email" aria-label="Search name or email">
                    <button type="submit" class="btn-secondary shrink-0"><?= icon('search', 'w-4 h-4') ?> Search</button>
                </form>

                <section class="app-card rounded-3xl overflow-hidden divide-y divide-slate-100">
                    <?php if (!$users): ?>
                        <p class="p-6 text-sm text-slate-500">No account matches this search.</p>
                    <?php endif; ?>
                    <?php foreach ($users as $u): ?>
                        <a href="<?= e(appUrl('admin/users.php?id=' . (int) $u['id'])) ?>" class="flex items-center justify-between gap-3 p-4 sm:px-6 hover:bg-slate-50 transition">
                            <div class="min-w-0">
                                <p class="text-sm font-semibold text-slate-900 truncate"><?= e($u['name']) ?><?= (int) $u['id'] === $adminId ? ' (you)' : '' ?></p>
                                <p class="text-xs text-slate-500 truncate"><?= e($u['email']) ?></p>
                                <p class="text-xs text-slate-500"><?= e($lastSeen($u['last_login_at'])) ?></p>
                            </div>
                            <div class="flex items-center gap-2 shrink-0">
                                <?php if ((int) $u['is_active'] !== 1): ?>
                                    <span class="rounded-full bg-rose-100 px-2.5 py-1 text-[11px] font-semibold text-rose-700">Blocked</span>
                                <?php endif; ?>
                                <span class="rounded-full px-2.5 py-1 text-[11px] font-semibold <?= $u['role'] === 'admin' ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-600' ?>"><?= $u['role'] === 'admin' ? 'Admin' : 'User' ?></span>
                                <span class="text-slate-400"><?= icon('chevron-right', 'w-4 h-4') ?></span>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </section>

                <?php if ($pages > 1): ?>
                    <nav class="flex items-center justify-between text-sm" aria-label="Pages">
                        <?php $link = static fn(int $p): string => appUrl('admin/users.php?' . http_build_query(['q' => $search, 'page' => $p])); ?>
                        <?= $page > 1 ? '<a class="btn-secondary" href="' . e($link($page - 1)) . '">Previous</a>' : '<span></span>' ?>
                        <span class="text-slate-500">Page <?= $page ?> of <?= $pages ?></span>
                        <?= $page < $pages ? '<a class="btn-secondary" href="' . e($link($page + 1)) . '">Next</a>' : '<span></span>' ?>
                    </nav>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </main>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
