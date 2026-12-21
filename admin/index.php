<?php
require_once __DIR__ . '/../includes/auth.php';
requireAuth('admin');

$pdo = getDbConnection();
$stats = [
    'users' => (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(),
    'family_members' => (int) $pdo->query('SELECT COUNT(*) FROM family_members')->fetchColumn(),
    'prescriptions' => (int) $pdo->query('SELECT COUNT(*) FROM prescriptions')->fetchColumn(),
    'medicines' => (int) $pdo->query('SELECT COUNT(*) FROM medicines')->fetchColumn(),
];

$recentUsers = $pdo->query('SELECT id, name, email, role, created_at FROM users ORDER BY created_at DESC LIMIT 10')->fetchAll();

$pageTitle = 'Admin Overview';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="flex-1 flex">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <main class="flex-1 min-w-0 p-4 sm:p-6 lg:p-8 mobile-nav-spacer">
        <div class="max-w-5xl mx-auto space-y-6">
            <section class="rounded-3xl bg-gradient-to-br from-slate-900 to-slate-800 p-6 sm:p-8 text-white shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-wider text-teal-300">Administration</p>
                <h1 class="mt-1.5 text-2xl sm:text-3xl font-bold tracking-tight">System overview</h1>
                <p class="mt-2 text-sm text-slate-300 max-w-xl">Monitor registered accounts and total care records across the application.</p>
            </section>

            <section class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
                <?php
                $cards = [
                    ['label' => 'Users', 'value' => $stats['users'], 'icon' => 'user', 'color' => 'bg-teal-50 text-teal-700'],
                    ['label' => 'Family profiles', 'value' => $stats['family_members'], 'icon' => 'users', 'color' => 'bg-indigo-50 text-indigo-700'],
                    ['label' => 'Prescriptions', 'value' => $stats['prescriptions'], 'icon' => 'file-text', 'color' => 'bg-sky-50 text-sky-700'],
                    ['label' => 'Inventory items', 'value' => $stats['medicines'], 'icon' => 'pill', 'color' => 'bg-emerald-50 text-emerald-700'],
                ];
                foreach ($cards as $card): ?>
                    <div class="app-card rounded-2xl p-4 sm:p-5">
                        <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl <?= e($card['color']) ?>">
                            <?= icon($card['icon'], 'w-4 h-4') ?>
                        </span>
                        <p class="mt-3 text-xs font-medium text-slate-500"><?= e($card['label']) ?></p>
                        <p class="mt-0.5 text-2xl sm:text-3xl font-bold text-slate-900 tabular-nums"><?= $card['value'] ?></p>
                    </div>
                <?php endforeach; ?>
            </section>

            <section class="app-card rounded-3xl overflow-hidden">
                <div class="px-5 py-4 sm:px-6 border-b border-slate-100">
                    <h2 class="text-base font-bold text-slate-900">Recent accounts</h2>
                </div>

                <!-- Mobile cards -->
                <div class="md:hidden divide-y divide-slate-100">
                    <?php foreach ($recentUsers as $u): ?>
                        <div class="p-4 flex items-center justify-between gap-3">
                            <div class="min-w-0">
                                <p class="text-sm font-semibold text-slate-900 truncate"><?= e($u['name']) ?></p>
                                <p class="text-xs text-slate-500 truncate"><?= e($u['email']) ?></p>
                            </div>
                            <span class="shrink-0 rounded-full px-2.5 py-1 text-[11px] font-semibold capitalize <?= $u['role'] === 'admin' ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-600' ?>">
                                <?= e($u['role']) ?>
                            </span>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- Desktop table -->
                <div class="hidden md:block overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-slate-50/80 text-xs font-semibold uppercase tracking-wider text-slate-500">
                            <tr>
                                <th class="px-6 py-3">Name</th>
                                <th class="px-6 py-3">Email</th>
                                <th class="px-6 py-3">Role</th>
                                <th class="px-6 py-3">Joined</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php foreach ($recentUsers as $u): ?>
                                <tr class="hover:bg-slate-50/60">
                                    <td class="px-6 py-3.5 font-medium text-slate-900"><?= e($u['name']) ?></td>
                                    <td class="px-6 py-3.5 text-slate-600"><?= e($u['email']) ?></td>
                                    <td class="px-6 py-3.5">
                                        <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold capitalize <?= $u['role'] === 'admin' ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-700' ?>">
                                            <?= e($u['role']) ?>
                                        </span>
                                    </td>
                                    <td class="px-6 py-3.5 text-slate-500 tabular-nums"><?= e(substr((string) $u['created_at'], 0, 10)) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </main>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
