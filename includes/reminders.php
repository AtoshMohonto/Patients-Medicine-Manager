<?php
declare(strict_types=1);

function computeNextReminderDate(string $baseDate, string $interval, ?int $customDays): ?string
{
    $today = new DateTimeImmutable('today');
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $baseDate) ?: $today;
    $months = ['monthly' => 1, 'quarterly' => 3][$interval] ?? 0;
    $days = match ($interval) {
        'weekly' => 7,
        'biweekly' => 14,
        'custom' => max(1, (int) ($customDays ?: 30)),
        default => 0,
    };
    if ($months === 0 && $days === 0) {
        return null;
    }

    // Keep the original rhythm, but skip cycles that are already in the past.
    $step = 0;
    do {
        $step++;
        $next = $months > 0 ? addMonthsClamped($dt, $months * $step) : $dt->modify('+' . ($days * $step) . ' days');
    } while ($next <= $today);

    return $next->format('Y-m-d');
}

/** Marks a pending reminder as bought. Returns a message for the user, or null if there is no such reminder. */
function completeReminder(PDO $pdo, int $userId, int $reminderId): ?string
{
    $stmt = $pdo->prepare('SELECT due_date, repeat_interval, repeat_days FROM medicine_reminders WHERE id = ? AND user_id = ? AND status = "pending" LIMIT 1');
    $stmt->execute([$reminderId, $userId]);
    $reminder = $stmt->fetch();
    if (!$reminder) {
        return null;
    }
    $next = computeNextReminderDate((string) $reminder['due_date'], (string) $reminder['repeat_interval'], $reminder['repeat_days'] !== null ? (int) $reminder['repeat_days'] : null);
    $pdo->prepare('UPDATE medicine_reminders SET due_date = COALESCE(?, due_date), status = ?, last_completed_at = NOW() WHERE id = ? AND user_id = ?')
        ->execute([$next, $next === null ? 'completed' : 'pending', $reminderId, $userId]);
    return $next === null ? 'Reminder marked completed.' : "Next reminder set for {$next}.";
}
