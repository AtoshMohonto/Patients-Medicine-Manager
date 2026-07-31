<?php
$databaseHost = getenv('DB_HOST') ?: 'localhost';
$databaseName = getenv('DB_NAME') ?: 'medicine_manager';
$databaseUser = getenv('DB_USER') ?: 'root';
$databasePass = getenv('DB_PASS') ?: '';

function getDbConnection(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    global $databaseHost, $databaseName, $databaseUser, $databasePass;

    try {
        $pdo = new PDO(
            "mysql:host={$databaseHost};charset=utf8mb4",
            $databaseUser,
            $databasePass,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]
        );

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
