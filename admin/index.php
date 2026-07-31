<?php
require_once __DIR__ . '/../includes/auth.php';
requireAuth('admin');

$pdo = getDbConnection();
$stats = [
    'users' => (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(),
    'family_members' => (int) $pdo->query('SELECT COUNT(*) FROM family_members')->fetchColumn(),
    'prescriptions' => (int) $pdo->query('SELECT COUNT(*) FROM prescriptions')->fetchColumn(),
];

require_once __DIR__ . '/../includes/header.php';
?>
<div class="flex-1 flex bg-slate-50">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <main class="flex-1 p-6 lg:p-10">
        <div class="max-w-6xl mx-auto space-y-6">
            <section class="rounded-3xl bg-gradient-to-br from-slate-900 to-slate-700 p-8 text-white shadow-xl">
                <h1 class="text-3xl font-semibold">Administrator overview</h1>
                <p class="mt-2 text-sm text-slate-300">Monitor broad adoption of the medicine manager and overall care records.</p>
            </section>

            <section class="grid gap-6 md:grid-cols-3">
                <div class="card-sheen rounded-3xl p-6">
                    <p class="text-sm text-slate-500">Total users</p>
                    <p class="mt-2 text-3xl font-semibold text-slate-900"><?= $stats['users'] ?></p>
                </div>
                <div class="card-sheen rounded-3xl p-6">
                    <p class="text-sm text-slate-500">Family members</p>
                    <p class="mt-2 text-3xl font-semibold text-slate-900"><?= $stats['family_members'] ?></p>
                </div>
                <div class="card-sheen rounded-3xl p-6">
                    <p class="text-sm text-slate-500">Prescriptions</p>
                    <p class="mt-2 text-3xl font-semibold text-slate-900"><?= $stats['prescriptions'] ?></p>
                </div>
            </section>
        </div>
    </main>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
