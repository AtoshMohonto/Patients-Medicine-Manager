<?php
declare(strict_types=1);

/**
 * Serves /robots.txt, /sitemap.xml and /llms.txt (see the rewrite rules in .htaccess) and the app manifest.
 * They are generated so that they always carry the address the site really runs on.
 */
require_once __DIR__ . '/includes/auth.php';

$file = (string) ($_GET['file'] ?? '');
$home = siteUrl('');
$pages = ['' => 'index.php', 'modules/auth/register.php' => 'modules/auth/register.php', 'privacy.php' => 'privacy.php', 'terms.php' => 'terms.php'];
header_remove('Pragma');
header('Cache-Control: public, max-age=3600');

if ($file === 'sitemap') {
    header('Content-Type: application/xml; charset=utf-8');
    echo '<?xml version="1.0" encoding="UTF-8"?>', "\n", '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">', "\n";
    foreach ($pages as $path => $source) {
        foreach (['', '?lang=bn'] as $query) {
            echo '  <url><loc>', e(siteUrl($path) . $query), '</loc><lastmod>', date('Y-m-d', (int) filemtime(__DIR__ . '/' . $source)), "</lastmod></url>\n";
        }
    }
    echo "</urlset>\n";
    exit;
}

if ($file === 'manifest') {
    // manifest.json with the name the admin chose
    $manifest = json_decode((string) file_get_contents(__DIR__ . '/manifest.json'), true);
    $manifest['name'] = appName();
    $manifest['short_name'] = appShortName();
    header('Content-Type: application/manifest+json; charset=utf-8');
    header('Cache-Control: no-cache');
    echo json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

header('Content-Type: text/plain; charset=utf-8');

if ($file === 'robots') {
    $base = appBaseUrl();
    echo <<<TXT
        # Search engines and AI assistants may read the public pages.
        # Everything behind the login is private health data.
        User-agent: *
        Allow: {$base}/modules/auth/
        Disallow: {$base}/modules/
        Disallow: {$base}/admin/
        Disallow: {$base}/share.php

        Sitemap: {$home}sitemap.xml

        TXT;
    exit;
}

if ($file === 'llms') {
    $name = appShortName();
    $register = siteUrl('modules/auth/register.php');
    $privacy = siteUrl('privacy.php');
    $terms = siteUrl('terms.php');
    echo <<<TXT
        # {$name}

        > {$name} is a free web app for keeping track of medicines, for one person or a whole family. It runs in the browser and can be installed on a phone or computer.

        What it does:

        - Daily checklist of morning, noon and night doses, or doses at set times such as every 8 hours, ticked off with one tap
        - Alarms for doses that are due
        - Medicine stock that goes down when a dose is taken, with low-stock and expiry warnings
        - Prescriptions with doctor, course length and a photo or PDF
        - Separate schedules for family members, with stock that can be shared
        - Purchase log that compares the prices of different pharmacies
        - Reminders for refills and injections, doctor appointments, test results
        - Blood pressure and blood sugar log with charts
        - Family alerts: a relative is told when a dose was not marked as taken
        - Report for the doctor that can be printed, saved as PDF or shared by a private link
        - English and Bangla, dark mode, large text
        - Import and export of all data as CSV

        Limits: it does not give medical advice, does not check for drug interactions, and is not a medical device or an emergency service.

        ## Pages

        - [Home]({$home}): features and common questions
        - [Create an account]({$register})
        - [Privacy policy]({$privacy}): what is stored and how to delete it
        - [Terms of use]({$terms})

        TXT;
    exit;
}

http_response_code(404);
echo "Not found\n";
