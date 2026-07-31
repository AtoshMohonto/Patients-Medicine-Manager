<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once dirname(__DIR__) . '/config/database.php';

function appBaseUrl(): string
{
    $docRoot = $_SERVER['DOCUMENT_ROOT'] ?? '';
    $scriptName = $_SERVER['SCRIPT_NAME'] ?? '/';

    $path = dirname($scriptName);
    while ($path !== '/' && $path !== '.' && $path !== '') {
        if (file_exists($docRoot . str_replace('/', DIRECTORY_SEPARATOR, $path) . '/config/database.php')) {
            return $path;
        }
        $path = dirname($path);
    }

    return '';
}

function requireAuth(?string $requiredRole = null): void
{
    if (empty($_SESSION['user_id'])) {
        header('Location: ' . appBaseUrl() . '/modules/auth/login.php');
        exit;
    }

    if ($requiredRole !== null && ($_SESSION['role'] ?? '') !== $requiredRole) {
        header('Location: ' . appBaseUrl() . '/modules/dashboard/index.php');
        exit;
    }
}

function logoutUser(): void
{
    session_destroy();
    header('Location: ' . appBaseUrl() . '/modules/auth/login.php');
    exit;
}
