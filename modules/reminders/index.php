<?php
require_once __DIR__ . '/../../includes/auth.php';
requireAuth();

$pdo = getDbConnection();
$userId = (int) $_SESSION['user_id'];
$todayStr = date('Y-m-d');
$soonStr = (new DateTimeImmutable('today'))->modify('+7 days')->format('Y-m-d');

$error = null;
$success = null;

$stmt = $pdo->prepare('SELECT id, medicine_name FROM medicines WHERE user_id = ? ORDER BY medicine_name ASC');
$stmt->execute([$userId]);
$medicines = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT id, name FROM family_members WHERE user_id = ? ORDER BY name ASC');
$stmt->execute([$userId]);
$familyMembers = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT id, name FROM shops WHERE user_id = ? ORDER BY name ASC');
$stmt->execute([$userId]);
$shops = $stmt->fetchAll();

$typeLabels = [
    'refill' => 'Refill',
    'injection' => 'Monthly Injection',
    'stock_check' => 'Stock Check',
    'other' => 'Other',
];

$repeatLabels = [
    'once' => 'One-time',
    'weekly' => 'Weekly',
    'biweekly' => 'Every 2 weeks',
    'monthly' => 'Monthly',
    'quarterly' => 'Every 3 months',
    'custom' => 'Custom days',
];

function computeNextReminderDate(string $baseDate, string $interval, ?int $customDays): ?string
{
    $dt = DateTimeImmutable::createFromFormat('Y-m-d', $baseDate) ?: new DateTimeImmutable('today');
    return match ($interval) {
        'weekly' => $dt->modify('+7 days')->format('Y-m-d'),
        'biweekly' => $dt->modify('+14 days')->format('Y-m-d'),
        'monthly' => $dt->modify('+1 month')->format('Y-m-d'),
        'quarterly' => $dt->modify('+3 months')->format('Y-m-d'),
        'custom' => $dt->modify('+' . max(1, (int) ($customDays ?: 30)) . ' days')->format('Y-m-d'),
        default => null,
    };
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf()) {
        $error = 'Your session expired. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? 'create');

        if ($action === 'delete') {
            $id = (int) ($_POST['reminder_id'] ?? 0);
            if ($id > 0) {
                $del = $pdo->prepare('DELETE FROM medicine_reminders WHERE id = ? AND user_id = ?');
                $del->execute([$id, $userId]);
                $success = 'Reminder deleted.';
            }
        } elseif ($action === 'complete') {
            $id = (int) ($_POST['reminder_id'] ?? 0);
            $st = $pdo->prepare('SELECT * FROM medicine_reminders WHERE id = ? AND user_id = ? LIMIT 1');
            $st->execute([$id, $userId]);
            $rem = $st->fetch();
            if ($rem) {
                $nextDue = computeNextReminderDate((string) $rem['due_date'], (string) $rem['repeat_interval'], $rem['repeat_days'] !== null ? (int) $rem['repeat_days'] : null);
                if ($nextDue !== null) {
                    $up = $pdo->prepare('UPDATE medicine_reminders SET due_date = ?, last_completed_at = NOW(), status = "pending" WHERE id = ? AND user_id = ?');
                    $up->execute([$nextDue, $id, $userId]);
                    setFlash('success', "Marked bought. Next reminder set for {$nextDue}.");
                } else {
                    $up = $pdo->prepare('UPDATE medicine_reminders SET status = "completed", last_completed_at = NOW() WHERE id = ? AND user_id = ?');
                    $up->execute([$id, $userId]);
                    setFlash('success', 'Reminder marked completed.');
                }
                header('Location: ' . appUrl('modules/reminders/index.php'));
                exit;
            }
        } elseif ($action === 'create') {
            $medIdRaw = trim((string) ($_POST['medicine_id'] ?? ''));
            $medicineId = $medIdRaw !== '' ? (int) $medIdRaw : null;
            $medicineName = trim((string) ($_POST['medicine_name'] ?? ''));
            if ($medicineId !== null && $medicineName === '') {
                foreach ($medicines as $m) {
                    if ((int) $m['id'] === $medicineId) {
                        $medicineName = (string) $m['medicine_name'];
                        break;
                    }
                }
            }

            $fmRaw = trim((string) ($_POST['family_member_id'] ?? ''));
            $familyMemberId = $fmRaw !== '' ? (int) $fmRaw : null;

            $type = array_key_exists($_POST['reminder_type'] ?? '', $typeLabels) ? (string) $_POST['reminder_type'] : 'refill';
            $buyQty = trim((string) ($_POST['buy_quantity'] ?? '1')) ?: '1';
            $estCostRaw = trim((string) ($_POST['estimated_cost'] ?? ''));
            $estCost = $estCostRaw !== '' ? max(0.0, (float) $estCostRaw) : null;
            $dueDate = trim((string) ($_POST['due_date'] ?? $todayStr));
            $repeat = array_key_exists($_POST['repeat_interval'] ?? '', $repeatLabels) ? (string) $_POST['repeat_interval'] : 'once';
            $repeatDays = $repeat === 'custom' ? max(1, (int) ($_POST['repeat_days'] ?? 30)) : null;
            $shop = trim((string) ($_POST['preferred_shop'] ?? ''));
            $notes = trim((string) ($_POST['notes'] ?? ''));

            if ($medicineName === '') {
                $error = 'Please enter the medicine or injection name.';
            } else {
                $ins = $pdo->prepare(
                    'INSERT INTO medicine_reminders (user_id, family_member_id, medicine_id, medicine_name, reminder_type, buy_quantity, estimated_cost, due_date, repeat_interval, repeat_days, preferred_shop, status, notes)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, "pending", ?)'
                );
                $ins->execute([
                    $userId,
                    $familyMemberId,
                    $medicineId,
                    $medicineName,
                    $type,
                    $buyQty,
                    $estCost,
                    $dueDate !== '' ? $dueDate : $todayStr,
                    $repeat,
                    $repeatDays,
                    $shop !== '' ? $shop : null,
                    $notes !== '' ? $notes : null,
                ]);
                setFlash('success', 'Reminder scheduled.');
                header('Location: ' . appUrl('modules/reminders/index.php'));
                exit;
            }
        }
    }
}

$stmt = $pdo->prepare(
    'SELECT r.*, f.name AS family_member_name
     FROM medicine_reminders r
     LEFT JOIN family_members f ON f.id = r.family_member_id
     WHERE r.user_id = ?
     ORDER BY (r.status = "completed") ASC, r.due_date ASC'
);
$stmt->execute([$userId]);
$reminders = $stmt->fetchAll();

$overdueCount = 0;
$dueSoonCount = 0;
$recurringCount = 0;
foreach ($reminders as $r) {
    if ($r['status'] !== 'pending') continue;
    if ($r['due_date'] < $todayStr) $overdueCount++;
    elseif ($r['due_date'] <= $soonStr) $dueSoonCount++;
    if ($r['repeat_interval'] !== 'once') $recurringCount++;
}

$pageTitle = 'Refill & Injection Reminders';
require_once __DIR__ . '/../../includes/header.php';
?>
<div class="flex-1 flex">
    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>
    <main class="flex-1 min-w-0 p-4 sm:p-6 lg:p-8 mobile-nav-spacer">
        <div class="max-w-5xl mx-auto space-y-5 sm:space-y-6">

            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-slate-900">Buy Reminders</h1>
                    <p class="mt-0.5 text-sm text-slate-500">Schedule monthly injections, refills, how much to buy, and when.</p>
                </div>
                <button type="button" data-open-modal="reminder-modal" class="btn-primary sm:shrink-0">
                    <?= icon('plus', 'w-4 h-4') ?>
                    <span>Add Reminder</span>
                </button>
            </div>

            <?php if ($success !== null): ?>
                <div class="flex items-center gap-2.5 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">
                    <?= icon('check-circle', 'w-4 h-4 shrink-0') ?>
                    <span><?= e($success) ?></span>
                </div>
            <?php endif; ?>
            <?php if ($error !== null): ?>
                <div class="flex items-center gap-2.5 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-700" role="alert">
                    <?= icon('alert-circle', 'w-4 h-4 shrink-0') ?>
                    <span><?= e($error) ?></span>
                </div>
            <?php endif; ?>

            <section class="grid grid-cols-3 gap-3 sm:gap-4">
                <div class="app-card rounded-2xl p-4 sm:p-5">
                    <p class="text-xs font-medium text-slate-500">Overdue</p>
                    <p class="mt-1 text-2xl sm:text-3xl font-bold tabular-nums <?= $overdueCount > 0 ? 'text-rose-600' : 'text-slate-900' ?>"><?= $overdueCount ?></p>
                </div>
                <div class="app-card rounded-2xl p-4 sm:p-5">
                    <p class="text-xs font-medium text-slate-500">Due 7d</p>
                    <p class="mt-1 text-2xl sm:text-3xl font-bold tabular-nums <?= $dueSoonCount > 0 ? 'text-amber-600' : 'text-slate-900' ?>"><?= $dueSoonCount ?></p>
                </div>
                <div class="app-card rounded-2xl p-4 sm:p-5">
                    <p class="text-xs font-medium text-slate-500">Recurring</p>
                    <p class="mt-1 text-2xl sm:text-3xl font-bold text-teal-700 tabular-nums"><?= $recurringCount ?></p>
                </div>
            </section>

            <section class="app-card rounded-3xl p-4 sm:p-6">
                <?php if (empty($reminders)): ?>
                    <div class="py-10 text-center">
                        <span class="inline-flex h-12 w-12 items-center justify-center rounded-2xl bg-sky-50 text-sky-700">
                            <?= icon('bell', 'w-6 h-6') ?>
                        </span>
                        <h2 class="mt-4 text-base font-bold text-slate-900">No reminders scheduled</h2>
                        <p class="mt-1 text-sm text-slate-500 max-w-sm mx-auto">Set up reminders for monthly injections, insulin, or recurring refills so you always buy on time.</p>
                        <button type="button" data-open-modal="reminder-modal" class="btn-primary mt-5">
                            <?= icon('plus', 'w-4 h-4') ?>
                            <span>Add Reminder</span>
                        </button>
                    </div>
                <?php else: ?>
                    <div class="space-y-3">
                        <?php foreach ($reminders as $r):
                            $isDone = $r['status'] === 'completed';
                            $isOverdue = !$isDone && $r['due_date'] < $todayStr;
                            $isSoon = !$isDone && !$isOverdue && $r['due_date'] <= $soonStr;
                            $typeLabel = $typeLabels[$r['reminder_type']] ?? 'Refill';
                            $repLabel = $r['repeat_interval'] === 'custom'
                                ? 'Every ' . max(1, (int) $r['repeat_days']) . 'd'
                                : ($repeatLabels[$r['repeat_interval']] ?? 'One-time');
                            $buyUrl = appUrl('modules/purchases/index.php' . ($r['medicine_id'] ? '?medicine_id=' . (int) $r['medicine_id'] : '') . ($r['preferred_shop'] ? ($r['medicine_id'] ? '&' : '?') . 'shop=' . rawurlencode((string) $r['preferred_shop']) : ''));
                            ?>
                            <article class="rounded-2xl border p-4 <?= $isDone ? 'border-slate-200/70 bg-slate-50/60 opacity-75' : ($isOverdue ? 'border-rose-200 bg-rose-50/40' : ($isSoon ? 'border-amber-200 bg-amber-50/35' : 'border-slate-200/90 bg-white')) ?>">
                                <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <h3 class="text-[15px] font-bold text-slate-900 <?= $isDone ? 'line-through text-slate-500' : '' ?>"><?= e($r['medicine_name']) ?></h3>
                                            <span class="rounded-full bg-slate-100 text-slate-600 px-2 py-0.5 text-[10px] font-semibold"><?= e($typeLabel) ?></span>
                                            <?php if ($r['repeat_interval'] !== 'once'): ?>
                                                <span class="inline-flex items-center gap-1 rounded-full bg-teal-50 text-teal-800 px-2 py-0.5 text-[10px] font-semibold">
                                                    <?= icon('repeat', 'w-3 h-3') ?> <?= e($repLabel) ?>
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                        <p class="mt-1 text-xs text-slate-600">
                                            Buy: <strong class="text-slate-900"><?= e($r['buy_quantity']) ?></strong>
                                            <?= $r['estimated_cost'] !== null ? ' · Est. ' . number_format((float) $r['estimated_cost'], 2) : '' ?>
                                            <?= !empty($r['preferred_shop']) ? ' · Shop: ' . e($r['preferred_shop']) : '' ?>
                                            <?= !empty($r['family_member_name']) ? ' · For ' . e($r['family_member_name']) : '' ?>
                                        </p>
                                    </div>
                                    <span class="self-start shrink-0 rounded-full px-2.5 py-1 text-[11px] font-semibold tabular-nums <?= $isDone ? 'bg-emerald-100 text-emerald-700' : ($isOverdue ? 'bg-rose-100 text-rose-700' : ($isSoon ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-700')) ?>">
                                        <?= $isDone ? 'Completed' : ($isOverdue ? 'Overdue · ' . e($r['due_date']) : 'Due ' . e($r['due_date'])) ?>
                                    </span>
                                </div>

                                <?php if (!empty($r['notes'])): ?>
                                    <p class="mt-2.5 text-xs text-slate-600 bg-white/80 rounded-xl border border-slate-100 px-3 py-2"><?= e($r['notes']) ?></p>
                                <?php endif; ?>

                                <div class="mt-3 pt-3 border-t border-slate-200/60 flex flex-wrap items-center justify-between gap-2">
                                    <div class="flex flex-wrap gap-2">
                                        <?php if (!$isDone): ?>
                                            <form method="post" action="<?= e(appUrl('modules/reminders/index.php')) ?>">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="action" value="complete">
                                                <input type="hidden" name="reminder_id" value="<?= (int) $r['id'] ?>">
                                                <button type="submit" class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-emerald-700 min-h-[40px] cursor-pointer">
                                                    <?= icon('check', 'w-3.5 h-3.5') ?>
                                                    <span><?= $r['repeat_interval'] !== 'once' ? 'Bought · Next Cycle' : 'Mark Bought' ?></span>
                                                </button>
                                            </form>
                                            <a href="<?= e($buyUrl) ?>" class="inline-flex items-center gap-1.5 rounded-xl border border-teal-200 bg-teal-50 px-3.5 py-2 text-xs font-semibold text-teal-800 hover:bg-teal-100 min-h-[40px]">
                                                <?= icon('shopping-bag', 'w-3.5 h-3.5') ?> Log Price
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                    <form method="post" action="<?= e(appUrl('modules/reminders/index.php')) ?>" data-confirm="Delete this reminder?" data-confirm-title="Delete reminder">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="reminder_id" value="<?= (int) $r['id'] ?>">
                                        <button type="submit" class="inline-flex h-10 w-10 items-center justify-center rounded-xl border border-rose-200 bg-white text-rose-600 hover:bg-rose-50 cursor-pointer" title="Delete">
                                            <?= icon('trash', 'w-4 h-4') ?>
                                        </button>
                                    </form>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        </div>
    </main>
</div>

<!-- Add Reminder Modal -->
<div id="reminder-modal" class="modal-backdrop no-print" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="reminder-modal-title">
    <div class="modal-panel max-w-lg">
        <div class="mx-auto mb-3 h-1.5 w-10 rounded-full bg-slate-200 md:hidden"></div>
        <div class="flex items-center justify-between mb-4">
            <h2 id="reminder-modal-title" class="text-lg font-bold text-slate-900">Add buy reminder</h2>
            <button type="button" data-close-modal="reminder-modal" class="inline-flex h-9 w-9 items-center justify-center rounded-full bg-slate-100 text-slate-600" aria-label="Close">
                <?= icon('x', 'w-4 h-4') ?>
            </button>
        </div>

        <form class="space-y-3.5" method="post" action="<?= e(appUrl('modules/reminders/index.php')) ?>">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="create">

            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-600">Link medicine (optional)</label>
                    <select id="rem-med-select" name="medicine_id" class="app-input">
                        <option value="">Custom item</option>
                        <?php foreach ($medicines as $m): ?>
                            <option value="<?= (int) $m['id'] ?>" data-name="<?= e($m['medicine_name']) ?>"><?= e($m['medicine_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-600">Item / Injection name</label>
                    <input id="rem-med-name" type="text" name="medicine_name" class="app-input" data-catalog-input autocomplete="off" placeholder="Search medicine or type injection..." required>
                </div>
            </div>

            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-600">Reminder type</label>
                    <select name="reminder_type" class="app-input">
                        <?php foreach ($typeLabels as $k => $v): ?>
                            <option value="<?= e($k) ?>"><?= e($v) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-600">For</label>
                    <select name="family_member_id" class="app-input">
                        <option value="">Myself</option>
                        <?php foreach ($familyMembers as $fm): ?>
                            <option value="<?= (int) $fm['id'] ?>"><?= e($fm['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-600">How much to buy</label>
                    <input type="text" name="buy_quantity" class="app-input" value="1" placeholder="e.g. 1 vial, 2 boxes, 30 tabs" required>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-600">Estimated cost (optional)</label>
                    <input id="rem-est-cost" type="number" min="0" step="0.01" name="estimated_cost" class="app-input tabular-nums" placeholder="0.00">
                </div>
            </div>

            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-600">When to buy / Due date</label>
                    <input type="date" name="due_date" class="app-input" value="<?= e($todayStr) ?>" required>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-600">Repeat cycle</label>
                    <select id="rem-repeat" name="repeat_interval" class="app-input">
                        <?php foreach ($repeatLabels as $k => $v): ?>
                            <option value="<?= e($k) ?>" <?= $k === 'monthly' ? 'selected' : '' ?>><?= e($v) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div id="rem-custom-days-wrap" class="hidden">
                <label class="mb-1 block text-xs font-medium text-slate-600">Repeat every (days)</label>
                <input type="number" min="1" name="repeat_days" class="app-input tabular-nums" value="30">
            </div>

            <div>
                <label class="mb-1 block text-xs font-medium text-slate-600">Preferred pharmacy (optional)</label>
                <input type="text" list="rem-shop-list" name="preferred_shop" class="app-input" placeholder="Choose or write shop name">
                <datalist id="rem-shop-list">
                    <?php foreach ($shops as $s): ?>
                        <option value="<?= e($s['name']) ?>"></option>
                    <?php endforeach; ?>
                </datalist>
            </div>

            <div>
                <label class="mb-1 block text-xs font-medium text-slate-600">Notes (optional)</label>
                <textarea name="notes" rows="2" class="app-input" placeholder="e.g. Call clinic before buying, bring prescription"></textarea>
            </div>

            <div class="pt-2 flex gap-2.5">
                <button type="button" data-close-modal="reminder-modal" class="btn-secondary flex-1">Cancel</button>
                <button type="submit" class="btn-primary flex-1">Save Reminder</button>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
  var sel = document.getElementById('rem-med-select');
  var nm = document.getElementById('rem-med-name');
  if (sel && nm) {
    sel.addEventListener('change', function () {
      var opt = sel.options[sel.selectedIndex];
      if (opt && opt.getAttribute('data-name')) nm.value = opt.getAttribute('data-name');
    });
  }
  if (nm) {
    nm.addEventListener('catalog:select', function (e) {
      var item = e.detail;
      var costEl = document.getElementById('rem-est-cost');
      if (item && costEl && item.unit_mrp !== null && !isNaN(item.unit_mrp)) {
        costEl.value = Number(item.unit_mrp).toFixed(2);
      }
    });
  }
  var rep = document.getElementById('rem-repeat');
  var wrap = document.getElementById('rem-custom-days-wrap');
  if (rep && wrap) {
    rep.addEventListener('change', function () {
      wrap.classList.toggle('hidden', rep.value !== 'custom');
    });
  }
})();
</script>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
