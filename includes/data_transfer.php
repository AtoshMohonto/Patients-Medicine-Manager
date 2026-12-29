<?php
declare(strict_types=1);

/**
 * CSV export / import of one user's own data.
 *
 * Two file formats share the same validation and matching code:
 *   - Medicine list: one row per medicine, easy to edit in Excel.
 *   - Full backup:   every record type in one file ("record_type" + "id" columns), used to
 *                    move an account between servers. Ids are only used to re-link rows.
 *
 * Importing the same file twice does not create duplicates: the n-th row with a given key
 * in the file is matched to the n-th existing row with that key.
 */

require_once __DIR__ . '/schedule.php';

const TRANSFER_FORMS = ['Tablet', 'Capsule', 'Syrup', 'Drops', 'Inhaler', 'Injection', 'Ointment'];
const TRANSFER_UNITS = ['days', 'months', 'lifetime'];
const TRANSFER_EYES = ['both', 'left', 'right'];

/**
 * Record types in dependency order (parents first).
 *   cols: column => [type, limit, default]
 *         types: p dose period, c clock times, s text, i whole number, f decimal, b yes/no, e one of a list, d date, t date+time
 *         default REQUIRED = the cell may not be empty
 *   refs: column => [record type it points to, is the link required?]
 *   key:  columns that identify "the same" record
 */
function transferSchema(): array
{
    $req = 'REQUIRED';
    $created = ['t', null, null];
    $member = ['family_member', false];

    return [
        'family_member' => ['table' => 'family_members', 'label' => 'Family members',
            'cols' => ['name' => ['s', 100, $req], 'relationship' => ['s', 50, 'Family'], 'date_of_birth' => ['d', null, null], 'notes' => ['s', 60000, null], 'created_at' => $created],
            'refs' => [], 'key' => ['name']],
        'doctor' => ['table' => 'doctors', 'label' => 'Doctors',
            'cols' => ['name' => ['s', 100, $req], 'specialty' => ['s', 100, null], 'phone' => ['s', 30, null], 'email' => ['s', 150, null], 'notes' => ['s', 60000, null], 'created_at' => $created],
            'refs' => [], 'key' => ['name']],
        'shop' => ['table' => 'shops', 'label' => 'Pharmacies',
            'cols' => ['name' => ['s', 120, $req], 'phone' => ['s', 40, null], 'location' => ['s', 180, null], 'default_discount_pct' => ['f', 100, '0'], 'notes' => ['s', 60000, null], 'created_at' => $created],
            'refs' => [], 'key' => ['name']],
        'prescription' => ['table' => 'prescriptions', 'label' => 'Prescriptions',
            'cols' => ['doctor_name' => ['s', 100, null], 'medication_name' => ['s', 150, null], 'dosage' => ['s', 100, null], 'frequency' => ['s', 100, null], 'start_date' => ['d', null, $req], 'end_date' => ['d', null, null], 'notes' => ['s', 60000, null], 'file_path' => ['s', 255, null], 'file_type' => ['s', 50, null], 'created_at' => $created],
            'refs' => ['family_member_id' => $member, 'doctor_id' => ['doctor', false]],
            'key' => ['start_date', 'family_member_id', 'doctor_name', 'medication_name']],
        'medicine' => ['table' => 'medicines', 'label' => 'Medicines',
            'cols' => ['medicine_name' => ['s', 150, $req], 'form_type' => ['e', TRANSFER_FORMS, 'Tablet'], 'dosage_strength' => ['s', 50, 'Not specified'], 'intake_frequency' => ['s', 100, 'Not specified'], 'stock_quantity' => ['i', 2147483647, '0'], 'low_stock_limit' => ['i', 100000, null], 'pack_size' => ['i', 10000, null], 'unit_price' => ['f', 99999999, null], 'expiry_date' => ['d', null, null], 'start_date' => ['d', null, null], 'tracking_start_date' => ['d', null, null], 'duration_value' => ['i', 100000, null], 'duration_unit' => ['e', TRANSFER_UNITS, 'lifetime'], 'is_lifetime' => ['b', null, '0'], 'is_shared' => ['b', null, '0'], 'deduct_on_take' => ['b', null, '1'], 'opened_date' => ['d', null, null], 'open_shelf_days' => ['i', 100000, null], 'eye_target' => ['e', TRANSFER_EYES, null], 'special_instructions' => ['s', 60000, null], 'created_at' => $created],
            'refs' => ['family_member_id' => $member, 'prescription_id' => ['prescription', false]],
            'key' => ['medicine_name', 'form_type', 'dosage_strength', 'family_member_id']],
        'prescription_item' => ['table' => 'prescription_items', 'label' => 'Prescribed medicines',
            'cols' => ['medicine_name' => ['s', 150, $req], 'form_type' => ['e', TRANSFER_FORMS, 'Tablet'], 'morning_dose' => ['s', 50, '0'], 'noon_dose' => ['s', 50, '0'], 'night_dose' => ['s', 50, '0'], 'dose_times' => ['c', null, null], 'times_dose' => ['s', 50, null], 'timing' => ['e', ['Before Meal', 'After Meal', 'Any Time'], 'Any Time'], 'duration_days' => ['i', 100000, '7'], 'duration_value' => ['i', 100000, null], 'duration_unit' => ['e', TRANSFER_UNITS, 'days'], 'is_lifetime' => ['b', null, '0'], 'start_date' => ['d', null, $req], 'tracking_start_date' => ['d', null, null], 'eye_target' => ['e', TRANSFER_EYES, null], 'is_antibiotic' => ['b', null, '0'], 'notes' => ['s', 60000, null], 'created_at' => $created],
            'refs' => ['family_member_id' => $member, 'prescription_id' => ['prescription', true], 'inventory_medicine_id' => ['medicine', false]],
            'key' => ['prescription_id', 'medicine_name']],
        'medical_test' => ['table' => 'medical_tests', 'label' => 'Medical tests',
            'cols' => ['test_name' => ['s', 150, $req], 'test_date' => ['d', null, $req], 'notes' => ['s', 60000, null], 'created_at' => $created],
            'refs' => ['family_member_id' => $member, 'prescription_id' => ['prescription', false]],
            'key' => ['test_name', 'test_date', 'family_member_id']],
        'test_result' => ['table' => 'test_results', 'label' => 'Test results',
            'cols' => ['result_name' => ['s', 150, $req], 'result_value' => ['s', 150, $req], 'unit' => ['s', 50, null], 'reference_range' => ['s', 100, null], 'result_date' => ['d', null, $req], 'notes' => ['s', 60000, null], 'created_at' => $created],
            'refs' => ['family_member_id' => $member, 'medical_test_id' => ['medical_test', true]],
            'key' => ['result_name', 'result_value', 'result_date', 'family_member_id']],
        'dose_log' => ['table' => 'daily_medications', 'label' => 'Dose history',
            'cols' => ['medication_name' => ['s', 150, $req], 'dose_period' => ['p', null, $req], 'medication_date' => ['d', null, $req], 'status' => ['e', ['pending', 'taken'], 'pending'], 'deduct_qty' => ['i', 100000, '1'], 'stock_deducted' => ['b', null, '0'], 'is_retroactive' => ['b', null, '0'], 'notes' => ['s', 255, null], 'created_at' => $created, 'updated_at' => $created],
            'refs' => ['family_member_id' => $member, 'inventory_medicine_id' => ['medicine', false]],
            'key' => ['family_member_id', 'medication_name', 'dose_period', 'medication_date']],
        'purchase' => ['table' => 'medicine_purchases', 'label' => 'Purchases',
            'cols' => ['medicine_name' => ['s', 150, $req], 'shop_name' => ['s', 120, $req], 'quantity' => ['i', 2147483647, '1'], 'unit_mrp' => ['f', 99999999, '0'], 'discount_pct' => ['f', 100, '0'], 'discount_flat' => ['f', 99999999, '0'], 'total_price' => ['f', 99999999, '0'], 'unit_net_price' => ['f', 99999999, '0'], 'purchase_date' => ['d', null, $req], 'added_to_stock' => ['b', null, '1'], 'notes' => ['s', 60000, null], 'created_at' => $created],
            'refs' => ['medicine_id' => ['medicine', false], 'shop_id' => ['shop', false]],
            'key' => ['medicine_name', 'shop_name', 'purchase_date', 'quantity', 'total_price']],
        'reminder' => ['table' => 'medicine_reminders', 'label' => 'Reminders',
            'cols' => ['medicine_name' => ['s', 150, $req], 'reminder_type' => ['e', ['refill', 'injection', 'stock_check', 'other'], 'refill'], 'buy_quantity' => ['s', 80, '1'], 'estimated_cost' => ['f', 99999999, null], 'due_date' => ['d', null, $req], 'repeat_interval' => ['e', ['once', 'weekly', 'biweekly', 'monthly', 'quarterly', 'custom'], 'once'], 'repeat_days' => ['i', 100000, null], 'preferred_shop' => ['s', 120, null], 'status' => ['e', ['pending', 'completed'], 'pending'], 'last_completed_at' => ['t', null, null], 'notes' => ['s', 60000, null], 'created_at' => $created],
            'refs' => ['family_member_id' => $member, 'medicine_id' => ['medicine', false]],
            'key' => ['medicine_name', 'reminder_type', 'family_member_id', 'repeat_interval']],
        'appointment' => ['table' => 'appointments', 'label' => 'Appointments',
            'cols' => ['appointment_date' => ['t', null, $req], 'location' => ['s', 150, null], 'notes' => ['s', 60000, null], 'created_at' => $created],
            'refs' => ['family_member_id' => $member, 'doctor_id' => ['doctor', false]],
            'key' => ['appointment_date', 'family_member_id', 'doctor_id']],
        'reading' => ['table' => 'vital_readings', 'label' => 'BP and sugar readings',
            'cols' => ['kind' => ['e', ['bp', 'sugar'], $req], 'value1' => ['f', 9999, $req], 'value2' => ['f', 9999, null], 'pulse' => ['i', 999, null], 'unit' => ['e', ['mmHg', 'mmol/L', 'mg/dL'], $req], 'context' => ['e', ['fasting', 'before_meal', 'after_meal', 'bedtime', 'random'], null], 'measured_at' => ['t', null, $req], 'notes' => ['s', 255, null], 'created_at' => $created],
            'refs' => ['family_member_id' => $member],
            'key' => ['kind', 'measured_at', 'value1', 'family_member_id']],
    ];
}

/** Columns of the simple medicine list. */
function medicineCsvColumns(): array
{
    return ['medicine_name', 'form_type', 'dosage_strength', 'intake_frequency', 'stock_quantity', 'low_stock_limit', 'pack_size', 'unit_price', 'expiry_date', 'start_date', 'duration_unit', 'duration_value', 'family_member', 'is_shared', 'deduct_on_take', 'opened_date', 'open_shelf_days', 'eye_target', 'special_instructions'];
}

/* ── Writing CSV ──────────────────────────────────────────────────────────── */

/**
 * Excel runs cells starting with = + - @ as formulas, turns "1-1-1" into a date, and drops
 * the first zero (or the last digits) of phone numbers.
 * Such cells are written with a leading apostrophe, which the importer removes again.
 */
function csvNeedsGuard(string $value): bool
{
    return preg_match('/^\'*(?:[=+\-@\t\r]|\d{1,2}[-\/]\d{1,2}(?:[-\/]\d{1,4})?$|0\d+$|\d{12,}$)/', $value) === 1;
}

function sendCsv(string $filename, array $headers, iterable $rows): never
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-store');

    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // lets Excel show Bangla text correctly
    fputcsv($out, $headers, ',', '"', '');
    foreach ($rows as $row) {
        $cells = array_map(static function ($value): string {
            $value = (string) ($value ?? '');
            return csvNeedsGuard($value) ? "'" . $value : $value;
        }, $row);
        fputcsv($out, $cells, ',', '"', '');
    }
    fclose($out);
    exit;
}

function medicineCsvRows(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare(
        'SELECT m.*, f.name AS family_member FROM medicines m
         LEFT JOIN family_members f ON f.id = m.family_member_id
         WHERE m.user_id = ? ORDER BY m.id'
    );
    $stmt->execute([$userId]);
    $rows = [];
    foreach ($stmt->fetchAll() as $medicine) {
        $rows[] = array_map(static fn (string $col) => $medicine[$col], medicineCsvColumns());
    }
    return $rows;
}

function backupCsvColumns(): array
{
    $columns = [];
    foreach (transferSchema() as $def) {
        $columns = array_merge($columns, array_keys($def['refs']), array_keys($def['cols']));
    }
    return array_merge(['record_type', 'id'], array_values(array_unique($columns)));
}

function backupCsvRows(PDO $pdo, int $userId): Generator
{
    $columns = backupCsvColumns();
    foreach (transferSchema() as $type => $def) {
        $own = array_merge(['id'], array_keys($def['refs']), array_keys($def['cols']));
        $stmt = $pdo->prepare('SELECT ' . implode(', ', $own) . " FROM {$def['table']} WHERE user_id = ? ORDER BY id");
        $stmt->execute([$userId]);
        while ($record = $stmt->fetch()) {
            $record['record_type'] = $type;
            yield array_map(static fn (string $col) => $record[$col] ?? '', $columns);
        }
    }
}

/* ── Reading CSV ──────────────────────────────────────────────────────────── */

/**
 * Read an uploaded CSV into [headers, [line number => [column => text]]].
 * Accepts comma, semicolon or tab separators and the encodings Excel saves.
 */
function readCsvFile(string $path): array
{
    $text = (string) file_get_contents($path);
    if (str_starts_with($text, "\xFF\xFE") || str_starts_with($text, "\xFE\xFF")) {
        $text = mb_convert_encoding(substr($text, 2), 'UTF-8', $text[0] === "\xFF" ? 'UTF-16LE' : 'UTF-16BE');
    } elseif (!mb_check_encoding($text, 'UTF-8')) {
        $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
    }
    $text = preg_replace('/^\xEF\xBB\xBF/', '', $text) ?? '';
    if (trim($text) === '') {
        throw new InvalidArgumentException('The CSV file is empty.');
    }

    $firstLine = strtok($text, "\r\n") ?: '';
    $separator = ',';
    foreach ([';', "\t"] as $candidate) {
        if (substr_count($firstLine, $candidate) > substr_count($firstLine, $separator)) {
            $separator = $candidate;
        }
    }

    $handle = fopen('php://temp', 'r+');
    fwrite($handle, $text);
    rewind($handle);

    $headers = array_map(
        static fn ($h) => trim(preg_replace('/[^a-z0-9]+/', '_', strtolower((string) $h)) ?? '', '_'),
        fgetcsv($handle, null, $separator, '"', '') ?: []
    );
    $rows = [];
    $line = 1;
    while (($cells = fgetcsv($handle, null, $separator, '"', '')) !== false) {
        $line++;
        $row = [];
        foreach ($headers as $i => $header) {
            $value = trim((string) ($cells[$i] ?? ''));
            if (str_starts_with($value, "'") && csvNeedsGuard(substr($value, 1))) {
                $value = substr($value, 1);
            }
            $row[$header] ??= $value;
        }
        if (implode('', $row) !== '') {
            $rows[$line] = $row;
        }
    }
    fclose($handle);
    return [$headers, $rows];
}

/**
 * Excel rewrites 2026-12-31 as 31/12/2026 or 12/31/2026 depending on the computer.
 * Work out which one this file uses; null means it cannot be told apart safely.
 */
function detectSlashDateOrder(array $rows, array $dateColumns): ?string
{
    $dayFirst = $monthFirst = false;
    foreach ($rows as $row) {
        foreach ($dateColumns as $col) {
            if (preg_match('/^(\d{1,2})[\/.\-](\d{1,2})[\/.\-]\d{4}\b/', $row[$col] ?? '', $m)) {
                $dayFirst = $dayFirst || (int) $m[1] > 12;
                $monthFirst = $monthFirst || (int) $m[2] > 12;
            }
        }
    }
    return $dayFirst === $monthFirst ? null : ($dayFirst ? 'dmy' : 'mdy');
}

function parseCsvDate(string $value, ?string $order): string
{
    if (preg_match('/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})$/', $value, $m)) {
        [$year, $month, $day] = [$m[1], $m[2], $m[3]];
    } elseif (preg_match('/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{4})$/', $value, $m)) {
        if ((int) $m[1] > 12) {
            $order = 'dmy';
        } elseif ((int) $m[2] > 12) {
            $order = 'mdy';
        } elseif ($order === null && (int) $m[1] !== (int) $m[2]) {
            throw new InvalidArgumentException("date \"{$value}\" is unclear (day or month first?), write it as YYYY-MM-DD");
        }
        [$day, $month] = $order === 'mdy' ? [$m[2], $m[1]] : [$m[1], $m[2]];
        $year = $m[3];
    } else {
        throw new InvalidArgumentException("\"{$value}\" is not a date, write it as YYYY-MM-DD");
    }
    if (!checkdate((int) $month, (int) $day, (int) $year)) {
        throw new InvalidArgumentException("\"{$value}\" is not a real date");
    }
    return sprintf('%04d-%02d-%02d', $year, $month, $day);
}

/** Turn one text cell into a database value, or throw with a readable reason. */
function parseCsvCell(string $column, string $value, array $rule, ?string $dateOrder): string|int|null
{
    [$type, $limit, $default] = $rule;
    if ($value === '') {
        if ($default === 'REQUIRED') {
            throw new InvalidArgumentException("{$column} is missing");
        }
        if ($default === null) {
            return null;
        }
        $value = $default;
    }

    switch ($type) {
        case 's':
            if (mb_strlen($value) > $limit) {
                throw new InvalidArgumentException("{$column} is longer than {$limit} characters");
            }
            return $value;
        case 'i':
        case 'f':
            $number = str_replace(',', '', $value);
            $pattern = $type === 'i' ? '/^\d+(\.0+)?$/' : '/^\d+(\.\d+)?$/';
            if (!preg_match($pattern, $number) || (float) $number > $limit) {
                throw new InvalidArgumentException("{$column} \"{$value}\" is not a valid number");
            }
            return $type === 'i' ? (int) $number : number_format((float) $number, 2, '.', '');
        case 'b':
            $flag = ['1' => 1, 'yes' => 1, 'y' => 1, 'true' => 1, '0' => 0, 'no' => 0, 'n' => 0, 'false' => 0][strtolower($value)] ?? null;
            if ($flag === null) {
                throw new InvalidArgumentException("{$column} \"{$value}\" must be 1 or 0");
            }
            return $flag;
        case 'e':
            foreach ($limit as $option) {
                if (strcasecmp($option, $value) === 0) {
                    return $option;
                }
            }
            throw new InvalidArgumentException("{$column} \"{$value}\" must be one of: " . implode(', ', $limit));
        case 'd':
            return parseCsvDate($value, $dateOrder);
        case 'p':
        case 'c':
            // Excel may have rewritten 08:00 as 8:00:00
            $times = parseDoseTimes(preg_replace('/(\d:\d\d):\d\d/', '$1', $value) ?? '');
            if ($type === 'p' && isset(DAY_PERIODS[strtolower($value)])) {
                return strtolower($value);
            }
            if ($times === []) {
                throw new InvalidArgumentException("{$column} \"{$value}\" is not a time of day");
            }
            return $type === 'p' ? $times[0] : implode(',', $times);
        default: // t
            [$date, $time] = array_pad(preg_split('/\s+/', $value, 2) ?: [], 2, '');
            if ($time !== '' && !preg_match('/^([01]?\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $time)) {
                throw new InvalidArgumentException("{$column} \"{$value}\" has an invalid time");
            }
            [$hour, $minute, $second] = array_pad(explode(':', $time ?: '0:00'), 3, '0');
            return parseCsvDate($date, $dateOrder) . sprintf(' %02d:%02d:%02d', $hour, $minute, $second);
    }
}

/* ── Importing ────────────────────────────────────────────────────────────── */

/**
 * Import a medicine list or full backup for one user.
 * Rows with a problem are skipped and reported; a database error undoes everything.
 *
 * @return array{kind: string, types: array<string, array{added: int, updated: int, unchanged: int}>, errors: string[]}
 */
function importUserCsv(PDO $pdo, int $userId, string $path, bool $updateExisting): array
{
    [$headers, $rows] = readCsvFile($path);
    $schema = transferSchema();
    $isBackup = in_array('record_type', $headers, true);

    if (!$isBackup && !in_array('medicine_name', $headers, true)) {
        if (!in_array('name', $headers, true)) {
            throw new InvalidArgumentException('This file has no "medicine_name" column. Download the sample file to see the right format.');
        }
        foreach ($rows as &$row) {
            $row['medicine_name'] = $row['name'];
        }
        unset($row);
    }
    if ($rows === []) {
        throw new InvalidArgumentException('The CSV file has a header but no records.');
    }

    $dateColumns = [];
    foreach ($schema as $def) {
        foreach ($def['cols'] as $col => $rule) {
            if (in_array($rule[0], ['d', 't'], true)) {
                $dateColumns[$col] = $col;
            }
        }
    }
    $dateOrder = detectSlashDateOrder($rows, $dateColumns);

    $result = ['kind' => $isBackup ? 'backup' : 'medicines', 'types' => [], 'errors' => []];
    $byType = [];
    foreach ($rows as $line => $row) {
        $type = $isBackup ? strtolower($row['record_type']) : 'medicine';
        if (!isset($schema[$type])) {
            $result['errors'][] = "Line {$line}: unknown record_type \"{$row['record_type']}\"";
            continue;
        }
        $byType[$type][$line] = $row;
    }

    $pdo->beginTransaction();
    try {
        $idMap = []; // record type => [id in the file => id in this database]
        foreach ($schema as $type => $def) {
            if (empty($byType[$type])) {
                continue;
            }
            $importer = new TransferImporter($pdo, $userId, $def, $updateExisting);
            foreach ($byType[$type] as $line => $row) {
                try {
                    $values = [];
                    if (!$isBackup) {
                        $row = prepareSimpleMedicineRow($row);
                    }
                    foreach ($def['cols'] as $col => $rule) {
                        $values[$col] = parseCsvCell($col, $row[$col] ?? '', $rule, $dateOrder);
                    }
                    foreach ($def['refs'] as $col => [$refType, $required]) {
                        $fileId = $row[$col] ?? '';
                        $values[$col] = $isBackup && $fileId !== '' ? ($idMap[$refType][$fileId] ?? null) : null;
                        if ($required && $values[$col] === null) {
                            throw new InvalidArgumentException("its {$refType} is missing from the file or was skipped");
                        }
                    }
                    if (isset($values['duration_unit'])) {
                        $values['is_lifetime'] = $values['duration_unit'] === 'lifetime' ? 1 : $values['is_lifetime'];
                    }
                    if ($type === 'prescription') {
                        $values['file_path'] = safeAttachmentPath($pdo, $userId, $values['file_path']);
                        $values['file_type'] = $values['file_path'] === null ? null : $values['file_type'];
                    }
                    if (!$isBackup) {
                        // Last, so a row rejected above does not leave an unused family member behind
                        $values['family_member_id'] = findOrCreateFamilyMember($pdo, $userId, $row['family_member'] ?? '', $result);
                    }
                } catch (InvalidArgumentException $e) {
                    $result['errors'][] = "Line {$line} ({$def['label']}): " . $e->getMessage();
                    continue;
                }

                // When updating, touch only the columns this file actually contains
                $present = array_flip($headers);
                if (isset($present['duration_unit'])) {
                    $present['is_lifetime'] = true;
                }
                [$newId, $outcome] = $importer->save($values, array_intersect_key($values, $present));
                $result['types'][$type] ??= ['added' => 0, 'updated' => 0, 'unchanged' => 0];
                $result['types'][$type][$outcome]++;
                if ($isBackup && ($row['id'] ?? '') !== '') {
                    $idMap[$type][$row['id']] = $newId;
                }
            }
        }
        if ($isBackup) {
            createMissingStockRecords($pdo, $userId); // backups made before every medicine had its own stock
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return $result;
}

/** Fill in the same defaults the "Add medicines" form uses. */
function prepareSimpleMedicineRow(array $row): array
{
    $form = strtolower($row['form_type'] ?? '');
    if (($row['duration_unit'] ?? '') === '' && ($row['duration_value'] ?? '') !== '') {
        $row['duration_unit'] = 'days';
    }
    if (in_array(strtolower($row['duration_unit'] ?? ''), ['days', 'months'], true)) {
        if ((int) ($row['duration_value'] ?? 0) < 1) {
            throw new InvalidArgumentException('duration_value is needed when duration_unit is days or months');
        }
        $row['start_date'] = ($row['start_date'] ?? '') !== '' ? $row['start_date'] : date('Y-m-d');
    } else {
        $row['duration_value'] = '';
    }
    if (($row['deduct_on_take'] ?? '') === '') {
        $row['deduct_on_take'] = in_array($form, ['drops', 'syrup', 'inhaler', 'ointment'], true) ? '0' : '1';
    }
    if ($form === 'drops') {
        $row['eye_target'] = ($row['eye_target'] ?? '') ?: 'both';
        $row['open_shelf_days'] = ($row['open_shelf_days'] ?? '') ?: '28';
    }
    $row['created_at'] = '';
    return $row;
}

function findOrCreateFamilyMember(PDO $pdo, int $userId, string $name, array &$result): ?int
{
    if ($name === '' || in_array(mb_strtolower($name), ['myself', 'self', 'me'], true)) {
        return null;
    }
    if (mb_strlen($name) > 100) {
        throw new InvalidArgumentException('family_member is longer than 100 characters');
    }
    $stmt = $pdo->prepare('SELECT id FROM family_members WHERE user_id = ? AND name = ? ORDER BY id LIMIT 1');
    $stmt->execute([$userId, $name]);
    $id = $stmt->fetchColumn();
    if ($id !== false) {
        return (int) $id;
    }
    $pdo->prepare("INSERT INTO family_members (user_id, name, relationship) VALUES (?, ?, 'Family')")->execute([$userId, $name]);
    $id = (int) $pdo->lastInsertId();
    $result['types']['family_member'] ??= ['added' => 0, 'updated' => 0, 'unchanged' => 0];
    $result['types']['family_member']['added']++;
    return $id;
}

/**
 * Only accept attachment names this app generates, and never one that belongs to another
 * user: deleting a prescription also deletes its file.
 */
function safeAttachmentPath(PDO $pdo, int $userId, ?string $path): ?string
{
    if ($path === null || !preg_match('#(uploads/rx_[a-f0-9]{16}\.(?:pdf|jpe?g|png|webp))$#', $path, $m)) {
        return null;
    }
    $stmt = $pdo->prepare('SELECT 1 FROM prescriptions WHERE user_id <> ? AND file_path LIKE ? LIMIT 1');
    $stmt->execute([$userId, '%' . basename($m[1])]);
    return $stmt->fetchColumn() === false ? $m[1] : null;
}

/** Inserts or matches rows of one table for one user. */
final class TransferImporter
{
    /** @var array<string, int[]> existing row ids per key, oldest first */
    private array $existing = [];

    public function __construct(
        private PDO $pdo,
        private int $userId,
        private array $def,
        private bool $updateExisting
    ) {
        $stmt = $pdo->prepare('SELECT id, ' . implode(', ', $def['key']) . " FROM {$def['table']} WHERE user_id = ? ORDER BY id");
        $stmt->execute([$userId]);
        foreach ($stmt->fetchAll() as $row) {
            $this->existing[$this->keyOf($row)][] = (int) $row['id'];
        }
    }

    private function keyOf(array $row): string
    {
        return implode("\x1F", array_map(static fn (string $col) => mb_strtolower(trim((string) ($row[$col] ?? ''))), $this->def['key']));
    }

    /** @return array{0: int, 1: string} [row id, 'added'|'updated'|'unchanged'] */
    public function save(array $values, array $updateValues): array
    {
        // Leave empty timestamps to the database default
        $keep = static fn ($value, $col) => $value !== null || !in_array($col, ['created_at', 'updated_at'], true);
        $values = array_filter($values, $keep, ARRAY_FILTER_USE_BOTH);
        $updateValues = array_filter($updateValues, $keep, ARRAY_FILTER_USE_BOTH);
        $key = $this->keyOf($values);

        // array_shift: a second identical row in the file must match the next row, not this one again
        $id = isset($this->existing[$key]) ? array_shift($this->existing[$key]) : null;
        if ($id !== null) {
            if (!$this->updateExisting || $updateValues === []) {
                return [$id, 'unchanged'];
            }
            $set = implode(', ', array_map(static fn (string $col) => "{$col} = ?", array_keys($updateValues)));
            $this->pdo->prepare("UPDATE {$this->def['table']} SET {$set} WHERE id = ? AND user_id = ?")
                ->execute([...array_values($updateValues), $id, $this->userId]);
            return [$id, 'updated'];
        }

        $columns = implode(', ', array_keys($values));
        $marks = implode(', ', array_fill(0, count($values) + 1, '?'));
        $this->pdo->prepare("INSERT INTO {$this->def['table']} (user_id, {$columns}) VALUES ({$marks})")
            ->execute([$this->userId, ...array_values($values)]);
        return [(int) $this->pdo->lastInsertId(), 'added'];
    }
}
