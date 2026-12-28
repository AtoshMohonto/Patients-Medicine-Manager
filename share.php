<?php
/** Read-only doctor report opened from a shared link. Needs no account, only the secret in the link. */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/report.php';

header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');

$pdo = getDbConnection();
ensureCurrentSchema($pdo);
$token = $_GET['t'] ?? '';
$stmt = $pdo->prepare('SELECT s.user_id, s.family_member_id, s.days FROM report_shares s JOIN users u ON u.id = s.user_id AND u.is_active = 1 WHERE s.token_hash = ? AND s.expires_at > ?');
$stmt->execute([hash('sha256', is_string($token) ? $token : ''), time()]);
$share = $stmt->fetch();
if (!$share) {
    http_response_code(404);
}

$pageTitle = 'Medicine report'; // no name: chat apps show the title as a preview
$pageDescription = 'A medicine report shared with a doctor.';
require_once __DIR__ . '/includes/header.php';
?>
<main class="flex-1 px-4 py-6 sm:py-10">
    <div class="max-w-3xl mx-auto space-y-5">
        <?php if (!$share): ?>
            <section class="app-card rounded-3xl p-8 text-center">
                <h1 class="text-lg font-bold text-slate-900">This link no longer works</h1>
                <p class="mt-2 text-sm text-slate-500">It has expired or was stopped. Ask the patient for a new link.</p>
            </section>
        <?php else: ?>
            <div class="no-print flex items-center justify-between gap-3">
                <h1 class="text-xl font-bold text-slate-900">Medicine report</h1>
                <button type="button" onclick="window.print()" class="btn-secondary"><?= icon('printer', 'w-4 h-4') ?> <span>Print</span></button>
            </div>
            <?php renderDoctorReport($pdo, (int) $share['user_id'], $share['family_member_id'] === null ? null : (int) $share['family_member_id'], (int) $share['days']); ?>
        <?php endif; ?>
    </div>
</main>
<script src="<?= e(assetUrl('assets/js/charts.js')) ?>"></script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
