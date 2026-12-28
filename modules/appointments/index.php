<?php
require_once __DIR__ . '/../../includes/auth.php';
requireAuth();

$pdo = getDbConnection();
$userId = (int) $_SESSION['user_id'];
$pageUrl = appUrl('modules/appointments/index.php');
$error = null;

$stmt = $pdo->prepare('SELECT id, name, specialty FROM doctors WHERE user_id = ? ORDER BY name');
$stmt->execute([$userId]);
$doctors = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT id, name FROM family_members WHERE user_id = ? ORDER BY name');
$stmt->execute([$userId]);
$familyMembers = $stmt->fetchAll();

$form = ['id' => 0, 'appointment_date' => '', 'doctor_id' => '', 'family_member_id' => '', 'location' => '', 'notes' => ''];
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare('SELECT * FROM appointments WHERE id = ? AND user_id = ? LIMIT 1');
    $stmt->execute([(int) $_GET['edit'], $userId]);
    if ($row = $stmt->fetch()) {
        $form = array_merge($form, array_intersect_key($row, $form));
        $form['appointment_date'] = date('Y-m-d\TH:i', (int) strtotime((string) $row['appointment_date']));
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int) ($_POST['appointment_id'] ?? 0);
    if (!verifyCsrf()) {
        $error = 'Your session expired. Please refresh and try again.';
    } elseif (($_POST['action'] ?? '') === 'delete') {
        $pdo->prepare('DELETE FROM appointments WHERE id = ? AND user_id = ?')->execute([$id, $userId]);
        setFlash('success', 'Appointment deleted.');
        header('Location: ' . $pageUrl);
        exit;
    } else {
        foreach (array_keys($form) as $field) {
            $form[$field] = trim((string) ($_POST[$field] ?? ''));
        }
        $form['id'] = $id;
        $when = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $form['appointment_date']);
        $doctorId = in_array((int) $form['doctor_id'], array_map('intval', array_column($doctors, 'id')), true) ? (int) $form['doctor_id'] : null;
        $memberId = in_array((int) $form['family_member_id'], array_map('intval', array_column($familyMembers, 'id')), true) ? (int) $form['family_member_id'] : null;

        if ($when === false || $when->format('Y-m-d\TH:i') !== $form['appointment_date']) {
            $error = 'Please choose a valid date and time.';
        } else {
            $values = [$doctorId, $memberId, $when->format('Y-m-d H:i:s'), $form['location'] ?: null, $form['notes'] ?: null, $userId];
            try {
                if ($id > 0) {
                    $pdo->prepare('UPDATE appointments SET doctor_id = ?, family_member_id = ?, appointment_date = ?, location = ?, notes = ? WHERE user_id = ? AND id = ?')
                        ->execute([...$values, $id]);
                } else {
                    $pdo->prepare('INSERT INTO appointments (doctor_id, family_member_id, appointment_date, location, notes, user_id) VALUES (?, ?, ?, ?, ?, ?)')
                        ->execute($values);
                }
                setFlash('success', $id > 0 ? 'Appointment updated.' : 'Appointment saved.');
                header('Location: ' . $pageUrl);
                exit;
            } catch (Throwable $exception) {
                $error = userSafeError($exception, 'Could not save the appointment. Please try again.');
            }
        }
    }
}

$select = 'SELECT a.*, d.name AS doctor_name, d.phone AS doctor_phone, f.name AS family_member_name
           FROM appointments a
           LEFT JOIN doctors d ON d.id = a.doctor_id
           LEFT JOIN family_members f ON f.id = a.family_member_id
           WHERE a.user_id = ? AND a.appointment_date ';
$today = date('Y-m-d');
$stmt = $pdo->prepare($select . '>= ? ORDER BY a.appointment_date LIMIT 100');
$stmt->execute([$userId, $today]);
$groups = ['Upcoming' => $stmt->fetchAll()];
$stmt = $pdo->prepare($select . '< ? ORDER BY a.appointment_date DESC LIMIT 50');
$stmt->execute([$userId, $today]);
$groups['Past'] = $stmt->fetchAll();

$isEdit = (int) $form['id'] > 0;
$pageTitle = 'Appointments';
require_once __DIR__ . '/../../includes/header.php';
?>
<div class="flex-1 flex">
    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>
    <main class="flex-1 min-w-0 p-4 sm:p-6 lg:p-8 mobile-nav-spacer">
        <div class="max-w-3xl mx-auto space-y-5 sm:space-y-6">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">Appointments</h1>
                <p class="mt-0.5 text-sm text-slate-500">Doctor visits. The ones in the next 7 days also show on Today.</p>
            </div>

            <?php if ($error !== null): ?>
                <div class="flex items-center gap-2.5 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-700" role="alert">
                    <?= icon('alert-circle', 'w-4 h-4 shrink-0') ?>
                    <span><?= e($error) ?></span>
                </div>
            <?php endif; ?>

            <section class="app-card rounded-3xl p-5 sm:p-6">
                <h2 class="text-base font-bold text-slate-900 mb-4"><?= $isEdit ? 'Change appointment' : 'Add appointment' ?></h2>
                <form method="post" action="<?= e($pageUrl) ?>" class="grid gap-4 sm:grid-cols-2">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="save">
                    <input type="hidden" name="appointment_id" value="<?= (int) $form['id'] ?>">
                    <div>
                        <label for="ap-date" class="mb-1.5 block text-sm font-medium text-slate-700">Date and time</label>
                        <input id="ap-date" type="datetime-local" name="appointment_date" value="<?= e($form['appointment_date']) ?>" class="app-input" required>
                    </div>
                    <div>
                        <label for="ap-doctor" class="mb-1.5 block text-sm font-medium text-slate-700">Doctor</label>
                        <select id="ap-doctor" name="doctor_id" class="app-input">
                            <option value="">Not listed</option>
                            <?php foreach ($doctors as $doctor): ?>
                                <option value="<?= (int) $doctor['id'] ?>" <?= (int) $form['doctor_id'] === (int) $doctor['id'] ? 'selected' : '' ?>><?= e($doctor['name']) ?><?= $doctor['specialty'] ? ' — ' . e($doctor['specialty']) : '' ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (!$doctors): ?>
                            <p class="mt-1 text-xs text-slate-500"><a class="font-semibold text-teal-700 hover:underline" href="<?= e(appUrl('modules/doctors/manage.php')) ?>">Add a doctor</a> to choose one here.</p>
                        <?php endif; ?>
                    </div>
                    <div>
                        <label for="ap-member" class="mb-1.5 block text-sm font-medium text-slate-700">For</label>
                        <select id="ap-member" name="family_member_id" class="app-input">
                            <option value="">Myself</option>
                            <?php foreach ($familyMembers as $member): ?>
                                <option value="<?= (int) $member['id'] ?>" <?= (int) $form['family_member_id'] === (int) $member['id'] ? 'selected' : '' ?>><?= e($member['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="ap-place" class="mb-1.5 block text-sm font-medium text-slate-700">Place (optional)</label>
                        <input id="ap-place" type="text" name="location" maxlength="150" value="<?= e($form['location']) ?>" class="app-input" placeholder="Hospital or chamber">
                    </div>
                    <div class="sm:col-span-2">
                        <label for="ap-notes" class="mb-1.5 block text-sm font-medium text-slate-700">Notes (optional)</label>
                        <textarea id="ap-notes" name="notes" rows="2" class="app-input" placeholder="Serial number, reports to bring, questions to ask"><?= e($form['notes']) ?></textarea>
                    </div>
                    <div class="sm:col-span-2 flex gap-2.5">
                        <?php if ($isEdit): ?>
                            <a href="<?= e($pageUrl) ?>" class="btn-secondary flex-1 sm:flex-none">Cancel</a>
                        <?php endif; ?>
                        <button type="submit" class="btn-primary flex-1 sm:flex-none sm:px-8"><?= $isEdit ? 'Save changes' : 'Save appointment' ?></button>
                    </div>
                </form>
            </section>

            <?php foreach ($groups as $label => $appointments): ?>
                <?php if ($label === 'Past' && !$appointments) continue; ?>
                <section class="app-card rounded-3xl p-4 sm:p-6">
                    <h2 class="text-base font-bold text-slate-900 mb-3"><?= e($label) ?></h2>
                    <?php if (!$appointments): ?>
                        <p class="py-4 text-center text-sm text-slate-500">No upcoming appointments.</p>
                    <?php endif; ?>
                    <div class="space-y-2.5">
                        <?php foreach ($appointments as $a): ?>
                            <article class="flex items-start justify-between gap-3 rounded-2xl border border-slate-200/90 bg-slate-50/40 p-4">
                                <div class="min-w-0">
                                    <p class="text-sm font-bold text-slate-900 tabular-nums"><?= e(date('D, M j, Y · g:i A', (int) strtotime((string) $a['appointment_date']))) ?></p>
                                    <p class="mt-0.5 text-sm text-slate-700"><?= e(doctorLabel($a['doctor_name'], 'Doctor visit')) ?> · <?= e($a['family_member_name'] ?: 'Myself') ?></p>
                                    <?php if ($a['location']): ?><p class="mt-0.5 text-xs text-slate-500"><?= e($a['location']) ?></p><?php endif; ?>
                                    <?php if ($a['doctor_phone']): ?><a href="tel:<?= e($a['doctor_phone']) ?>" class="mt-1 inline-flex items-center gap-1.5 min-h-[32px] text-xs font-semibold text-teal-700"><?= icon('phone', 'w-3.5 h-3.5') ?> <?= e($a['doctor_phone']) ?></a><?php endif; ?>
                                    <?php if ($a['notes']): ?><p class="mt-1 text-xs text-slate-600 whitespace-pre-line"><?= e($a['notes']) ?></p><?php endif; ?>
                                </div>
                                <div class="flex gap-2 shrink-0">
                                    <a href="<?= e($pageUrl . '?edit=' . (int) $a['id']) ?>" class="inline-flex h-10 w-10 items-center justify-center rounded-xl border border-slate-300 bg-white text-slate-600" aria-label="Change appointment"><?= icon('edit', 'w-4 h-4') ?></a>
                                    <form method="post" action="<?= e($pageUrl) ?>" data-confirm="Delete this appointment?" data-confirm-title="Delete appointment">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="appointment_id" value="<?= (int) $a['id'] ?>">
                                        <button type="submit" class="inline-flex h-10 w-10 items-center justify-center rounded-xl border border-rose-200 bg-white text-rose-600 cursor-pointer" aria-label="Delete appointment"><?= icon('trash', 'w-4 h-4') ?></button>
                                    </form>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endforeach; ?>
        </div>
    </main>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
