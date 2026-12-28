<?php
declare(strict_types=1);

/**
 * Slows down password guessing by counting wrong passwords in the last 15 minutes.
 *
 * Limits (per window):
 *   - 5  for one account from one address: the normal "forgot my password" case
 *   - 30 from one address over all accounts
 *   - 50 for one account from any address
 */
const LOGIN_WINDOW_SECONDS = 900;
const LOGIN_MAX_PER_ACCOUNT_AND_IP = 5;
const LOGIN_MAX_PER_IP = 30;
const LOGIN_MAX_PER_ACCOUNT = 50;

function loginGuardIdentity(string $email): array
{
    // REMOTE_ADDR only: X-Forwarded-For can be faked by the visitor to dodge the limit
    return [mb_substr(mb_strtolower(trim($email)), 0, 150), substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45)];
}

/** Databases created before this feature do not have the table yet, so add it on first use. */
function ensureLoginAttemptsTable(PDO $pdo): void
{
    try {
        $pdo->query('SELECT 1 FROM login_attempts LIMIT 1');
    } catch (PDOException $e) {
        if ($e->getCode() !== '42S02') {
            throw $e;
        }
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS login_attempts (
              id INT AUTO_INCREMENT PRIMARY KEY,
              email VARCHAR(150) NOT NULL,
              ip_address VARCHAR(45) NOT NULL,
              attempted_at INT UNSIGNED NOT NULL,
              INDEX idx_attempts_email (email, attempted_at),
              INDEX idx_attempts_ip (ip_address, attempted_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }
}

/**
 * Call before checking a password. The attempt is recorded first and removed again by
 * loginGuardClear() on success, so many simultaneous guesses cannot slip past the count.
 *
 * @return int 0 if the password may be checked, otherwise seconds until the next try
 */
function loginGuardAttempt(PDO $pdo, string $email): int
{
    ensureLoginAttemptsTable($pdo);
    [$account, $ip] = loginGuardIdentity($email);
    $now = time();

    $pdo->prepare('DELETE FROM login_attempts WHERE attempted_at < ?')->execute([$now - LOGIN_WINDOW_SECONDS]);
    $pdo->prepare('INSERT INTO login_attempts (email, ip_address, attempted_at) VALUES (?, ?, ?)')->execute([$account, $ip, $now]);
    $attemptId = (int) $pdo->lastInsertId();

    $wait = 0;
    foreach ([
        ['email = ? AND ip_address = ?', [$account, $ip], LOGIN_MAX_PER_ACCOUNT_AND_IP],
        ['ip_address = ?', [$ip], LOGIN_MAX_PER_IP],
        ['email = ?', [$account], LOGIN_MAX_PER_ACCOUNT],
    ] as [$where, $params, $max]) {
        // The limit is reached if there are already $max earlier attempts; it lifts when the oldest of those expires
        $stmt = $pdo->prepare("SELECT attempted_at FROM login_attempts WHERE {$where} AND id < ? ORDER BY id DESC LIMIT 1 OFFSET " . ($max - 1));
        $stmt->execute([...$params, $attemptId]);
        $limiting = $stmt->fetchColumn();
        if ($limiting !== false) {
            $wait = max($wait, (int) $limiting + LOGIN_WINDOW_SECONDS - $now, 1);
        }
    }

    if ($wait > 0) {
        // Tries made while blocked do not extend the block
        $pdo->prepare('DELETE FROM login_attempts WHERE id = ?')->execute([$attemptId]);
    }
    return $wait;
}

/** Call after a correct password. */
function loginGuardClear(PDO $pdo, string $email): void
{
    $pdo->prepare('DELETE FROM login_attempts WHERE email = ? AND ip_address = ?')->execute(loginGuardIdentity($email));
}

function loginGuardMessage(int $wait): string
{
    $minutes = (int) ceil($wait / 60);
    return "Too many wrong passwords. Please try again in {$minutes} minute" . ($minutes === 1 ? '' : 's') . '.';
}
