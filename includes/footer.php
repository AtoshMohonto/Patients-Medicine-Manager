    </div>

    <?php if (isAuthenticated()): ?>
        <!-- Quick Add Action Sheet / Modal -->
        <div id="mm-quick-add-modal" class="modal-backdrop no-print" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="mm-quick-add-title">
            <div class="modal-panel">
                <div class="mx-auto mb-3 h-1.5 w-10 rounded-full bg-slate-200 md:hidden"></div>
                <div class="flex items-center justify-between mb-4">
                    <h2 id="mm-quick-add-title" class="text-lg font-bold text-slate-900 tracking-tight">Quick Add</h2>
                    <button type="button" data-close-modal="mm-quick-add-modal" class="inline-flex h-9 w-9 items-center justify-center rounded-full bg-slate-100 text-slate-600 hover:bg-slate-200 transition" aria-label="Close">
                        <?= icon('x', 'w-4 h-4') ?>
                    </button>
                </div>
                <div class="space-y-2">
                    <a href="<?= e(appUrl('modules/prescriptions/add.php')) ?>" class="flex items-center gap-3.5 rounded-2xl border border-slate-200 bg-slate-50/70 p-3.5 hover:bg-teal-50 hover:border-teal-200 transition min-h-[58px]">
                        <span class="inline-flex h-10 w-10 items-center justify-center rounded-xl bg-teal-700 text-white shrink-0">
                            <?= icon('file-text', 'w-5 h-5') ?>
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-semibold text-slate-900">New Prescription</p>
                            <p class="text-xs text-slate-500">Schedule doses, duration, and attach file</p>
                        </div>
                        <span class="text-slate-400"><?= icon('chevron-right', 'w-4 h-4') ?></span>
                    </a>
                    <a href="<?= e(appUrl('modules/medicines/add.php')) ?>" class="flex items-center gap-3.5 rounded-2xl border border-slate-200 bg-slate-50/70 p-3.5 hover:bg-teal-50 hover:border-teal-200 transition min-h-[58px]">
                        <span class="inline-flex h-10 w-10 items-center justify-center rounded-xl bg-emerald-600 text-white shrink-0">
                            <?= icon('pill', 'w-5 h-5') ?>
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-semibold text-slate-900">Add Medicines</p>
                            <p class="text-xs text-slate-500">Add one or multiple items to inventory</p>
                        </div>
                        <span class="text-slate-400"><?= icon('chevron-right', 'w-4 h-4') ?></span>
                    </a>
                    <a href="<?= e(appUrl('modules/purchases/index.php')) ?>" class="flex items-center gap-3.5 rounded-2xl border border-slate-200 bg-slate-50/70 p-3.5 hover:bg-teal-50 hover:border-teal-200 transition min-h-[58px]">
                        <span class="inline-flex h-10 w-10 items-center justify-center rounded-xl bg-amber-600 text-white shrink-0">
                            <?= icon('shopping-bag', 'w-5 h-5') ?>
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-semibold text-slate-900">Log Purchase &amp; Price</p>
                            <p class="text-xs text-slate-500">Add stock and compare shop discounts</p>
                        </div>
                        <span class="text-slate-400"><?= icon('chevron-right', 'w-4 h-4') ?></span>
                    </a>
                    <a href="<?= e(appUrl('modules/reminders/index.php')) ?>" class="flex items-center gap-3.5 rounded-2xl border border-slate-200 bg-slate-50/70 p-3.5 hover:bg-teal-50 hover:border-teal-200 transition min-h-[58px]">
                        <span class="inline-flex h-10 w-10 items-center justify-center rounded-xl bg-sky-600 text-white shrink-0">
                            <?= icon('bell', 'w-5 h-5') ?>
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-semibold text-slate-900">Add Buy Reminder</p>
                            <p class="text-xs text-slate-500">Monthly injections, refills &amp; due dates</p>
                        </div>
                        <span class="text-slate-400"><?= icon('chevron-right', 'w-4 h-4') ?></span>
                    </a>
                </div>
            </div>
        </div>

        <!-- Mobile More Drawer -->
        <div id="mm-more-drawer" class="modal-backdrop no-print md:hidden" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="mm-more-title">
            <div class="modal-panel">
                <div class="mx-auto mb-3 h-1.5 w-10 rounded-full bg-slate-200"></div>
                <div class="flex items-center justify-between mb-4">
                    <div class="flex items-center gap-3">
                        <span class="inline-flex h-10 w-10 items-center justify-center rounded-full bg-teal-50 text-teal-800 text-sm font-bold border border-teal-200/80">
                            <?= e(currentUserInitials()) ?>
                        </span>
                        <div>
                            <h2 id="mm-more-title" class="text-sm font-bold text-slate-900"><?= e($_SESSION['name'] ?? 'Patient') ?></h2>
                            <p class="text-xs text-slate-500"><?= isAdmin() ? 'Admin account' : 'Patient account' ?></p>
                        </div>
                    </div>
                    <button type="button" data-close-modal="mm-more-drawer" class="inline-flex h-9 w-9 items-center justify-center rounded-full bg-slate-100 text-slate-600" aria-label="Close">
                        <?= icon('x', 'w-4 h-4') ?>
                    </button>
                </div>

                <div class="space-y-1">
                    <a href="<?= e(appUrl('modules/prescriptions/add.php')) ?>" class="flex items-center justify-between rounded-2xl px-4 py-3 text-sm font-medium text-slate-800 hover:bg-slate-50 active:bg-slate-100">
                        <span class="flex items-center gap-3"><?= icon('file-text', 'w-5 h-5 text-slate-500') ?> Prescriptions</span>
                        <?= icon('chevron-right', 'w-4 h-4 text-slate-400') ?>
                    </a>
                    <a href="<?= e(appUrl('modules/vitals/index.php')) ?>" class="flex items-center justify-between rounded-2xl px-4 py-3 text-sm font-medium text-slate-800 hover:bg-slate-50 active:bg-slate-100">
                        <span class="flex items-center gap-3"><?= icon('activity', 'w-5 h-5 text-slate-500') ?> BP &amp; Sugar</span>
                        <?= icon('chevron-right', 'w-4 h-4 text-slate-400') ?>
                    </a>
                    <a href="<?= e(appUrl('modules/reports/index.php')) ?>" class="flex items-center justify-between rounded-2xl px-4 py-3 text-sm font-medium text-slate-800 hover:bg-slate-50 active:bg-slate-100">
                        <span class="flex items-center gap-3"><?= icon('share', 'w-5 h-5 text-slate-500') ?> Doctor Report</span>
                        <?= icon('chevron-right', 'w-4 h-4 text-slate-400') ?>
                    </a>
                    <a href="<?= e(appUrl('modules/reminders/index.php')) ?>" class="flex items-center justify-between rounded-2xl px-4 py-3 text-sm font-medium text-slate-800 hover:bg-slate-50 active:bg-slate-100">
                        <span class="flex items-center gap-3"><?= icon('bell', 'w-5 h-5 text-slate-500') ?> Refill &amp; Injection Reminders</span>
                        <?= icon('chevron-right', 'w-4 h-4 text-slate-400') ?>
                    </a>
                    <a href="<?= e(appUrl('modules/alarms/index.php')) ?>" class="flex items-center justify-between rounded-2xl px-4 py-3 text-sm font-medium text-slate-800 hover:bg-slate-50 active:bg-slate-100">
                        <span class="flex items-center gap-3"><?= icon('clock', 'w-5 h-5 text-slate-500') ?> Dose Alarms</span>
                        <?= icon('chevron-right', 'w-4 h-4 text-slate-400') ?>
                    </a>
                    <a href="<?= e(appUrl('modules/history/index.php')) ?>" class="flex items-center justify-between rounded-2xl px-4 py-3 text-sm font-medium text-slate-800 hover:bg-slate-50 active:bg-slate-100">
                        <span class="flex items-center gap-3"><?= icon('repeat', 'w-5 h-5 text-slate-500') ?> Medicine History</span>
                        <?= icon('chevron-right', 'w-4 h-4 text-slate-400') ?>
                    </a>
                    <a href="<?= e(appUrl('modules/doctors/manage.php')) ?>" class="flex items-center justify-between rounded-2xl px-4 py-3 text-sm font-medium text-slate-800 hover:bg-slate-50 active:bg-slate-100">
                        <span class="flex items-center gap-3"><?= icon('stethoscope', 'w-5 h-5 text-slate-500') ?> Doctors</span>
                        <?= icon('chevron-right', 'w-4 h-4 text-slate-400') ?>
                    </a>
                    <a href="<?= e(appUrl('modules/appointments/index.php')) ?>" class="flex items-center justify-between rounded-2xl px-4 py-3 text-sm font-medium text-slate-800 hover:bg-slate-50 active:bg-slate-100">
                        <span class="flex items-center gap-3"><?= icon('calendar', 'w-5 h-5 text-slate-500') ?> Appointments</span>
                        <?= icon('chevron-right', 'w-4 h-4 text-slate-400') ?>
                    </a>
                    <a href="<?= e(appUrl('modules/family/manage.php')) ?>" class="flex items-center justify-between rounded-2xl px-4 py-3 text-sm font-medium text-slate-800 hover:bg-slate-50 active:bg-slate-100">
                        <span class="flex items-center gap-3"><?= icon('users', 'w-5 h-5 text-slate-500') ?> Family Hub</span>
                        <?= icon('chevron-right', 'w-4 h-4 text-slate-400') ?>
                    </a>
                    <a href="<?= e(appUrl('modules/family/alerts.php')) ?>" class="flex items-center justify-between rounded-2xl px-4 py-3 text-sm font-medium text-slate-800 hover:bg-slate-50 active:bg-slate-100">
                        <span class="flex items-center gap-3"><?= icon('heart-pulse', 'w-5 h-5 text-slate-500') ?> Family Alerts</span>
                        <?= icon('chevron-right', 'w-4 h-4 text-slate-400') ?>
                    </a>
                    <a href="<?= e(appUrl('modules/tests/print_report.php')) ?>" class="flex items-center justify-between rounded-2xl px-4 py-3 text-sm font-medium text-slate-800 hover:bg-slate-50 active:bg-slate-100">
                        <span class="flex items-center gap-3"><?= icon('printer', 'w-5 h-5 text-slate-500') ?> Test Reports</span>
                        <?= icon('chevron-right', 'w-4 h-4 text-slate-400') ?>
                    </a>
                    <a href="<?= e(appUrl('modules/data/index.php')) ?>" class="flex items-center justify-between rounded-2xl px-4 py-3 text-sm font-medium text-slate-800 hover:bg-slate-50 active:bg-slate-100">
                        <span class="flex items-center gap-3"><?= icon('download', 'w-5 h-5 text-slate-500') ?> Import &amp; Export</span>
                        <?= icon('chevron-right', 'w-4 h-4 text-slate-400') ?>
                    </a>
                    <?php if (isAdmin()): ?>
                        <a href="<?= e(appUrl('admin/index.php')) ?>" class="flex items-center justify-between rounded-2xl px-4 py-3.5 text-sm font-medium text-slate-800 hover:bg-slate-50 active:bg-slate-100">
                            <span class="flex items-center gap-3"><?= icon('shield', 'w-5 h-5 text-slate-500') ?> Admin Dashboard</span>
                            <?= icon('chevron-right', 'w-4 h-4 text-slate-400') ?>
                        </a>
                        <a href="<?= e(appUrl('admin/users.php')) ?>" class="flex items-center justify-between rounded-2xl px-4 py-3.5 text-sm font-medium text-slate-800 hover:bg-slate-50 active:bg-slate-100">
                            <span class="flex items-center gap-3"><?= icon('users', 'w-5 h-5 text-slate-500') ?> User Management</span>
                            <?= icon('chevron-right', 'w-4 h-4 text-slate-400') ?>
                        </a>
                        <a href="<?= e(appUrl('admin/catalog.php')) ?>" class="flex items-center justify-between rounded-2xl px-4 py-3.5 text-sm font-medium text-slate-800 hover:bg-slate-50 active:bg-slate-100">
                            <span class="flex items-center gap-3"><?= icon('tag', 'w-5 h-5 text-slate-500') ?> Medicine Catalog</span>
                            <?= icon('chevron-right', 'w-4 h-4 text-slate-400') ?>
                        </a>
                        <a href="<?= e(appUrl('admin/site.php')) ?>" class="flex items-center justify-between rounded-2xl px-4 py-3.5 text-sm font-medium text-slate-800 hover:bg-slate-50 active:bg-slate-100">
                            <span class="flex items-center gap-3"><?= icon('home', 'w-5 h-5 text-slate-500') ?> Home Page &amp; Name</span>
                            <?= icon('chevron-right', 'w-4 h-4 text-slate-400') ?>
                        </a>
                    <?php endif; ?>
                    <button type="button" data-pwa-install class="hidden flex w-full items-center justify-between rounded-2xl px-4 py-3.5 text-sm font-semibold text-teal-800 bg-teal-50 hover:bg-teal-100">
                        <span class="flex items-center gap-3"><?= icon('download', 'w-5 h-5') ?> Install App</span>
                        <?= icon('chevron-right', 'w-4 h-4') ?>
                    </button>
                </div>

                <div class="mt-4 pt-4 border-t border-slate-100 space-y-2">
                    <a href="<?= e(appUrl('modules/settings/index.php')) ?>" class="flex w-full items-center justify-center gap-2 rounded-2xl border border-slate-200 bg-white px-4 py-3 text-sm font-semibold text-slate-700 hover:bg-slate-50 transition min-h-[46px]">
                        <?= icon('settings', 'w-4 h-4') ?>
                        <span>Settings</span>
                    </a>
                    <a href="<?= e(appUrl('modules/auth/login.php?logout=1')) ?>" class="flex w-full items-center justify-center gap-2 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-700 hover:bg-rose-100 transition min-h-[46px]">
                        <?= icon('log-out', 'w-4 h-4') ?>
                        <span>Sign out</span>
                    </a>
                    <p class="pt-1 text-center text-xs text-slate-500">
                        <a href="<?= e(appUrl('privacy.php')) ?>" class="inline-block px-2 py-2 hover:underline">Privacy</a>
                        <a href="<?= e(appUrl('terms.php')) ?>" class="inline-block px-2 py-2 hover:underline">Terms</a>
                    </p>
                </div>
            </div>
        </div>

        <!-- Dose Alarm (filled and opened by assets/js/alarm.js) -->
        <div id="mm-alarm-modal" class="modal-backdrop no-print" aria-hidden="true" role="alertdialog" aria-modal="true" aria-labelledby="mm-alarm-title">
            <div class="modal-panel max-w-sm">
                <div class="mx-auto mb-3 h-1.5 w-10 rounded-full bg-slate-200 md:hidden"></div>
                <div class="flex items-center gap-3 mb-4">
                    <span class="inline-flex h-11 w-11 items-center justify-center rounded-full bg-teal-700 text-white shrink-0">
                        <?= icon('bell', 'w-5 h-5') ?>
                    </span>
                    <div>
                        <h2 id="mm-alarm-title" class="text-lg font-bold text-slate-900">Medicines due now</h2>
                        <p class="text-sm text-slate-500">Mark them as taken on the Today page.</p>
                    </div>
                </div>
                <ul id="mm-alarm-list" class="space-y-2"></ul>
                <div class="mt-5 grid grid-cols-2 gap-3">
                    <button type="button" data-close-modal="mm-alarm-modal" class="btn-secondary">Stop</button>
                    <a href="<?= e(appUrl('modules/dashboard/index.php')) ?>" class="btn-primary">Open Today</a>
                </div>
            </div>
        </div>

        <!-- Custom Confirmation Modal -->
        <div id="mm-confirm-modal" class="modal-backdrop no-print" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="mm-confirm-title">
            <div class="modal-panel max-w-sm">
                <div class="mx-auto mb-3 h-1.5 w-10 rounded-full bg-slate-200 md:hidden"></div>
                <div class="flex items-start gap-3">
                    <span class="inline-flex h-10 w-10 items-center justify-center rounded-full bg-rose-50 text-rose-600 shrink-0">
                        <?= icon('alert-triangle', 'w-5 h-5') ?>
                    </span>
                    <div>
                        <h3 id="mm-confirm-title" class="text-base font-bold text-slate-900">Confirm deletion</h3>
                        <p id="mm-confirm-message" class="mt-1 text-sm text-slate-600">This action cannot be undone.</p>
                    </div>
                </div>
                <div class="mt-6 grid grid-cols-2 gap-3">
                    <button type="button" data-close-modal="mm-confirm-modal" class="btn-secondary">Cancel</button>
                    <button type="button" id="mm-confirm-accept" class="inline-flex items-center justify-center min-h-[46px] rounded-xl bg-rose-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-rose-700 transition cursor-pointer">Delete</button>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Toast Container -->
    <div id="mm-toast-container" class="no-print" aria-live="polite"></div>

    <?php $flash = getFlash(); ?>
    <?php if ($flash !== null): ?>
        <div id="mm-flash-data" data-type="<?= e($flash['type'] ?? 'info') ?>" data-message="<?= e($flash['message'] ?? '') ?>" class="hidden"></div>
    <?php endif; ?>

    <script src="<?= e(assetUrl('assets/js/app.js')) ?>"></script>
    <?php if (isAuthenticated()): ?>
    <script>window.MM_CATALOG_API = <?= json_encode(appUrl('modules/medicines/catalog_search.php')) ?>;</script>
    <script src="<?= e(assetUrl('assets/js/catalog_autocomplete.js')) ?>"></script>
    <?php
    $alarmStmt = getDbConnection()->prepare('SELECT enabled FROM alarm_settings WHERE user_id = ?');
    $alarmStmt->execute([(int) $_SESSION['user_id']]);
    $alarmClient = [
        'api' => appUrl('modules/alarms/api.php'),
        'csrf' => csrfToken(),
        'user' => (int) $_SESSION['user_id'],
        'enabled' => (int) $alarmStmt->fetchColumn() === 1,
    ];
    ?>
    <script>window.MM_ALARM = <?= json_encode($alarmClient) ?>;</script>
    <script src="<?= e(assetUrl('assets/js/alarm.js')) ?>"></script>
    <?php endif; ?>
    <script>
      if ('serviceWorker' in navigator) {
        window.addEventListener('load', function () {
          navigator.serviceWorker.register('<?= e(appUrl('sw.js')) ?>', {
            scope: '<?= e(appUrl('')) ?>'
          }).catch(function () {});
        });
      }
    </script>
</body>
</html>
