<?php
require_once __DIR__ . '/auth.php';
// Public pages set $pagePath (their address) and $pageDescription. All other pages are private
// or useless as a search result, so search engines are told to leave them out.
$pageTitle = $fullTitle ?? (isset($pageTitle) && $pageTitle !== '' ? $pageTitle . ' — ' . appShortName() : appName());
$isPublicPage = isset($pagePath);
$pageDescription ??= 'Daily medicine checklist, dose alarms, stock and prescriptions for you and your family.';
$isLoggedIn = isAuthenticated() && empty($previewAsGuest); // the admin looks at the home page as a visitor sees it
$language = currentLanguage();
if ($language !== ($_COOKIE['mm_lang'] ?? 'en') || isset($_GET['lang'])) {
    if ($isLoggedIn) {
        saveLanguage(getDbConnection(), (int) $_SESSION['user_id'], $language);
    } else {
        setPreference('mm_lang', $language);
    }
}
$pageTitle = translateText($pageTitle);
$pageDescription = translateText($pageDescription);
$theme = preference('mm_theme', APP_THEMES, 'auto');
$languageUrl = static function (string $lang): string {
    $query = array_filter($_GET, 'is_string');
    unset($query['lang']);
    return '?' . http_build_query($query + ['lang' => $lang]);
};
$publicUrl = static fn (string $lang): string => siteUrl($pagePath) . ($lang === 'en' ? '' : '?lang=' . $lang);

header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'");
if (isProduction() && isHttps()) {
    header('Strict-Transport-Security: max-age=31536000');
}
if (!$isPublicPage) {
    header('X-Robots-Tag: noindex, nofollow');
}
if ($language !== 'en') {
    ob_start('translateHtml');
}
?><!DOCTYPE html>
<html lang="<?= e($language) ?>" data-theme="<?= $theme === 'dark' ? 'dark' : 'light' ?>" data-text="<?= e(preference('mm_text', APP_TEXT_SIZES, 'normal')) ?>" data-menu="<?= e(preference('mm_menu', ['wide' => 1, 'small' => 1], 'wide')) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#0f766e">
<?php if ($theme === 'auto'): ?>
    <script>if (window.matchMedia && matchMedia('(prefers-color-scheme: dark)').matches) document.documentElement.setAttribute('data-theme', 'dark');</script>
<?php endif; ?>
    <meta name="description" content="<?= e($pageDescription) ?>">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="<?= e(appShortName($language)) ?>">
    <title><?= e($pageTitle) ?></title>
    <link rel="manifest" href="<?= e(appUrl('seo.php?file=manifest')) ?>">
    <link rel="icon" type="image/svg+xml" href="<?= e(appUrl('assets/icons/icon.svg')) ?>">
    <link rel="icon" type="image/png" sizes="192x192" href="<?= e(appUrl('assets/icons/icon-192.png')) ?>">
    <link rel="apple-touch-icon" sizes="192x192" href="<?= e(appUrl('assets/icons/icon-192.png')) ?>">
<?php if ($isPublicPage): ?>
    <link rel="canonical" href="<?= e($publicUrl($language)) ?>">
    <link rel="alternate" hreflang="en" href="<?= e($publicUrl('en')) ?>">
    <link rel="alternate" hreflang="bn" href="<?= e($publicUrl('bn')) ?>">
    <link rel="alternate" hreflang="x-default" href="<?= e($publicUrl('en')) ?>">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="<?= e(appShortName($language)) ?>">
    <meta property="og:title" content="<?= e($pageTitle) ?>">
    <meta property="og:description" content="<?= e($pageDescription) ?>">
    <meta property="og:url" content="<?= e($publicUrl($language)) ?>">
    <meta property="og:image" content="<?= e(siteUrl('assets/icons/share.png')) ?>">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta name="twitter:card" content="summary_large_image">
<?php else: ?>
    <meta name="robots" content="noindex, nofollow">
<?php endif; ?>
<?php if (!empty($structuredData)): ?>
    <script type="application/ld+json"><?= json_encode(translateTree($structuredData), JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?></script>
<?php endif; ?>
    <link rel="preload" href="<?= e(appUrl('assets/fonts/inter-latin.woff2')) ?>" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="<?= e(assetUrl('assets/css/style.css')) ?>">
    <link rel="stylesheet" href="<?= e(assetUrl('assets/css/tailwind.css')) ?>">
<?php if ($language !== 'en'): ?>
    <script src="<?= e(appUrl('i18n.php?lang=' . $language . '&v=' . base_convert((string) (int) filemtime(__DIR__ . "/lang/{$language}.php"), 10, 36))) ?>"></script>
<?php endif; ?>
    <script src="<?= e(assetUrl('assets/js/i18n.js')) ?>"></script>
</head>
<body class="min-h-screen bg-page text-slate-900">
    <div class="min-h-screen flex flex-col">
        <header class="sticky top-0 z-40 border-b border-slate-200/80 bg-white/85 backdrop-blur-md no-print" style="padding-top: var(--safe-top);">
            <div class="<?= $isLoggedIn ? 'px-4 sm:px-6 lg:px-8' : 'max-w-6xl mx-auto px-4 sm:px-6 lg:px-8' ?> h-16 flex items-center justify-between gap-2 sm:gap-4">
                <a href="<?= e(appUrl($isLoggedIn ? 'modules/dashboard/index.php' : '')) ?>" class="flex min-w-0 items-center gap-2 sm:gap-2.5">
                    <img src="<?= e(appUrl('assets/icons/icon-192.png')) ?>" alt="<?= e(appShortName()) ?>" class="h-8 w-8 sm:h-9 sm:w-9 rounded-xl shadow-sm shrink-0">
                    <div class="min-w-0 leading-tight<?= $isLoggedIn ? '' : ' brand-name' ?>">
                        <span class="block truncate text-[14px] sm:text-[15px] font-bold tracking-tight text-slate-900"><?= e(appShortName()) ?></span>
                        <?php if ($isLoggedIn): ?>
                            <span class="hidden sm:block text-[11px] font-medium text-slate-500">Patient Care Workspace</span>
                        <?php endif; ?>
                    </div>
                </a>

                <div class="flex items-center gap-1.5 sm:gap-3 shrink-0">
                    <?php $otherLanguage = $language === 'en' ? 'bn' : 'en'; ?>
                    <a href="<?= e($languageUrl($otherLanguage)) ?>" rel="nofollow" lang="<?= $otherLanguage ?>" class="inline-flex h-[38px] w-[38px] items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-600 hover:text-slate-900 hover:bg-slate-50 transition cursor-pointer text-xs font-bold" aria-label="<?= $otherLanguage === 'bn' ? 'বাংলা' : 'English' ?>"><?= $otherLanguage === 'bn' ? 'বাং' : 'EN' ?></a>
                    <button type="button" data-theme-toggle class="inline-flex h-[38px] w-[38px] items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-600 hover:text-slate-900 hover:bg-slate-50 transition cursor-pointer" aria-label="Switch between light and dark">
                        <span class="theme-icon-dark"><?= icon('moon', 'w-4 h-4') ?></span><span class="theme-icon-light"><?= icon('sun', 'w-4 h-4') ?></span>
                    </button>
                    <?php if ($isLoggedIn): ?>
                        <button type="button" data-pwa-install class="hidden inline-flex header-install items-center gap-1.5 rounded-xl border border-teal-200 bg-teal-50 px-3 py-2 text-xs font-semibold text-teal-800 hover:bg-teal-100 transition min-h-[38px]">
                            <?= icon('download', 'w-4 h-4') ?>
                            <span class="hidden sm:inline">Install App</span>
                        </button>
                        <button type="button" data-open-modal="mm-quick-add-modal" class="hidden md:inline-flex items-center gap-1.5 rounded-xl bg-teal-700 px-3.5 py-2 text-sm font-semibold text-white hover:bg-teal-800 transition shadow-sm">
                            <?= icon('plus', 'w-4 h-4') ?>
                            <span>Quick Add</span>
                        </button>
                        <div class="flex items-center gap-2 pl-2 border-l border-slate-200/80">
                            <span class="inline-flex h-9 w-9 items-center justify-center rounded-full bg-teal-50 text-teal-800 text-xs font-bold border border-teal-200/70" title="<?= e($_SESSION['name'] ?? 'Patient') ?>">
                                <?= e(currentUserInitials()) ?>
                            </span>
                            <span class="hidden lg:inline text-sm font-medium text-slate-700 max-w-[140px] truncate"><?= e($_SESSION['name'] ?? 'Patient') ?></span>
                            <a href="<?= e(appUrl('modules/settings/index.php')) ?>" class="hidden md:inline-flex h-[38px] w-[38px] items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-600 hover:text-slate-900 hover:bg-slate-50 transition" title="Settings" aria-label="Settings">
                                <?= icon('settings', 'w-4 h-4') ?>
                            </a>
                            <a href="<?= e(appUrl('modules/auth/login.php?logout=1')) ?>" class="hidden md:inline-flex items-center justify-center rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-600 hover:text-slate-900 hover:bg-slate-50 transition min-h-[38px]" title="Sign out">
                                <?= icon('log-out', 'w-4 h-4 mr-1.5') ?>
                                <span>Sign out</span>
                            </a>
                        </div>
                    <?php else: ?>
                        <a href="<?= e(appUrl('modules/auth/login.php')) ?>" class="hidden sm:inline-flex items-center rounded-xl px-2.5 sm:px-3.5 py-2 text-[13px] sm:text-sm font-semibold text-slate-700 hover:bg-slate-100 transition min-h-[40px] whitespace-nowrap">Sign in</a>
                        <a href="<?= e(appUrl('modules/auth/register.php')) ?>" class="inline-flex items-center rounded-xl bg-teal-700 px-3 sm:px-4 py-2 text-[13px] sm:text-sm font-semibold text-white hover:bg-teal-800 transition shadow-sm min-h-[40px] max-w-[42vw]"><span class="truncate"><?= e(siteText('header_button')) ?></span></a>
                    <?php endif; ?>
                </div>
            </div>
        </header>
