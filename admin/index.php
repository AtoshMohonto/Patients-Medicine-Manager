<?php
require_once __DIR__ . '/../includes/alarms.php';
require_once __DIR__ . '/../includes/login_guard.php';
requireAuth('admin');

$pdo = getDbConnection();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf()) {
        setFlash('error', 'Your session expired. Please try again.');
    } elseif (($_POST['action'] ?? '') === 'registration') {
        $open = ($_POST['open'] ?? '') === '1';
        setAppSetting($pdo, 'registration_open', $open ? '1' : '0');
        setFlash('success', $open ? 'New sign-ups are open.' : 'New sign-ups are closed.');
    }
    header('Location: ' . appUrl('admin/index.php'));
    exit;
}

$count = static fn(string $sql): int => (int) $pdo->query($sql)->fetchColumn();
ensureLoginAttemptsTable($pdo);

$cards = [
    ['label' => 'Accounts', 'value' => $count('SELECT COUNT(*) FROM users'), 'icon' => 'users', 'href' => 'admin/users.php'],
    ['label' => 'Signed in, last 7 days', 'value' => $count('SELECT COUNT(*) FROM users WHERE last_login_at >= NOW() - INTERVAL 7 DAY'), 'icon' => 'activity', 'href' => 'admin/users.php'],
    ['label' => 'Blocked accounts', 'value' => $count('SELECT COUNT(*) FROM users WHERE is_active = 0'), 'icon' => 'lock', 'href' => 'admin/users.php'],
    ['label' => 'Catalog medicines', 'value' => $count('SELECT COUNT(*) FROM medicine_catalog'), 'icon' => 'tag', 'href' => 'admin/catalog.php'],
];
$records = [
    'Medicines' => $count('SELECT COUNT(*) FROM medicines'),
    'Prescriptions' => $count('SELECT COUNT(*) FROM prescriptions'),
    'Family profiles' => $count('SELECT COUNT(*) FROM family_members'),
    'Doses taken today' => $count("SELECT COUNT(*) FROM daily_medications WHERE status = 'taken' AND medication_date = CURDATE()"),
];
$failedLogins = $count('SELECT COUNT(*) FROM login_attempts WHERE attempted_at >= ' . (time() - LOGIN_WINDOW_SECONDS));
$registrationOpen = appSetting($pdo, 'registration_open', '1') === '1';

$cronWorking = alarmCronWorking($pdo);
$alarmUsers = $count('SELECT COUNT(*) FROM alarm_settings WHERE enabled = 1');
$alarmDevices = $count('SELECT COUNT(*) FROM push_subscriptions');
$cronCommand = '/usr/bin/php ' . str_replace('\\', '/', dirname(__DIR__)) . '/cron/send_alarms.php';

$recentUsers = $pdo->query('SELECT id, name, email, role, is_active FROM users ORDER BY created_at DESC, id DESC LIMIT 5')->fetchAll();

$pageTitle = 'Admin Dashboard';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="flex-1 flex">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <main class="flex-1 min-w-0 p-4 sm:p-6 lg:p-8 mobile-nav-spacer">
        <div class="max-w-5xl mx-auto space-y-5 sm:space-y-6">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">Admin dashboard</h1>
                <p class="mt-0.5 text-sm text-slate-500">You see accounts and totals here. Each person's medicines and files stay private to them.</p>
                </div>
                <a href="<?= e(appUrl('admin/site.php')) ?>" class="btn-secondary"><?= icon('home', 'w-4 h-4') ?><span>Edit home page</span></a>
            </div>

            <section class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
                <?php foreach ($cards as $card): ?>
                    <a href="<?= e(appUrl($card['href'])) ?>" class="app-card app-card-hover rounded-2xl p-4 sm:p-5">
                        <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-teal-50 text-teal-700"><?= icon($card['icon'], 'w-4 h-4') ?></span>
                        <p class="mt-3 text-xs font-medium text-slate-500"><?= e($card['label']) ?></p>
                        <p class="mt-0.5 text-2xl sm:text-3xl font-bold text-slate-900 tabular-nums"><?= $card['value'] ?></p>
                    </a>
                <?php endforeach; ?>
            </section>

            <div class="grid gap-5 sm:gap-6 lg:grid-cols-2 items-start">
                <section class="app-card rounded-3xl overflow-hidden">
                    <div class="px-5 py-4 sm:px-6 flex items-center justify-between border-b border-slate-100">
                        <h2 class="text-base font-bold text-slate-900">Newest accounts</h2>
                        <a href="<?= e(appUrl('admin/users.php')) ?>" class="py-2 text-sm font-semibold text-teal-700 hover:underline">Manage users</a>
                    </div>
                    <div class="divide-y divide-slate-100">
                        <?php foreach ($recentUsers as $u): ?>
                            <a href="<?= e(appUrl('admin/users.php?id=' . (int) $u['id'])) ?>" class="px-5 py-3.5 sm:px-6 flex items-center justify-between gap-3 hover:bg-slate-50 transition">
                                <div class="min-w-0">
                                    <p class="text-sm font-semibold text-slate-900 truncate"><?= e($u['name']) ?></p>
                                    <p class="text-xs text-slate-500 truncate"><?= e($u['email']) ?></p>
                                </div>
                                <span class="shrink-0 rounded-full px-2.5 py-1 text-[11px] font-semibold <?= (int) $u['is_active'] !== 1 ? 'bg-rose-100 text-rose-700' : ($u['role'] === 'admin' ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-600') ?>">
                                    <?= (int) $u['is_active'] !== 1 ? 'Blocked' : ($u['role'] === 'admin' ? 'Admin' : 'User') ?>
                                </span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </section>

                <div class="space-y-5 sm:space-y-6">
                    <section class="app-card rounded-3xl p-5 sm:p-6">
                        <h2 class="text-base font-bold text-slate-900">Access</h2>
                        <div class="mt-3 flex items-center justify-between gap-4">
                            <div>
                                <p class="text-sm font-semibold text-slate-900">New sign-ups are <?= $registrationOpen ? 'open' : 'closed' ?></p>
                                <p class="text-xs text-slate-500"><?= $registrationOpen ? 'Anyone who finds the site can create an account.' : 'Only you can create accounts, under Manage users.' ?></p>
                            </div>
                            <form method="post" action="<?= e(appUrl('admin/index.php')) ?>" class="shrink-0">
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="registration">
                                <input type="hidden" name="open" value="<?= $registrationOpen ? '0' : '1' ?>">
                                <button type="submit" class="btn-secondary"><?= $registrationOpen ? 'Close' : 'Open' ?></button>
                            </form>
                        </div>
                        <p class="mt-3 pt-3 border-t border-slate-100 text-sm text-slate-600">Wrong passwords in the last 15 minutes: <strong class="tabular-nums text-slate-900"><?= $failedLogins ?></strong></p>
                    </section>

                    <section class="app-card rounded-3xl p-5 sm:p-6">
                        <h2 class="text-base font-bold text-slate-900">Records in the app</h2>
                        <dl class="mt-3 space-y-2 text-sm">
                            <?php foreach ($records as $label => $value): ?>
                                <div class="flex justify-between gap-4">
                                    <dt class="text-slate-600"><?= e($label) ?></dt>
                                    <dd class="font-semibold text-slate-900 tabular-nums"><?= $value ?></dd>
                                </div>
                            <?php endforeach; ?>
                        </dl>
                    </section>
                </div>
            </div>

            <section id="alarms" class="app-card rounded-3xl p-5 sm:p-6 space-y-3 scroll-mt-20">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-base font-bold text-slate-900">Background dose alarms</h2>
                    <span class="rounded-full px-2.5 py-1 text-[11px] font-semibold <?= $cronWorking ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' ?>"><?= $cronWorking ? 'Working' : 'Not set up' ?></span>
                </div>
                <p class="text-sm text-slate-600"><?= $alarmUsers ?> account<?= $alarmUsers === 1 ? ' has' : 's have' ?> alarms on, <?= $alarmDevices ?> device<?= $alarmDevices === 1 ? '' : 's' ?> registered for notifications.</p>
                <?php if (!$cronWorking): ?>
                    <?php if (isProduction()): ?>
                        <p class="text-sm text-slate-600">In Hostinger's hPanel open Advanced, then Cron Jobs. Add this as a custom command that runs every minute (<code>* * * * *</code>):</p>
                        <pre class="overflow-x-auto rounded-2xl bg-slate-900 p-4 text-xs text-slate-100 select-all"><?= e($cronCommand) ?></pre>
                    <?php else: ?>
                        <p class="text-sm text-slate-600">On this computer, alarms ring while the app is open. After uploading to Hostinger, this box shows the cron command that also sends them while the app is closed.</p>
                    <?php endif; ?>
                <?php endif; ?>
            </section>
        </div>
    </main>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
