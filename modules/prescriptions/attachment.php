<?php
declare(strict_types=1);

/**
 * Sends a prescription photo/PDF to its owner. The uploads folder itself is closed to
 * browsers, so this is the only way to open an attachment.
 */
require_once __DIR__ . '/../../includes/auth.php';

requireAuth();

$stmt = getDbConnection()->prepare('SELECT file_path FROM prescriptions WHERE id = ? AND user_id = ? LIMIT 1');
$stmt->execute([(int) ($_GET['id'] ?? 0), (int) $_SESSION['user_id']]);

// basename() keeps older stored paths working and rules out leaving the uploads folder
$name = basename(str_replace('\\', '/', (string) $stmt->fetchColumn()));
$types = [
    'pdf' => 'application/pdf',
    'jpg' => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png' => 'image/png',
    'webp' => 'image/webp',
];
$ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
$file = dirname(__DIR__, 2) . '/uploads/' . $name;

if (!isset($types[$ext]) || !is_file($file)) {
    setFlash('error', 'That attachment could not be found.');
    header('Location: ' . appUrl('modules/prescriptions/add.php'));
    exit;
}

session_write_close();
while (ob_get_level() > 0) {
    ob_end_clean();
}
header('Content-Type: ' . $types[$ext]);
header('Content-Length: ' . filesize($file));
header('Content-Disposition: inline; filename="prescription.' . $ext . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile($file);
