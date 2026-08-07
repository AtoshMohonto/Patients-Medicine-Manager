<?php
$databaseHost = getenv('DB_HOST') ?: '127.0.0.1';
$databasePort = getenv('DB_PORT') ?: '3306';
$databaseName = getenv('DB_NAME') ?: 'medicine_manager';
$databaseUser = getenv('DB_USER') ?: 'root';
$databasePass = getenv('DB_PASS') ?: '';

function getDbConnection(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    global $databaseHost, $databasePort, $databaseName, $databaseUser, $databasePass;

    $dsnCandidates = [
        "mysql:host={$databaseHost};port={$databasePort};charset=utf8mb4",
    ];

    if ($databaseHost === '127.0.0.1' || $databaseHost === 'localhost') {
        $dsnCandidates[] = "mysql:host=localhost;port={$databasePort};charset=utf8mb4";
        $dsnCandidates[] = "mysql:host=127.0.0.1;port={$databasePort};charset=utf8mb4";
    }

    $lastException = null;

    foreach ($dsnCandidates as $dsn) {
        try {
            $pdo = new PDO(
                $dsn,
                $databaseUser,
                $databasePass,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                ]
            );
            break;
        } catch (PDOException $exception) {
            $lastException = $exception;
        }
    }

    if (!($pdo instanceof PDO)) {
        throw new RuntimeException('Database connection failed: ' . $lastException->getMessage());
    }

    try {
        $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$databaseName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $pdo->exec("USE `{$databaseName}`");

        $schemaSql = file_get_contents(__DIR__ . '/../database_schema.sql');
        if ($schemaSql !== false) {
            $statements = array_filter(array_map('trim', explode(';', $schemaSql)));
            foreach ($statements as $statement) {
                if ($statement === '') {
                    continue;
                }
                try {
                    $pdo->exec($statement);
                } catch (Throwable $e) {
                    // Already exists, continue
                }
            }
        }

        try {
            $pdo->exec("ALTER TABLE doctors ADD COLUMN notes TEXT NULL");
        } catch (Throwable $e) {
            // Column already exists or error
        }

        try {
            $pdo->exec("ALTER TABLE prescriptions MODIFY doctor_name VARCHAR(100) NULL");
            $pdo->exec("ALTER TABLE prescriptions MODIFY medication_name VARCHAR(150) NULL");
            $pdo->exec("ALTER TABLE prescriptions MODIFY dosage VARCHAR(100) NULL");
            $pdo->exec("ALTER TABLE prescriptions MODIFY frequency VARCHAR(100) NULL");
        } catch (Throwable $e) {
            // Already modified or error
        }
    } catch (PDOException $exception) {
        throw new RuntimeException('Database connection failed: ' . $exception->getMessage());
    }

    return $pdo;
}

function ensureDefaultAdmin(): void
{
    $pdo = getDbConnection();

    $stmt = $pdo->query("SHOW TABLES LIKE 'users'");
    if ($stmt->rowCount() === 0) {
        return;
    }

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE role = 'admin'");
    $stmt->execute();

    if ((int) $stmt->fetchColumn() === 0) {
        $passwordHash = password_hash('admin123', PASSWORD_DEFAULT);
        $insert = $pdo->prepare("INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, 'admin')");
        $insert->execute(['System Admin', 'admin@medicinemanager.com', $passwordHash]);
    }
}

try {
    ensureDefaultAdmin();
} catch (Throwable $exception) {
    // The app will display a friendly message on the login or dashboard pages if the schema is not ready.
}
