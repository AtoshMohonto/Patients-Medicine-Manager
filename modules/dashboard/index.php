<?php
require_once __DIR__ . '/../../includes/auth.php';
requireAuth();

$pdo = getDbConnection();
$userId = (int) $_SESSION['user_id'];

$stmt = $pdo->prepare('SELECT id, name FROM family_members WHERE user_id = ? ORDER BY name');
$stmt->execute([$userId]);
$familyMembers = $stmt->fetchAll();

$today = new DateTime('today');
$prescriptionItems = [];

$stmt = $pdo->prepare(
    'SELECT pi.id, pi.medicine_name, pi.form_type, pi.morning_dose, pi.noon_dose, pi.night_dose, pi.timing, pi.duration_days, pi.start_date, pi.is_antibiotic, pi.notes, p.doctor_name, f.name AS family_member_name
     FROM prescription_items pi
     LEFT JOIN prescriptions p ON p.id = pi.prescription_id
     LEFT JOIN family_members f ON f.id = pi.family_member_id
     WHERE pi.user_id = ?
     ORDER BY pi.start_date DESC, pi.created_at DESC'
);
$stmt->execute([$userId]);
$prescriptionItems = $stmt->fetchAll();

$timeTabs = [
    'Morning' => [],
    'Noon' => [],
    'Night' => [],
];
$antibioticHistory = [];

foreach ($prescriptionItems as &$item) {
    $startDate = new DateTime($item['start_date']);
    $elapsedDays = max(0, (int) $startDate->diff($today)->format('%r%a'));
    $daysLeft = max(0, (int) $item['duration_days'] - $elapsedDays);
    $item['days_left'] = $daysLeft;

    if (!empty($item['is_antibiotic'])) {
        $antibioticHistory[] = $item;
    }

    if (!empty($item['morning_dose']) && $item['morning_dose'] !== '0') {
        $timeTabs['Morning'][] = $item;
    }

    if (!empty($item['noon_dose']) && $item['noon_dose'] !== '0') {
        $timeTabs['Noon'][] = $item;
    }

    if (!empty($item['night_dose']) && $item['night_dose'] !== '0') {
        $timeTabs['Night'][] = $item;
    }
}
unset($item);

$groupedTabs = [];
foreach ($timeTabs as $label => $items) {
    $groupedTabs[$label] = [
        'Before Meal' => [],
        'After Meal' => [],
        'Any Time' => [],
    ];

    foreach ($items as $item) {
        $timing = $item['timing'] ?: 'Any Time';
        if (!isset($groupedTabs[$label][$timing])) {
            $groupedTabs[$label][$timing] = [];
        }
        $groupedTabs[$label][$timing][] = $item;
    }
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
                        <p class="mt-3 max-w-2xl text-sm text-teal-50">The dashboard now tracks duration from the prescription start date and highlights medicines that need attention soon.</p>
                    </div>
                    <div class="rounded-2xl bg-white/20 px-4 py-3 backdrop-blur">
                        <p class="text-sm text-teal-50">Today</p>
                        <p class="text-xl font-semibold"><?= date('F j, Y') ?></p>
                    </div>
                </div>
            </section>

            <section class="card-sheen rounded-3xl p-6">
                <div class="flex flex-col gap-2 lg:flex-row lg:items-center lg:justify-between">
                    <div>
                        <h2 class="text-xl font-semibold text-slate-900">Treatment timeline</h2>
                        <p class="text-sm text-slate-600">Medicine groups are organized by morning, noon, and night schedules and split by meal timing.</p>
                    </div>
                    <a href="<?= appBaseUrl() ?>/modules/prescriptions/add.php" class="rounded-full bg-teal-600 px-4 py-2 text-sm font-semibold text-white">Add prescription</a>
                </div>

                <?php if (empty($prescriptionItems)): ?>
                    <div class="mt-6 rounded-2xl border border-dashed border-slate-300 bg-slate-50 p-6 text-sm text-slate-600">
                        No medicines have been added yet. Create a prescription to start tracking treatment duration.
                    </div>
                <?php else: ?>
                    <div class="mt-6 grid gap-4 lg:grid-cols-3">
                        <?php foreach ($groupedTabs as $label => $grouped): ?>
                            <div class="rounded-2xl border border-slate-200 bg-white p-4">
                                <h3 class="text-lg font-semibold text-slate-800"><?= htmlspecialchars($label) ?></h3>
                                <?php foreach (['Before Meal', 'After Meal', 'Any Time'] as $groupLabel): ?>
                                    <?php if (!empty($grouped[$groupLabel])): ?>
                                        <div class="mt-4">
                                            <p class="text-xs font-semibold uppercase tracking-[0.25em] text-slate-500"><?= htmlspecialchars($groupLabel) ?></p>
                                            <div class="mt-2 space-y-2">
                                                <?php foreach ($grouped[$groupLabel] as $item): ?>
                                                    <div class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                                                        <div class="flex items-start justify-between gap-2">
                                                            <div>
                                                                <p class="font-semibold text-slate-800"><?= htmlspecialchars($item['medicine_name']) ?></p>
                                                                <p class="text-sm text-slate-600"><?= htmlspecialchars($item['form_type']) ?> • <?= htmlspecialchars($item['family_member_name'] ?: 'Self') ?></p>
                                                            </div>
                                                            <?php if ((int) $item['days_left'] <= 2): ?>
                                                                <span class="alert-warning rounded-full px-2.5 py-1 text-xs font-semibold">Only <?= (int) $item['days_left'] ?> day<?= (int) $item['days_left'] === 1 ? '' : 's' ?> left</span>
                                                            <?php else: ?>
                                                                <span class="rounded-full bg-white px-2.5 py-1 text-xs font-semibold text-slate-600"><?= (int) $item['days_left'] ?> days left</span>
                                                            <?php endif; ?>
                                                        </div>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>

            <section class="grid gap-6 lg:grid-cols-[1.2fr_0.8fr]">
                <div class="card-sheen rounded-3xl p-6">
                    <h2 class="text-xl font-semibold text-slate-900">Antibiotic history</h2>
                    <?php if (empty($antibioticHistory)): ?>
                        <p class="mt-3 text-sm text-slate-600">No antibiotic medicines have been logged yet.</p>
                    <?php else: ?>
                        <div class="mt-4 space-y-3">
                            <?php foreach ($antibioticHistory as $item): ?>
                                <div class="rounded-2xl border border-amber-200 bg-amber-50 p-4">
                                    <div class="flex items-center justify-between gap-3">
                                        <div>
                                            <p class="font-semibold text-slate-800"><?= htmlspecialchars($item['medicine_name']) ?></p>
                                            <p class="text-sm text-slate-600">Started on <?= htmlspecialchars($item['start_date']) ?> • <?= htmlspecialchars($item['doctor_name'] ?: 'Doctor not listed') ?></p>
                                        </div>
                                        <span class="rounded-full bg-white px-3 py-1 text-sm font-medium text-amber-700">Antibiotic</span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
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
            </section>
        </div>
    </main>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
