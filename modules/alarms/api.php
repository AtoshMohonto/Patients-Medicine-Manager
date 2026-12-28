<?php
declare(strict_types=1);

/**
 * JSON endpoint for assets/js/alarm.js.
 *   GET                     alarms due now, seconds until the next one, the site's push key
 *   POST action=subscribe   remember this device for notifications
 *   POST action=unsubscribe forget this device
 *   POST action=test        send a test notification to this user's devices
 */
require_once __DIR__ . '/../../includes/alarms.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function alarmReply(array $data, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if (!isAuthenticated()) {
    alarmReply(['ok' => false, 'error' => 'Please sign in again.'], 401);
}

$pdo = getDbConnection();
$userId = (int) $_SESSION['user_id'];

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        $settings = alarmSettings($pdo, $userId);
        $now = new DateTimeImmutable();
        $due = [];
        $next = null;
        if ((int) $settings['enabled'] === 1) {
            $due = dueAlarms($pdo, $userId, $settings, $now);
            foreach (alarmSlots($settings, $now, customDoseTimes($pdo, $userId)) as $slot) {
                if ($slot['at'] > $now->getTimestamp()) {
                    $next = $slot['at'] - $now->getTimestamp();
                    break;
                }
            }
        }
        // Without push support the in-app alarm must still work
        $key = null;
        try {
            $key = base64UrlEncode(pushPublicPoint(pushVapidKey($pdo)));
        } catch (Throwable $e) {
            error_log('[MedManager Push] ' . $e->getMessage());
        }
        alarmReply(['ok' => true, 'due' => $due, 'next' => $next, 'push_key' => $key]);
    }

    $input = json_decode((string) file_get_contents('php://input'), true);
    $input = is_array($input) ? $input : [];
    if (!verifyCsrf()) {
        alarmReply(['ok' => false, 'error' => 'Security token expired. Please refresh the page.'], 403);
    }

    $action = (string) ($input['action'] ?? '');
    $endpoint = is_string($input['endpoint'] ?? null) ? $input['endpoint'] : '';

    if ($action === 'subscribe') {
        $p256dh = is_string($input['p256dh'] ?? null) ? $input['p256dh'] : '';
        $auth = is_string($input['auth'] ?? null) ? $input['auth'] : '';
        if (strlen($endpoint) > 2000 || !pushEndpointAllowed($endpoint)
            || strlen(base64UrlDecode($p256dh)) !== 65 || strlen(base64UrlDecode($auth)) !== 16) {
            alarmReply(['ok' => false, 'error' => 'This browser is not supported for notifications.'], 400);
        }
        // A device belongs to whoever signed in on it last
        $pdo->prepare(
            'INSERT INTO push_subscriptions (user_id, endpoint_hash, endpoint, p256dh, auth) VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), p256dh = VALUES(p256dh), auth = VALUES(auth)'
        )->execute([$userId, hash('sha256', $endpoint), $endpoint, $p256dh, $auth]);

        // Push services want a contact address for the sender; the site's own address is enough
        $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
        if (preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/i', $host)) {
            setAppSetting($pdo, 'site_origin', 'https://' . $host);
        }
        alarmReply(['ok' => true]);
    }

    if ($action === 'unsubscribe') {
        $pdo->prepare('DELETE FROM push_subscriptions WHERE endpoint_hash = ? AND user_id = ?')->execute([hash('sha256', $endpoint), $userId]);
        alarmReply(['ok' => true]);
    }

    if ($action === 'test') {
        $result = pushToUser($pdo, $userId, ['title' => translateText('Test alarm'), 'body' => translateText('Dose alarms can reach this device.'), 'tag' => 'mm-test']);
        alarmReply(['ok' => true] + $result);
    }

    alarmReply(['ok' => false, 'error' => 'Unknown action.'], 400);
} catch (Throwable $e) {
    error_log('[MedManager Alarm] ' . $e->getMessage());
    alarmReply(['ok' => false, 'error' => 'Alarms are temporarily unavailable.'], 500);
}
