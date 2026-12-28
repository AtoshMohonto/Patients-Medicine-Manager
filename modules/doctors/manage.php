<?php
require_once __DIR__ . '/../../includes/auth.php';
requireAuth();

$pdo = getDbConnection();
$userId = (int) $_SESSION['user_id'];

$editDoctor = null;
$success = null;
$error = null;

if (isset($_GET['edit'])) {
    $editId = (int) $_GET['edit'];
    $stmt = $pdo->prepare('SELECT * FROM doctors WHERE id = ? AND user_id = ? LIMIT 1');
    $stmt->execute([$editId, $userId]);
    $editDoctor = $stmt->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf()) {
        $error = 'Your session expired. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? 'create');

        if ($action === 'delete') {
            $deleteId = (int) ($_POST['doctor_id'] ?? 0);
            if ($deleteId > 0) {
                $stmt = $pdo->prepare('DELETE FROM doctors WHERE id = ? AND user_id = ?');
                $stmt->execute([$deleteId, $userId]);
                $success = 'Doctor removed.';
            }
        } elseif ($action === 'update') {
            $doctorId = (int) ($_POST['doctor_id'] ?? 0);
            $name = trim((string) ($_POST['name'] ?? ''));
            $specialty = trim((string) ($_POST['specialty'] ?? ''));
            $phone = trim((string) ($_POST['phone'] ?? ''));
            $email = trim((string) ($_POST['email'] ?? ''));
            $notes = trim((string) ($_POST['notes'] ?? ''));

            if ($doctorId > 0 && $name !== '') {
                $stmt = $pdo->prepare('UPDATE doctors SET name = ?, specialty = ?, phone = ?, email = ?, notes = ? WHERE id = ? AND user_id = ?');
                $stmt->execute([$name, $specialty !== '' ? $specialty : null, $phone !== '' ? $phone : null, $email !== '' ? $email : null, $notes !== '' ? $notes : null, $doctorId, $userId]);
                setFlash('success', 'Doctor updated.');
                header('Location: ' . appUrl('modules/doctors/manage.php'));
                exit;
            }
            $error = 'Doctor name is required.';
        } else {
            $name = trim((string) ($_POST['name'] ?? ''));
            $specialty = trim((string) ($_POST['specialty'] ?? ''));
            $phone = trim((string) ($_POST['phone'] ?? ''));
            $email = trim((string) ($_POST['email'] ?? ''));
            $notes = trim((string) ($_POST['notes'] ?? ''));

            if ($name !== '') {
                $stmt = $pdo->prepare('INSERT INTO doctors (user_id, name, specialty, phone, email, notes) VALUES (?, ?, ?, ?, ?, ?)');
                $stmt->execute([$userId, $name, $specialty !== '' ? $specialty : null, $phone !== '' ? $phone : null, $email !== '' ? $email : null, $notes !== '' ? $notes : null]);
                setFlash('success', 'Doctor added.');
                header('Location: ' . appUrl('modules/doctors/manage.php'));
                exit;
            }
            $error = 'Doctor name is required.';
        }
    }
}

$stmt = $pdo->prepare('SELECT * FROM doctors WHERE user_id = ? ORDER BY created_at DESC');
$stmt->execute([$userId]);
$doctors = $stmt->fetchAll();

$pageTitle = 'Doctors';
require_once __DIR__ . '/../../includes/header.php';
?>
<div class="flex-1 flex">
    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>
    <main class="flex-1 min-w-0 p-4 sm:p-6 lg:p-8 mobile-nav-spacer">
        <div class="max-w-5xl mx-auto space-y-5 sm:space-y-6">

            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-slate-900">Doctors</h1>
                    <p class="mt-0.5 text-sm text-slate-500">Keep specialists and contact details ready for prescriptions.</p>
                </div>
                <?php if (!$editDoctor): ?>
                    <button type="button" data-open-modal="doctor-form-modal" class="btn-primary sm:shrink-0">
                        <?= icon('plus', 'w-4 h-4') ?>
                        <span>Add Doctor</span>
                    </button>
                <?php else: ?>
                    <a href="<?= e(appUrl('modules/doctors/manage.php')) ?>" class="btn-secondary sm:shrink-0">Cancel edit</a>
                <?php endif; ?>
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

            <?php if ($editDoctor): ?>
                <section class="app-card rounded-3xl p-5 sm:p-6">
                    <h2 class="text-base font-bold text-slate-900 mb-4">Edit doctor</h2>
                    <form class="grid gap-4 sm:grid-cols-2" method="post" action="<?= e(appUrl('modules/doctors/manage.php')) ?>">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="update">
                        <input type="hidden" name="doctor_id" value="<?= (int) $editDoctor['id'] ?>">
                        <div>
                            <label class="mb-1.5 block text-sm font-medium text-slate-700">Doctor name</label>
                            <input type="text" name="name" maxlength="100" class="app-input" value="<?= e($editDoctor['name']) ?>" required>
                        </div>
                        <div>
                            <label class="mb-1.5 block text-sm font-medium text-slate-700">Specialty</label>
                            <input type="text" name="specialty" maxlength="100" class="app-input" value="<?= e($editDoctor['specialty']) ?>" placeholder="Cardiologist">
                        </div>
                        <div>
                            <label class="mb-1.5 block text-sm font-medium text-slate-700">Phone</label>
                            <input type="tel" name="phone" maxlength="30" class="app-input" value="<?= e($editDoctor['phone']) ?>" placeholder="+880...">
                        </div>
                        <div>
                            <label class="mb-1.5 block text-sm font-medium text-slate-700">Email</label>
                            <input type="email" name="email" maxlength="150" class="app-input" value="<?= e($editDoctor['email']) ?>" placeholder="doctor@clinic.com">
                        </div>
                        <div class="sm:col-span-2">
                            <label class="mb-1.5 block text-sm font-medium text-slate-700">Notes</label>
                            <textarea name="notes" rows="2" class="app-input"><?= e($editDoctor['notes']) ?></textarea>
                        </div>
                        <div class="sm:col-span-2 flex gap-2.5">
                            <a href="<?= e(appUrl('modules/doctors/manage.php')) ?>" class="btn-secondary">Cancel</a>
                            <button type="submit" class="btn-primary flex-1 sm:flex-none sm:px-8">Save changes</button>
                        </div>
                    </form>
                </section>
            <?php endif; ?>

            <section class="app-card rounded-3xl p-4 sm:p-6">
                <?php if (empty($doctors)): ?>
                    <div class="py-10 text-center">
                        <span class="inline-flex h-12 w-12 items-center justify-center rounded-2xl bg-teal-50 text-teal-700">
                            <?= icon('stethoscope', 'w-6 h-6') ?>
                        </span>
                        <h2 class="mt-4 text-base font-bold text-slate-900">No doctors saved yet</h2>
                        <p class="mt-1 text-sm text-slate-500">Add your physicians to link prescriptions and reach them quickly.</p>
                        <button type="button" data-open-modal="doctor-form-modal" class="btn-primary mt-5">
                            <?= icon('plus', 'w-4 h-4') ?>
                            <span>Add Doctor</span>
                        </button>
                    </div>
                <?php else: ?>
                    <div class="grid gap-3.5 sm:grid-cols-2">
                        <?php foreach ($doctors as $doctor): ?>
                            <article class="rounded-2xl border border-slate-200/90 bg-slate-50/40 p-4 flex flex-col">
                                <div class="flex items-start gap-3">
                                    <span class="inline-flex h-11 w-11 items-center justify-center rounded-2xl bg-white border border-slate-200 text-teal-700 shrink-0">
                                        <?= icon('stethoscope', 'w-5 h-5') ?>
                                    </span>
                                    <div class="min-w-0 flex-1">
                                        <h3 class="text-[15px] font-bold text-slate-900 truncate"><?= e($doctor['name']) ?></h3>
                                        <p class="text-xs font-medium text-teal-700 truncate"><?= e($doctor['specialty'] ?: 'General Practice') ?></p>
                                    </div>
                                </div>

                                <div class="mt-3 space-y-1.5 text-xs text-slate-600">
                                    <?php if (!empty($doctor['phone'])): ?>
                                        <a href="tel:<?= e($doctor['phone']) ?>" class="inline-flex items-center gap-2 min-h-[40px] hover:text-teal-700 mr-4">
                                            <?= icon('phone', 'w-3.5 h-3.5 text-slate-400') ?>
                                            <span class="tabular-nums"><?= e($doctor['phone']) ?></span>
                                        </a>
                                    <?php endif; ?>
                                    <?php if (!empty($doctor['email'])): ?>
                                        <a href="mailto:<?= e($doctor['email']) ?>" class="inline-flex items-center gap-2 hover:text-teal-700 truncate max-w-full">
                                            <?= icon('mail', 'w-3.5 h-3.5 text-slate-400 shrink-0') ?>
                                            <span class="truncate"><?= e($doctor['email']) ?></span>
                                        </a>
                                    <?php endif; ?>
                                </div>

                                <?php if (!empty($doctor['notes'])): ?>
                                    <p class="mt-3 text-xs text-slate-600 bg-white rounded-xl border border-slate-100 p-2.5"><?= e($doctor['notes']) ?></p>
                                <?php endif; ?>

                                <div class="mt-auto pt-3 mt-3 border-t border-slate-200/60 flex items-center gap-2">
                                    <a href="<?= e(appUrl('modules/doctors/manage.php?edit=' . (int) $doctor['id'])) ?>" class="flex-1 inline-flex items-center justify-center gap-1.5 rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 min-h-[40px]">
                                        <?= icon('edit', 'w-3.5 h-3.5') ?> Edit
                                    </a>
                                    <form method="post" action="<?= e(appUrl('modules/doctors/manage.php')) ?>" class="flex-1" data-confirm="Remove <?= e($doctor['name']) ?> from your directory? Appointments with this doctor are deleted too." data-confirm-title="Delete doctor">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="doctor_id" value="<?= (int) $doctor['id'] ?>">
                                        <button type="submit" class="w-full inline-flex items-center justify-center gap-1.5 rounded-xl border border-rose-200 bg-white px-3 py-2 text-xs font-semibold text-rose-600 hover:bg-rose-50 min-h-[40px] cursor-pointer">
                                            <?= icon('trash', 'w-3.5 h-3.5') ?> Delete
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

<!-- Add Doctor Modal -->
<div id="doctor-form-modal" class="modal-backdrop no-print" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="doctor-modal-title">
    <div class="modal-panel">
        <div class="mx-auto mb-3 h-1.5 w-10 rounded-full bg-slate-200 md:hidden"></div>
        <div class="flex items-center justify-between mb-4">
            <h2 id="doctor-modal-title" class="text-lg font-bold text-slate-900">Add doctor</h2>
            <button type="button" data-close-modal="doctor-form-modal" class="inline-flex h-9 w-9 items-center justify-center rounded-full bg-slate-100 text-slate-600" aria-label="Close">
                <?= icon('x', 'w-4 h-4') ?>
            </button>
        </div>
        <form class="space-y-3.5" method="post" action="<?= e(appUrl('modules/doctors/manage.php')) ?>">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="create">
            <div>
                <label class="mb-1 block text-sm font-medium text-slate-700">Doctor name</label>
                <input type="text" name="name" maxlength="100" class="app-input" placeholder="Dr. Full Name" required>
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium text-slate-700">Specialty</label>
                <input type="text" name="specialty" maxlength="100" class="app-input" placeholder="e.g. Cardiologist">
            </div>
            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="mb-1 block text-sm font-medium text-slate-700">Phone</label>
                    <input type="tel" name="phone" maxlength="30" class="app-input" placeholder="+880...">
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium text-slate-700">Email</label>
                    <input type="email" name="email" maxlength="150" class="app-input" placeholder="clinic@example.com">
                </div>
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium text-slate-700">Notes</label>
                <textarea name="notes" rows="2" class="app-input" placeholder="Chamber hours, hospital, etc."></textarea>
            </div>
            <div class="pt-2 flex gap-2.5">
                <button type="button" data-close-modal="doctor-form-modal" class="btn-secondary flex-1">Cancel</button>
                <button type="submit" class="btn-primary flex-1">Save Doctor</button>
            </div>
        </form>
    </div>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
