<?php
$base = appBaseUrl();
$active = basename($_SERVER['PHP_SELF']);
$requestUri = $_SERVER['REQUEST_URI'] ?? '';
$isDashboard = $active === 'index.php' && strpos($requestUri, '/dashboard/') !== false;
$isPrescriptions = strpos($requestUri, '/prescriptions/') !== false;
$isMedicines = strpos($requestUri, '/medicines/') !== false;
$isFamily = strpos($requestUri, '/family/') !== false;
$isDoctors = strpos($requestUri, '/doctors/') !== false;
$isTests = strpos($requestUri, '/tests/') !== false;
?>
<aside class="w-72 shrink-0 border-r border-slate-200 bg-slate-900 text-slate-100">
    <div class="p-6 border-b border-slate-800">
        <p class="text-sm uppercase tracking-[0.3em] text-slate-400">Care Portal</p>
        <h2 class="mt-2 text-xl font-semibold">Patient Dashboard</h2>
    </div>
    <nav class="p-4 space-y-2">
        <a href="<?= $base ?>/modules/dashboard/index.php" class="flex items-center gap-3 rounded-xl px-4 py-3 <?= $isDashboard ? 'bg-teal-600' : 'hover:bg-slate-800' ?>">
            <span>🩺</span>
            <span>Dashboard</span>
        </a>
        <a href="<?= $base ?>/modules/prescriptions/add.php" class="flex items-center gap-3 rounded-xl px-4 py-3 <?= $isPrescriptions ? 'bg-teal-600' : 'hover:bg-slate-800' ?>">
            <span>💊</span>
            <span>Prescriptions</span>
        </a>
        <a href="<?= $base ?>/modules/medicines/view.php" class="flex items-center gap-3 rounded-xl px-4 py-3 <?= $isMedicines ? 'bg-teal-600' : 'hover:bg-slate-800' ?>">
            <span>💉</span>
            <span>Medicine Management</span>
        </a>
        <a href="<?= $base ?>/modules/family/manage.php" class="flex items-center gap-3 rounded-xl px-4 py-3 <?= $isFamily ? 'bg-teal-600' : 'hover:bg-slate-800' ?>">
            <span>👨‍👩‍👧</span>
            <span>Family Hub</span>
        </a>
        <a href="<?= $base ?>/modules/doctors/manage.php" class="flex items-center gap-3 rounded-xl px-4 py-3 <?= $isDoctors ? 'bg-teal-600' : 'hover:bg-slate-800' ?>">
            <span>🧑‍⚕️</span>
            <span>Doctors</span>
        </a>
        <a href="<?= $base ?>/modules/tests/print_report.php" class="flex items-center gap-3 rounded-xl px-4 py-3 <?= $isTests ? 'bg-teal-600' : 'hover:bg-slate-800' ?>">
            <span>📋</span>
            <span>Test Reports</span>
        </a>
        <?php if (($_SESSION['role'] ?? '') === 'admin'): ?>
            <a href="<?= $base ?>/admin/index.php" class="flex items-center gap-3 rounded-xl px-4 py-3 hover:bg-slate-800">
                <span>⚙️</span>
                <span>Admin Panel</span>
            </a>
        <?php endif; ?>
    </nav>
</aside>
