<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once __DIR__ . '/icons.php';

if (session_status() === PHP_SESSION_NONE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
        || ((int) ($_SERVER['SERVER_PORT'] ?? 80) === 443);

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => $isHttps && isProduction(),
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

/**
 * Resolve prescription attachment URLs whether stored relatively (new) or with a prefix (legacy).
 */
function formatAttachmentUrl(?string $path): string
{
    $path = trim((string) ($path ?? ''));
    if ($path === '') {
        return '';
    }
    if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
        return $path;
    }
    if (str_starts_with($path, 'uploads/')) {
        return appUrl($path);
    }
    $pos = strpos($path, '/uploads/');
    if ($pos !== false) {
        return appUrl(ltrim(substr($path, $pos), '/'));
    }
    return appUrl($path);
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
    return !empty($_SESSION['user_id']);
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
    if (empty($_SESSION['user_id'])) {
        header('Location: ' . appUrl('modules/auth/login.php'));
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
    error_log('[MedManager Error] ' . $exception->getMessage());
    return isProduction() ? $fallback : $fallback . ' (' . $exception->getMessage() . ')';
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

    $rawStart = trim((string) ($item['start_date'] ?? ''));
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

    $startDate = DateTimeImmutable::createFromFormat('Y-m-d', $rawStart) ?: $today;

    if ($unit === 'months' && (int) ($item['duration_value'] ?? 0) > 0) {
        $months = max(1, (int) $item['duration_value']);
        $endDate = $startDate->modify("+{$months} months");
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
    $opened = DateTimeImmutable::createFromFormat('Y-m-d', $openedRaw);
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

