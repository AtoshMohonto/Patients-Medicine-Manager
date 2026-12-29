<?php
require_once __DIR__ . '/includes/auth.php';

$pageTitle = 'Privacy Policy';
$pageDescription = 'What ' . appShortName() . ' stores about you and your family, who can see it, and how to download or delete it.';
$pagePath = 'privacy.php';
$contact = APP_CONTACT_EMAIL !== ''
    ? '<a href="mailto:' . e(APP_CONTACT_EMAIL) . '">' . e(APP_CONTACT_EMAIL) . '</a>'
    : 'the administrator of this website';
require_once __DIR__ . '/includes/header.php';
?>
<main class="flex-1">
    <article class="legal-text max-w-3xl mx-auto px-4 sm:px-6 py-10 sm:py-14">
        <h1>Privacy Policy</h1>
        <p>Last updated: <?= e(LEGAL_UPDATED) ?></p>
        <p><strong>In short:</strong> your records are used only to run the app for you. There are no ads and no visitor tracking, and your data is not sold. You can download everything or delete your account at any time.</p>

        <h2>What is stored</h2>
        <ul>
            <li><strong>Account:</strong> your name, email address, a scrambled (hashed) password, and the time of your last sign-in.</li>
            <li><strong>Health records you enter:</strong> medicines, doses, prescriptions with photos or PDFs, family profiles, doctors, appointments, test results, blood pressure and sugar readings, purchases, pharmacies and reminders.</li>
            <li><strong>Alarms:</strong> your alarm times and, if you allow notifications, the address your browser provides for sending them to your device.</li>
            <li><strong>Family alerts and shared reports:</strong> who you invited, and which report links are still open.</li>
            <li><strong>Sign-in protection:</strong> the email address and IP address of recent sign-in attempts, to stop password guessing. The web server may also keep its own technical logs.</li>
        </ul>
        <p>Health information is sensitive. Enter only what you need, and enter details of other people only if they agree or you are responsible for their care.</p>

        <h2>Why it is used</h2>
        <p>To show your schedule, ring your alarms, keep your stock and history, and protect your account. Using the app and entering this information means you agree to it being stored for these purposes.</p>

        <h2>Who can see it</h2>
        <ul>
            <li><strong>You.</strong> Other users cannot open your records.</li>
            <li><strong>People you choose.</strong> A relative who accepts your family alert invitation is told your name and which medicines were missed today. Anyone who has a report link you made can read that report for 7 days. You can end both at any time.</li>
            <li><strong>The site administrator</strong> sees your name, email, role, sign-in time and how many records you have. The admin pages do not show your medicines or files. The person who runs the server can technically reach the database.</li>
            <li><strong>The hosting company</strong> stores the website and its database.</li>
            <li><strong>Your browser's notification service</strong> (for example from Google, Apple, Mozilla or Microsoft) delivers alarms if you allow them. The medicine names in an alarm are encrypted, so that only your device can read them.</li>
            <li><strong>The email service</strong> of this site delivers the message if you use "Forgot password".</li>
        </ul>

        <h2>Cookies and device storage</h2>
        <p>One session cookie keeps you signed in; it is removed when you close the browser or sign out. Four more cookies remember your language, light or dark mode, text size and the width of the desktop menu for a year. The app also saves a few things on your device: its design files, so that it opens quickly, and which alarms have already rung. There are no advertising or analytics cookies.</p>

        <h2>How long it is kept</h2>
        <p>Until you delete it. Deleting your account removes your records and uploaded files from the site straight away. Copies in the hosting company's backups disappear when those backups expire.</p>

        <h2>Your choices</h2>
        <ul>
            <li><strong>Download:</strong> More, then Import &amp; Export, gives you all your records as a CSV file.</li>
            <li><strong>Correct or remove:</strong> your records can be changed or deleted inside the app. To clear many at once: More, then Settings, then Reset data.</li>
            <li><strong>Delete everything:</strong> More, then Settings, then Change password, then Delete my account.</li>
            <li><strong>Notifications:</strong> can be turned off in the app or in your browser at any time.</li>
        </ul>

        <h2>Security</h2>
        <p>Passwords are never stored in readable form, repeated wrong passwords are slowed down, and prescription files open only for the account that owns them. No system is perfectly safe, so use a strong password that you do not use anywhere else.</p>

        <h2>Children</h2>
        <p>Accounts are for adults. Parents and guardians can keep a child's medicines in a family profile.</p>

        <h2>Changes and questions</h2>
        <p>If this policy changes, the date at the top changes too. For questions or requests about your data, contact <?= $contact ?>.</p>
    </article>
</main>
<?php
require __DIR__ . '/includes/public_footer.php';
require_once __DIR__ . '/includes/footer.php';
?>
