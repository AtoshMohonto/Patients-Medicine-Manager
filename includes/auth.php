<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once __DIR__ . '/icons.php';
require_once __DIR__ . '/schema_upgrade.php';
require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/site_content.php';

function isHttps(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
        || ((int) ($_SERVER['SERVER_PORT'] ?? 80) === 443);
}

// Scheduled jobs (cron/) run without a visitor and need no session
if (isset($_SERVER['REQUEST_METHOD']) && session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => isHttps() && isProduction(),
    ]);
    session_start();
}

/**
 * Single source of truth for the application base URL path (no trailing slash).
 * Controlled by APP_BASE_URL in config/database.php ('auto', '', or '/subfolder').
 */
function appBaseUrl(): string
{
    static $resolved = null;
    if ($resolved !== null) {
        return $resolved;
    }

    if (defined('APP_BASE_URL') && APP_BASE_URL !== 'auto') {
        $resolved = APP_BASE_URL === '' ? '' : '/' . trim(APP_BASE_URL, '/');
        return $resolved;
    }

    $appRoot = str_replace('\\', '/', realpath(dirname(__DIR__)) ?: dirname(__DIR__));
    $scriptFileRaw = $_SERVER['SCRIPT_FILENAME'] ?? '';
    $scriptFile = str_replace('\\', '/', ($scriptFileRaw !== '' && realpath($scriptFileRaw)) ? realpath($scriptFileRaw) : $scriptFileRaw);
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');

    if ($scriptFile !== '' && str_starts_with(strtolower($scriptFile), strtolower($appRoot))) {
        $rel = substr($scriptFile, strlen($appRoot));
        if ($rel !== '' && str_ends_with(strtolower($scriptName), strtolower($rel))) {
            $base = substr($scriptName, 0, strlen($scriptName) - strlen($rel));
            $resolved = rtrim($base, '/');
            return $resolved;
        }
    }

    // Fallback: walk up from SCRIPT_NAME using DOCUMENT_ROOT
    $docRoot = str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? '');
    $path = str_replace('\\', '/', dirname($scriptName));
    while ($path !== '/' && $path !== '.' && $path !== '') {
        if (is_file(rtrim($docRoot, '/') . '/' . ltrim($path, '/') . '/config/database.php')) {
            $resolved = rtrim($path, '/');
            return $resolved;
        }
        $parent = str_replace('\\', '/', dirname($path));
        if ($parent === $path) {
            break;
        }
        $path = $parent;
    }

    $resolved = '';
    return $resolved;
}

/**
 * Build a normalized URL relative to appBaseUrl().
 */
function appUrl(string $path = ''): string
{
    $base = appBaseUrl();
    $clean = ltrim($path, '/');
    return $clean === '' ? ($base === '' ? '/' : $base . '/') : $base . '/' . $clean;
}

/** Full address including the domain, for search engines and shared links. */
function siteUrl(string $path = ''): string
{
    if (APP_SITE_URL !== '') {
        // Address without the app's folder, which appUrl() adds
        return preg_replace('#^(https?://[^/]+).*$#', '$1', APP_SITE_URL) . appUrl($path);
    }
    $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    if (!preg_match('/^[a-z0-9.\-]+(:\d+)?$/i', $host)) {
        $host = 'localhost';
    }
    return (isHttps() ? 'https' : 'http') . '://' . strtolower($host) . appUrl($path);
}

/** Address of a CSS or JS file that changes with every edit, so browsers can cache it for long. */
function assetUrl(string $path): string
{
    return appUrl($path) . '?v=' . base_convert((string) (int) @filemtime(dirname(__DIR__) . '/' . $path), 10, 36);
}

/**
 * Link to a prescription attachment, or '' if it has none. The file is sent by
 * attachment.php after an ownership check, never straight from the uploads folder.
 */
function attachmentUrl(int $prescriptionId, ?string $path): string
{
    return trim((string) $path) === '' ? '' : appUrl('modules/prescriptions/attachment.php?id=' . $prescriptionId);
}

/** WhatsApp, copy and the phone's own share menu for a link. */
function renderShareButtons(string $url, string $text): void
{
    ?>
    <div class="share-buttons grid grid-cols-2 gap-2">
        <a href="https://wa.me/?text=<?= e(rawurlencode($text . "\n" . $url)) ?>" target="_blank" rel="noopener noreferrer" class="btn-primary"><?= icon('share', 'w-4 h-4') ?> <span>WhatsApp</span></a>
        <button type="button" class="btn-secondary" data-copy="<?= e($url) ?>"><span>Copy link</span></button>
        <button type="button" class="btn-secondary col-span-2 hidden" data-share-url="<?= e($url) ?>" data-share-text="<?= e($text) ?>"><span>Other apps</span></button>
    </div>
    <?php
}

/** Paths of the attachments of these prescriptions; collect them before deleting the rows. */
function prescriptionFiles(PDO $pdo, string $where, array $params): array
{
    $stmt = $pdo->prepare("SELECT file_path FROM prescriptions WHERE file_path IS NOT NULL AND {$where}");
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}

function deleteUploadedFiles(array $paths): void
{
    foreach ($paths as $path) {
        $file = dirname(__DIR__) . '/uploads/' . basename(str_replace('\\', '/', (string) $path));
        if (str_contains((string) $path, 'uploads/') && is_file($file)) {
            @unlink($file);
        }
    }
}

/** Deletes the account; foreign keys empty every other table for this user. */
function deleteUserAccount(PDO $pdo, int $userId): void
{
    $files = prescriptionFiles($pdo, 'user_id = ?', [$userId]);
    $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$userId]);
    deleteUploadedFiles($files);
}

/**
 * Null-safe HTML escaper (prevents PHP 8.1+ deprecation notices on null values).
 */
function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * CSRF protection helpers.
 */
function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrfField(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrfToken()) . '">';
}

function verifyCsrf(?string $token = null): bool
{
    $submitted = $token ?? ($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    $sessionToken = $_SESSION['csrf_token'] ?? '';
    return is_string($submitted) && $submitted !== '' && $sessionToken !== '' && hash_equals($sessionToken, $submitted);
}

/**
 * Flash message helpers.
 */
function setFlash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function getFlash(): ?array
{
    if (empty($_SESSION['flash']) || !is_array($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

/**
 * Authentication guards.
 */
function isAuthenticated(): bool
{
    static $checked = false;
    if (!$checked && !empty($_SESSION['user_id'])) {
        $checked = true;
        $pdo = getDbConnection();
        ensureCurrentSchema($pdo);
        $stmt = $pdo->prepare('SELECT name, role, password_hash, is_active, must_change_password FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([(int) $_SESSION['user_id']]);
        $user = $stmt->fetch();
        $mark = $user ? passwordMark((string) $user['password_hash']) : '';

        // Sign out if the account is gone, blocked, or its password was changed on another device
        if (!$user || (int) $user['is_active'] !== 1 || !hash_equals($_SESSION['password_mark'] ?? $mark, $mark)) {
            $_SESSION = [];
            session_regenerate_id(true);
            return false;
        }
        $_SESSION['password_mark'] = $mark;
        $_SESSION['name'] = (string) $user['name'];
        $_SESSION['role'] = (string) $user['role'];
        if ((int) $user['must_change_password'] === 1) {
            $_SESSION['must_change_password'] = true;
        }
    }
    return !empty($_SESSION['user_id']);
}

/** Changes whenever the password changes; lets a session notice that it is outdated. */
function passwordMark(string $passwordHash): string
{
    return hash('sha256', $passwordHash);
}

function isAdmin(): bool
{
    return ($_SESSION['role'] ?? '') === 'admin';
}

function currentUserInitials(): string
{
    $name = trim((string) ($_SESSION['name'] ?? 'P'));
    if ($name === '') {
        return 'P';
    }
    $parts = preg_split('/\s+/', $name) ?: [$name];
    $initials = mb_substr($parts[0], 0, 1);
    if (count($parts) > 1) {
        $initials .= mb_substr($parts[count($parts) - 1], 0, 1);
    }
    return mb_strtoupper($initials);
}

function requireAuth(?string $requiredRole = null): void
{
    if (!isAuthenticated()) {
        if ($requiredRole === 'admin') {
            $_SESSION['after_login'] = 'admin/index.php'; // opening /admin/ leads back there after signing in
        }
        header('Location: ' . appUrl('modules/auth/login.php' . ($requiredRole === 'admin' ? '?admin=1' : '')));
        exit;
    }

    if (!empty($_SESSION['must_change_password']) && basename((string) $_SERVER['SCRIPT_NAME']) !== 'change_password.php') {
        header('Location: ' . appUrl('modules/auth/change_password.php'));
        exit;
    }

    if ($requiredRole !== null && ($_SESSION['role'] ?? '') !== $requiredRole) {
        header('Location: ' . appUrl('modules/dashboard/index.php'));
        exit;
    }
}

function logoutUser(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    session_destroy();
    header('Location: ' . appUrl('modules/auth/login.php'));
    exit;
}

/**
 * Safe error message formatter — hides internal SQL/stack details in production.
 */
function userSafeError(Throwable $exception, string $fallback): string
{
    if ($exception instanceof PDOException) {
        // Input the database refused: say what to correct instead of "something went wrong"
        $inputError = [
            '22001' => 'One of the texts is too long. Please shorten it and try again.',
            '22007' => 'One of the dates is not valid. Please check it and try again.',
            '22003' => 'One of the numbers is too large. Please check it and try again.',
        ][(string) $exception->getCode()] ?? null;
        if ($inputError !== null) {
            return $inputError;
        }
    }
    error_log('[MedManager Error] ' . $exception->getMessage());
    return isProduction() ? $fallback : $fallback . ' (' . $exception->getMessage() . ')';
}

/**
 * Last-resort handler so an unexpected error shows a readable page instead of a blank one.
 */
set_exception_handler(static function (Throwable $exception): void {
    $message = userSafeError($exception, 'Something went wrong. Please go back and try again.');
    if (!headers_sent()) {
        $badInput = $exception instanceof PDOException && str_starts_with((string) $exception->getCode(), '22');
        http_response_code($badInput ? 422 : 500);
        header('Content-Type: text/html; charset=utf-8');
    }
    echo '<!DOCTYPE html><html lang="' . currentLanguage() . '"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<div style="font-family:sans-serif;max-width:32rem;margin:4rem auto;padding:0 1.25rem;color:#0f172a">'
        . '<h1 style="font-size:1.25rem">' . e(appShortName()) . '</h1><p>' . e(translateText($message)) . '</p>'
        . '<p><a style="color:#0f766e" href="javascript:history.back()">' . e(translateText('Go back')) . '</a> &nbsp; <a style="color:#0f766e" href="' . e(appUrl('')) . '">' . e(translateText('Back to the app')) . '</a></p></div>';
});

/**
 * Return the date if it is a real Y-m-d calendar date, otherwise null.
 */
function validDate(?string $value): ?string
{
    $value = trim((string) $value);
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $parsed !== false && $parsed->format('Y-m-d') === $value ? $value : null;
}

/**
 * Add calendar months without spilling over (Jan 31 + 1 month = Feb 28, not Mar 3).
 */
function addMonthsClamped(DateTimeImmutable $date, int $months): DateTimeImmutable
{
    $target = $date->modify('first day of this month')->modify("+{$months} months");
    $day = min((int) $date->format('j'), (int) $target->format('t'));
    return $target->setDate((int) $target->format('Y'), (int) $target->format('n'), $day);
}

/**
 * Doctor name with a single "Dr." prefix, even when the saved name already has a title.
 */
function doctorLabel(?string $name, string $fallback = 'Doctor unlisted'): string
{
    $name = trim((string) $name);
    if ($name === '') {
        return $fallback;
    }
    return preg_match('/^(dr|doctor|prof|professor|ডা|ডাঃ|ডাক্তার|অধ্যাপক)[\s.:]/iu', $name) ? $name : 'Dr. ' . $name;
}

/**
 * Shared duration calculator for lifetime vs finite (days/months) medicines & prescriptions.
 * Returns: [is_lifetime, days_left, total_days, end_date, label, is_ending_soon, is_completed, is_future]
 */
function computeCourseDuration(array $item, ?DateTimeImmutable $today = null): array
{
    $today ??= new DateTimeImmutable('today');

    $unit = (string) ($item['duration_unit'] ?? '');
    $isLifetime = !empty($item['is_lifetime']) || $unit === 'lifetime';

    if ($isLifetime) {
        return [
            'is_lifetime' => true,
            'days_left' => null,
            'total_days' => null,
            'end_date' => null,
            'label' => 'Lifetime',
            'course_text' => 'Ongoing / Lifetime',
            'is_ending_soon' => false,
            'is_completed' => false,
            'is_future' => false,
        ];
    }

    // Imported medicines may have no start date: count from the day they were added
    $rawStart = trim((string) ($item['start_date'] ?? '')) ?: substr((string) ($item['created_at'] ?? ''), 0, 10);
    if ($rawStart === '') {
        // Fallback when an older medicine has no start date
        if (!empty($item['duration_value']) && in_array($unit, ['days', 'months'], true)) {
            $val = max(1, (int) $item['duration_value']);
            return [
                'is_lifetime' => false,
                'days_left' => $unit === 'months' ? $val * 30 : $val,
                'total_days' => $unit === 'months' ? $val * 30 : $val,
                'end_date' => null,
                'label' => $val . ' ' . ($val === 1 ? rtrim($unit, 's') : $unit),
                'course_text' => $val . ' ' . ($val === 1 ? rtrim($unit, 's') : $unit),
                'is_ending_soon' => false,
                'is_completed' => false,
                'is_future' => false,
            ];
        }
        return [
            'is_lifetime' => true,
            'days_left' => null,
            'total_days' => null,
            'end_date' => null,
            'label' => 'Ongoing',
            'course_text' => 'Ongoing / Lifetime',
            'is_ending_soon' => false,
            'is_completed' => false,
            'is_future' => false,
        ];
    }

    $startDate = DateTimeImmutable::createFromFormat('!Y-m-d', $rawStart) ?: $today;

    if ($unit === 'months' && (int) ($item['duration_value'] ?? 0) > 0) {
        $months = max(1, (int) $item['duration_value']);
        $endDate = addMonthsClamped($startDate, $months);
        $courseText = $months . ' month' . ($months === 1 ? '' : 's');
    } elseif ($unit === 'days' && (int) ($item['duration_value'] ?? 0) > 0) {
        $days = max(1, (int) $item['duration_value']);
        $endDate = $startDate->modify("+{$days} days");
        $courseText = $days . ' day' . ($days === 1 ? '' : 's');
    } else {
        $days = max(1, (int) ($item['duration_days'] ?? 7));
        $endDate = $startDate->modify("+{$days} days");
        $courseText = $days . ' day' . ($days === 1 ? '' : 's');
    }

    $totalDays = max(1, (int) $startDate->diff($endDate)->format('%a'));
    $isFuture = $startDate > $today;
    $daysLeft = $isFuture ? $totalDays : max(0, (int) $today->diff($endDate)->format('%r%a'));
    $isCompleted = !$isFuture && $daysLeft === 0;
    $isEndingSoon = !$isFuture && !$isCompleted && $daysLeft <= 3;

    if ($isCompleted) {
        $label = 'Completed';
    } elseif ($isFuture) {
        $label = 'Starts ' . $startDate->format('M j');
    } elseif ($daysLeft === 1) {
        $label = '1 day left';
    } elseif ($daysLeft >= 60) {
        $m = round($daysLeft / 30, 1);
        $label = $daysLeft . 'd (' . $m . ' mo)';
    } else {
        $label = $daysLeft . ' days left';
    }

    return [
        'is_lifetime' => false,
        'days_left' => $daysLeft,
        'total_days' => $totalDays,
        'end_date' => $endDate->format('Y-m-d'),
        'label' => $label,
        'course_text' => $courseText,
        'is_ending_soon' => $isEndingSoon,
        'is_completed' => $isCompleted,
        'is_future' => $isFuture,
    ];
}

/**
 * Common intake frequency presets for writable dropdowns.
 */
function frequencyPresets(): array
{
    return [
        '1-0-1 (Morning & Night)',
        '1-1-1 (Morning, Noon & Night)',
        '1-0-0 (Once daily - Morning)',
        '0-0-1 (Once daily - Night)',
        '0-1-0 (Once daily - Noon)',
        'Every 6 hours',
        'Every 6 hours, day and night',
        'Every 8 hours',
        'Every 12 hours',
        'Once a week',
        'Twice a week',
        'Once a month',
        'As needed (PRN)',
    ];
}

/**
 * Compute discard-after-opening status for eye drops (and other opened bottles).
 */
function computeOpenedStatus(array $item, ?DateTimeImmutable $today = null): ?array
{
    $openedRaw = trim((string) ($item['opened_date'] ?? ''));
    if ($openedRaw === '') {
        return null;
    }
    $today ??= new DateTimeImmutable('today');
    $opened = DateTimeImmutable::createFromFormat('!Y-m-d', $openedRaw);
    if (!$opened) {
        return null;
    }
    $shelfDays = max(1, (int) ($item['open_shelf_days'] ?? 28));
    $discardDate = $opened->modify("+{$shelfDays} days");
    $daysLeft = (int) $today->diff($discardDate)->format('%r%a');
    $isExpiredOpen = $daysLeft < 0;
    $isSoon = !$isExpiredOpen && $daysLeft <= 5;

    return [
        'opened_date' => $opened->format('Y-m-d'),
        'discard_date' => $discardDate->format('Y-m-d'),
        'shelf_days' => $shelfDays,
        'days_left' => $daysLeft,
        'is_expired' => $isExpiredOpen,
        'is_soon' => $isSoon,
        'label' => $isExpiredOpen
            ? 'Discard (opened ' . abs($daysLeft) . 'd past limit)'
            : ($daysLeft === 0 ? 'Discard today' : $daysLeft . 'd left after opening'),
    ];
}

/**
 * Human-readable eye target badge label.
 */
function eyeTargetLabel(?string $target): string
{
    return match ($target) {
        'left' => 'Left Eye',
        'right' => 'Right Eye',
        'both' => 'Both Eyes',
        default => '',
    };
}

/**
 * Parse numeric dose count from a dose string (e.g. "2 tablets" -> 2, "1" -> 1, "1/2" -> 1).
 */
function parseDoseCount(string $doseStr): int
{
    $doseStr = trim($doseStr);
    if (preg_match('/^([0-9]+)/', $doseStr, $m)) {
        return max(1, (int) $m[1]);
    }
    return 1;
}

