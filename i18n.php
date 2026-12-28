<?php
declare(strict_types=1);

/** The dictionary for assets/js/i18n.js. The address carries a version, so browsers may keep it. */
const TRANSLATED = ['bn'];

$language = (string) ($_GET['lang'] ?? '');
if (!in_array($language, TRANSLATED, true)) {
    http_response_code(404);
    exit;
}
header('Content-Type: application/javascript; charset=utf-8');
header('Cache-Control: public, max-age=31536000, immutable');
header('X-Content-Type-Options: nosniff');
echo 'window.MM_I18N=', json_encode(require __DIR__ . "/includes/lang/{$language}.php", JSON_UNESCAPED_UNICODE | JSON_HEX_TAG), ';';
