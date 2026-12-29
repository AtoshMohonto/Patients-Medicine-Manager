<?php
require_once __DIR__ . '/includes/auth.php';

$pageTitle = 'Terms of Use';
$pageDescription = 'The rules for using ' . appShortName() . ', including what it cannot do: it does not replace a doctor or pharmacist.';
$pagePath = 'terms.php';
require_once __DIR__ . '/includes/header.php';
?>
<main class="flex-1">
    <article class="legal-text max-w-3xl mx-auto px-4 sm:px-6 py-10 sm:py-14">
        <h1>Terms of Use</h1>
        <p>Last updated: <?= e(LEGAL_UPDATED) ?></p>

        <h2>Not medical advice</h2>
        <p><?= e(appName()) ?> is a personal record and reminder tool. It is not a medical device, does not check doses or drug interactions, and does not replace a doctor or pharmacist. Always follow your prescription. In an emergency, call your local emergency number.</p>

        <h2>Alarms can fail</h2>
        <p>An alarm may come late or not at all: the phone may be off, silent, saving battery or offline, or the service may be interrupted. Do not rely on the app alone for a medicine that is dangerous to miss.</p>

        <h2>Your account</h2>
        <ul>
            <li>Check what you enter. Schedules, stock and history are only as correct as your entries.</li>
            <li>Medicine suggestions and prices in the search list are for reference and may be out of date.</li>
            <li>Keep your password to yourself. Enter details of other people only if they agree or you are responsible for their care.</li>
            <li>Do not use the site to break the law, reach other people's data, or disturb the service. Accounts that do so can be blocked or deleted.</li>
        </ul>

        <h2>The service</h2>
        <p>The app is provided free of charge and as it is, without a guarantee that it is always available or free of errors. As far as the law allows, its operator is not liable for harm caused by relying on it. Download a backup regularly under Import &amp; Export.</p>

        <h2>Privacy</h2>
        <p>The <a href="<?= e(appUrl('privacy.php')) ?>">Privacy Policy</a> explains what is stored and how to delete it.</p>
    </article>
</main>
<?php
require __DIR__ . '/includes/public_footer.php';
require_once __DIR__ . '/includes/footer.php';
?>
