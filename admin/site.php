<?php
require_once __DIR__ . '/../includes/auth.php';
requireAuth('admin');

$pdo = getDbConnection();
$error = null;
$values = siteFormValues();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf()) {
        $error = 'Your session expired. Please submit the form again.';
        [$values] = siteReadForm($_POST);
    } elseif (($_POST['action'] ?? '') === 'reset') {
        $pdo->prepare('DELETE FROM app_settings WHERE setting_key = ?')->execute([SITE_CONTENT_KEY]);
        setFlash('success', 'The standard texts are back.');
        header('Location: ' . appUrl('admin/site.php'));
        exit;
    } else {
        [$values, $error] = siteReadForm($_POST);
        if ($error === null) {
            try {
                if (siteSaveContent($pdo, $values)) {
                    setFlash('success', 'Saved. The home page is updated.');
                    header('Location: ' . appUrl('admin/site.php'));
                    exit;
                }
                $error = 'This is too much text. Please shorten the answers.';
            } catch (Throwable $exception) {
                $error = userSafeError($exception, 'Could not save right now. Please try again.');
            }
        }
    }
}

$field = static function (string $name, string $label, string $value, int $max, string $language = '', bool $long = false): void {
    $attributes = 'name="' . e($name) . '" maxlength="' . $max . '"' . ($language !== '' ? ' lang="' . $language . '"' : '') . ' class="app-input"'; ?>
    <label class="block min-w-0">
        <span class="mb-1 block text-xs font-medium text-slate-500"><?= e($label) ?></span>
        <?php if ($long): ?>
            <textarea <?= $attributes ?> rows="3"><?= e($value) ?></textarea>
        <?php else: ?>
            <input type="text" value="<?= e($value) ?>" <?= $attributes ?>>
        <?php endif; ?>
    </label>
<?php };

$rowButtons = static function (): void { ?>
    <div class="flex items-center justify-end gap-1.5">
        <button type="button" data-row-up class="inline-flex h-10 w-10 items-center justify-center rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-50 cursor-pointer" aria-label="Move up"><?= icon('chevron-right', 'w-4 h-4 -rotate-90') ?></button>
        <button type="button" data-row-down class="inline-flex h-10 w-10 items-center justify-center rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-50 cursor-pointer" aria-label="Move down"><?= icon('chevron-right', 'w-4 h-4 rotate-90') ?></button>
        <button type="button" data-row-remove class="inline-flex min-h-[40px] items-center gap-1.5 rounded-xl px-3 text-sm font-semibold text-rose-700 hover:bg-rose-50 cursor-pointer"><?= icon('trash', 'w-4 h-4') ?><span>Remove</span></button>
    </div>
<?php };

$faqRow = static function (string $i, array $faq) use ($field, $rowButtons): void { ?>
    <li class="space-y-3 rounded-2xl border border-slate-200 p-4" data-row>
        <p class="text-sm font-semibold text-slate-900">Question</p>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <?php $field("faq[{$i}][q_en]", 'English', $faq['q']['en'], 150, 'en'); $field("faq[{$i}][q_bn]", 'বাংলা', $faq['q']['bn'], 150, 'bn'); ?>
        </div>
        <p class="text-sm font-semibold text-slate-900">Answer</p>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <?php $field("faq[{$i}][a_en]", 'English', $faq['a']['en'], 600, 'en', true); $field("faq[{$i}][a_bn]", 'বাংলা', $faq['a']['bn'], 600, 'bn', true); ?>
        </div>
        <?php $rowButtons(); ?>
    </li>
<?php };

$linkRow = static function (string $i, array $link) use ($field, $rowButtons): void { ?>
    <li class="space-y-3 rounded-2xl border border-slate-200 p-4" data-row>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <?php $field("link[{$i}][label_en]", 'English', $link['label']['en'], 30, 'en'); $field("link[{$i}][label_bn]", 'বাংলা', $link['label']['bn'], 30, 'bn'); ?>
        </div>
        <?php $field("link[{$i}][url]", 'Address', $link['url'], 300); ?>
        <?php $rowButtons(); ?>
    </li>
<?php };

$emptyText = ['en' => '', 'bn' => ''];
$pageTitle = 'Home Page & Name';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="flex-1 flex">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <main class="flex-1 min-w-0 p-4 sm:p-6 lg:p-8 mobile-nav-spacer">
        <div class="max-w-4xl mx-auto space-y-4 sm:space-y-5">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <h1 class="text-2xl font-bold tracking-tight text-slate-900">Home page and name</h1>
                    <p class="mt-0.5 text-sm text-slate-500">Change the texts, or untick what should not be shown.</p>
                </div>
                <a href="<?= e(appUrl('?preview=1')) ?>" target="_blank" class="btn-secondary"><?= icon('eye', 'w-4 h-4') ?><span>See the home page</span></a>
            </div>

            <?php if ($error !== null): ?>
                <div class="flex items-start gap-2.5 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-700" role="alert">
                    <?= icon('alert-circle', 'w-4 h-4 shrink-0 mt-0.5') ?>
                    <span><?= e($error) ?></span>
                </div>
            <?php endif; ?>

            <form method="post" action="<?= e(appUrl('admin/site.php')) ?>" class="space-y-3 sm:space-y-4" id="site-form">
                <?= csrfField() ?>
                <?php foreach (siteContentGroups() as $group => [$title, $fields, $switches]): ?>
                    <details class="app-card rounded-3xl group"<?= $group === 'name' || $error !== null ? ' open' : '' ?>>
                        <summary class="flex min-h-[56px] cursor-pointer list-none items-center justify-between gap-3 px-5 py-3 sm:px-6">
                            <h2 class="text-base font-bold text-slate-900"><?= e($title) ?></h2>
                            <span class="text-slate-400 transition-transform group-open:rotate-90"><?= icon('chevron-right', 'w-4 h-4') ?></span>
                        </summary>
                        <div class="space-y-5 border-t border-slate-100 px-5 py-5 sm:px-6">
                            <?php if ($switches !== []): ?>
                                <fieldset>
                                    <legend class="text-sm font-semibold text-slate-900">Shown on the page</legend>
                                    <div class="mt-1 flex flex-wrap gap-x-5">
                                        <?php foreach ($switches as $key => $label): ?>
                                            <label class="inline-flex min-h-[44px] items-center gap-2.5 text-sm text-slate-700 cursor-pointer">
                                                <input type="checkbox" name="show[<?= e($key) ?>]" value="1" class="h-5 w-5 accent-teal-700"<?= in_array($key, $values['hidden'], true) ? '' : ' checked' ?>>
                                                <span><?= e($label) ?></span>
                                            </label>
                                        <?php endforeach; ?>
                                    </div>
                                    <?php if ($group === 'footer'): ?>
                                        <p class="text-xs text-slate-500">Without the "Admin login" link you can still sign in as admin at <span class="font-semibold break-all"><?= e(siteUrl('admin/')) ?></span></p>
                                    <?php endif; ?>
                                </fieldset>
                            <?php endif; ?>

                            <?php foreach ($fields as $key => [$label, , $max]): ?>
                                <fieldset>
                                    <legend class="mb-1.5 text-sm font-semibold text-slate-900"><?= e($label) ?></legend>
                                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                        <?php $field("text[{$key}][en]", 'English', $values['text'][$key]['en'], $max, 'en'); $field("text[{$key}][bn]", 'বাংলা', $values['text'][$key]['bn'], $max, 'bn'); ?>
                                    </div>
                                </fieldset>
                            <?php endforeach; ?>

                            <?php if ($group === 'name'): ?>
                                <p class="text-xs text-slate-500">The short name is used in the menu, page titles and alerts, the full name in reports and the footer. The logo picture stays the same.</p>
                            <?php elseif ($group === 'faq'): ?>
                                <ol class="space-y-3" data-rows="faq" data-max="<?= SITE_MAX_FAQS ?>"><?php foreach ($values['faqs'] as $i => $faq) { $faqRow((string) $i, $faq); } ?></ol>
                                <button type="button" data-row-add="faq" class="btn-secondary w-full sm:w-auto"><?= icon('plus', 'w-4 h-4') ?><span>Add a question</span></button>
                            <?php elseif ($group === 'footer'): ?>
                                <?php $field('credit_url', 'Address the name in the credit opens', $values['credit_url'], 300); ?>
                                <div>
                                    <p class="text-sm font-semibold text-slate-900">Your own links</p>
                                    <p class="mb-2 text-xs text-slate-500">For example a Facebook page, mailto:me@example.com or tel:+8801700000000</p>
                                    <ol class="space-y-3" data-rows="link" data-max="<?= SITE_MAX_LINKS ?>"><?php foreach ($values['links'] as $i => $link) { $linkRow((string) $i, $link); } ?></ol>
                                    <button type="button" data-row-add="link" class="btn-secondary mt-3 w-full sm:w-auto"><?= icon('plus', 'w-4 h-4') ?><span>Add a link</span></button>
                                </div>
                            <?php endif; ?>
                        </div>
                    </details>
                <?php endforeach; ?>

                <p class="px-1 text-xs text-slate-500">An empty field brings the standard text back. In any text you can write {name}, {full_name} or {year}; the app fills them in.</p>
                <div class="save-bar">
                    <button type="submit" class="btn-primary flex-1 sm:flex-none sm:px-8"><?= icon('check', 'w-4 h-4') ?><span>Save</span></button>
                </div>
            </form>

            <form method="post" action="<?= e(appUrl('admin/site.php')) ?>" data-confirm="All your changes to the name, home page and footer will be removed." data-confirm-title="Bring back the standard texts?" data-confirm-button="Bring back">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="reset">
                <button type="submit" class="inline-flex min-h-[44px] items-center gap-2 px-1 text-sm font-semibold text-slate-600 hover:text-rose-700 cursor-pointer"><?= icon('repeat', 'w-4 h-4') ?><span>Bring back all standard texts</span></button>
            </form>
        </div>
    </main>
</div>
<template id="row-faq"><?php $faqRow('NEW', ['q' => $emptyText, 'a' => $emptyText]); ?></template>
<template id="row-link"><?php $linkRow('NEW', ['label' => $emptyText, 'url' => '']); ?></template>
<script>
  (function () {
    var form = document.getElementById('site-form');
    var next = 1000;
    function limit(list) {
      form.querySelector('[data-row-add="' + list.getAttribute('data-rows') + '"]').disabled = list.children.length >= Number(list.getAttribute('data-max'));
    }
    form.addEventListener('click', function (e) {
      var button = e.target.closest('button');
      if (!button) return;
      var row = button.closest('[data-row]');
      var list = row && row.parentElement;
      if (button.hasAttribute('data-row-add')) {
        var kind = button.getAttribute('data-row-add');
        list = form.querySelector('[data-rows="' + kind + '"]');
        var holder = document.createElement('ol');
        holder.innerHTML = document.getElementById('row-' + kind).innerHTML.replace(/\[NEW\]/g, '[' + (next++) + ']');
        row = list.appendChild(holder.firstElementChild);
        row.querySelector('input').focus();
        limit(list);
      } else if (button.hasAttribute('data-row-remove')) {
        row.remove();
        limit(list);
      } else if (button.hasAttribute('data-row-up') && row.previousElementSibling) {
        list.insertBefore(row, row.previousElementSibling);
        button.focus();
      } else if (button.hasAttribute('data-row-down') && row.nextElementSibling) {
        list.insertBefore(row.nextElementSibling, row);
        button.focus();
      }
    });
    form.querySelectorAll('[data-rows]').forEach(limit);
  })();
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
