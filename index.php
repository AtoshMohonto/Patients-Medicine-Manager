<?php
require_once __DIR__ . '/includes/auth.php';

if (!empty($_SESSION['user_id'])) {
    header('Location: ' . appBaseUrl() . '/modules/dashboard/index.php');
    exit;
}

require_once __DIR__ . '/includes/header.php';
?>
<main class="flex-1">
    <!-- Hero Section -->
    <section class="relative overflow-hidden py-16 lg:py-24 bg-gradient-to-b from-teal-50/50 via-white to-slate-50">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid gap-12 lg:grid-cols-[1.2fr_0.8fr] items-center">
                <div>
                    <div class="inline-flex items-center gap-2 rounded-full bg-teal-100/80 px-4 py-1.5 text-sm font-semibold text-teal-800 border border-teal-200">
                        <span>✨</span> Modern Care & Medication Management
                    </div>
                    <h1 class="mt-6 text-4xl font-extrabold tracking-tight text-slate-900 sm:text-5xl lg:text-6xl">
                        Keep every prescription & dose in one calm, secure place.
                    </h1>
                    <p class="mt-6 text-lg text-slate-600 leading-relaxed">
                        Patient Medicine Manager helps individuals and families track daily medications, monitor inventory stock levels, store prescription documents, and manage dependent care plans with absolute clarity.
                    </p>
                    <div class="mt-8 flex flex-wrap items-center gap-4">
                        <a href="<?= appBaseUrl() ?>/modules/auth/register.php" class="rounded-full bg-teal-600 px-7 py-3.5 font-semibold text-white shadow-lg shadow-teal-600/30 hover:bg-teal-700 transition">Create free account</a>
                        <a href="<?= appBaseUrl() ?>/modules/auth/login.php" class="rounded-full border border-slate-300 bg-white px-7 py-3.5 font-semibold text-slate-700 hover:bg-slate-50 transition">Sign in</a>
                        <a href="<?= appBaseUrl() ?>/modules/auth/login.php?demo=admin" class="rounded-full bg-amber-500 px-6 py-3.5 font-semibold text-white shadow-lg shadow-amber-500/20 hover:bg-amber-600 transition">⚡ Quick Demo Login</a>
                    </div>
                </div>

                <!-- Quick Demo Access Card -->
                <div class="card-sheen rounded-3xl p-8 border border-slate-200/80 shadow-2xl relative">
                    <div class="absolute -top-3 -right-3 bg-amber-500 text-white text-xs font-bold uppercase tracking-wider px-3 py-1 rounded-full shadow">
                        Instant Try
                    </div>
                    <h2 class="text-xl font-bold text-slate-900 flex items-center gap-2">
                        <span>🔑</span> Try Demo Account
                    </h2>
                    <p class="mt-2 text-sm text-slate-600">Test all features instantly with pre-configured admin access.</p>
                    
                    <div class="mt-5 space-y-3 rounded-2xl bg-slate-50 p-4 border border-slate-200/60 text-sm">
                        <div class="flex justify-between items-center">
                            <span class="text-slate-500">Email:</span>
                            <span class="font-mono font-semibold text-slate-800">admin@medicinemanager.com</span>
                        </div>
                        <div class="flex justify-between items-center">
                            <span class="text-slate-500">Password:</span>
                            <span class="font-mono font-semibold text-slate-800">admin123</span>
                        </div>
                    </div>

                    <a href="<?= appBaseUrl() ?>/modules/auth/login.php?demo=admin" class="mt-6 flex w-full justify-center items-center gap-2 rounded-2xl bg-teal-600 px-6 py-3.5 font-semibold text-white shadow-md hover:bg-teal-700 transition">
                        <span>🚀</span> Launch Demo Dashboard
                    </a>
                </div>
            </div>
        </div>
    </section>

    <!-- Key Features Grid -->
    <section class="py-16 bg-white border-t border-slate-200/60">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="text-center max-w-3xl mx-auto">
                <h2 class="text-3xl font-bold text-slate-900 sm:text-4xl">Everything you need for family health care</h2>
                <p class="mt-4 text-slate-600">Designed specifically for patients, caregivers, and family managers to eliminate missed doses and lost prescriptions.</p>
            </div>

            <div class="mt-12 grid gap-8 md:grid-cols-2 lg:grid-cols-3">
                <div class="rounded-3xl border border-slate-200 bg-slate-50/50 p-6 hover:shadow-lg transition">
                    <div class="inline-flex h-12 w-12 items-center justify-center rounded-2xl bg-teal-100 text-teal-700 text-xl font-bold">🩺</div>
                    <h3 class="mt-4 text-lg font-semibold text-slate-900">Daily Dose Tracker</h3>
                    <p class="mt-2 text-sm text-slate-600">Organize morning, noon, and night doses split into Before Meal and After Meal schedules with remaining duration alerts.</p>
                </div>

                <div class="rounded-3xl border border-slate-200 bg-slate-50/50 p-6 hover:shadow-lg transition">
                    <div class="inline-flex h-12 w-12 items-center justify-center rounded-2xl bg-teal-100 text-teal-700 text-xl font-bold">💊</div>
                    <h3 class="mt-4 text-lg font-semibold text-slate-900">Prescription Manager</h3>
                    <p class="mt-2 text-sm text-slate-600">Store prescriptions with doctor attachments (PDF, JPG, PNG, WebP) and log multi-medicine treatment plans.</p>
                </div>

                <div class="rounded-3xl border border-slate-200 bg-slate-50/50 p-6 hover:shadow-lg transition">
                    <div class="inline-flex h-12 w-12 items-center justify-center rounded-2xl bg-teal-100 text-teal-700 text-xl font-bold">💉</div>
                    <h3 class="mt-4 text-lg font-semibold text-slate-900">Inventory & Expiry Alerts</h3>
                    <p class="mt-2 text-sm text-slate-600">Track current stock quantities, low stock warnings (&lt;10 items), and automated medicine expiry status.</p>
                </div>

                <div class="rounded-3xl border border-slate-200 bg-slate-50/50 p-6 hover:shadow-lg transition">
                    <div class="inline-flex h-12 w-12 items-center justify-center rounded-2xl bg-teal-100 text-teal-700 text-xl font-bold">👨‍👩‍👧</div>
                    <h3 class="mt-4 text-lg font-semibold text-slate-900">Family Hub</h3>
                    <p class="mt-2 text-sm text-slate-600">Add dependents, children, or elderly family members to track their specific medicines and prescriptions separately.</p>
                </div>

                <div class="rounded-3xl border border-slate-200 bg-slate-50/50 p-6 hover:shadow-lg transition">
                    <div class="inline-flex h-12 w-12 items-center justify-center rounded-2xl bg-teal-100 text-teal-700 text-xl font-bold">🧑‍⚕️</div>
                    <h3 class="mt-4 text-lg font-semibold text-slate-900">Doctor Directory</h3>
                    <p class="mt-2 text-sm text-slate-600">Maintain a directory of attending doctors, specialties, and contact numbers linked directly to prescriptions.</p>
                </div>

                <div class="rounded-3xl border border-slate-200 bg-slate-50/50 p-6 hover:shadow-lg transition">
                    <div class="inline-flex h-12 w-12 items-center justify-center rounded-2xl bg-teal-100 text-teal-700 text-xl font-bold">📋</div>
                    <h3 class="mt-4 text-lg font-semibold text-slate-900">Printable Test Reports</h3>
                    <p class="mt-2 text-sm text-slate-600">Generate clean, formatted A4 medical test reports ready for printing or sharing with healthcare providers.</p>
                </div>
            </div>
        </div>
    </section>
</main>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
