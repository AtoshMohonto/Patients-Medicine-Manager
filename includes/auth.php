<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once dirname(__DIR__) . '/config/database.php';

function appBaseUrl(): string
{
    $docRoot = str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? '');
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/');

    $path = str_replace('\\', '/', dirname($scriptName));
    while ($path !== '/' && $path !== '.' && $path !== '') {
        $checkPath = rtrim($docRoot, '/') . '/' . ltrim($path, '/') . '/config/database.php';
        if (file_exists($checkPath)) {
            return $path;
        }
        $parent = str_replace('\\', '/', dirname($path));
        if ($parent === $path) {
            break;
        }
        $path = $parent;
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
