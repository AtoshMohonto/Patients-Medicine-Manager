<?php
declare(strict_types=1);

require_once __DIR__ . '/schedule.php';
require_once __DIR__ . '/vitals.php';

const REPORT_PERIODS = [7, 30, 90];

/** The doctor report of one person, used by the report page and by shared links. */
function renderDoctorReport(PDO $pdo, int $userId, ?int $memberId, int $days): void
{
    $from = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));
    $stmt = $pdo->prepare($memberId === null
        ? 'SELECT name, NULL AS date_of_birth FROM users WHERE id = ?'
        : 'SELECT name, date_of_birth FROM family_members WHERE id = ? AND user_id = ' . $userId);
    $stmt->execute([$memberId ?? $userId]);
    $person = $stmt->fetch() ?: ['name' => '', 'date_of_birth' => null];

    $items = array_filter(dailyScheduleItems($pdo, $userId), static fn (array $it): bool => (int) $it['family_member_id'] === (int) $memberId);
    $current = array_filter($items, static fn (array $it): bool => !computeCourseDuration($it)['is_completed']);
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM daily_medications WHERE user_id = ? AND family_member_id <=> ? AND medication_date >= ? AND status = "taken"');
    $stmt->execute([$userId, $memberId, $from]);
    $taken = (int) $stmt->fetchColumn();
    $expected = expectedDoses($items, $from, $memberId === null ? 'self' : (string) $memberId);
    $percent = adherencePercent($taken, $expected);

    $readings = vitalReadings($pdo, $userId, $memberId, $from);
    $stmt = $pdo->prepare('SELECT r.*, t.test_name FROM test_results r LEFT JOIN medical_tests t ON t.id = r.medical_test_id WHERE r.user_id = ? AND r.family_member_id <=> ? ORDER BY r.result_date DESC, r.id DESC LIMIT 20');
    $stmt->execute([$userId, $memberId]);
    $tests = $stmt->fetchAll();
    ?>
    <div class="space-y-5">
        <section class="app-card rounded-3xl p-5 sm:p-6">
            <p class="text-[11px] font-semibold uppercase tracking-widest text-teal-700"><?= e(appName()) ?></p>
            <h2 class="mt-1 text-xl font-bold text-slate-900"><?= e($person['name']) ?></h2>
            <?php if ($person['date_of_birth']): ?><p class="text-sm text-slate-600"><span>Date of birth</span>: <span><?= e(date('M j, Y', (int) strtotime((string) $person['date_of_birth']))) ?></span></p><?php endif; ?>
            <p class="text-sm text-slate-600"><span><?= e(date('M j, Y', (int) strtotime($from))) ?></span> – <span><?= e(date('M j, Y')) ?></span></p>
            <p class="mt-3 text-sm text-slate-800"><span>Doses marked as taken</span>: <strong class="tabular-nums"><?= $percent === null ? '—' : $percent . '%' ?></strong><?php if ($expected > 0): ?> <span class="text-slate-500 tabular-nums">(<?= min($taken, $expected) ?>/<?= $expected ?>)</span><?php endif; ?></p>
        </section>

        <section class="app-card rounded-3xl p-5 sm:p-6">
            <h2 class="mb-3 text-base font-bold text-slate-900">Current medicines</h2>
            <?php if (!$current): ?><p class="text-sm text-slate-500">None</p><?php endif; ?>
            <div class="divide-y divide-slate-100">
                <?php foreach ($current as $it): ?>
                    <div class="py-2.5 print-keep">
                        <p class="text-sm font-bold text-slate-900"><?= e($it['medicine_name']) ?></p>
                        <p class="text-xs text-slate-600"><span><?= e($it['form_type']) ?></span> · <strong class="tabular-nums"><?= e(dosePatternLabel($it)) ?></strong> · <span><?= e($it['timing']) ?></span> · <span><?= e(computeCourseDuration($it)['label']) ?></span></p>
                        <p class="text-xs text-slate-500"><span>Started <?= e($it['start_date']) ?></span><?php if ($it['doctor_name']): ?> · <span><?= e(doctorLabel($it['doctor_name'])) ?></span><?php endif; ?></p>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

        <?php renderVitals($readings, $from); ?>
        <?php if ($readings): ?>
            <section class="app-card rounded-3xl p-5 sm:p-6">
                <h2 class="mb-3 text-base font-bold text-slate-900">Latest readings</h2>
                <?php renderVitalTable(array_slice($readings, 0, 20)); ?>
            </section>
        <?php endif; ?>

        <?php if ($tests): ?>
            <section class="app-card rounded-3xl p-5 sm:p-6">
                <h2 class="mb-3 text-base font-bold text-slate-900">Latest test results</h2>
                <div class="divide-y divide-slate-100">
                    <?php foreach ($tests as $test): ?>
                        <div class="flex items-start justify-between gap-3 py-2.5 print-keep">
                            <div class="min-w-0">
                                <p class="text-sm font-semibold text-slate-900"><?= e($test['result_name']) ?></p>
                                <p class="text-xs text-slate-500"><span><?= e($test['test_name']) ?></span> · <span class="tabular-nums"><?= e($test['result_date']) ?></span></p>
                            </div>
                            <div class="shrink-0 text-right">
                                <p class="text-sm font-bold text-slate-900 tabular-nums"><?= e($test['result_value'] . ' ' . $test['unit']) ?></p>
                                <?php if ($test['reference_range']): ?><p class="text-xs text-slate-500 tabular-nums"><span>Reference</span>: <?= e($test['reference_range']) ?></p><?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>
        <p class="text-xs text-slate-500">Entered by the patient or family in the app, not checked by a doctor.</p>
    </div>
    <?php
}
