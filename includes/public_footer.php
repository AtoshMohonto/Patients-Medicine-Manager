<?php
// Footer of the public pages. What it shows is set under Admin > Home Page & Name.
$footerLinks = [];
foreach ([['footer_privacy', 'Privacy', 'privacy.php'], ['footer_terms', 'Terms', 'terms.php']] as [$footerKey, $footerLabel, $footerPath]) {
    if (siteShows($footerKey)) {
        $footerLinks[] = [$footerLabel, appUrl($footerPath), false];
    }
}
foreach (siteLinks() as [$footerLabel, $footerPath]) {
    $footerLinks[] = [$footerLabel, $footerPath, str_starts_with(strtolower($footerPath), 'http')];
}
$footerNote = siteText('footer_note');
$creditTag = siteCreditUrl() !== '' ? 'a' : 'span';
$footerTop = siteShows('footer_brand') || $footerLinks !== [] || $footerNote !== '';
$footerBottom = siteShows('footer_copyright') || siteShows('footer_credit') || siteShows('footer_admin');
if (!$footerTop && !$footerBottom) {
    return;
}
?>
    <footer class="border-t border-slate-200/80 bg-white text-slate-600 no-print">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-2 sm:py-4">
            <?php if ($footerTop): ?>
                <div class="flex flex-col sm:flex-row items-center justify-between gap-x-6">
                    <div class="min-w-0 text-center sm:text-left">
                        <?php if (siteShows('footer_brand')): ?>
                            <a href="<?= e(appUrl('')) ?>" class="inline-flex max-w-full items-center gap-2 min-h-[44px]">
                                <img src="<?= e(appUrl('assets/icons/icon-192.png')) ?>" alt="" width="28" height="28" class="h-7 w-7 rounded-lg shrink-0">
                                <span class="min-w-0 break-words text-[15px] font-bold tracking-tight text-slate-900"><?= e(appShortName()) ?></span>
                            </a>
                        <?php endif; ?>
                        <?php if ($footerNote !== ''): ?>
                            <p class="max-w-md py-1 text-xs leading-relaxed break-words"><?= e($footerNote) ?></p>
                        <?php endif; ?>
                    </div>
                    <?php if ($footerLinks !== []): ?>
                        <nav class="flex flex-wrap items-center justify-center text-[13px] font-medium" aria-label="Site links">
                            <?php foreach ($footerLinks as [$footerLabel, $footerPath, $footerNewTab]): ?>
                                <a href="<?= e($footerPath) ?>"<?= $footerNewTab ? ' target="_blank" rel="noopener"' : '' ?> class="inline-flex items-center min-h-[44px] px-3 hover:text-teal-700"><?= e($footerLabel) ?></a>
                            <?php endforeach; ?>
                        </nav>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <?php if ($footerBottom): ?>
                <div class="<?= $footerTop ? 'mt-1 sm:mt-2 border-t border-slate-200/80 pt-1 sm:pt-2 ' : '' ?>flex flex-col-reverse sm:flex-row items-center justify-between gap-x-6 text-xs">
                    <div class="flex flex-wrap items-center justify-center gap-x-3">
                        <?php if (siteShows('footer_copyright')): ?>
                            <span class="min-w-0 py-1 text-center break-words"><?= e(siteText('copyright')) ?></span>
                        <?php endif; ?>
                        <?php if (siteShows('footer_admin')): ?>
                            <a href="<?= e(appUrl('modules/auth/login.php?admin=1')) ?>" rel="nofollow" class="inline-flex items-center gap-1 min-h-[44px] px-1 hover:text-teal-700"><?= icon('lock', 'w-3 h-3') ?><span>Admin login</span></a>
                        <?php endif; ?>
                    </div>
                    <?php if (siteShows('footer_credit')): ?>
                        <div class="flex flex-wrap items-center justify-center gap-x-1.5">
                            <span><?= e(siteText('credit_text')) ?></span>
                            <<?= $creditTag ?><?php if ($creditTag === 'a'): ?> href="<?= e(siteCreditUrl()) ?>" target="_blank" rel="noopener"<?php endif; ?> class="inline-flex items-center gap-1.5 min-h-[44px] text-[13px] font-bold text-slate-900 hover:text-teal-700">
                                <?php if (siteShows('credit_logo')): ?><img src="<?= e(appUrl('assets/icons/sohojweb.webp')) ?>" alt="" width="35" height="22" class="h-[22px] w-auto shrink-0"><?php endif; ?>
                                <span><?= e(siteText('credit_name')) ?></span>
                            </<?= $creditTag ?>>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </footer>
