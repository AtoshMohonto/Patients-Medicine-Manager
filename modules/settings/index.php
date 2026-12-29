<?php
require_once __DIR__ . '/../../includes/auth.php';
requireAuth();

$choices = [
    'language' => ['Language', 'mm_lang', APP_LANGUAGES, 'en'],
    'theme' => ['Appearance', 'mm_theme', APP_THEMES, 'auto'],
    'text' => ['Text size', 'mm_text', APP_TEXT_SIZES, 'normal'],
];
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf()) {
        $error = 'Your session expired. Please submit the form again.';
    } else {
        foreach ($choices as $field => [, $cookie, $allowed]) {
            $value = $_POST[$field] ?? '';
            if (!is_string($value) || !isset($allowed[$value])) {
                continue;
            }
            if ($field === 'language') {
                saveLanguage(getDbConnection(), (int) $_SESSION['user_id'], $value);
            } else {
                setPreference($cookie, $value);
            }
        }
        setFlash('success', 'Settings saved.');
        header('Location: ' . appUrl('modules/settings/index.php'));
        exit;
    }
}

$pageTitle = 'Settings';
require_once __DIR__ . '/../../includes/header.php';
?>
<div class="flex-1 flex">
    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>
    <main class="flex-1 min-w-0 p-4 sm:p-6 lg:p-8 mobile-nav-spacer">
        <div class="max-w-xl mx-auto space-y-5">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">Settings</h1>
                <p class="mt-0.5 text-sm text-slate-500">Appearance and text size apply to this device.</p>
            </div>
            <?php if ($error !== null): ?>
                <div class="flex items-start gap-2.5 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-700" role="alert">
                    <?= icon('alert-circle', 'w-4 h-4 shrink-0 mt-0.5') ?>
                    <span><?= e($error) ?></span>
                </div>
            <?php endif; ?>
            <form method="post" action="<?= e(appUrl('modules/settings/index.php')) ?>" class="space-y-5">
                <?= csrfField() ?>
                <?php foreach ($choices as $field => [$label, $cookie, $allowed, $default]):
                    $current = $field === 'language' ? currentLanguage() : preference($cookie, $allowed, $default); ?>
                    <fieldset class="app-card rounded-3xl p-5 sm:p-6">
                        <legend class="sr-only"><?= e($label) ?></legend>
                        <p class="text-base font-bold text-slate-900 mb-3" aria-hidden="true"><?= e($label) ?></p>
                        <div class="space-y-2">
                            <?php foreach ($allowed as $value => $name): ?>
                                <label class="flex items-center gap-3 rounded-2xl border border-slate-200 bg-slate-50 px-4 min-h-[48px] cursor-pointer">
                                    <input type="radio" name="<?= e($field) ?>" value="<?= e($value) ?>" class="h-5 w-5 accent-teal-700" <?= $current === $value ? 'checked' : '' ?>>
                                    <span class="<?= $field !== 'text' ? 'text-sm' : ['normal' => 'text-sm', 'large' => 'text-base', 'xlarge' => 'text-lg'][$value] ?> font-medium text-slate-800"><?= e($name) ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </fieldset>
                <?php endforeach; ?>
                <button type="submit" class="btn-primary w-full">
                    <?= icon('check', 'w-4 h-4') ?>
                    <span>Save settings</span>
                </button>
            </form>
            <div class="app-card rounded-3xl p-5 sm:p-6 space-y-2">
                <h2 class="text-base font-bold text-slate-900">Account</h2>
                <a href="<?= e(appUrl('modules/auth/change_password.php')) ?>" class="flex items-center gap-3 min-h-[44px] text-sm font-semibold text-teal-700"><?= icon('lock', 'w-4 h-4') ?> Change password</a>
                <a href="<?= e(appUrl('modules/data/index.php')) ?>" class="flex items-center gap-3 min-h-[44px] text-sm font-semibold text-teal-700"><?= icon('download', 'w-4 h-4') ?> Import &amp; Export</a>
                <a href="<?= e(appUrl('modules/settings/reset.php')) ?>" class="flex items-center gap-3 min-h-[44px] text-sm font-semibold text-rose-600"><?= icon('repeat', 'w-4 h-4') ?> Reset data</a>
            </div>
        </div>
    </main>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
