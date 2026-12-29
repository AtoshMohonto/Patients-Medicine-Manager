<?php
$requestUri = $_SERVER['REQUEST_URI'] ?? '';
$isDashboard = str_contains($requestUri, '/modules/dashboard/');
$isPrescriptions = str_contains($requestUri, '/modules/prescriptions/');
$isMedicines = str_contains($requestUri, '/modules/medicines/');
$isPurchases = str_contains($requestUri, '/modules/purchases/');
$isReminders = str_contains($requestUri, '/modules/reminders/');
$isAlarms = str_contains($requestUri, '/modules/alarms/');
$isHistory = str_contains($requestUri, '/modules/history/');
$isAppointments = str_contains($requestUri, '/modules/appointments/');
$isFamily = str_contains($requestUri, '/modules/family/');
$isDoctors = str_contains($requestUri, '/modules/doctors/');
$isTests = str_contains($requestUri, '/modules/tests/');
$isData = str_contains($requestUri, '/modules/data/');
$isVitals = str_contains($requestUri, '/modules/vitals/');
$isReports = str_contains($requestUri, '/modules/reports/');
$isAlerts = str_contains($requestUri, '/modules/family/alerts');
$isSettings = str_contains($requestUri, '/modules/settings/');
$isAdminPage = str_contains($requestUri, '/admin/');

$desktopNav = [
    ['label' => 'Today', 'href' => appUrl('modules/dashboard/index.php'), 'icon' => 'heart-pulse', 'active' => $isDashboard],
    ['label' => 'Medicines', 'href' => appUrl('modules/medicines/view.php'), 'icon' => 'pill', 'active' => $isMedicines],
    ['label' => 'Prescriptions', 'href' => appUrl('modules/prescriptions/add.php'), 'icon' => 'file-text', 'active' => $isPrescriptions],
    ['label' => 'Buying & Prices', 'href' => appUrl('modules/purchases/index.php'), 'icon' => 'shopping-bag', 'active' => $isPurchases],
    ['label' => 'Reminders', 'href' => appUrl('modules/reminders/index.php'), 'icon' => 'bell', 'active' => $isReminders],
    ['label' => 'Dose Alarms', 'href' => appUrl('modules/alarms/index.php'), 'icon' => 'clock', 'active' => $isAlarms],
    ['label' => 'BP & Sugar', 'href' => appUrl('modules/vitals/index.php'), 'icon' => 'activity', 'active' => $isVitals],
    ['label' => 'Doctor Report', 'href' => appUrl('modules/reports/index.php'), 'icon' => 'share', 'active' => $isReports],
    ['label' => 'History', 'href' => appUrl('modules/history/index.php'), 'icon' => 'repeat', 'active' => $isHistory],
    ['label' => 'Doctors', 'href' => appUrl('modules/doctors/manage.php'), 'icon' => 'stethoscope', 'active' => $isDoctors],
    ['label' => 'Appointments', 'href' => appUrl('modules/appointments/index.php'), 'icon' => 'calendar', 'active' => $isAppointments],
    ['label' => 'Family Hub', 'href' => appUrl('modules/family/manage.php'), 'icon' => 'users', 'active' => $isFamily && !$isAlerts],
    ['label' => 'Family Alerts', 'href' => appUrl('modules/family/alerts.php'), 'icon' => 'heart-pulse', 'active' => $isAlerts],
    ['label' => 'Test Reports', 'href' => appUrl('modules/tests/print_report.php'), 'icon' => 'printer', 'active' => $isTests],
    ['label' => 'Import & Export', 'href' => appUrl('modules/data/index.php'), 'icon' => 'download', 'active' => $isData],
];
?>

<!-- Desktop Sidebar -->
<aside class="side-menu hidden md:flex md:flex-col md:w-64 shrink-0 border-r border-slate-200/80 bg-white no-print">
    <div class="p-4 flex-1 flex flex-col gap-6">
        <div>
            <div class="side-menu-top mb-2 flex items-center justify-between gap-2 pl-3">
                <p class="side-menu-text text-[11px] font-semibold uppercase tracking-wider text-slate-400">Care Menu</p>
                <button type="button" data-menu-toggle aria-controls="side-menu-nav" aria-expanded="<?= preference('mm_menu', ['wide' => 1, 'small' => 1], 'wide') === 'wide' ? 'true' : 'false' ?>" aria-label="Show or hide menu names" title="Show or hide menu names" class="inline-flex h-10 w-10 items-center justify-center rounded-xl text-slate-600 hover:bg-slate-100 hover:text-slate-900 transition cursor-pointer"><?= icon('menu', 'w-5 h-5') ?></button>
            </div>
            <nav id="side-menu-nav" class="space-y-1" aria-label="Main navigation">
                <?php foreach ($desktopNav as $item): ?>
                    <a href="<?= e($item['href']) ?>" title="<?= e($item['label']) ?>"
                       class="side-menu-link flex items-center gap-3 rounded-xl px-3.5 py-2.5 text-sm font-medium transition <?= $item['active'] ? 'bg-teal-50 text-teal-800 shadow-[inset_0_0_0_1px_rgba(15,118,110,0.16)]' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900' ?>">
                        <span class="<?= $item['active'] ? 'text-teal-700' : 'text-slate-400' ?>"><?= icon($item['icon'], 'w-[18px] h-[18px]') ?></span>
                        <span class="side-menu-text"><?= e($item['label']) ?></span>
                    </a>
                <?php endforeach; ?>
            </nav>
        </div>

        <?php if (isAdmin()): ?>
            <div>
                <p class="side-menu-text px-3 mb-2 text-[11px] font-semibold uppercase tracking-wider text-slate-400">Administration</p>
                <div class="space-y-1">
                    <?php
                    $adminScript = $isAdminPage ? basename((string) $_SERVER['SCRIPT_NAME']) : '';
                    foreach ([
                        ['index.php', 'Dashboard', 'shield'],
                        ['users.php', 'User Management', 'users'],
                        ['catalog.php', 'Medicine Catalog', 'tag'],
                        ['site.php', 'Home Page & Name', 'home'],
                    ] as [$adminFile, $adminLabel, $adminIcon]):
                        $adminActive = $adminScript === $adminFile; ?>
                        <a href="<?= e(appUrl('admin/' . $adminFile)) ?>" title="<?= e($adminLabel) ?>"
                           class="side-menu-link flex items-center gap-3 rounded-xl px-3.5 py-2.5 text-sm font-medium transition <?= $adminActive ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900' ?>">
                            <span class="<?= $adminActive ? 'text-teal-300' : 'text-slate-400' ?>"><?= icon($adminIcon, 'w-[18px] h-[18px]') ?></span>
                            <span class="side-menu-text"><?= e($adminLabel) ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <div class="side-menu-extra mt-auto pt-4 border-t border-slate-100">
            <div class="rounded-2xl bg-slate-50 border border-slate-200/70 p-3.5">
                <p class="text-xs font-semibold text-slate-800">Install on device</p>
                <p class="mt-1 text-xs text-slate-500 leading-relaxed">Add <?= e(appShortName()) ?> to your home screen for one-tap access.</p>
                <button type="button" data-pwa-install class="hidden mt-3 w-full inline-flex items-center justify-center gap-1.5 rounded-xl bg-white border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-100 transition">
                    <?= icon('download', 'w-3.5 h-3.5') ?>
                    <span>Install App</span>
                </button>
            </div>
            <p class="mt-3 px-1 text-xs text-slate-500">
                <a href="<?= e(appUrl('privacy.php')) ?>" class="hover:underline">Privacy</a> · <a href="<?= e(appUrl('terms.php')) ?>" class="hover:underline">Terms</a>
            </p>
        </div>
    </div>
</aside>

<!-- Mobile Fixed Bottom Navigation Bar (< 768px) -->
<nav class="md:hidden fixed bottom-0 inset-x-0 z-50 border-t border-slate-200/90 bg-white/95 backdrop-blur-lg mobile-bottom-nav no-print" aria-label="Mobile navigation">
    <div class="grid grid-cols-5 h-16 max-w-lg mx-auto items-center px-1">
        <a href="<?= e(appUrl('modules/dashboard/index.php')) ?>"
           class="flex flex-col items-center justify-center gap-1 min-h-[48px] rounded-xl transition <?= $isDashboard ? 'text-teal-700' : 'text-slate-500' ?>">
            <?= icon('heart-pulse', 'w-[21px] h-[21px]') ?>
            <span class="text-[11px] font-semibold leading-none">Today</span>
        </a>

        <a href="<?= e(appUrl('modules/medicines/view.php')) ?>"
           class="flex flex-col items-center justify-center gap-1 min-h-[48px] rounded-xl transition <?= $isMedicines ? 'text-teal-700' : 'text-slate-500' ?>">
            <?= icon('pill', 'w-[21px] h-[21px]') ?>
            <span class="text-[11px] font-semibold leading-none">Meds</span>
        </a>

        <div class="flex items-center justify-center">
            <button type="button" data-open-modal="mm-quick-add-modal"
                    aria-label="Add record"
                    class="flex items-center justify-center h-12 w-12 -mt-5 rounded-full bg-teal-700 text-white shadow-lg shadow-teal-900/25 ring-4 ring-white active:scale-95 transition">
                <?= icon('plus', 'w-6 h-6') ?>
            </button>
        </div>

        <a href="<?= e(appUrl('modules/purchases/index.php')) ?>"
           class="flex flex-col items-center justify-center gap-1 min-h-[48px] rounded-xl transition <?= $isPurchases ? 'text-teal-700' : 'text-slate-500' ?>">
            <?= icon('shopping-bag', 'w-[21px] h-[21px]') ?>
            <span class="text-[11px] font-semibold leading-none">Buy</span>
        </a>

        <button type="button" data-open-modal="mm-more-drawer"
                class="flex flex-col items-center justify-center gap-1 min-h-[48px] rounded-xl transition <?= ($isPrescriptions || $isReminders || $isAlarms || $isHistory || $isDoctors || $isAppointments || $isFamily || $isTests || $isData || $isVitals || $isReports || $isSettings || $isAdminPage) ? 'text-teal-700' : 'text-slate-500' ?>">
            <?= icon('menu', 'w-[21px] h-[21px]') ?>
            <span class="text-[11px] font-semibold leading-none">More</span>
        </button>
    </div>
</nav>
