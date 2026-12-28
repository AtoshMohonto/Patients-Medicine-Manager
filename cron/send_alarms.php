<?php
declare(strict_types=1);

/**
 * Sends the dose alarms that are due and tells family members about missed doses. Run it every minute.
 *
 * Hostinger: hPanel -> Advanced -> Cron Jobs -> custom command, schedule * * * * *
 *   /usr/bin/php /home/YOUR_ACCOUNT/domains/YOUR_DOMAIN/public_html/cron/send_alarms.php
 * The Admin dashboard shows the exact command for this installation.
 */
if (isset($_SERVER['REQUEST_METHOD'])) {
    // Only the server's scheduler may run this, not a browser
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/includes/alarms.php';

$pdo = getDbConnection();
ensureCurrentSchema($pdo);
echo date('Y-m-d H:i') . ' sent: ' . sendDueAlarms($pdo) . ', family: ' . sendFamilyAlerts($pdo) . PHP_EOL;
