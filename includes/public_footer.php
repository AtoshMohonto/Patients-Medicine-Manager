    <footer class="border-t border-slate-200/80 py-6">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 flex flex-col sm:flex-row items-center justify-between gap-2 text-xs text-slate-600">
            <span>&copy; <?= date('Y') ?> <?= e(APP_NAME) ?></span>
            <nav class="flex items-center gap-1" aria-label="Legal">
                <a href="<?= e(appUrl('privacy.php')) ?>" class="inline-flex items-center min-h-[44px] px-3 font-medium hover:text-teal-700">Privacy</a>
                <a href="<?= e(appUrl('terms.php')) ?>" class="inline-flex items-center min-h-[44px] px-3 font-medium hover:text-teal-700">Terms</a>
            </nav>
        </div>
    </footer>
