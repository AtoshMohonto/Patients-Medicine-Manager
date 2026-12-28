<?php
require_once __DIR__ . '/includes/auth.php';

if (isAuthenticated()) {
    header('Location: ' . appUrl('modules/dashboard/index.php'));
    exit;
}

$fullTitle = APP_SHORT_NAME . ' — Free Medicine Tracker & Dose Reminder for Families';
$pageDescription = 'Tick off daily doses, get medicine alarms, track stock and expiry dates, and keep prescriptions for your whole family. Free, private, works on any phone.';
$pagePath = '';

$features = [
    ['icon' => 'heart-pulse', 'title' => 'Daily dose checklist', 'desc' => 'See morning, noon and night doses in one place and tick each one off with a tap.'],
    ['icon' => 'bell', 'title' => 'Dose alarms', 'desc' => 'Rings at the times you choose, also every 6 or 8 hours, and once more if a dose is still not marked as taken.'],
    ['icon' => 'package', 'title' => 'Stock and expiry', 'desc' => 'Stock goes down as doses are taken. Low stock, expired medicines and opened eye drops are pointed out.'],
    ['icon' => 'users', 'title' => 'Whole family', 'desc' => 'Separate schedules for parents, children and others, with stock they can share.'],
    ['icon' => 'bell', 'title' => 'Family alerts', 'desc' => 'A son or daughter can be told when a parent misses a dose, after the parent invites them.'],
    ['icon' => 'activity', 'title' => 'Blood pressure and sugar', 'desc' => 'Write down readings and see them as a chart.'],
    ['icon' => 'file-text', 'title' => 'Prescriptions', 'desc' => 'Keep the doctor, the course length and a photo or PDF of every prescription together.'],
    ['icon' => 'shopping-bag', 'title' => 'Pharmacy prices', 'desc' => 'Log what you paid and see which pharmacy sells a medicine for less.'],
    ['icon' => 'calendar', 'title' => 'Refills and doctor visits', 'desc' => 'Reminders for refills and monthly injections, plus upcoming appointments.'],
    ['icon' => 'printer', 'title' => 'Reports for the doctor', 'desc' => 'Print medicines, readings and test results, save them as PDF, or send a private link by WhatsApp.'],
    ['icon' => 'download', 'title' => 'Your data stays yours', 'desc' => 'Download everything as a CSV file, bring in a medicine list from Excel, or delete your account.'],
];
$faqs = [
    ['Is ' . APP_SHORT_NAME . ' free?', 'Yes. Creating an account and all features are free.'],
    ['Does it work on my phone?', 'Yes. Open the site in the browser of any modern Android phone, iPhone or computer. You can also add it to the home screen, and it then opens like a normal app.'],
    ['Can I manage medicines for my parents or children?', 'Yes. Add each person under Family Hub. Everyone gets their own schedule and history, and two people can use the same box of medicine as shared stock.'],
    ['How do medicine reminders work?', 'You choose a time for morning, noon and night. The app rings when doses are due and again 15 minutes later if they are not marked as taken. If you allow notifications, they can also arrive while the app is closed.'],
    ['Can my children know if I miss a medicine?', 'Yes. Invite them under Family Alerts. When a dose is not marked as taken after 30, 60 or 120 minutes, they are told. You can stop this at any time.'],
    ['Is it available in Bangla?', 'Yes. Switch between English and Bangla with one tap. There is also a dark mode and larger text.'],
    ['Who can see my health information?', 'Only you can open your records, unless you invite a relative to family alerts or send someone a report link. There are no ads and no tracking. The privacy policy explains what is stored and how to delete it.'],
    ['Does it give medical advice?', 'No. It keeps records and reminds you. It does not check doses or drug interactions, so always follow your doctor or pharmacist.'],
];
$structuredData = [
    '@context' => 'https://schema.org',
    '@graph' => [
        [
            '@type' => 'WebApplication',
            'name' => APP_SHORT_NAME,
            'alternateName' => APP_NAME,
            'url' => siteUrl(''),
            'description' => $pageDescription,
            'applicationCategory' => 'HealthApplication',
            'operatingSystem' => 'Android, iOS, Windows, macOS, Linux',
            'browserRequirements' => 'Requires a modern web browser',
            'image' => siteUrl('assets/icons/icon-512.png'),
            'inLanguage' => ['en', 'bn'],
            'offers' => ['@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'BDT'],
            'featureList' => array_column($features, 'title'),
        ],
        [
            '@type' => 'FAQPage',
            'mainEntity' => array_map(static fn (array $faq): array => [
                '@type' => 'Question',
                'name' => $faq[0],
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => $faq[1]],
            ], $faqs),
        ],
    ],
];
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
                        Never lose track of a medicine again.
                    </h1>

                    <p class="mt-4 text-base sm:text-lg text-slate-600 leading-relaxed max-w-xl">
                        <?= e(APP_SHORT_NAME) ?> is a free medicine tracker for you and your family. Tick off today's doses, get an alarm when one is due, and know when stock runs low or a medicine expires.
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
                        <span class="inline-flex items-center gap-1.5"><?= icon('check-circle', 'w-4 h-4 text-teal-600') ?> No ads, no tracking</span>
                    </div>
                </div>

                <!-- Watch-App Inspired Glanceable Preview Card -->
                <div class="app-card rounded-[28px] p-5 sm:p-6 max-w-md w-full mx-auto">
                    <div class="rounded-2xl bg-gradient-to-br from-teal-700 to-teal-900 p-5 text-white flex items-center justify-between gap-4">
                        <div>
                            <p class="text-[11px] font-semibold uppercase tracking-wider text-teal-200">Today's Progress</p>
                            <p class="mt-1 text-2xl font-bold tabular-nums">3 of 4 taken</p>
                            <p class="mt-1 text-xs text-teal-100">Next dose tonight</p>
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
                <h2 class="text-2xl sm:text-3xl font-bold tracking-tight text-slate-900">What it does for you</h2>
                <p class="mt-2.5 text-sm sm:text-base text-slate-600">One place for the medicines of the whole household.</p>
            </div>

            <div class="mt-8 grid gap-4 sm:gap-5 sm:grid-cols-2 lg:grid-cols-3">
                <?php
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

    <section class="py-12 sm:py-16 border-t border-slate-200/80">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8">
            <h2 class="text-2xl sm:text-3xl font-bold tracking-tight text-slate-900">Start in three steps</h2>
            <ol class="mt-8 grid gap-6 sm:grid-cols-3">
                <?php foreach ([
                    ['Add your medicines', 'Type the name and how often you take it, for example 1-0-1 for morning and night.'],
                    ['Choose your alarm times', 'Set a time for morning, noon and night, and allow notifications.'],
                    ['Tap when taken', 'The dose is logged and the stock goes down by itself.'],
                ] as $i => [$step, $text]): ?>
                    <li class="flex gap-4">
                        <span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-teal-700 text-sm font-bold text-white"><?= $i + 1 ?></span>
                        <div>
                            <h3 class="text-[15px] font-semibold text-slate-900"><?= e($step) ?></h3>
                            <p class="mt-1 text-sm text-slate-600 leading-relaxed"><?= e($text) ?></p>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ol>
        </div>
    </section>

    <section class="py-12 sm:py-16 bg-white border-t border-slate-200/80">
        <div class="max-w-3xl mx-auto px-4 sm:px-6">
            <h2 class="text-2xl sm:text-3xl font-bold tracking-tight text-slate-900">Common questions</h2>
            <div class="mt-6 divide-y divide-slate-200">
                <?php foreach ($faqs as [$question, $answer]): ?>
                    <details class="group">
                        <summary class="flex items-center justify-between gap-4 py-4 min-h-[52px] cursor-pointer list-none text-[15px] font-semibold text-slate-900">
                            <h3><?= e($question) ?></h3>
                            <span class="shrink-0 text-slate-400 group-open:rotate-90 transition-transform"><?= icon('chevron-right', 'w-4 h-4') ?></span>
                        </summary>
                        <p class="pb-4 text-sm text-slate-600 leading-relaxed"><?= e($answer) ?></p>
                    </details>
                <?php endforeach; ?>
            </div>
            <a href="<?= e(appUrl('modules/auth/register.php')) ?>" class="btn-primary mt-8 w-full sm:w-auto sm:px-7">
                <span>Create free account</span>
                <?= icon('arrow-right', 'w-4 h-4') ?>
            </a>
        </div>
    </section>
</main>
<?php
require __DIR__ . '/includes/public_footer.php';
require_once __DIR__ . '/includes/footer.php';
?>
