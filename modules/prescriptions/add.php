<?php
require_once __DIR__ . '/../../includes/auth.php';
requireAuth();

$pdo = getDbConnection();
$userId = (int) $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $doctorName = trim($_POST['doctor_name'] ?? '');
    $medicationName = trim($_POST['medication_name'] ?? '');
    $dosage = trim($_POST['dosage'] ?? '');
    $frequency = trim($_POST['frequency'] ?? '');
    $startDate = trim($_POST['start_date'] ?? '');
    $endDate = trim($_POST['end_date'] ?? '');
    $notes = trim($_POST['notes'] ?? '');
    $familyMemberId = !empty($_POST['family_member_id']) ? (int) $_POST['family_member_id'] : null;

    $uploadPath = null;
    $fileType = null;

    if (!empty($_FILES['attachment']['name'])) {
        $targetDir = __DIR__ . '/../../uploads/';
        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0777, true);
        }
        $fileName = uniqid('prescription_', true) . '-' . basename($_FILES['attachment']['name']);
        $targetFile = $targetDir . $fileName;
        if (move_uploaded_file($_FILES['attachment']['tmp_name'], $targetFile)) {
            $uploadPath = appBaseUrl() . '/uploads/' . $fileName;
            $fileType = strtolower(pathinfo($_FILES['attachment']['name'], PATHINFO_EXTENSION));
        }
    }

    $stmt = $pdo->prepare('INSERT INTO prescriptions (user_id, family_member_id, doctor_name, medication_name, dosage, frequency, start_date, end_date, notes, file_path, file_type) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $stmt->execute([$userId, $familyMemberId, $doctorName, $medicationName, $dosage, $frequency, $startDate, $endDate, $notes, $uploadPath, $fileType]);
    $success = 'Prescription saved successfully.';
}

$stmt = $pdo->prepare('SELECT id, name FROM family_members WHERE user_id = ? ORDER BY name');
$stmt->execute([$userId]);
$familyMembers = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT * FROM prescriptions WHERE user_id = ? ORDER BY created_at DESC LIMIT 10');
$stmt->execute([$userId]);
$prescriptions = $stmt->fetchAll();

require_once __DIR__ . '/../../includes/header.php';
?>
<div class="flex-1 flex bg-slate-50">
    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>
    <main class="flex-1 p-6 lg:p-10">
        <div class="max-w-6xl mx-auto space-y-6">
            <section class="card-sheen rounded-3xl p-6">
                <h1 class="text-2xl font-semibold text-slate-900">Prescription manager</h1>
                <p class="mt-2 text-sm text-slate-600">Add medical instructions, upload supporting documentation, and keep a clear treatment history.</p>
                <?php if (!empty($success)): ?>
                    <div class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700"><?= htmlspecialchars($success) ?></div>
                <?php endif; ?>
                <form class="mt-6 grid gap-4 lg:grid-cols-2" method="post" enctype="multipart/form-data">
                    <div>
                        <label class="mb-1 block text-sm font-medium">Doctor name</label>
                        <input type="text" name="doctor_name" class="w-full rounded-xl border border-slate-300 px-3 py-2" required>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Medication name</label>
                        <input type="text" name="medication_name" class="w-full rounded-xl border border-slate-300 px-3 py-2" required>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Dosage</label>
                        <input type="text" name="dosage" class="w-full rounded-xl border border-slate-300 px-3 py-2" required>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Frequency</label>
                        <input type="text" name="frequency" class="w-full rounded-xl border border-slate-300 px-3 py-2" required>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Start date</label>
                        <input type="date" name="start_date" class="w-full rounded-xl border border-slate-300 px-3 py-2" required>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">End date</label>
                        <input type="date" name="end_date" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Family member</label>
                        <select name="family_member_id" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                            <option value="">Myself</option>
                            <?php foreach ($familyMembers as $member): ?>
                                <option value="<?= (int) $member['id'] ?>"><?= htmlspecialchars($member['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Attachment</label>
                        <input type="file" name="attachment" class="w-full rounded-xl border border-slate-300 px-3 py-2">
                    </div>
                    <div class="lg:col-span-2">
                        <label class="mb-1 block text-sm font-medium">Notes</label>
                        <textarea name="notes" rows="4" class="w-full rounded-xl border border-slate-300 px-3 py-2"></textarea>
                    </div>
                    <div class="lg:col-span-2">
                        <button class="rounded-full bg-teal-600 px-6 py-3 font-semibold text-white">Save prescription</button>
                    </div>
                </form>
            </section>

            <section class="card-sheen rounded-3xl p-6">
                <h2 class="text-xl font-semibold text-slate-900">Recent prescriptions</h2>
                <div class="mt-4 space-y-3">
                    <?php foreach ($prescriptions as $prescription): ?>
                        <div class="rounded-2xl border border-slate-200 bg-white p-4">
                            <div class="flex flex-col gap-2 lg:flex-row lg:items-center lg:justify-between">
                                <div>
                                    <p class="font-semibold text-slate-800"><?= htmlspecialchars($prescription['medication_name']) ?></p>
                                    <p class="text-sm text-slate-600">Dr. <?= htmlspecialchars($prescription['doctor_name']) ?> • <?= htmlspecialchars($prescription['dosage']) ?> • <?= htmlspecialchars($prescription['frequency']) ?></p>
                                </div>
                                <div class="text-sm text-slate-500"><?= htmlspecialchars($prescription['start_date']) ?> to <?= htmlspecialchars($prescription['end_date'] ?: 'ongoing') ?></div>
                            </div>
                            <?php if (!empty($prescription['notes'])): ?>
                                <p class="mt-3 text-sm text-slate-600"><?= htmlspecialchars($prescription['notes']) ?></p>
                            <?php endif; ?>
                            <?php if (!empty($prescription['file_path'])): ?>
                                <a href="<?= htmlspecialchars($prescription['file_path']) ?>" target="_blank" class="mt-3 inline-flex text-sm font-medium text-teal-700">View attachment</a>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
        </div>
    </main>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
