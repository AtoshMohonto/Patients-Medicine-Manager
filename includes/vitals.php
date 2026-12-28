<?php
declare(strict_types=1);

/** Blood pressure and blood sugar readings: loading, summary and charts. The app never judges a value. */
const SUGAR_CONTEXTS = [
    'fasting' => 'Fasting',
    'before_meal' => 'Before Meal',
    'after_meal' => 'After Meal',
    'bedtime' => 'Bedtime',
    'random' => 'Any Time',
];

/** Allowed values: anything outside is a typing mistake. */
const VITAL_LIMITS = [
    'systolic' => [50, 300],
    'diastolic' => [20, 200],
    'pulse' => [20, 250],
    'mmol/L' => [1, 60],
    'mg/dL' => [18, 1080],
];

/** Newest first. $memberId null = the account owner. */
function vitalReadings(PDO $pdo, int $userId, ?int $memberId, string $fromDate): array
{
    $stmt = $pdo->prepare('SELECT * FROM vital_readings WHERE user_id = ? AND family_member_id <=> ? AND measured_at >= ? ORDER BY measured_at DESC, id DESC LIMIT 1000');
    $stmt->execute([$userId, $memberId, $fromDate]);
    return $stmt->fetchAll();
}

function sugarIn(array $reading, string $unit): float
{
    $value = (float) $reading['value1'];
    if ($reading['unit'] !== $unit) {
        $value = $unit === 'mg/dL' ? $value * 18 : $value / 18;
    }
    return round($value, $unit === 'mg/dL' ? 0 : 1);
}

function vitalValue(array $reading): string
{
    return $reading['kind'] === 'bp'
        ? (int) $reading['value1'] . '/' . (int) $reading['value2'] . ' mmHg'
        : sugarIn($reading, (string) $reading['unit']) . ' ' . $reading['unit'];
}

/** Summary and chart of each kind that has readings. */
function renderVitals(array $readings, string $fromDate): void
{
    $from = (int) strtotime($fromDate);
    $to = (int) strtotime('tomorrow');
    $bp = array_values(array_filter($readings, static fn (array $r): bool => $r['kind'] === 'bp'));
    $sugar = array_values(array_filter($readings, static fn (array $r): bool => $r['kind'] === 'sugar'));

    if ($bp) {
        $average = static fn (string $col): int => (int) round(array_sum(array_column($bp, $col)) / count($bp));
        renderVitalCard('Blood pressure', 'mmHg', count($bp), vitalValue($bp[0]), $average('value1') . '/' . $average('value2') . ' mmHg', ['Systolic (upper)', 'Diastolic (lower)'], array_map(static fn (array $r): array => [
            strtotime((string) $r['measured_at']), [(float) $r['value1'], (float) $r['value2']], '',
        ], $bp), $from, $to);
    }
    if ($sugar) {
        $unit = (string) $sugar[0]['unit'];
        $values = array_map(static fn (array $r): float => sugarIn($r, $unit), $sugar);
        renderVitalCard('Blood sugar', $unit, count($sugar), vitalValue($sugar[0]), round(array_sum($values) / count($values), $unit === 'mg/dL' ? 0 : 1) . ' ' . $unit, ['Before eating', 'Other times'], array_map(static function (array $r) use ($unit): array {
            $before = in_array($r['context'], ['fasting', 'before_meal'], true);
            $value = sugarIn($r, $unit);
            return [strtotime((string) $r['measured_at']), [$before ? $value : null, $before ? null : $value], SUGAR_CONTEXTS[$r['context']] ?? ''];
        }, $sugar), $from, $to);
    }
}

function renderVitalCard(string $title, string $unit, int $count, string $latest, string $average, array $names, array $points, int $from, int $to): void
{
    ?>
    <section class="app-card rounded-3xl p-4 sm:p-6 print-keep">
        <h2 class="text-base font-bold text-slate-900"><span><?= e($title) ?></span> <span class="text-xs font-medium text-slate-500">(<?= e($unit) ?>)</span></h2>
        <dl class="mt-3 grid grid-cols-3 gap-2 text-xs">
            <?php foreach (['Latest' => $latest, 'Average' => $average, 'Readings' => (string) $count] as $label => $value): ?>
                <div class="rounded-2xl bg-slate-50 p-3">
                    <dt class="text-slate-500"><?= e($label) ?></dt>
                    <dd class="mt-0.5 text-sm sm:text-base font-bold text-slate-900 tabular-nums"><?= e($value) ?></dd>
                </div>
            <?php endforeach; ?>
        </dl>
        <?php renderLineChart($title, $names, array_reverse($points), $from, $to); ?>
    </section>
    <?php
}

/**
 * Line chart with one value axis. Lines are SVG stretched to the card; all text is HTML, so it
 * keeps its size on a phone. assets/js/charts.js shows the exact values on touch or hover.
 *
 * @param array<int, array{0: int, 1: array<int, ?float>, 2: string}> $points [time, one value per series, note], oldest first
 */
function renderLineChart(string $title, array $names, array $points, int $from, int $to): void
{
    $all = array_filter(array_merge(...array_column($points, 1)), static fn ($v): bool => $v !== null);
    $step = 500;
    foreach ([0.5, 1, 2, 5, 10, 20, 50, 100, 200] as $candidate) {
        if (ceil(max($all) / $candidate) - floor(min($all) / $candidate) <= 5) {
            $step = $candidate;
            break;
        }
    }
    $low = floor(min($all) / $step) * $step;
    $high = max(ceil(max($all) / $step) * $step, $low + $step);
    $x = static fn (int $time): float => round(max(0, min(1, ($time - $from) / max(1, $to - $from))) * 100, 2);
    $y = static fn (float $value): float => round(($high - $value) / ($high - $low) * 100, 2);

    // Only series that have values; each keeps its own colour
    $used = array_filter(array_keys($names), static fn (int $s): bool => array_filter(array_column(array_column($points, 1), $s), static fn ($v): bool => $v !== null) !== []);
    $ends = [];
    ?>
    <?php if (count($names) > 1): ?>
        <div class="mt-4 flex flex-wrap gap-x-4 gap-y-1 text-xs text-slate-600">
            <?php foreach ($used as $s): ?>
                <span class="inline-flex items-center gap-1.5"><svg width="14" height="8" aria-hidden="true"><path d="M1 4h12" stroke="var(--chart-<?= $s + 1 ?>)" stroke-width="2.5" stroke-linecap="round"/></svg><span><?= e($names[$s]) ?></span></span>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <div class="mm-chart" role="img" tabindex="0" aria-label="<?= e($title) ?>" data-chart='<?= json_encode(array_map(static fn (array $p): array => [
        'x' => $x($p[0]),
        't' => date('M j, g:i A', $p[0]),
        'n' => $p[2],
        'v' => array_values(array_filter(array_map(static fn (int $s): ?array => ($p[1][$s] ?? null) === null ? null : [$names[$s], $p[1][$s], $s + 1], $used))),
    ], $points), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>'>
        <div class="mm-chart-plot">
            <svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
                <?php for ($tick = $low; $tick <= $high + $step / 10; $tick += $step): ?>
                    <path d="M0 <?= $y($tick) ?>H100" class="mm-chart-grid"/>
                <?php endfor; ?>
                <?php foreach ($used as $s):
                    $path = [];
                    foreach ($points as $p) {
                        if (($p[1][$s] ?? null) !== null) {
                            $path[] = $x($p[0]) . ' ' . $y($p[1][$s]);
                            $ends[$s] = [$y($p[1][$s]), $p[1][$s], $x($p[0])];
                        }
                    }
                    ?>
                    <path d="M<?= implode('L', $path) ?>" class="mm-chart-line" stroke="var(--chart-<?= $s + 1 ?>)"/>
                    <?php foreach (count($path) <= 45 ? $path : [end($path)] as $dot): ?>
                        <path d="M<?= $dot ?>h0" class="mm-chart-ring"/><path d="M<?= $dot ?>h0" class="mm-chart-dot" stroke="var(--chart-<?= $s + 1 ?>)"/>
                    <?php endforeach; ?>
                <?php endforeach; ?>
            </svg>
            <?php for ($tick = $low; $tick <= $high + $step / 10; $tick += $step): ?>
                <span class="mm-chart-y" style="top:<?= $y($tick) ?>%"><?= round($tick, 1) ?></span>
            <?php endfor; ?>
            <?php
            // The latest value of each line, moved apart if they would overlap
            uasort($ends, static fn (array $a, array $b): int => $a[0] <=> $b[0]);
            $previous = -100;
            foreach ($ends as $s => [$top, $value]):
                $top = max($top, $previous + 10);
                $previous = $top;
                ?>
                <span class="mm-chart-end" style="top:<?= $top ?>%"><svg width="8" height="8" aria-hidden="true"><path d="M4 4h0" stroke="var(--chart-<?= $s + 1 ?>)" stroke-width="7" stroke-linecap="round"/></svg> <?= $value ?></span>
            <?php endforeach; ?>
            <span class="mm-chart-x" style="left:0"><?= e(date('M j', $from)) ?></span>
            <span class="mm-chart-x" style="right:0"><?= e(date('M j', $to - 1)) ?></span>
            <span class="mm-chart-cross" hidden></span>
            <span class="mm-chart-tip" hidden></span>
        </div>
    </div>
    <?php
}

function renderVitalTable(array $readings, bool $canDelete = false): void
{
    ?>
    <div class="space-y-2">
        <?php foreach ($readings as $r): ?>
            <div class="flex items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-slate-50 px-3.5 py-2.5">
                <div class="min-w-0">
                    <p class="text-sm font-bold text-slate-900 tabular-nums"><?= e(vitalValue($r)) ?><?php if ($r['pulse']): ?> <span class="text-xs font-medium text-slate-500">Pulse <?= (int) $r['pulse'] ?></span><?php endif; ?></p>
                    <p class="text-xs text-slate-500"><span><?= e(date('M j, Y · g:i A', (int) strtotime((string) $r['measured_at']))) ?></span><?php if ($r['context']): ?> · <span><?= e(SUGAR_CONTEXTS[$r['context']]) ?></span><?php endif; ?><?php if ($r['notes']): ?> · <span><?= e($r['notes']) ?></span><?php endif; ?></p>
                </div>
                <?php if ($canDelete): ?>
                    <form method="post" class="no-print shrink-0" data-confirm="Delete this reading?" data-confirm-title="Delete reading">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="reading_id" value="<?= (int) $r['id'] ?>">
                        <button type="submit" class="inline-flex h-10 w-10 items-center justify-center rounded-xl border border-rose-200 bg-white text-rose-600 hover:bg-rose-50 cursor-pointer" aria-label="Delete"><?= icon('trash', 'w-3.5 h-3.5') ?></button>
                    </form>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
    <?php
}
