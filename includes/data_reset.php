<?php
declare(strict_types=1);

/** Lets a person clear their own records, all of them or only some kinds, and start again. The account stays. */

/**
 * What can be reset: key => [name, what happens, icon, query that counts it (null = nothing to count)].
 */
const RESET_ITEMS = [
    'stock' => ['Stock counts', 'Every count becomes 0. Medicine names, times and prices stay.', 'package',
        'SELECT COUNT(*) FROM medicines WHERE user_id = ? AND stock_quantity > 0'],
    'medicines' => ['Medicine list', 'All medicine names with their stock and prices. Prescribed medicines stay on Today until you reset Prescriptions too.', 'pill',
        'SELECT COUNT(*) FROM medicines WHERE user_id = ?'],
    'prescriptions' => ['Prescriptions', 'With the dose times, photos and PDFs in them. The names and stock stay in the medicine list.', 'file-text',
        'SELECT COUNT(*) FROM prescriptions WHERE user_id = ?'],
    'doses' => ['Dose history', 'All ticks, also those of today: medicines you already took today will show as not taken. Stock does not change.', 'check-circle',
        "SELECT COUNT(*) FROM daily_medications WHERE user_id = ? AND status = 'taken'"],
    'purchases' => ['Purchases and shops', 'What you bought, prices, spending and the list of shops.', 'shopping-bag',
        'SELECT (SELECT COUNT(*) FROM medicine_purchases WHERE user_id = u.id) + (SELECT COUNT(*) FROM shops WHERE user_id = u.id) FROM users u WHERE u.id = ?'],
    'reminders' => ['Buy Reminders', 'Refill and injection reminders.', 'bell',
        'SELECT COUNT(*) FROM medicine_reminders WHERE user_id = ?'],
    'doctors' => ['Doctors and appointments', 'Prescriptions stay.', 'stethoscope',
        'SELECT (SELECT COUNT(*) FROM doctors WHERE user_id = u.id) + (SELECT COUNT(*) FROM appointments WHERE user_id = u.id) FROM users u WHERE u.id = ?'],
    'readings' => ['BP and sugar readings', '', 'activity',
        'SELECT COUNT(*) FROM vital_readings WHERE user_id = ?'],
    'tests' => ['Test results', '', 'printer',
        'SELECT COUNT(*) FROM test_results WHERE user_id = ?'],
    'family' => ['Family members', 'Each person with all their medicines, prescriptions, dose history, readings and test results.', 'users',
        'SELECT COUNT(*) FROM family_members WHERE user_id = ?'],
    'sharing' => ['Family alerts and report links', 'Relatives no longer get alerts about you, and shared report links stop working.', 'share',
        'SELECT (SELECT COUNT(*) FROM care_links WHERE user_id = u.id) + (SELECT COUNT(*) FROM report_shares WHERE user_id = u.id) FROM users u WHERE u.id = ?'],
    'alarms' => ['Alarm settings', 'Alarms are off, and the times are 8:00 AM, 2:00 PM and 9:00 PM again.', 'clock', null],
];

/** [key => how many records], null where there is nothing to count. */
function resetCounts(PDO $pdo, int $userId): array
{
    $counts = [];
    foreach (RESET_ITEMS as $key => [, , , $query]) {
        $counts[$key] = null;
        if ($query !== null) {
            $stmt = $pdo->prepare($query);
            $stmt->execute([$userId]);
            $counts[$key] = (int) $stmt->fetchColumn();
        }
    }
    return $counts;
}

/** Resets the given RESET_ITEMS keys for one user: all of them or, if something fails, none. */
function resetUserData(PDO $pdo, int $userId, array $items): void
{
    $statements = [
        // Undoing an old tick must not put pieces back into a stock that was counted anew
        'stock' => [
            'UPDATE medicines SET stock_quantity = 0 WHERE user_id = ?',
            'UPDATE daily_medications SET stock_deducted = 0 WHERE user_id = ?',
        ],
        'medicines' => ['DELETE FROM medicines WHERE user_id = ?'],
        'prescriptions' => ['DELETE FROM prescriptions WHERE user_id = ?'],
        // Without a new first day, every earlier dose would now count as missed
        'doses' => [
            'DELETE FROM daily_medications WHERE user_id = ?',
            'UPDATE prescription_items SET tracking_start_date = CURDATE() WHERE user_id = ?',
            'UPDATE medicines SET tracking_start_date = CURDATE() WHERE user_id = ?',
        ],
        'purchases' => ['DELETE FROM medicine_purchases WHERE user_id = ?', 'DELETE FROM shops WHERE user_id = ?'],
        'reminders' => ['DELETE FROM medicine_reminders WHERE user_id = ?'],
        'doctors' => ['DELETE FROM appointments WHERE user_id = ?', 'DELETE FROM doctors WHERE user_id = ?'],
        'readings' => ['DELETE FROM vital_readings WHERE user_id = ?'],
        'tests' => ['DELETE FROM medical_tests WHERE user_id = ?'],
        'family' => ['DELETE FROM family_members WHERE user_id = ?'],
        // Links where this user looks after somebody else belong to that person
        'sharing' => ['DELETE FROM care_links WHERE user_id = ?', 'DELETE FROM report_shares WHERE user_id = ?'],
        'alarms' => ['DELETE FROM alarm_settings WHERE user_id = ?'],
    ];
    // These two columns have no foreign key that empties them
    $unlink = [
        'UPDATE prescription_items SET inventory_medicine_id = NULL
         WHERE user_id = ? AND inventory_medicine_id NOT IN (SELECT id FROM medicines)',
        'UPDATE daily_medications SET inventory_medicine_id = NULL, stock_deducted = 0
         WHERE user_id = ? AND inventory_medicine_id NOT IN (SELECT id FROM medicines)',
    ];

    $pdo->beginTransaction();
    try {
        // Waits for a dose that is being ticked on another phone at this moment
        $pdo->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE')->execute([$userId]);
        $files = prescriptionFiles($pdo, 'user_id = ?', [$userId]);
        foreach (array_intersect_key($statements, array_flip($items)) + ['unlink' => $unlink] as $queries) {
            foreach ($queries as $query) {
                $pdo->prepare($query)->execute([$userId]);
            }
        }
        $kept = prescriptionFiles($pdo, 'user_id = ?', [$userId]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    deleteUploadedFiles(array_diff($files, $kept));
}
