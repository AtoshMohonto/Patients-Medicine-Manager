<?php
declare(strict_types=1);

/**
 * ============================================================================
 * Patient Medicine Manager — Application & Database Configuration
 * ============================================================================
 * HOSTINGER DEPLOYMENT:
 *   1. Change APP_ENV from 'local' to 'production'.
 *   2. Set APP_BASE_URL to '' (for root domain/subdomain) or '/health'
 *      (for subfolder deployment), or keep 'auto' for automatic detection.
 *   3. Fill in your Hostinger MySQL credentials in the 'production' block.
 *   4. Set APP_CONTACT_EMAIL below (contact on the privacy page). For "Forgot password"
 *      emails also set APP_SITE_URL, MAIL_FROM and SMTP_PASS.
 *   5. Open the site and register right away: on an empty database the FIRST
 *      account created becomes the admin, every later account is a normal user.
 * ============================================================================
 */

// Environment: 'local' (XAMPP development) or 'production' (Hostinger live)
if (!defined('APP_ENV')) {
    define('APP_ENV', getenv('APP_ENV') ?: 'local');
}

// Base URL path (no trailing slash):
//   'auto'                           -> auto-detect (works in XAMPP & Hostinger)
//   ''                               -> https://yourdomain.com/
//   '/health'                        -> https://yourdomain.com/health/
//   '/health/Patients-Medicine-Manager' -> local XAMPP nested folder
if (!defined('APP_BASE_URL')) {
    define('APP_BASE_URL', getenv('APP_BASE_URL') ?: 'auto');
}

// App metadata
if (!defined('APP_NAME')) {
    define('APP_NAME', 'Patient Medicine Manager');
}
if (!defined('APP_SHORT_NAME')) {
    define('APP_SHORT_NAME', 'MediManager');
}

// Shown on the privacy page as the contact for questions about personal data, e.g. 'privacy@yourdomain.com'
if (!defined('APP_CONTACT_EMAIL')) {
    define('APP_CONTACT_EMAIL', getenv('APP_CONTACT_EMAIL') ?: '');
}

// The site's own address, e.g. 'https://mediman.yourdomain.com'. Needed on live hosting for
// "Forgot password" emails, so that nobody can make them point to another website.
if (!defined('APP_SITE_URL')) {
    define('APP_SITE_URL', rtrim((string) (getenv('APP_SITE_URL') ?: ''), '/'));
}

// Sender of "Forgot password" emails: a mailbox you created in hPanel -> Emails,
// e.g. 'no-reply@yourdomain.com'. Empty = the feature is off and only the admin can reset passwords.
if (!defined('MAIL_FROM')) {
    define('MAIL_FROM', getenv('MAIL_FROM') ?: '');
}
// Password of that mailbox. With it, mail goes out through the SMTP server below, which reaches
// the inbox more reliably. Empty = PHP's own mail() is used.
if (!defined('SMTP_PASS')) {
    define('SMTP_PASS', getenv('SMTP_PASS') ?: '');
    define('SMTP_HOST', getenv('SMTP_HOST') ?: 'smtp.hostinger.com');
    define('SMTP_PORT', (int) (getenv('SMTP_PORT') ?: 465));
}

// Date on the privacy and terms pages: change it when their text changes
const LEGAL_UPDATED = '29 December 2026';

// Default timezone (change if needed, e.g. 'Asia/Dhaka', 'UTC')
date_default_timezone_set(getenv('APP_TIMEZONE') ?: 'Asia/Dhaka');

// Error reporting based on environment
if (APP_ENV === 'production') {
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
    ini_set('log_errors', '1');
    error_reporting(E_ALL & ~E_DEPRECATED);
} else {
    ini_set('display_errors', '1');
    ini_set('display_startup_errors', '1');
    ini_set('log_errors', '1');
    error_reporting(E_ALL);
}

// Database credentials by environment
if (APP_ENV === 'production') {
    // ── Hostinger Shared Hosting Credentials (EDIT THESE FOR LIVE) ──────────
    $databaseHost = getenv('DB_HOST') ?: 'localhost';
    $databasePort = getenv('DB_PORT') ?: '3306';
    $databaseName = getenv('DB_NAME') ?: 'YOUR_HOSTINGER_DB_NAME';
    $databaseUser = getenv('DB_USER') ?: 'YOUR_HOSTINGER_DB_USER';
    $databasePass = getenv('DB_PASS') ?: 'YOUR_HOSTINGER_DB_PASSWORD';
} else {
    // ── Local XAMPP Credentials ─────────────────────────────────────────────
    $databaseHost = getenv('DB_HOST') ?: '127.0.0.1';
    $databasePort = getenv('DB_PORT') ?: '3306';
    $databaseName = getenv('DB_NAME') ?: 'medicine_manager';
    $databaseUser = getenv('DB_USER') ?: 'root';
    $databasePass = getenv('DB_PASS') ?: '';
}

function isProduction(): bool
{
    return APP_ENV === 'production';
}

/**
 * Make MySQL NOW()/TIMESTAMP use the same timezone as PHP. Hosting servers usually
 * run in UTC, which would otherwise show logged times six hours off. Strict mode makes
 * XAMPP and live hosting behave the same: bad values are refused, never cut off silently.
 */
function syncDbTimezone(PDO $pdo): void
{
    try {
        $pdo->exec("SET time_zone = '" . date('P') . "', sql_mode = CONCAT(@@sql_mode, ',STRICT_TRANS_TABLES')");
    } catch (Throwable $e) {
        error_log('[MedManager DB Timezone] ' . $e->getMessage());
    }
}

function getDbConnection(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    global $databaseHost, $databasePort, $databaseName, $databaseUser, $databasePass;

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];

    if (isProduction()) {
        // Production: connect directly to the pre-created Hostinger database.
        // Never attempt CREATE DATABASE or schema DDL on shared hosting requests.
        $dsn = "mysql:host={$databaseHost};port={$databasePort};dbname={$databaseName};charset=utf8mb4";
        try {
            $pdo = new PDO($dsn, $databaseUser, $databasePass, $options);
            syncDbTimezone($pdo);
            return $pdo;
        } catch (PDOException $e) {
            error_log('[MedManager DB Error] ' . $e->getMessage());
            throw new RuntimeException('Unable to connect to the database. Please try again later.');
        }
    }

    // Local development: allow fallback between 127.0.0.1 and localhost
    $hostCandidates = [$databaseHost];
    if ($databaseHost === '127.0.0.1') {
        $hostCandidates[] = 'localhost';
    } elseif ($databaseHost === 'localhost') {
        $hostCandidates[] = '127.0.0.1';
    }

    $lastException = null;
    foreach ($hostCandidates as $host) {
        // Try connecting straight to the database first (fast path)
        try {
            $dsn = "mysql:host={$host};port={$databasePort};dbname={$databaseName};charset=utf8mb4";
            $pdo = new PDO($dsn, $databaseUser, $databasePass, $options);
            break;
        } catch (PDOException $e) {
            $lastException = $e;
            // Database may not exist yet — try server-level connection to create it
            if ((int) $e->getCode() === 1049 || str_contains($e->getMessage(), 'Unknown database')) {
                try {
                    $serverDsn = "mysql:host={$host};port={$databasePort};charset=utf8mb4";
                    $pdo = new PDO($serverDsn, $databaseUser, $databasePass, $options);
                    $safeDb = str_replace('`', '``', $databaseName);
                    $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$safeDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                    $pdo->exec("USE `{$safeDb}`");
                    break;
                } catch (PDOException $inner) {
                    $lastException = $inner;
                }
            }
        }
    }

    if (!($pdo instanceof PDO)) {
        error_log('[MedManager DB Error] ' . ($lastException?->getMessage() ?? 'Unknown error'));
        throw new RuntimeException(
            isProduction()
                ? 'Unable to connect to the database. Please try again later.'
                : 'Database connection failed: ' . ($lastException?->getMessage() ?? 'Unknown error')
        );
    }

    syncDbTimezone($pdo);

    // Run schema bootstrap ONCE when core tables are missing (never on every request)
    bootstrapLocalSchemaIfNeeded($pdo);

    return $pdo;
}

function bootstrapLocalSchemaIfNeeded(PDO $pdo): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    try {
        $stmt = $pdo->query("SHOW TABLES LIKE 'users'");
        $hasUsers = $stmt->fetchColumn() !== false;

        $stmt = $pdo->query("SHOW TABLES LIKE 'medicine_purchases'");
        $hasPurchases = $stmt->fetchColumn() !== false;

        $stmt = $pdo->query("SHOW TABLES LIKE 'medicine_reminders'");
        $hasReminders = $stmt->fetchColumn() !== false;

        $stmt = $pdo->query("SHOW TABLES LIKE 'shops'");
        $hasShops = $stmt->fetchColumn() !== false;

        $hasMedLifetimeCol = false;
        if ($hasUsers) {
            $colStmt = $pdo->query("SHOW COLUMNS FROM medicines LIKE 'is_lifetime'");
            $hasMedLifetimeCol = $colStmt && $colStmt->fetchColumn() !== false;
        }

        $hasRxLifetimeCol = false;
        if ($hasUsers) {
            $colStmt = $pdo->query("SHOW COLUMNS FROM prescription_items LIKE 'is_lifetime'");
            $hasRxLifetimeCol = $colStmt && $colStmt->fetchColumn() !== false;
        }

        $stmt = $pdo->query("SHOW TABLES LIKE 'medicine_catalog'");
        $hasCatalog = $stmt->fetchColumn() !== false;

        $hasSharedCol = false;
        $hasTrackingCol = false;
        $hasDeductCol = false;
        if ($hasUsers) {
            $c1 = $pdo->query("SHOW COLUMNS FROM medicines LIKE 'is_shared'");
            $hasSharedCol = $c1 && $c1->fetchColumn() !== false;
            $c2 = $pdo->query("SHOW COLUMNS FROM prescription_items LIKE 'tracking_start_date'");
            $hasTrackingCol = $c2 && $c2->fetchColumn() !== false;
            $c3 = $pdo->query("SHOW COLUMNS FROM daily_medications LIKE 'stock_deducted'");
            $hasDeductCol = $c3 && $c3->fetchColumn() !== false;
        }

        if ($hasUsers && $hasShops && $hasPurchases && $hasReminders && $hasCatalog && $hasMedLifetimeCol && $hasRxLifetimeCol && $hasSharedCol && $hasTrackingCol && $hasDeductCol) {
            return;
        }

        $schemaFile = dirname(__DIR__) . '/database_schema.sql';
        if (is_file($schemaFile)) {
            $schemaSql = (string) file_get_contents($schemaFile);
            $cleanSql = preg_replace('/^\s*--.*$/m', '', $schemaSql) ?? $schemaSql;
            $statements = array_filter(array_map('trim', explode(';', $cleanSql)));

            foreach ($statements as $statement) {
                if ($statement === '') {
                    continue;
                }
                try {
                    $pdo->exec($statement);
                } catch (Throwable $ignore) {
                    // Table already exists
                }
            }
        }

        // Non-destructive column upgrades for existing local databases
        $alterStatements = [
            "ALTER TABLE medicines ADD COLUMN start_date DATE NULL AFTER expiry_date",
            "ALTER TABLE medicines ADD COLUMN duration_value INT NULL AFTER start_date",
            "ALTER TABLE medicines ADD COLUMN duration_unit ENUM('days','months','lifetime') NOT NULL DEFAULT 'lifetime' AFTER duration_value",
            "ALTER TABLE medicines ADD COLUMN is_lifetime TINYINT(1) NOT NULL DEFAULT 0 AFTER duration_unit",
            "ALTER TABLE medicines ADD COLUMN is_shared TINYINT(1) NOT NULL DEFAULT 0 AFTER is_lifetime",
            "ALTER TABLE medicines ADD COLUMN deduct_on_take TINYINT(1) NOT NULL DEFAULT 1 AFTER is_shared",
            "ALTER TABLE medicines ADD COLUMN opened_date DATE NULL AFTER deduct_on_take",
            "ALTER TABLE medicines ADD COLUMN open_shelf_days INT NULL AFTER opened_date",
            "ALTER TABLE medicines ADD COLUMN eye_target ENUM('both','left','right') NULL AFTER open_shelf_days",
            "ALTER TABLE prescription_items ADD COLUMN duration_value INT NULL AFTER duration_days",
            "ALTER TABLE prescription_items ADD COLUMN duration_unit ENUM('days','months','lifetime') NOT NULL DEFAULT 'days' AFTER duration_value",
            "ALTER TABLE prescription_items ADD COLUMN is_lifetime TINYINT(1) NOT NULL DEFAULT 0 AFTER duration_unit",
            "ALTER TABLE prescription_items ADD COLUMN tracking_start_date DATE NULL AFTER start_date",
            "ALTER TABLE prescription_items ADD COLUMN inventory_medicine_id INT NULL AFTER tracking_start_date",
            "ALTER TABLE prescription_items ADD COLUMN eye_target ENUM('both','left','right') NULL AFTER inventory_medicine_id",
            "ALTER TABLE daily_medications ADD COLUMN inventory_medicine_id INT NULL AFTER family_member_id",
            "ALTER TABLE daily_medications ADD COLUMN deduct_qty INT NOT NULL DEFAULT 1 AFTER status",
            "ALTER TABLE daily_medications ADD COLUMN stock_deducted TINYINT(1) NOT NULL DEFAULT 0 AFTER deduct_qty",
            "ALTER TABLE daily_medications ADD COLUMN is_retroactive TINYINT(1) NOT NULL DEFAULT 0 AFTER stock_deducted",
            "ALTER TABLE daily_medications ADD COLUMN notes VARCHAR(255) NULL AFTER is_retroactive",
        ];
        foreach ($alterStatements as $sql) {
            try {
                $pdo->exec($sql);
            } catch (Throwable $ignore) {
                // Column already exists
            }
        }
        // Default deduct_on_take=0 for existing liquid/drop/inhaler/ointment forms
        try {
            $pdo->exec("UPDATE medicines SET deduct_on_take = 0 WHERE form_type IN ('Drops','Syrup','Inhaler','Ointment') AND opened_date IS NULL AND open_shelf_days IS NULL");
        } catch (Throwable $ignore) {
        }

        // Seed starter Bangladesh medicine catalog if empty
        $seedFile = dirname(__DIR__) . '/includes/catalog_seed.php';
        if (is_file($seedFile)) {
            require_once $seedFile;
            seedMedicineCatalogIfEmpty($pdo);
        }

        // Seed a default admin only when creating a brand-new local database
        $count = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
        if ($count === 0) {
            $hash = password_hash('admin123', PASSWORD_DEFAULT);
            $insert = $pdo->prepare("INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, 'admin')");
            $insert->execute(['System Admin', 'admin@medicinemanager.com', $hash]);
        }
    } catch (Throwable $e) {
        error_log('[MedManager Schema Bootstrap] ' . $e->getMessage());
    }
}
