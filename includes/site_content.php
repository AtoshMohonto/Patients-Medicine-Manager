<?php
declare(strict_types=1);

/**
 * App name, home page texts and footer, as the admin set them under Admin > Home Page & Name.
 *
 * Only what differs from the standard is stored: one JSON value in app_settings ('site_content').
 * An empty field therefore means "use the standard text". Texts may contain {name}, {full_name} and {year}.
 */
const SITE_CONTENT_KEY = 'site_content';
const SITE_MAX_FAQS = 12;
const SITE_MAX_LINKS = 6;

/** group => [title, fields: key => [label, standard text, longest length], switches: key => label] */
function siteContentGroups(): array
{
    return [
        'name' => ['App name', [
            'short_name' => ['Short name', APP_SHORT_NAME, 24],
            'full_name' => ['Full name', APP_NAME, 60],
        ], []],
        'top' => ['Top of the page', [
            'header_button' => ['Button in the top bar', 'Sign up', 20],
            'hero_title' => ['Big heading', 'The right medicine, at the right time.', 90],
            'hero_text' => ['Text below it', 'Free medicine reminders for your whole family.', 200],
            'hero_button' => ['Large button', 'Create free account', 30],
        ], ['hero_picture' => 'Picture of the day']],
        'steps' => ['Three steps', [
            'steps_title' => ['Heading', 'Start in three steps', 60],
            'step_1' => ['Step 1', 'Write the medicine', 40],
            'step_2' => ['Step 2', 'The alarm rings', 40],
            'step_3' => ['Step 3', 'Tap when taken', 40],
        ], ['steps' => 'Show this section']],
        'glance' => ['Four pictures', [
            'glance_title' => ['Heading', 'See everything at a glance', 60],
            'tile_stock' => ['Stock', 'Know when to buy more', 40],
            'tile_family' => ['Family', 'Everyone at home', 40],
            'tile_vitals' => ['Readings', 'Blood pressure and sugar', 40],
            'tile_doctor' => ['Doctor', 'Show it to the doctor', 40],
        ], ['glance' => 'Show this section', 'tile_stock' => 'Stock', 'tile_family' => 'Family', 'tile_vitals' => 'Readings', 'tile_doctor' => 'Doctor']],
        'more' => ['Also inside', [
            'more_title' => ['Heading', 'Also inside', 60],
        ], ['more' => 'Show this section'] + array_map(static fn (array $f): string => $f[1], siteMoreFeatures())],
        'faq' => ['Common questions', [
            'faq_title' => ['Heading', 'Common questions', 60],
        ], ['faq' => 'Show this section']],
        'footer' => ['Footer', [
            'footer_note' => ['Extra line, for example an address or phone number', '', 200],
            'copyright' => ['Copyright', '© {year} {full_name}', 100],
            'credit_text' => ['Credit', 'Designed and developed by', 60],
            'credit_name' => ['Name in the credit', 'SohojWeb', 40],
        ], [
            'footer_brand' => 'Logo and app name',
            'footer_privacy' => 'Privacy',
            'footer_terms' => 'Terms',
            'footer_admin' => 'Admin login',
            'footer_copyright' => 'Copyright',
            'footer_credit' => 'Credit',
            'credit_logo' => 'SohojWeb logo',
        ]],
    ];
}

/** key => [icon, label] */
function siteMoreFeatures(): array
{
    return [
        'more_prescriptions' => ['file-text', 'Prescriptions'],
        'more_visits' => ['calendar', 'Doctor visits'],
        'more_refills' => ['repeat', 'Refill reminders'],
        'more_expiry' => ['alert-triangle', 'Expiry dates'],
        'more_prices' => ['shopping-bag', 'Pharmacy prices'],
        'more_alerts' => ['bell', 'Family alerts'],
        'more_export' => ['download', 'Your data as a file'],
    ];
}

/** key => [label, standard text, longest length] */
function siteTextFields(): array
{
    static $fields = null;
    return $fields ??= array_merge(...array_column(array_values(siteContentGroups()), 1));
}

/** @return array<int, array{q: array{en: string, bn: string}, a: array{en: string, bn: string}}> */
function siteStandardFaqs(): array
{
    $faqs = [
        ['Is {name} free?', 'Yes. Creating an account and all features are free.'],
        ['Does it work on my phone?', 'Yes. Open the site in the browser of any modern Android phone, iPhone or computer. You can also add it to the home screen, and it then opens like a normal app.'],
        ['How do medicine reminders work?', 'You choose a time for morning, noon and night. The app rings when doses are due and again 15 minutes later if they are not marked as taken. If you allow notifications, they can also arrive while the app is closed.'],
        ['Who can see my health information?', 'Only you can open your records, unless you invite a relative to family alerts or send someone a report link. There are no ads and no tracking. The privacy policy explains what is stored and how to delete it.'],
        ['Does it give medical advice?', 'No. It keeps records and reminds you. It does not check doses or drug interactions, so always follow your doctor or pharmacist.'],
    ];
    return array_map(static fn (array $faq): array => [
        'q' => ['en' => $faq[0], 'bn' => siteStandardText($faq[0], 'bn')],
        'a' => ['en' => $faq[1], 'bn' => siteStandardText($faq[1], 'bn')],
    ], $faqs);
}

/** A standard text in another language, with {name} kept. */
function siteStandardText(string $text, string $language): string
{
    if ($language === 'en' || $text === '') {
        return $text;
    }
    return str_replace('MediManager', '{name}', translateLookup(str_replace('{name}', 'MediManager', $text), $language) ?? $text);
}

/** What the admin changed. A site without a database connection still shows its standard texts. */
function siteContent(): array
{
    static $content = null;
    if ($content === null) {
        try {
            $content = json_decode(appSetting(getDbConnection(), SITE_CONTENT_KEY, '[]'), true);
        } catch (Throwable) {
            $content = [];
        }
        $content = is_array($content) ? $content : [];
    }
    return $content;
}

/** The name in English (the form used while pages are built), or in the language asked for. */
function appShortName(string $language = 'en'): string
{
    return siteNameIn('short_name', $language);
}

function appName(string $language = 'en'): string
{
    return siteNameIn('full_name', $language);
}

function siteNameIn(string $key, string $language): string
{
    $saved = siteContent()['text'][$key] ?? [];
    if ($language !== 'en' && ($saved[$language] ?? '') !== '') {
        return $saved[$language];
    }
    $english = ($saved['en'] ?? '') !== '' ? $saved['en'] : siteTextFields()[$key][1];
    return $language !== 'en' && ($saved['en'] ?? '') === '' ? (languageData($language)['text'][$english] ?? $english) : $english;
}

function siteFill(string $text, string $language): string
{
    return strtr($text, ['{name}' => appShortName($language), '{full_name}' => appName($language), '{year}' => date('Y')]);
}

/** One text of the home page or footer in the visitor's language. */
function siteText(string $key): string
{
    $language = currentLanguage();
    $saved = siteContent()['text'][$key] ?? [];
    $english = ($saved['en'] ?? '') !== '' ? $saved['en'] : null;
    $text = ($saved[$language] ?? '') !== '' ? $saved[$language] : ($english ?? siteStandardText(siteTextFields()[$key][1], $language));
    return siteFill($text, $language);
}

function siteShows(string $key): bool
{
    return !in_array($key, siteContent()['hidden'] ?? [], true);
}

/** @return array<int, array{0: string, 1: string}> question and answer in the visitor's language */
function siteFaqs(): array
{
    $language = currentLanguage();
    $pick = static fn (array $text): string => siteFill(($text[$language] ?? '') !== '' ? $text[$language] : (($text['en'] ?? '') !== '' ? $text['en'] : ($text['bn'] ?? '')), $language);
    return array_map(static fn (array $faq): array => [$pick($faq['q']), $pick($faq['a'])], siteContent()['faqs'] ?? siteStandardFaqs());
}

/** @return array<int, array{0: string, 1: string}> label and address of the admin's own footer links */
function siteLinks(): array
{
    $language = currentLanguage();
    return array_map(static fn (array $link): array => [
        ($link['label'][$language] ?? '') !== '' ? $link['label'][$language] : (($link['label']['en'] ?? '') !== '' ? $link['label']['en'] : $link['label']['bn']),
        $link['url'],
    ], siteContent()['links'] ?? []);
}

function siteCreditUrl(): string
{
    return siteContent()['credit_url'] ?? 'https://sohojweb.com/';
}

/** Web, email and phone addresses only, so a link can never run a script. "sohojweb.com" becomes "https://sohojweb.com". */
function siteCleanUrl(string $url): ?string
{
    $url = trim($url);
    if ($url === '' || strlen($url) > 300 || preg_match('/[\s<>"\'\\\\\x00-\x1f]/', $url)) {
        return null;
    }
    if (preg_match('/^tel:\+?[0-9\-]{3,20}$/i', $url)) {
        return $url;
    }
    if (preg_match('/^mailto:(.+)$/i', $url, $m)) {
        return filter_var($m[1], FILTER_VALIDATE_EMAIL) ? $url : null;
    }
    if (!preg_match('~^[a-z][a-z0-9+.\-]*:~i', $url)) {
        $url = 'https://' . $url;
    }
    return preg_match('~^https?://[^/?#]*[^/?#.]\.[^/?#.]~i', $url) ? $url : null;
}

/** What the admin form shows: every field filled with the text that is on the page now. */
function siteFormValues(): array
{
    $content = siteContent();
    $text = [];
    foreach (siteTextFields() as $key => [, $standard]) {
        $saved = $content['text'][$key] ?? [];
        $changed = ($saved['en'] ?? '') !== '';
        $text[$key] = [
            'en' => $changed ? $saved['en'] : $standard,
            'bn' => ($saved['bn'] ?? '') !== '' ? $saved['bn']
                : ($changed ? '' : (in_array($key, ['short_name', 'full_name'], true) ? siteNameIn($key, 'bn') : siteStandardText($standard, 'bn'))),
        ];
    }
    return [
        'text' => $text,
        'hidden' => $content['hidden'] ?? [],
        'faqs' => $content['faqs'] ?? siteStandardFaqs(),
        'links' => $content['links'] ?? [],
        'credit_url' => siteCreditUrl(),
    ];
}

/**
 * Reads the submitted form.
 * @return array{0: array, 1: ?string} the values as typed, and what is wrong with them
 */
function siteReadForm(array $post): array
{
    $error = null;
    $clean = static function (mixed $value, int $max, string $label) use (&$error): string {
        $value = is_string($value) && mb_check_encoding($value, 'UTF-8') ? $value : '';
        $value = trim(preg_replace('/[\s\x00-\x1f\x7f]+/u', ' ', $value) ?? '');
        if (mb_strlen($value) > $max) {
            $error ??= translateText($label) . ': ' . translateText("Please use at most {$max} characters.");
        }
        return $value;
    };
    $row = static fn (mixed $value): array => is_array($value) ? $value : [];
    $values = ['text' => [], 'hidden' => [], 'faqs' => [], 'links' => []];

    foreach (siteTextFields() as $key => [$label, , $max]) {
        $sent = $row($row($post['text'] ?? null)[$key] ?? null);
        $values['text'][$key] = ['en' => $clean($sent['en'] ?? '', $max, $label), 'bn' => $clean($sent['bn'] ?? '', $max, $label)];
    }
    $shown = $row($post['show'] ?? null);
    foreach (siteContentGroups() as [, , $switches]) {
        foreach ($switches as $key => $unused) {
            if (($shown[$key] ?? '') !== '1') {
                $values['hidden'][] = $key;
            }
        }
    }
    foreach (array_slice(array_values($row($post['faq'] ?? null)), 0, SITE_MAX_FAQS) as $sent) {
        $sent = $row($sent);
        $faq = [
            'q' => ['en' => $clean($sent['q_en'] ?? '', 150, 'Question'), 'bn' => $clean($sent['q_bn'] ?? '', 150, 'Question')],
            'a' => ['en' => $clean($sent['a_en'] ?? '', 600, 'Answer'), 'bn' => $clean($sent['a_bn'] ?? '', 600, 'Answer')],
        ];
        $question = implode('', $faq['q']) !== '';
        $answer = implode('', $faq['a']) !== '';
        if ($question || $answer) {
            $values['faqs'][] = $faq;
            if (!$question || !$answer) {
                $error ??= 'Every question needs an answer. To remove one, press Remove.';
            }
        }
    }
    foreach (array_slice(array_values($row($post['link'] ?? null)), 0, SITE_MAX_LINKS) as $sent) {
        $sent = $row($sent);
        $label = ['en' => $clean($sent['label_en'] ?? '', 30, 'Link'), 'bn' => $clean($sent['label_bn'] ?? '', 30, 'Link')];
        $typed = is_string($sent['url'] ?? null) ? trim($sent['url']) : '';
        if ($typed !== '' || implode('', $label) !== '') {
            $url = siteCleanUrl($typed);
            $values['links'][] = ['label' => $label, 'url' => $url ?? $typed];
            if ($url === null || implode('', $label) === '') {
                $error ??= 'Every link needs a name and an address, such as https://example.com, mailto:me@example.com or tel:+8801700000000.';
            }
        }
    }
    $typed = is_string($post['credit_url'] ?? null) ? trim($post['credit_url']) : '';
    $url = $typed === '' ? '' : siteCleanUrl($typed);
    $values['credit_url'] = $url ?? $typed;
    if ($url === null) {
        $error ??= 'The address in the credit is not valid.';
    }
    return [$values, $error];
}

/** Stores only what differs from the standard. Returns false if it is too much to store. */
function siteSaveContent(PDO $pdo, array $values): bool
{
    $content = ['hidden' => $values['hidden'], 'links' => $values['links'], 'credit_url' => $values['credit_url']];
    foreach (siteTextFields() as $key => [, $standard]) {
        ['en' => $en, 'bn' => $bn] = $values['text'][$key];
        $isName = in_array($key, ['short_name', 'full_name'], true);
        $standardBn = $isName ? (languageData('bn')['text'][$standard] ?? $standard) : siteStandardText($standard, 'bn');
        $changed = $en !== '' && $en !== $standard;
        $saved = [];
        if ($changed) {
            $saved['en'] = $en;
        }
        // With changed English, the Bangla text that stood in the form is kept as well
        if ($bn !== '' && ($changed || $bn !== $standardBn)) {
            $saved['bn'] = $bn;
        }
        if ($saved !== []) {
            $content['text'][$key] = $saved;
        }
    }
    if ($values['faqs'] !== siteStandardFaqs()) {
        $content['faqs'] = $values['faqs'];
    }
    $json = json_encode($content, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    if (strlen($json) > 60000) {
        return false;
    }
    setAppSetting($pdo, SITE_CONTENT_KEY, $json);
    return true;
}
