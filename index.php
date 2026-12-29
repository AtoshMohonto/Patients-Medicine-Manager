<?php
require_once __DIR__ . '/includes/auth.php';

// The admin can look at the page while signed in (Admin > Home Page & Name)
$previewAsGuest = isset($_GET['preview']) && isAuthenticated() && isAdmin();
if (isAuthenticated() && !$previewAsGuest) {
    header('Location: ' . appUrl('modules/dashboard/index.php'));
    exit;
}

$fullTitle = appShortName() . ' — Free Medicine Tracker & Dose Reminder for Families';
$pageDescription = 'Tick off daily doses, get medicine alarms, track stock and expiry dates, and keep prescriptions for your whole family. Free, private, works on any phone.';
$pagePath = '';

// Texts, questions and what is shown: includes/site_content.php, changed under Admin > Home Page & Name
$shownMore = array_filter(siteMoreFeatures(), 'siteShows', ARRAY_FILTER_USE_KEY);
$mainFeatures = ['Dose alarms', 'Daily dose checklist', 'Know when to buy more', 'Everyone at home', 'Blood pressure and sugar', 'Show it to the doctor'];
$faqs = siteShows('faq') ? siteFaqs() : [];
$structuredData = [
    '@context' => 'https://schema.org',
    '@graph' => [
        [
            '@type' => 'WebApplication',
            'name' => appShortName(),
            'alternateName' => appName(),
            'url' => siteUrl(''),
            'description' => $pageDescription,
            'applicationCategory' => 'HealthApplication',
            'operatingSystem' => 'Android, iOS, Windows, macOS, Linux',
            'browserRequirements' => 'Requires a modern web browser',
            'image' => siteUrl('assets/icons/icon-512.png'),
            'inLanguage' => ['en', 'bn'],
            'offers' => ['@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'BDT'],
            'featureList' => array_merge($mainFeatures, array_column(siteMoreFeatures(), 1)),
        ],
    ],
];
if ($faqs !== []) {
    $structuredData['@graph'][] = [
        '@type' => 'FAQPage',
        'mainEntity' => array_map(static fn (array $faq): array => [
            '@type' => 'Question',
            'name' => $faq[0],
            'acceptedAnswer' => ['@type' => 'Answer', 'text' => $faq[1]],
        ], $faqs),
    ];
}
require_once __DIR__ . '/includes/header.php';
?>
<main class="flex-1">
    <!-- What it is: one day of medicines as a picture -->
    <section class="py-6 sm:py-14 lg:py-20">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 grid grid-cols-1 gap-5 sm:gap-8 lg:gap-14<?= siteShows('hero_picture') ? ' lg:grid-cols-2' : '' ?> items-center">
            <div class="min-w-0">
                <h1 class="text-2xl sm:text-5xl font-bold tracking-tight text-slate-900 leading-[1.25] sm:leading-[1.15] break-words"><?= e(siteText('hero_title')) ?></h1>
                <p class="mt-1.5 sm:mt-4 text-sm sm:text-lg text-slate-600"><?= e(siteText('hero_text')) ?></p>
                <div class="mt-4 sm:mt-8 flex flex-wrap gap-2.5 sm:gap-3">
                    <a href="<?= e(appUrl('modules/auth/register.php')) ?>" class="btn-primary flex-auto sm:flex-none px-4 sm:px-7">
                        <span><?= e(siteText('hero_button')) ?></span>
                        <?= icon('arrow-right', 'w-4 h-4') ?>
                    </a>
                    <a href="<?= e(appUrl('modules/auth/login.php')) ?>" class="btn-secondary flex-auto sm:flex-none px-4 sm:px-7">
                        <span>Sign in</span>
                    </a>
                </div>
            </div>

            <?php if (siteShows('hero_picture')): ?>
            <div class="app-card rounded-3xl overflow-hidden w-full max-w-xl mx-auto">
                <div class="hm-sky" aria-hidden="true">
                    <svg viewBox="0 0 360 120" class="block w-full">
                        <path class="hm-path" d="M60 84 Q180 -20 300 84"/>
                        <path class="hm-path hm-path-done" pathLength="100" d="M60 84 Q180 -20 300 84"/>
                        <circle class="hm-now" r="7"/>
                    </svg>
                    <span class="hm-stop hm-stop-1"><?= icon('sunrise', 'w-5 h-5 sm:w-6 sm:h-6') ?></span>
                    <span class="hm-stop hm-stop-2"><?= icon('sun', 'w-5 h-5 sm:w-6 sm:h-6') ?></span>
                    <span class="hm-stop hm-stop-3"><?= icon('moon', 'w-5 h-5 sm:w-6 sm:h-6') ?></span>
                </div>
                <ol class="grid grid-cols-3 text-center px-1 pt-2.5 sm:pt-4">
                    <?php foreach ([['Morning', '8:00', ['a', 'b'], true], ['Noon', '2:00', ['c'], true], ['Night', '9:00', ['a'], false]] as [$slot, $time, $pills, $taken]): ?>
                        <li class="px-1">
                            <p class="text-sm font-semibold leading-tight text-slate-900"><?= e($slot) ?></p>
                            <p class="text-xs text-slate-500 tabular-nums"><?= e($time) ?></p>
                            <p class="flex h-9 sm:h-14 items-center justify-center gap-1.5" aria-hidden="true">
                                <?php foreach ($pills as $pill): ?><span class="hm-pill hm-pill-<?= $pill ?>"></span><?php endforeach; ?>
                            </p>
                            <p>
                                <?php if ($taken): ?>
                                    <span class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-semibold text-emerald-700"><?= icon('check', 'w-3.5 h-3.5') ?><span>Taken</span></span>
                                <?php else: ?>
                                    <span class="inline-flex items-center gap-1 rounded-full bg-amber-50 px-2 py-0.5 text-xs font-semibold text-amber-800"><?= icon('bell', 'w-3.5 h-3.5') ?><span>Due</span></span>
                                <?php endif; ?>
                            </p>
                        </li>
                    <?php endforeach; ?>
                </ol>
                <div class="px-4 pt-3 pb-3 sm:p-5">
                    <div class="grid grid-cols-4 gap-1.5" aria-hidden="true">
                        <i class="hm-seg is-on"></i><i class="hm-seg is-on"></i><i class="hm-seg is-on"></i><i class="hm-seg"></i>
                    </div>
                    <p class="mt-1.5 sm:mt-2.5 text-center text-xs sm:text-sm font-semibold text-slate-700">3 of 4 taken</p>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </section>

    <?php if (siteShows('steps')): ?>
    <!-- How to use it -->
    <section class="py-6 sm:py-14 bg-white border-t border-slate-200/80">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8">
            <h2 class="text-lg sm:text-3xl font-bold tracking-tight text-slate-900"><?= e(siteText('steps_title')) ?></h2>
            <ol class="hm-steps mt-3 sm:mt-8">
                <li>
                    <div class="hm-art" aria-hidden="true">
                        <div class="hm-field"><span class="hm-pill hm-pill-a hm-pill-s"></span><span>Napa 500</span></div>
                        <div class="hm-times">
                            <span class="hm-time is-on"><?= icon('sunrise', '') ?></span>
                            <span class="hm-time"><?= icon('sun', '') ?></span>
                            <span class="hm-time is-on"><?= icon('moon', '') ?></span>
                        </div>
                    </div>
                    <h3 class="hm-step-title"><span class="hm-num">1</span><span><?= e(siteText('step_1')) ?></span></h3>
                </li>
                <li>
                    <div class="hm-art" aria-hidden="true">
                        <div class="hm-ring"><span class="hm-bell"><?= icon('bell', '') ?></span><span class="hm-clock">8:00</span></div>
                    </div>
                    <h3 class="hm-step-title"><span class="hm-num">2</span><span><?= e(siteText('step_2')) ?></span></h3>
                </li>
                <li>
                    <div class="hm-art" aria-hidden="true">
                        <div class="hm-ring"><span class="hm-pill hm-pill-a"></span><span class="hm-tick"><?= icon('check', '') ?></span></div>
                    </div>
                    <h3 class="hm-step-title"><span class="hm-num">3</span><span><?= e(siteText('step_3')) ?></span></h3>
                </li>
            </ol>
        </div>
    </section>
    <?php endif; ?>

    <?php if (siteShows('glance') || ($shownMore !== [] && siteShows('more'))): ?>
    <!-- What else it shows you -->
    <section class="py-6 sm:py-14 border-t border-slate-200/80">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 space-y-5 sm:space-y-8">
            <?php if (siteShows('glance')): ?>
            <div>
                <h2 class="text-lg sm:text-3xl font-bold tracking-tight text-slate-900"><?= e(siteText('glance_title')) ?></h2>
                <div class="hm-tiles mt-3 sm:mt-8">
                    <?php if (siteShows('tile_stock')): ?>
                    <article class="hm-tile">
                        <h3><?= e(siteText('tile_stock')) ?></h3>
                        <div class="hm-tile-art">
                            <div class="hm-strip" aria-hidden="true"><?php for ($i = 0; $i < 10; $i++): ?><i<?= $i < 6 ? ' class="is-out"' : '' ?>></i><?php endfor; ?></div>
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-50 px-2.5 py-1 text-xs sm:text-sm font-semibold text-amber-800"><?= icon('package', 'w-4 h-4') ?><span>4 left</span></span>
                        </div>
                    </article>
                    <?php endif; ?>

                    <?php if (siteShows('tile_family')): ?>
                    <article class="hm-tile">
                        <h3><?= e(siteText('tile_family')) ?></h3>
                        <ul class="hm-tile-art hm-people">
                            <?php foreach ([['Father', 3, 3], ['Mother', 2, 1], ['Child', 1, 1]] as [$person, $doses, $done]): ?>
                                <li>
                                    <span class="hm-face<?= $doses === $done ? ' is-done' : '' ?>" aria-hidden="true"><?= icon('user', '') ?></span>
                                    <span class="text-xs sm:text-sm font-semibold text-slate-900"><?= e($person) ?></span>
                                    <span class="text-xs font-semibold tabular-nums text-slate-600"><?= $done ?>/<?= $doses ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </article>
                    <?php endif; ?>

                    <?php if (siteShows('tile_vitals')): ?>
                    <article class="hm-tile">
                        <h3><?= e(siteText('tile_vitals')) ?></h3>
                        <div class="hm-tile-art hm-bp">
                            <svg viewBox="0 0 240 84" preserveAspectRatio="none" aria-hidden="true">
                                <path style="stroke: var(--chart-1)" d="M4 14 L50 26 L96 18 L142 30 L188 24 L236 28"/>
                                <path style="stroke: var(--chart-2)" d="M4 62 L50 70 L96 60 L142 68 L188 64 L236 66"/>
                            </svg>
                            <p class="hm-reading">120<span>80</span></p>
                        </div>
                    </article>
                    <?php endif; ?>

                    <?php if (siteShows('tile_doctor')): ?>
                    <article class="hm-tile">
                        <h3><?= e(siteText('tile_doctor')) ?></h3>
                        <div class="hm-tile-art">
                            <span class="hm-sheet" aria-hidden="true"><?= icon('file-text', 'w-5 h-5 sm:w-7 sm:h-7') ?><i></i><i></i><i></i></span>
                            <span class="text-slate-400" aria-hidden="true"><?= icon('arrow-right', 'w-4 h-4 sm:w-5 sm:h-5') ?></span>
                            <span class="hm-face is-done" aria-hidden="true"><?= icon('stethoscope', '') ?></span>
                        </div>
                    </article>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            <?php if ($shownMore !== [] && siteShows('more')): ?>
            <div>
                <h2 class="text-sm font-semibold text-slate-700"><?= e(siteText('more_title')) ?></h2>
                <ul class="mt-2 sm:mt-3 flex flex-wrap gap-1.5 sm:gap-2">
                    <?php foreach ($shownMore as [$iconName, $label]): ?>
                        <li class="inline-flex items-center gap-1.5 sm:gap-2 rounded-full border border-slate-200 bg-white px-2.5 py-1 sm:px-3.5 sm:py-2 text-xs sm:text-sm font-medium text-slate-700"><span class="text-teal-700"><?= icon($iconName, 'w-3.5 h-3.5 sm:w-4 sm:h-4') ?></span><span><?= e($label) ?></span></li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <?php endif; ?>
        </div>
    </section>
    <?php endif; ?>

    <?php if ($faqs !== []): ?>
    <section class="py-6 sm:py-14 bg-white border-t border-slate-200/80">
        <div class="max-w-3xl mx-auto px-4 sm:px-6">
            <h2 class="text-lg sm:text-3xl font-bold tracking-tight text-slate-900"><?= e(siteText('faq_title')) ?></h2>
            <div class="mt-1 sm:mt-4 divide-y divide-slate-200">
                <?php foreach ($faqs as [$question, $answer]): ?>
                    <details class="group">
                        <summary class="flex items-center justify-between gap-4 py-2 sm:py-4 min-h-[44px] cursor-pointer list-none text-sm sm:text-[15px] font-semibold text-slate-900">
                            <h3 class="min-w-0 break-words"><?= e($question) ?></h3>
                            <span class="shrink-0 text-slate-400 group-open:rotate-90 transition-transform"><?= icon('chevron-right', 'w-4 h-4') ?></span>
                        </summary>
                        <p class="pb-3 sm:pb-4 text-sm text-slate-600 leading-relaxed break-words"><?= e($answer) ?></p>
                    </details>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
    <?php endif; ?>
</main>
<?php
require __DIR__ . '/includes/public_footer.php';
require_once __DIR__ . '/includes/footer.php';
?>
