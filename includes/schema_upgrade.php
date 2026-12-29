<?php
declare(strict_types=1);

/**
 * Brings a database created by an earlier version up to date: user management, dose alarms,
 * family alerts, readings, shared reports and corrected links between tables. Every step can safely run again. On an up-to-date
 * database this is a single small query per request. The same definitions are in
 * database_schema.sql. After adding a step, raise SCHEMA_VERSION.
 */
const SCHEMA_VERSION = '6';

function ensureCurrentSchema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $version = '';
    try {
        // Written after the last step, so it proves that all of them finished
        $version = appSetting($pdo, 'schema_version');
        if ($version === SCHEMA_VERSION) {
            $done = true;
            return;
        }
    } catch (PDOException $e) {
        if ($e->getCode() !== '42S02') { // app_settings does not exist yet
            throw $e;
        }
    }
    // Two visitors arriving at the same moment must not both change the tables
    $pdo->query("SELECT GET_LOCK(CONCAT(DATABASE(), '.schema'), 20)")->fetchColumn();

    $options = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS app_settings (
          setting_key VARCHAR(64) NOT NULL PRIMARY KEY,
          setting_value TEXT NOT NULL
        ) {$options}"
    );
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS alarm_settings (
          user_id INT NOT NULL PRIMARY KEY,
          enabled TINYINT(1) NOT NULL DEFAULT 0,
          morning_time TIME NOT NULL DEFAULT '08:00:00',
          noon_time TIME NOT NULL DEFAULT '14:00:00',
          night_time TIME NOT NULL DEFAULT '21:00:00',
          CONSTRAINT fk_alarm_settings_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) {$options}"
    );
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS alarm_log (
          user_id INT NOT NULL,
          slot_key VARCHAR(40) NOT NULL,
          sent_at INT UNSIGNED NOT NULL,
          PRIMARY KEY (user_id, slot_key),
          CONSTRAINT fk_alarm_log_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) {$options}"
    );
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS push_subscriptions (
          id INT AUTO_INCREMENT PRIMARY KEY,
          user_id INT NOT NULL,
          endpoint_hash CHAR(64) NOT NULL,
          endpoint TEXT NOT NULL,
          p256dh VARCHAR(120) NOT NULL,
          auth VARCHAR(40) NOT NULL,
          created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
          UNIQUE KEY uq_push_endpoint (endpoint_hash),
          INDEX idx_push_user (user_id),
          CONSTRAINT fk_push_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) {$options}"
    );

    $pdo->exec("CREATE TABLE IF NOT EXISTS vital_readings (
      id INT AUTO_INCREMENT PRIMARY KEY,
      user_id INT NOT NULL,
      family_member_id INT NULL,
      kind ENUM('bp','sugar') NOT NULL,
      value1 DECIMAL(6,2) NOT NULL,
      value2 DECIMAL(6,2) NULL,
      pulse INT NULL,
      unit VARCHAR(10) NOT NULL,
      context ENUM('fasting','before_meal','after_meal','bedtime','random') NULL,
      measured_at DATETIME NOT NULL,
      notes VARCHAR(255) NULL,
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
      INDEX idx_vitals_user (user_id, kind, measured_at),
      CONSTRAINT fk_vitals_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
      CONSTRAINT fk_vitals_family FOREIGN KEY (family_member_id) REFERENCES family_members(id) ON DELETE CASCADE
    ) {$options}");
    $pdo->exec("CREATE TABLE IF NOT EXISTS care_links (
      id INT AUTO_INCREMENT PRIMARY KEY,
      user_id INT NOT NULL,
      caregiver_id INT NULL,
      invite_code CHAR(32) NULL,
      invite_expires INT UNSIGNED NULL,
      delay_minutes INT NOT NULL DEFAULT 60,
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
      UNIQUE KEY uq_care_invite (invite_code),
      UNIQUE KEY uq_care_pair (user_id, caregiver_id),
      INDEX idx_care_caregiver (caregiver_id),
      CONSTRAINT fk_care_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
      CONSTRAINT fk_care_caregiver FOREIGN KEY (caregiver_id) REFERENCES users(id) ON DELETE CASCADE
    ) {$options}");
    $pdo->exec("CREATE TABLE IF NOT EXISTS password_resets (
      token_hash CHAR(64) NOT NULL PRIMARY KEY,
      user_id INT NOT NULL,
      created_at INT UNSIGNED NOT NULL,
      INDEX idx_resets_user (user_id),
      CONSTRAINT fk_resets_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) {$options}");
    $pdo->exec("CREATE TABLE IF NOT EXISTS report_shares (
      id INT AUTO_INCREMENT PRIMARY KEY,
      user_id INT NOT NULL,
      family_member_id INT NULL,
      token_hash CHAR(64) NOT NULL,
      days INT NOT NULL DEFAULT 30,
      expires_at INT UNSIGNED NOT NULL,
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
      UNIQUE KEY uq_report_token (token_hash),
      INDEX idx_report_user (user_id),
      CONSTRAINT fk_report_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
      CONSTRAINT fk_report_family FOREIGN KEY (family_member_id) REFERENCES family_members(id) ON DELETE CASCADE
    ) {$options}");

    $columns = [
        ['users', 'is_active', 'TINYINT(1) NOT NULL DEFAULT 1'],
        ['users', 'must_change_password', 'TINYINT(1) NOT NULL DEFAULT 0'],
        ['users', 'last_login_at', 'DATETIME NULL'],
        ['users', 'language', "VARCHAR(5) NOT NULL DEFAULT 'en'"],
        ['medicines', 'low_stock_limit', 'INT NULL AFTER stock_quantity'],
        ['medicines', 'pack_size', 'INT NULL AFTER low_stock_limit'],
        ['medicines', 'unit_price', 'DECIMAL(10,2) NULL AFTER pack_size'],
        ['medicines', 'tracking_start_date', 'DATE NULL AFTER start_date'],
        ['prescription_items', 'dose_times', 'VARCHAR(100) NULL AFTER night_dose'],
        ['prescription_items', 'times_dose', 'VARCHAR(50) NULL AFTER dose_times'],
    ];
    foreach ($columns as [$table, $name, $definition]) {
        try {
            $pdo->exec("ALTER TABLE {$table} ADD COLUMN {$name} {$definition}");
        } catch (PDOException $e) {
            if ($e->getCode() !== '42S21') { // column already exists
                throw $e;
            }
        }
    }

    // Holds morning, afternoon, evening or a clock time such as 14:00
    $pdo->exec('ALTER TABLE daily_medications MODIFY dose_period VARCHAR(10) NOT NULL');

    // Deleting a prescription used to delete the linked medicines and test reports as well
    foreach (['medicines' => 'fk_medicines_prescription', 'medical_tests' => 'fk_medical_tests_prescription'] as $table => $key) {
        $stmt = $pdo->prepare('SELECT DELETE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_NAME = ?');
        $stmt->execute([$table, $key]);
        if ($stmt->fetchColumn() === 'CASCADE') {
            $pdo->exec("ALTER TABLE {$table} DROP FOREIGN KEY {$key}");
            $pdo->exec("ALTER TABLE {$table} ADD CONSTRAINT {$key} FOREIGN KEY (prescription_id) REFERENCES prescriptions(id) ON DELETE SET NULL");
        }
    }

    // Keeps "Doses taken today" on the admin dashboard fast with many users
    if ($pdo->query("SHOW INDEX FROM daily_medications WHERE Key_name = 'idx_daily_meds_date'")->fetch() === false) {
        $pdo->exec('ALTER TABLE daily_medications ADD INDEX idx_daily_meds_date (medication_date, status)');
    }

    // Medicines written only in a prescription had no stock to count down. Once only, so that
    // medicines a person removed since then do not come back.
    if ((int) $version < 5) {
        require_once __DIR__ . '/schedule.php';
        foreach ($pdo->query('SELECT DISTINCT user_id FROM prescription_items')->fetchAll(PDO::FETCH_COLUMN) as $prescribedUser) {
            createMissingStockRecords($pdo, (int) $prescribedUser);
        }
    }

    setAppSetting($pdo, 'schema_version', SCHEMA_VERSION);
    $pdo->query("SELECT RELEASE_LOCK(CONCAT(DATABASE(), '.schema'))")->fetchColumn();
    $done = true;
}

function appSetting(PDO $pdo, string $key, string $default = ''): string
{
    $stmt = $pdo->prepare('SELECT setting_value FROM app_settings WHERE setting_key = ?');
    $stmt->execute([$key]);
    $value = $stmt->fetchColumn();
    return $value === false ? $default : (string) $value;
}

function setAppSetting(PDO $pdo, string $key, string $value): void
{
    $pdo->prepare('INSERT INTO app_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)')
        ->execute([$key, $value]);
}
