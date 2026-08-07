<?php
require_once __DIR__ . '/auth.php';
?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Patient Medicine Manager</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="<?= appBaseUrl() ?>/assets/css/style.css">
</head>
<body class="min-h-screen bg-slate-50 text-slate-800">
    <div class="min-h-screen flex flex-col">
        <header class="border-b border-slate-200 bg-white/70 backdrop-blur">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-4 flex items-center justify-between">
                <a href="<?= appBaseUrl() ?>/index.php" class="flex items-center gap-3 font-semibold text-slate-800">
                    <span class="inline-flex h-10 w-10 items-center justify-center rounded-full bg-teal-600 text-white">✚</span>
                    <span class="text-lg">Medicine Manager</span>
                </a>
                <div class="flex items-center gap-3 text-sm">
                    <?php if (!empty($_SESSION['user_id'])): ?>
                        <span class="rounded-full bg-teal-50 px-3 py-1 text-teal-700">Hello, <?= htmlspecialchars($_SESSION['name'] ?? 'Patient') ?></span>
                        <a href="<?= appBaseUrl() ?>/modules/auth/login.php?logout=1" class="rounded-full bg-slate-900 px-3 py-2 text-white">Logout</a>
                    <?php else: ?>
                        <a href="<?= appBaseUrl() ?>/modules/auth/login.php" class="rounded-full border border-slate-300 px-3 py-2">Login</a>
                        <a href="<?= appBaseUrl() ?>/modules/auth/register.php" class="rounded-full bg-teal-600 px-3 py-2 text-white">Register</a>
                    <?php endif; ?>
                </div>
            </div>
        </header>
