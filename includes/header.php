<?php
require_once __DIR__ . '/auth.php';
$pageTitle = isset($pageTitle) && $pageTitle !== '' ? $pageTitle . ' — ' . APP_SHORT_NAME : APP_NAME;
$isLoggedIn = isAuthenticated();
$base = appBaseUrl();
?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#0f766e">
    <meta name="description" content="Patient Medicine Manager — track daily doses, prescriptions, stock levels, and family care schedules.">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="<?= e(APP_SHORT_NAME) ?>">
    <title><?= e($pageTitle) ?></title>
    <link rel="manifest" href="<?= e(appUrl('manifest.json')) ?>">
    <link rel="icon" type="image/svg+xml" href="<?= e(appUrl('assets/icons/icon.svg')) ?>">
    <link rel="icon" type="image/png" sizes="192x192" href="<?= e(appUrl('assets/icons/icon-192.png')) ?>">
    <link rel="apple-touch-icon" sizes="192x192" href="<?= e(appUrl('assets/icons/icon-192.png')) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
      tailwind.config = {
        theme: {
          extend: {
            fontFamily: { sans: ['Inter', '-apple-system', 'BlinkMacSystemFont', 'Segoe UI', 'sans-serif'] },
            colors: {
              teal: {
                50: '#f0fdfa', 100: '#ccfbf1', 200: '#99f6e4', 300: '#5eead4',
                400: '#2dd4bf', 500: '#14b8a6', 600: '#0d9488', 700: '#0f766e',
                800: '#115e59', 900: '#134e4a'
              }
            }
          }
        }
      };
    </script>
    <link rel="stylesheet" href="<?= e(appUrl('assets/css/style.css')) ?>">
</head>
<body class="min-h-screen bg-[#f4f7f9] text-slate-900">
    <div class="min-h-screen flex flex-col">
        <header class="sticky top-0 z-40 border-b border-slate-200/80 bg-white/85 backdrop-blur-md no-print" style="padding-top: var(--safe-top);">
            <div class="<?= $isLoggedIn ? 'px-4 sm:px-6 lg:px-8' : 'max-w-6xl mx-auto px-4 sm:px-6 lg:px-8' ?> h-16 flex items-center justify-between gap-2 sm:gap-4">
                <a href="<?= e(appUrl($isLoggedIn ? 'modules/dashboard/index.php' : 'index.php')) ?>" class="flex items-center gap-2 sm:gap-2.5 shrink-0">
                    <img src="<?= e(appUrl('assets/icons/icon-192.png')) ?>" alt="<?= e(APP_SHORT_NAME) ?>" class="h-8 w-8 sm:h-9 sm:w-9 rounded-xl shadow-sm shrink-0">
                    <div class="leading-tight">
                        <span class="block text-[14px] sm:text-[15px] font-bold tracking-tight text-slate-900 whitespace-nowrap"><?= e(APP_SHORT_NAME) ?></span>
                        <?php if ($isLoggedIn): ?>
                            <span class="hidden sm:block text-[11px] font-medium text-slate-500">Patient Care Workspace</span>
                        <?php endif; ?>
                    </div>
                </a>

                <div class="flex items-center gap-1.5 sm:gap-3 shrink-0">
                    <?php if ($isLoggedIn): ?>
                        <button type="button" data-pwa-install class="hidden items-center gap-1.5 rounded-xl border border-teal-200 bg-teal-50 px-3 py-2 text-xs font-semibold text-teal-800 hover:bg-teal-100 transition min-h-[38px]">
                            <?= icon('download', 'w-4 h-4') ?>
                            <span class="hidden sm:inline">Install App</span>
                        </button>
                        <button type="button" data-open-modal="mm-quick-add-modal" class="hidden md:inline-flex items-center gap-1.5 rounded-xl bg-teal-700 px-3.5 py-2 text-sm font-semibold text-white hover:bg-teal-800 transition shadow-sm">
                            <?= icon('plus', 'w-4 h-4') ?>
                            <span>Quick Add</span>
                        </button>
                        <div class="flex items-center gap-2 pl-2 border-l border-slate-200/80">
                            <span class="inline-flex h-9 w-9 items-center justify-center rounded-full bg-teal-50 text-teal-800 text-xs font-bold border border-teal-200/70" title="<?= e($_SESSION['name'] ?? 'Patient') ?>">
                                <?= e(currentUserInitials()) ?>
                            </span>
                            <span class="hidden lg:inline text-sm font-medium text-slate-700 max-w-[140px] truncate"><?= e($_SESSION['name'] ?? 'Patient') ?></span>
                            <a href="<?= e(appUrl('modules/auth/login.php?logout=1')) ?>" class="hidden md:inline-flex items-center justify-center rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-600 hover:text-slate-900 hover:bg-slate-50 transition min-h-[38px]" title="Sign out">
                                <?= icon('log-out', 'w-4 h-4 mr-1.5') ?>
                                <span>Sign out</span>
                            </a>
                        </div>
                    <?php else: ?>
                        <a href="<?= e(appUrl('modules/auth/login.php')) ?>" class="inline-flex items-center rounded-xl px-2.5 sm:px-3.5 py-2 text-[13px] sm:text-sm font-semibold text-slate-700 hover:bg-slate-100 transition min-h-[40px] whitespace-nowrap">Sign in</a>
                        <a href="<?= e(appUrl('modules/auth/register.php')) ?>" class="inline-flex items-center rounded-xl bg-teal-700 px-3 sm:px-4 py-2 text-[13px] sm:text-sm font-semibold text-white hover:bg-teal-800 transition shadow-sm min-h-[40px] whitespace-nowrap">Get started</a>
                    <?php endif; ?>
                </div>
            </div>
        </header>
