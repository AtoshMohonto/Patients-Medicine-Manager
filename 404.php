<?php
require_once __DIR__ . '/includes/auth.php';
http_response_code(404);

$pageTitle = 'Page not found';
require_once __DIR__ . '/includes/header.php';
?>
<main class="flex-1 flex items-center justify-center px-4 py-16 text-center">
    <div>
        <h1 class="text-2xl font-bold tracking-tight text-slate-900">Page not found</h1>
        <p class="mt-2 text-sm text-slate-600">The address may be mistyped, or the page has moved.</p>
        <a href="<?= e(appUrl('')) ?>" class="btn-primary mt-6">Go to <?= e(appShortName()) ?></a>
    </div>
</main>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
