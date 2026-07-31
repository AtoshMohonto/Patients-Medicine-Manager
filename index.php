<?php
require_once __DIR__ . '/includes/header.php';
?>
<main class="flex-1">
    <section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-20">
        <div class="grid gap-8 lg:grid-cols-[1.2fr_0.8fr] items-center">
            <div>
                <p class="inline-flex rounded-full bg-teal-100 px-3 py-1 text-sm font-medium text-teal-700">Modern care coordination</p>
                <h1 class="mt-6 text-4xl font-bold tracking-tight text-slate-900 sm:text-5xl">Keep every prescription and dose in one calm, secure place.</h1>
                <p class="mt-6 text-lg text-slate-600">Patient Medicine Manager helps families and care teams track daily medications, manage prescriptions, and stay on top of treatment plans with confidence.</p>
                <div class="mt-8 flex flex-wrap gap-4">
                    <a href="<?= appBaseUrl() ?>/modules/auth/register.php" class="rounded-full bg-teal-600 px-6 py-3 font-semibold text-white shadow-lg shadow-teal-600/20">Create account</a>
                    <a href="<?= appBaseUrl() ?>/modules/auth/login.php" class="rounded-full border border-slate-300 px-6 py-3 font-semibold text-slate-700">Sign in</a>
                </div>
            </div>
            <div class="card-sheen rounded-3xl p-8">
                <div class="rounded-2xl border border-teal-100 bg-white p-6">
                    <h2 class="text-xl font-semibold text-slate-900">What you can do</h2>
                    <ul class="mt-4 space-y-3 text-sm text-slate-600">
                        <li class="rounded-xl bg-slate-50 p-3">Track morning, afternoon, and evening doses.</li>
                        <li class="rounded-xl bg-slate-50 p-3">Store prescriptions with notes or uploaded files.</li>
                        <li class="rounded-xl bg-slate-50 p-3">Manage dependents from a family hub.</li>
                    </ul>
                </div>
            </div>
        </div>
    </section>
</main>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
