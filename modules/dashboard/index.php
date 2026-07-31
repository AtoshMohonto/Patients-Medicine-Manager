<?php
require_once __DIR__ . '/../../includes/auth.php';
requireAuth();

$pdo = getDbConnection();
$userId = (int) $_SESSION['user_id'];

$stmt = $pdo->prepare('SELECT id, name FROM family_members WHERE user_id = ? ORDER BY name');
$stmt->execute([$userId]);
$familyMembers = $stmt->fetchAll();

$today = date('Y-m-d');
$medications = [];
if ($familyMembers) {
    $placeholders = str_repeat('?,', count($familyMembers)) . '?';
    $stmt = $pdo->prepare("SELECT id, medication_name, dose_period, status FROM daily_medications WHERE user_id = ? AND medication_date = ? AND family_member_id IN ($placeholders) ORDER BY dose_period");
    $params = [$userId, $today];
    foreach ($familyMembers as $member) {
        $params[] = $member['id'];
    }
    $stmt->execute($params);
    $medications = $stmt->fetchAll();
}

require_once __DIR__ . '/../../includes/header.php';
?>
<div class="flex-1 flex bg-slate-50">
    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>
    <main class="flex-1 p-6 lg:p-10">
        <div class="max-w-6xl mx-auto space-y-6">
            <section class="rounded-3xl bg-gradient-to-br from-teal-600 to-cyan-700 p-8 text-white shadow-xl">
                <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                    <div>
                        <p class="text-sm uppercase tracking-[0.3em] text-teal-100">Daily care plan</p>
                        <h1 class="mt-2 text-3xl font-semibold">Medicine tracker for today</h1>
                        <p class="mt-3 max-w-2xl text-sm text-teal-50">Stay consistent with every scheduled dose and keep your treatment plan visible at a glance.</p>
                    </div>
                    <div class="rounded-2xl bg-white/20 px-4 py-3 backdrop-blur">
                        <p class="text-sm text-teal-50">Today</p>
                        <p class="text-xl font-semibold"><?= date('F j, Y') ?></p>
                    </div>
                </div>
            </section>

            <section class="grid gap-6 lg:grid-cols-[1.2fr_0.8fr]">
                <div class="card-sheen rounded-3xl p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <h2 class="text-xl font-semibold text-slate-900">Medication checklist</h2>
                            <p class="text-sm text-slate-600">Mark morning, afternoon, and evening doses as complete.</p>
                        </div>
                        <span class="rounded-full bg-teal-50 px-3 py-1 text-sm font-medium text-teal-700">3 time slots</span>
                    </div>
                    <div class="mt-6 space-y-4">
                        <?php foreach (['morning', 'afternoon', 'evening'] as $period): ?>
                            <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="font-semibold text-slate-800 capitalize"><?= htmlspecialchars($period) ?></p>
                                        <p class="text-sm text-slate-500">Recommended by your clinician</p>
                                    </div>
                                    <label class="inline-flex items-center gap-2 rounded-full bg-white px-3 py-2 text-sm">
                                        <input type="checkbox" class="h-4 w-4 rounded border-slate-300 text-teal-600">
                                        <span>Done</span>
                                    </label>
                                </div>
                                <div class="mt-3 rounded-xl border border-dashed border-slate-300 bg-white p-3 text-sm text-slate-600">
                                    Example: Amoxicillin 500mg • Take with food
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="space-y-6">
                    <div class="card-sheen rounded-3xl p-6">
                        <h2 class="text-xl font-semibold text-slate-900">Doctor recommendations</h2>
                        <div class="mt-4 space-y-3">
                            <div class="med-pill rounded-xl bg-white p-4">
                                <p class="font-semibold text-slate-800">Metformin</p>
                                <p class="text-sm text-slate-600">Twice daily • 500mg</p>
                            </div>
                            <div class="med-pill rounded-xl bg-white p-4">
                                <p class="font-semibold text-slate-800">Vitamin D</p>
                                <p class="text-sm text-slate-600">Once daily • 1000 IU</p>
                            </div>
                        </div>
                    </div>

                    <div class="card-sheen rounded-3xl p-6">
                        <h2 class="text-xl font-semibold text-slate-900">Family members</h2>
                        <div class="mt-4 space-y-2">
                            <?php if ($familyMembers): ?>
                                <?php foreach ($familyMembers as $member): ?>
                                    <div class="rounded-xl border border-slate-200 bg-white p-3 text-sm text-slate-600">
                                        <?= htmlspecialchars($member['name']) ?>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <p class="text-sm text-slate-500">No family members added yet.</p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </section>
        </div>
    </main>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
