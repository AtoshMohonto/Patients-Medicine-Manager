<?php
require_once __DIR__ . '/includes/auth.php';

if (isAuthenticated()) {
    header('Location: ' . appUrl('modules/dashboard/index.php'));
    exit;
}

$pageTitle = 'Care & Medication Management';
require_once __DIR__ . '/includes/header.php';
?>
<main class="flex-1">
    <!-- Hero -->
    <section class="relative overflow-hidden py-12 sm:py-16 lg:py-24">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid gap-10 lg:grid-cols-[1.15fr_0.85fr] items-center">
                <div>
                    <div class="inline-flex items-center gap-2 rounded-full bg-teal-50 border border-teal-200/80 px-3.5 py-1.5 text-xs font-semibold text-teal-800">
                        <?= icon('shield', 'w-3.5 h-3.5') ?>
                        <span>Private Personal &amp; Family Care</span>
                    </div>

                    <h1 class="mt-5 text-3xl sm:text-5xl font-bold tracking-tight text-slate-900 leading-[1.12]">
                        Calm, effortless medication tracking for every day.
                    </h1>

                    <p class="mt-4 text-base sm:text-lg text-slate-600 leading-relaxed max-w-xl">
                        See today's doses at a glance, confirm intakes with a single tap, monitor stock and expiry dates, and organize prescriptions for yourself and your family.
                    </p>

                    <div class="mt-8 flex flex-col sm:flex-row gap-3">
                        <a href="<?= e(appUrl('modules/auth/register.php')) ?>" class="btn-primary sm:px-7">
                            <span>Create free account</span>
                            <?= icon('arrow-right', 'w-4 h-4') ?>
                        </a>
                        <a href="<?= e(appUrl('modules/auth/login.php')) ?>" class="btn-secondary sm:px-7">
                            <span>Sign in</span>
                        </a>
                    </div>

                    <div class="mt-8 flex flex-wrap items-center gap-x-6 gap-y-2 text-xs font-medium text-slate-500">
                        <span class="inline-flex items-center gap-1.5"><?= icon('check-circle', 'w-4 h-4 text-teal-600') ?> Installable on phone &amp; desktop</span>
                        <span class="inline-flex items-center gap-1.5"><?= icon('check-circle', 'w-4 h-4 text-teal-600') ?> Multi-member family support</span>
                        <span class="inline-flex items-center gap-1.5"><?= icon('check-circle', 'w-4 h-4 text-teal-600') ?> Real-time dose tracking</span>
                    </div>
                </div>

                <!-- Watch-App Inspired Glanceable Preview Card -->
                <div class="app-card rounded-[28px] p-5 sm:p-6 max-w-md w-full mx-auto">
                    <div class="rounded-2xl bg-gradient-to-br from-teal-700 to-teal-900 p-5 text-white flex items-center justify-between gap-4">
                        <div>
                            <p class="text-[11px] font-semibold uppercase tracking-wider text-teal-200">Today's Progress</p>
                            <p class="mt-1 text-2xl font-bold tabular-nums">3 of 4 taken</p>
                            <p class="mt-1 text-xs text-teal-100">Next dose at evening meal</p>
                        </div>
                        <div class="relative h-16 w-16 shrink-0 flex items-center justify-center">
                            <svg class="h-16 w-16 -rotate-90" viewBox="0 0 64 64" aria-hidden="true">
                                <circle cx="32" cy="32" r="26" fill="none" stroke="rgba(255,255,255,0.22)" stroke-width="6"/>
                                <circle cx="32" cy="32" r="26" fill="none" stroke="#ffffff" stroke-width="6" stroke-linecap="round" stroke-dasharray="163.36" stroke-dashoffset="40.84"/>
                            </svg>
                            <span class="absolute text-sm font-bold tabular-nums">75%</span>
                        </div>
                    </div>

                    <div class="mt-4 space-y-2.5">
                        <div class="flex items-center gap-3.5 rounded-2xl border border-emerald-200/80 bg-emerald-50/60 p-3.5">
                            <span class="inline-flex h-10 w-10 items-center justify-center rounded-full bg-emerald-600 text-white shrink-0">
                                <?= icon('check', 'w-5 h-5') ?>
                            </span>
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-semibold text-slate-900 truncate">Vitamin D3 · 1000 IU</p>
                                <p class="text-xs text-slate-500">Morning · After Meal</p>
                            </div>
                            <span class="text-xs font-semibold text-emerald-700 shrink-0">Taken</span>
                        </div>

                        <div class="flex items-center gap-3.5 rounded-2xl border border-slate-200 bg-white p-3.5">
                            <span class="inline-flex h-10 w-10 items-center justify-center rounded-full border-2 border-slate-300 bg-white text-slate-400 shrink-0">
                                <?= icon('clock', 'w-4 h-4') ?>
                            </span>
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-semibold text-slate-900 truncate">Amoxicillin · 500mg</p>
                                <p class="text-xs text-slate-500">Night · After Meal · 4 days left</p>
                            </div>
                            <span class="text-xs font-semibold text-slate-500 shrink-0">Due</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Core Features -->
    <section class="py-12 sm:py-16 bg-white border-t border-slate-200/80">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="max-w-2xl">
                <h2 class="text-2xl sm:text-3xl font-bold tracking-tight text-slate-900">Everything required for daily care</h2>
                <p class="mt-2.5 text-sm sm:text-base text-slate-600">Built to be fast, readable, and calm on both desktop screens and phones.</p>
            </div>

            <div class="mt-8 grid gap-4 sm:gap-5 sm:grid-cols-2 lg:grid-cols-3">
                <?php
                $features = [
                    ['icon' => 'heart-pulse', 'title' => 'One-Tap Dose Tracker', 'desc' => 'Confirm morning, noon, and night doses split by meal timing with a live daily progress ring.'],
                    ['icon' => 'file-text', 'title' => 'Prescription Records', 'desc' => 'Log multi-medicine plans linked to your doctor and store PDF or photo attachments securely.'],
                    ['icon' => 'package', 'title' => 'Stock & Expiry Alerts', 'desc' => 'Spot low-stock items and expired medicines early with instant search and status filters.'],
                    ['icon' => 'users', 'title' => 'Family Hub', 'desc' => 'Manage medications and prescriptions separately for parents, children, and dependents.'],
                    ['icon' => 'stethoscope', 'title' => 'Doctor Directory', 'desc' => 'Keep attending specialists, contact numbers, and consultation notes linked to treatments.'],
                    ['icon' => 'printer', 'title' => 'Printable Test Reports', 'desc' => 'Record lab test findings and export clean A4 reports ready for clinical visits.'],
                ];
                foreach ($features as $feature): ?>
                    <div class="rounded-2xl border border-slate-200/90 bg-slate-50/60 p-5">
                        <span class="inline-flex h-10 w-10 items-center justify-center rounded-xl bg-teal-50 text-teal-700 border border-teal-200/70">
                            <?= icon($feature['icon'], 'w-5 h-5') ?>
                        </span>
                        <h3 class="mt-4 text-[15px] font-semibold text-slate-900"><?= e($feature['title']) ?></h3>
                        <p class="mt-1.5 text-sm text-slate-600 leading-relaxed"><?= e($feature['desc']) ?></p>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <footer class="border-t border-slate-200/80 bg-[#f4f7f9] py-6">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 flex flex-col sm:flex-row items-center justify-between gap-2 text-xs text-slate-500">
            <span><?= e(APP_NAME) ?></span>
            <span>Designed for personal and family medication tracking</span>
        </div>
    </footer>
</main>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
