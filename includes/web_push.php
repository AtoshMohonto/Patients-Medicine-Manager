<?php
declare(strict_types=1);

require_once __DIR__ . '/schema_upgrade.php';

/**
 * Web Push in plain PHP (no Composer packages): RFC 8291 message encryption and
 * RFC 8292 VAPID signatures. Needs the openssl and curl extensions, which Hostinger
 * and XAMPP both enable by default.
 */

function base64UrlEncode(string $data): string
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function base64UrlDecode(string $data): string
{
    return (string) base64_decode(strtr($data, '-_', '+/'));
}

function pushNewKey(): OpenSSLAsymmetricKey
{
    $key = openssl_pkey_new([
        'curve_name' => 'prime256v1',
        'private_key_type' => OPENSSL_KEYTYPE_EC,
        'config' => __DIR__ . '/openssl.cnf',
    ]);
    if ($key === false) {
        throw new RuntimeException('Could not create an encryption key: ' . (openssl_error_string() ?: 'unknown error'));
    }
    return $key;
}

/** The 65-byte uncompressed public point of an EC key. */
function pushPublicPoint(OpenSSLAsymmetricKey $key): string
{
    $ec = openssl_pkey_get_details($key)['ec'];
    return "\x04" . str_pad($ec['x'], 32, "\0", STR_PAD_LEFT) . str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);
}

/** The site's own key pair, created once and kept in the database. */
function pushVapidKey(PDO $pdo): OpenSSLAsymmetricKey
{
    $pem = appSetting($pdo, 'vapid_private_key');
    if ($pem === '') {
        openssl_pkey_export(pushNewKey(), $pem, null, ['config' => __DIR__ . '/openssl.cnf']);
        // IGNORE + read back: two simultaneous first requests must end up with the same key
        $pdo->prepare('INSERT IGNORE INTO app_settings (setting_key, setting_value) VALUES (?, ?)')->execute(['vapid_private_key', $pem]);
        $pem = appSetting($pdo, 'vapid_private_key');
    }
    $key = openssl_pkey_get_private($pem);
    if ($key === false) {
        throw new RuntimeException('The stored notification key cannot be read.');
    }
    return $key;
}

/**
 * Only real browser push services are contacted. Without this, a user could register
 * any address and make the server send requests to it.
 */
function pushEndpointAllowed(string $endpoint): bool
{
    $url = parse_url($endpoint);
    if (!is_array($url) || ($url['scheme'] ?? '') !== 'https' || isset($url['user']) || isset($url['port'])) {
        return false;
    }
    return preg_match('/^(fcm\.googleapis\.com|([a-z0-9-]+\.)+push\.services\.mozilla\.com|([a-z0-9-]+\.)+notify\.windows\.com|([a-z0-9-]+\.)*push\.apple\.com)$/i', (string) ($url['host'] ?? '')) === 1;
}

function pushEncrypt(string $payload, string $devicePublic, string $deviceAuth, ?OpenSSLAsymmetricKey $localKey = null, ?string $salt = null): string
{
    $localKey ??= pushNewKey();
    $salt ??= random_bytes(16);
    $localPublic = pushPublicPoint($localKey);

    // Fixed ASN.1 header of an uncompressed P-256 public key
    $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $devicePublic;
    $peer = openssl_pkey_get_public("-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n");
    $shared = $peer === false ? false : openssl_pkey_derive($peer, $localKey);
    if ($shared === false) {
        throw new RuntimeException('Invalid device key.');
    }

    $secret = hash_hkdf('sha256', $shared, 32, "WebPush: info\0" . $devicePublic . $localPublic, $deviceAuth);
    $key = hash_hkdf('sha256', $secret, 16, "Content-Encoding: aes128gcm\0", $salt);
    $nonce = hash_hkdf('sha256', $secret, 12, "Content-Encoding: nonce\0", $salt);
    $tag = '';
    $cipher = openssl_encrypt($payload . "\x02", 'aes-128-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag);

    return $salt . pack('N', 4096) . chr(65) . $localPublic . $cipher . $tag;
}

function pushAuthorization(string $endpoint, OpenSSLAsymmetricKey $vapidKey, string $contactUrl): string
{
    $origin = 'https://' . parse_url($endpoint, PHP_URL_HOST);
    $unsigned = base64UrlEncode('{"typ":"JWT","alg":"ES256"}') . '.'
        . base64UrlEncode((string) json_encode(['aud' => $origin, 'exp' => time() + 43200, 'sub' => $contactUrl], JSON_UNESCAPED_SLASHES));
    openssl_sign($unsigned, $der, $vapidKey, OPENSSL_ALGO_SHA256);

    // OpenSSL returns SEQUENCE(INTEGER r, INTEGER s); the token needs r and s as 32 bytes each
    $signature = '';
    $offset = 2;
    for ($i = 0; $i < 2; $i++) {
        $length = ord($der[$offset + 1]);
        $signature .= str_pad(ltrim(substr($der, $offset + 2, $length), "\0"), 32, "\0", STR_PAD_LEFT);
        $offset += 2 + $length;
    }
    return 'vapid t=' . $unsigned . '.' . base64UrlEncode($signature) . ', k=' . base64UrlEncode(pushPublicPoint($vapidKey));
}

/**
 * Send one notification to every device of a user. Devices that no longer exist are removed.
 *
 * @return array{sent:int, failed:int}
 */
function pushToUser(PDO $pdo, int $userId, array $message): array
{
    $stmt = $pdo->prepare('SELECT id, endpoint, p256dh, auth FROM push_subscriptions WHERE user_id = ?');
    $stmt->execute([$userId]);
    $devices = $stmt->fetchAll();
    $result = ['sent' => 0, 'failed' => 0];
    if (!$devices) {
        return $result;
    }

    $vapidKey = pushVapidKey($pdo);
    $contact = appSetting($pdo, 'site_origin', 'https://localhost');
    $payload = (string) json_encode($message, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

    foreach ($devices as $device) {
        try {
            $body = pushEncrypt($payload, base64UrlDecode($device['p256dh']), base64UrlDecode($device['auth']));
            $ch = curl_init($device['endpoint']);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $body,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_TIMEOUT => 10,
                CURLOPT_HTTPHEADER => [
                    'Content-Type: application/octet-stream',
                    'Content-Encoding: aes128gcm',
                    'TTL: 900', // a reminder that is 15 minutes late is replaced by the repeat
                    'Urgency: high',
                    'Authorization: ' . pushAuthorization($device['endpoint'], $vapidKey, $contact),
                ],
            ]);
            $response = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            if ($status >= 200 && $status < 300) {
                $result['sent']++;
                continue;
            }
            $result['failed']++;
            if ($status === 404 || $status === 410) {
                $pdo->prepare('DELETE FROM push_subscriptions WHERE id = ?')->execute([$device['id']]);
            } else {
                error_log('[MedManager Push] HTTP ' . $status . ' ' . curl_error($ch) . ' ' . substr((string) $response, 0, 200));
            }
        } catch (Throwable $e) {
            $result['failed']++;
            error_log('[MedManager Push] ' . $e->getMessage());
        }
    }
    return $result;
}
