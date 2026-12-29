<?php
/**
 * Family alerts: a person invites a relative, who is then told when a dose was not marked as
 * taken. Nothing is shared before the relative opens the invitation and accepts it.
 */
require_once __DIR__ . '/../../includes/alarms.php';

const ALERT_DELAYS = [30, 60, 120];
const INVITE_DAYS = 7;

$code = $_GET['code'] ?? '';
$code = is_string($code) && preg_match('/^[a-f0-9]{32}$/', $code) ? $code : '';
if ($code !== '' && !isAuthenticated()) {
    $_SESSION['after_login'] = 'modules/family/alerts.php?code=' . $code;
}
requireAuth();

$pdo = getDbConnection();
$userId = (int) $_SESSION['user_id'];
$error = null;

function findInvite(PDO $pdo, string $code): ?array
{
    $stmt = $pdo->prepare('SELECT c.id, c.user_id, u.name FROM care_links c JOIN users u ON u.id = c.user_id AND u.is_active = 1 WHERE c.invite_code = ? AND c.caregiver_id IS NULL AND c.invite_expires > ?');
    $stmt->execute([$code, time()]);
    return $stmt->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    $linkId = (int) ($_POST['link_id'] ?? 0);
    $message = null;
    if (!verifyCsrf()) {
        $error = 'Your session expired. Please submit the form again.';
    } elseif ($action === 'invite') {
        $pdo->prepare('DELETE FROM care_links WHERE user_id = ? AND caregiver_id IS NULL')->execute([$userId]);
        $pdo->prepare('INSERT INTO care_links (user_id, invite_code, invite_expires) VALUES (?, ?, ?)')
            ->execute([$userId, bin2hex(random_bytes(16)), time() + INVITE_DAYS * 86400]);
        $message = 'Invitation ready. Send the link to your family member.';
    } elseif ($action === 'accept') {
        $invite = findInvite($pdo, $code);
        if (!$invite) {
            $error = 'This invitation has expired or was already used. Ask for a new one.';
        } elseif ((int) $invite['user_id'] === $userId) {
            $error = 'This is your own invitation. Send it to a family member.';
        } else {
            try {
                // The condition makes sure that only one person can use the invitation
                $stmt = $pdo->prepare('UPDATE care_links SET caregiver_id = ?, invite_code = NULL, invite_expires = NULL WHERE id = ? AND caregiver_id IS NULL');
                $stmt->execute([$userId, $invite['id']]);
                $message = $stmt->rowCount() === 1 ? 'You will now be told about missed doses.' : 'This invitation has expired or was already used. Ask for a new one.';
            } catch (PDOException $exception) {
                if ($exception->getCode() !== '23000') {
                    throw $exception;
                }
                $pdo->prepare('DELETE FROM care_links WHERE id = ?')->execute([$invite['id']]);
                $message = 'You already get alerts for this person.';
            }
        }
    } elseif ($action === 'delay') {
        $delay = (int) ($_POST['delay_minutes'] ?? 60);
        if (in_array($delay, ALERT_DELAYS, true)) {
            $pdo->prepare('UPDATE care_links SET delay_minutes = ? WHERE id = ? AND user_id = ?')->execute([$delay, $linkId, $userId]);
            $message = 'Settings saved.';
        }
    } elseif ($action === 'remove') {
        // Either side may end it
        $pdo->prepare('DELETE FROM care_links WHERE id = ? AND (user_id = ? OR caregiver_id = ?)')->execute([$linkId, $userId, $userId]);
        $message = 'Family alert removed.';
    }
    if ($message !== null) {
        setFlash('success', $message);
        header('Location: ' . appUrl('modules/family/alerts.php'));
        exit;
    }
}

$invite = $code !== '' ? findInvite($pdo, $code) : null;
if ($code !== '' && !$invite && $error === null) {
    $error = 'This invitation has expired or was already used. Ask for a new one.';
}

$stmt = $pdo->prepare('SELECT c.*, u.name FROM care_links c LEFT JOIN users u ON u.id = c.caregiver_id WHERE c.user_id = ? ORDER BY u.name');
$stmt->execute([$userId]);
$caregivers = [];
$pending = null;
foreach ($stmt->fetchAll() as $link) {
    if ($link['caregiver_id'] !== null) {
        $caregivers[] = $link;
    } elseif ((int) $link['invite_expires'] > time()) {
        $pending = $link;
    }
}
$stmt = $pdo->prepare('SELECT c.id, u.name FROM care_links c JOIN users u ON u.id = c.user_id WHERE c.caregiver_id = ? ORDER BY u.name');
$stmt->execute([$userId]);
$watching = $stmt->fetchAll();
$stmt = $pdo->prepare('SELECT 1 FROM push_subscriptions WHERE user_id = ? LIMIT 1');
$stmt->execute([$userId]);
$hasPush = $stmt->fetchColumn() !== false;

$pageTitle = 'Family Alerts';
require_once __DIR__ . '/../../includes/header.php';
?>
<div class="flex-1 flex">
    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>
    <main class="flex-1 min-w-0 p-4 sm:p-6 lg:p-8 mobile-nav-spacer">
        <div class="max-w-xl mx-auto space-y-5">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">Family alerts</h1>
                <p class="mt-0.5 text-sm text-slate-500">Let a son, daughter or other relative know when a dose was not marked as taken.</p>
            </div>

            <?php if ($error !== null): ?>
                <div class="flex items-start gap-2.5 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-700" role="alert">
                    <?= icon('alert-circle', 'w-4 h-4 shrink-0 mt-0.5') ?>
                    <span><?= e($error) ?></span>
                </div>
            <?php endif; ?>

            <?php if ($invite && (int) $invite['user_id'] !== $userId): ?>
                <section class="app-card rounded-3xl p-5 sm:p-6 space-y-4">
                    <h2 class="text-base font-bold text-slate-900">Invitation</h2>
                    <p class="text-sm text-slate-700"><strong><?= e($invite['name']) ?></strong> <span>wants you to be told about missed doses. You will see the names of the missed medicines, nothing else.</span></p>
                    <form method="post" action="<?= e(appUrl('modules/family/alerts.php?code=' . $code)) ?>">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="accept">
                        <button type="submit" class="btn-primary w-full"><?= icon('check', 'w-4 h-4') ?> <span>Accept</span></button>
                    </form>
                </section>
            <?php endif; ?>

            <section class="app-card rounded-3xl p-5 sm:p-6 space-y-4">
                <h2 class="text-base font-bold text-slate-900">Who is told about my missed doses</h2>
                <?php if (!$caregivers): ?><p class="text-sm text-slate-500">Nobody yet.</p><?php endif; ?>
                <?php foreach ($caregivers as $link): ?>
                    <div class="rounded-2xl border border-slate-200 bg-slate-50 p-3.5 space-y-2.5">
                        <div class="flex items-center justify-between gap-3">
                            <p class="text-sm font-bold text-slate-900 min-w-0 truncate"><?= e($link['name']) ?></p>
                            <form method="post" action="<?= e(appUrl('modules/family/alerts.php')) ?>" data-confirm="Stop telling this person about missed doses?" data-confirm-title="Remove alert" data-confirm-button="Remove">
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="remove">
                                <input type="hidden" name="link_id" value="<?= (int) $link['id'] ?>">
                                <button type="submit" class="min-h-[40px] px-2 text-xs font-semibold text-rose-600 cursor-pointer">Remove</button>
                            </form>
                        </div>
                        <form method="post" action="<?= e(appUrl('modules/family/alerts.php')) ?>">
                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="delay">
                            <input type="hidden" name="link_id" value="<?= (int) $link['id'] ?>">
                            <label for="delay-<?= (int) $link['id'] ?>" class="mb-1 block text-xs font-medium text-slate-600">Send the alert after</label>
                            <select id="delay-<?= (int) $link['id'] ?>" name="delay_minutes" onchange="this.form.submit()" class="app-input">
                                <?php foreach (ALERT_DELAYS as $delay): ?>
                                    <option value="<?= $delay ?>" <?= (int) $link['delay_minutes'] === $delay ? 'selected' : '' ?>><?= $delay ?> minutes</option>
                                <?php endforeach; ?>
                            </select>
                        </form>
                    </div>
                <?php endforeach; ?>

                <?php if ($pending):
                    $inviteUrl = siteUrl('modules/family/alerts.php?code=' . $pending['invite_code']);
                    $inviteText = translateText('Please accept this so ' . appShortName() . ' can tell you if I miss a medicine:'); ?>
                    <div class="rounded-2xl border border-teal-200 bg-teal-50 p-3.5 space-y-3">
                        <p class="text-sm text-teal-900">Send this link to one family member. It works once, for <?= INVITE_DAYS ?> days.</p>
                        <input type="text" readonly value="<?= e($inviteUrl) ?>" aria-label="Invitation link" class="app-input text-xs" onfocus="this.select()">
                        <?php renderShareButtons($inviteUrl, $inviteText); ?>
                    </div>
                <?php endif; ?>
                <form method="post" action="<?= e(appUrl('modules/family/alerts.php')) ?>">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="invite">
                    <button type="submit" class="<?= $pending ? 'btn-secondary' : 'btn-primary' ?> w-full"><?= icon('plus', 'w-4 h-4') ?> <span><?= $pending ? 'Make a new invitation' : 'Invite a family member' ?></span></button>
                </form>
            </section>

            <?php if ($watching): ?>
                <section class="app-card rounded-3xl p-5 sm:p-6 space-y-3">
                    <h2 class="text-base font-bold text-slate-900">I get alerts for</h2>
                    <?php foreach ($watching as $link): ?>
                        <div class="flex items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-slate-50 px-3.5 py-1.5">
                            <p class="text-sm font-bold text-slate-900 min-w-0 truncate"><?= e($link['name']) ?></p>
                            <form method="post" action="<?= e(appUrl('modules/family/alerts.php')) ?>" data-confirm="Stop getting alerts for this person?" data-confirm-title="Remove alert" data-confirm-button="Remove">
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="remove">
                                <input type="hidden" name="link_id" value="<?= (int) $link['id'] ?>">
                                <button type="submit" class="min-h-[40px] px-2 text-xs font-semibold text-rose-600 cursor-pointer">Remove</button>
                            </form>
                        </div>
                    <?php endforeach; ?>
                    <?php if (!$hasPush): ?>
                        <p class="rounded-2xl border border-amber-200 bg-amber-50 px-3.5 py-3 text-xs text-amber-900"><span>To get a notification on this phone, turn on notifications first.</span> <a href="<?= e(appUrl('modules/alarms/index.php')) ?>" class="font-semibold underline">Dose Alarms</a></p>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
            <p class="text-xs text-slate-500">An alert means the dose was not marked in the app. The medicine may still have been taken, so call and ask. Do not rely on alerts in an emergency.</p>
        </div>
    </main>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
