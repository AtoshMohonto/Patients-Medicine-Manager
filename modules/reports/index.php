<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/report.php';
requireAuth();

const SHARE_DAYS = 7;

$pdo = getDbConnection();
$userId = (int) $_SESSION['user_id'];
$error = null;

$stmt = $pdo->prepare('SELECT id, name FROM family_members WHERE user_id = ? ORDER BY name');
$stmt->execute([$userId]);
$familyMembers = array_column($stmt->fetchAll(), 'name', 'id');

$member = (int) ($_GET['member'] ?? 0);
$memberId = isset($familyMembers[$member]) ? $member : null;
$days = in_array((int) ($_GET['days'] ?? 30), REPORT_PERIODS, true) ? (int) ($_GET['days'] ?? 30) : 30;
$self = 'modules/reports/index.php?' . http_build_query(['member' => $memberId ?? '', 'days' => $days]);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf()) {
        $error = 'Your session expired. Please submit the form again.';
    } else {
        if (($_POST['action'] ?? '') === 'share') {
            $token = bin2hex(random_bytes(32));
            $pdo->prepare('DELETE FROM report_shares WHERE expires_at < ?')->execute([time()]);
            $pdo->prepare('INSERT INTO report_shares (user_id, family_member_id, token_hash, days, expires_at) VALUES (?, ?, ?, ?, ?)')
                ->execute([$userId, $memberId, hash('sha256', $token), $days, time() + SHARE_DAYS * 86400]);
            // Only a fingerprint is stored, so the link can be shown just this once
            $_SESSION['new_share'] = $token;
        } else {
            $pdo->prepare('DELETE FROM report_shares WHERE id = ? AND user_id = ?')->execute([(int) ($_POST['share_id'] ?? 0), $userId]);
            setFlash('success', 'The link no longer works.');
        }
        header('Location: ' . appUrl($self));
        exit;
    }
}
$newShare = $_SESSION['new_share'] ?? null;
unset($_SESSION['new_share']);

$stmt = $pdo->prepare('SELECT s.id, s.expires_at, s.days, f.name FROM report_shares s LEFT JOIN family_members f ON f.id = s.family_member_id WHERE s.user_id = ? AND s.expires_at > ? ORDER BY s.id DESC');
$stmt->execute([$userId, time()]);
$shares = $stmt->fetchAll();

$pageTitle = 'Doctor Report';
require_once __DIR__ . '/../../includes/header.php';
?>
<div class="flex-1 flex">
    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>
    <main class="flex-1 min-w-0 p-4 sm:p-6 lg:p-8 mobile-nav-spacer">
        <div class="max-w-3xl mx-auto space-y-5">
            <div class="no-print space-y-4">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-slate-900">Doctor report</h1>
                    <p class="mt-0.5 text-sm text-slate-500">Medicines, missed doses, readings and tests on one page.</p>
                </div>
                <?php if ($error !== null): ?>
                    <p class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-700" role="alert"><?= e($error) ?></p>
                <?php endif; ?>
                <form method="get" class="grid grid-cols-2 gap-2.5">
                    <select name="member" aria-label="Person" onchange="this.form.submit()" class="app-input text-sm font-semibold">
                        <option value="">Myself</option>
                        <?php foreach ($familyMembers as $id => $name): ?>
                            <option value="<?= (int) $id ?>" <?= $id === $memberId ? 'selected' : '' ?>><?= e($name) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select name="days" aria-label="Period" onchange="this.form.submit()" class="app-input text-sm font-semibold">
                        <?php foreach (REPORT_PERIODS as $option): ?>
                            <option value="<?= $option ?>" <?= $days === $option ? 'selected' : '' ?>>Last <?= $option ?> days</option>
                        <?php endforeach; ?>
                    </select>
                </form>
                <div class="grid sm:grid-cols-2 gap-2.5">
                    <button type="button" onclick="window.print()" class="btn-primary"><?= icon('printer', 'w-4 h-4') ?> <span>Print or save as PDF</span></button>
                    <form method="post" action="<?= e(appUrl($self)) ?>">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="share">
                        <button type="submit" class="btn-secondary w-full"><?= icon('share', 'w-4 h-4') ?> <span>Make a link to share</span></button>
                    </form>
                </div>
                <?php if ($newShare !== null):
                    $shareUrl = siteUrl('share.php?t=' . $newShare); ?>
                    <section class="rounded-2xl border border-teal-200 bg-teal-50 p-4 space-y-3">
                        <p class="text-sm text-teal-900">Anyone with this link can read this report for <?= SHARE_DAYS ?> days, so send it only to your doctor. It is shown only once.</p>
                        <input type="text" readonly value="<?= e($shareUrl) ?>" aria-label="Link to the report" class="app-input text-xs" onfocus="this.select()">
                        <?php renderShareButtons($shareUrl, translateText('My medicine report for the doctor:')); ?>
                    </section>
                <?php endif; ?>
                <?php if ($shares): ?>
                    <section class="app-card rounded-3xl p-4 space-y-2">
                        <h2 class="text-sm font-bold text-slate-900">Links that work now</h2>
                        <?php foreach ($shares as $share): ?>
                            <div class="flex items-center justify-between gap-3 text-xs text-slate-600">
                                <p><strong><?= e($share['name'] ?: 'Myself') ?></strong> · <span>Last <?= (int) $share['days'] ?> days</span> · <span>until <?= e(date('M j, g:i A', (int) $share['expires_at'])) ?></span></p>
                                <form method="post" action="<?= e(appUrl($self)) ?>">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="revoke">
                                    <input type="hidden" name="share_id" value="<?= (int) $share['id'] ?>">
                                    <button type="submit" class="min-h-[40px] px-2 font-semibold text-rose-600 cursor-pointer">Stop link</button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    </section>
                <?php endif; ?>
            </div>
            <?php renderDoctorReport($pdo, $userId, $memberId, $days); ?>
        </div>
    </main>
</div>
<script src="<?= e(assetUrl('assets/js/charts.js')) ?>"></script>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
