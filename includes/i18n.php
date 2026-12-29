<?php
declare(strict_types=1);

/**
 * Languages and display preferences.
 *
 * Pages are written in English. For Bangla, the finished page is translated just before it is
 * sent: every piece of text and every hint (placeholder, title, aria-label ...) is looked up in
 * includes/lang/bn.php. assets/js/i18n.js does the same for text that scripts add later.
 * What people typed themselves is not in the dictionary and stays as it is.
 */
const APP_LANGUAGES = ['en' => 'English', 'bn' => 'বাংলা'];
const APP_THEMES = ['auto' => 'Same as my device', 'light' => 'Light', 'dark' => 'Dark'];
const APP_TEXT_SIZES = ['normal' => 'Normal', 'large' => 'Large', 'xlarge' => 'Extra large'];

function setPreference(string $name, string $value): void
{
    setcookie($name, $value, ['expires' => time() + 31536000, 'path' => '/', 'samesite' => 'Lax', 'secure' => isHttps() && isProduction()]);
    $_COOKIE[$name] = $value;
}

function preference(string $name, array $allowed, string $default): string
{
    $value = $_COOKIE[$name] ?? '';
    return is_string($value) && isset($allowed[$value]) ? $value : $default;
}

/** ?lang=bn in the address wins (and is remembered), then the saved choice. */
function currentLanguage(): string
{
    $asked = $_GET['lang'] ?? null;
    if (is_string($asked) && isset(APP_LANGUAGES[$asked])) {
        return $asked;
    }
    return preference('mm_lang', APP_LANGUAGES, 'en');
}

/** Notifications and emails are sent without a browser, so the account remembers the language too. */
function saveLanguage(PDO $pdo, int $userId, string $language): void
{
    setPreference('mm_lang', $language);
    $pdo->prepare('UPDATE users SET language = ? WHERE id = ?')->execute([$language, $userId]);
}

/** After signing in: a language chosen on this device wins, otherwise the account's language is used. */
function syncLanguage(PDO $pdo, int $userId, string $saved): void
{
    if (!isset($_COOKIE['mm_lang'])) {
        setPreference('mm_lang', isset(APP_LANGUAGES[$saved]) ? $saved : 'en');
    } elseif (currentLanguage() !== $saved) {
        saveLanguage($pdo, $userId, currentLanguage());
    }
}

/** @return array{text: array<string, string>, patterns: array<int, array{0: string, 1: string}>} */
function languageData(string $language): array
{
    static $loaded = [];
    $file = __DIR__ . "/lang/{$language}.php";
    return $loaded[$language] ??= $language !== 'en' && isset(APP_LANGUAGES[$language]) ? require $file : ['text' => [], 'patterns' => []];
}

/** The text in the chosen language, or unchanged if there is no translation for it. */
function translateText(string $text, ?string $language = null): string
{
    static $cache = [];
    $language ??= currentLanguage();
    if ($language === 'en' || !preg_match('/[a-z]/i', $text)) {
        return $text;
    }
    return $cache[$language][$text] ??= translateUncached($text, $language);
}

function translateUncached(string $text, string $language): string
{
    if (!preg_match('/^(\s*)(.*?)(\s*)$/su', $text, $m)) {
        return $text;
    }
    $clean = preg_replace('/\s+/u', ' ', $m[2]) ?? $m[2];
    [$short, $full, $shown] = [appShortName(), appName(), appShortName($language)];
    if ($clean === $short || $clean === $full) {
        return $m[1] . ($clean === $short ? $shown : appName($language)) . $m[3];
    }
    // The dictionary was written with the standard name, so look the text up under that name
    $plain = $clean;
    if ($short !== 'MediManager' || $full !== 'Patient Medicine Manager') {
        $names = [$full => 'Patient Medicine Manager', $short => 'MediManager'];
        $words = array_map(static fn (string $n): string => preg_quote($n, '~'), array_map('strval', array_keys($names)));
        usort($words, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));
        $plain = preg_replace_callback('~(?<![\p{L}\p{N}])(?:' . implode('|', $words) . ')(?![\p{L}\p{N}])~u', static fn (array $n): string => $names[$n[0]], $clean) ?? $clean;
    }
    $result = translateLookup($plain, $language) ?? ($plain !== $clean ? translateLookup($clean, $language) : null);
    if ($result !== null && $shown !== 'MediManager') {
        $result = str_replace('MediManager', $shown, $result);
    }
    return $result === null ? $text : $m[1] . $result . $m[3];
}

/** The dictionary's text for a clean piece of English, or null. */
function translateLookup(string $clean, string $language): ?string
{
    ['text' => $dictionary, 'patterns' => $patterns] = languageData($language);
    $result = $dictionary[$clean] ?? null;
    if ($result === null) {
        foreach ($patterns as [$pattern, $template]) {
            if (preg_match('~' . $pattern . '~u', $clean, $parts)) {
                // $1 is copied, {1} is translated as well
                $result = preg_replace_callback('/\$(\d)|\{(\d)\}/', static fn (array $t): string => isset($t[2])
                    ? translateText($parts[(int) $t[2]] ?? '', $language)
                    : ($parts[(int) $t[1]] ?? ''), $template);
                break;
            }
        }
    }
    if ($result === null) {
        foreach ([' · ', ' — '] as $separator) {
            if (str_contains(" {$clean} ", $separator)) {
                $parts = explode($separator, " {$clean} ");
                $result = trim(implode($separator, array_map(static fn (string $p): string => translateText($p, $language), $parts)));
                break;
            }
        }
    }
    return $result;
}

function translateTree(mixed $value): mixed
{
    return is_array($value) ? array_map('translateTree', $value) : (is_string($value) ? translateText($value) : $value);
}

/** Translates a finished page. Scripts, styles, text areas and typed values are left alone. */
function translateHtml(string $html): string
{
    $parts = preg_split('~(<script\b.*?</script>|<style\b.*?</style>|<textarea\b[^>]*+>.*?</textarea>|<!--.*?-->|<[a-z/!][^>]*+>)~si', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
    if ($parts === false) {
        return $html;
    }
    $encode = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $decode = static fn (string $s): string => html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    foreach ($parts as $i => $part) {
        if ($i % 2 === 0) {
            if (trim($part) !== '') {
                $plain = $decode($part);
                $new = translateText($plain);
                if ($new !== $plain) {
                    $parts[$i] = $encode($new);
                }
            }
            continue;
        }
        if (strcasecmp($part, '<option>') === 0) {
            // Without a value, the browser would send the translated text back to the server
            $parts[$i] = '<option value="' . trim($parts[$i + 1] ?? '') . '">';
        } elseif (str_contains($part, '="')) {
            $tag = preg_match('~^(<textarea\b[^>]*+>)(.*)$~si', $part, $m) ? $m : [null, $part, ''];
            if (!preg_match('~^<(script|style)~i', $part)) {
                $parts[$i] = preg_replace_callback(
                    '~\s(placeholder|title|aria-label|alt|data-confirm|data-confirm-title|data-confirm-button|data-message)="([^"]*)"~',
                    static fn (array $a): string => ' ' . $a[1] . '="' . $encode(translateText($decode($a[2]))) . '"',
                    $tag[1]
                ) . $tag[2];
            }
        }
    }
    return implode('', $parts);
}
