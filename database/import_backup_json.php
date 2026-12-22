<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Run this script from the command line only.\n");
}

$file = $argv[1] ?? '';
if ($file === '' || !is_file($file)) {
    exit("Usage: php import_backup_json.php <backup.json>\n");
}

$raw = file_get_contents($file);
$backup = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
if (!is_array($backup)) {
    exit("Invalid backup JSON.\n");
}

$mysql = new PDO(
    'mysql:host=127.0.0.1;port=3306;dbname=CinemaTaket;charset=utf8mb4',
    'root',
    '',
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]
);

$tableOrder = [
    'Halls',
    'Movies',
    'Seats',
    'Showtimes',
    'Bookings',
    'BookingSeats',
    'Concessions',
    'BookingConcessions',
    'AdminUsers',
    'Discounts',
    'TeamMembers',
];

$reverseOrder = array_reverse($tableOrder);

function mysqlValue(mixed $value): mixed
{
    if ($value === null) {
        return null;
    }
    if (is_bool($value)) {
        return (int)$value;
    }
    if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2}/', $value)) {
        return substr(str_replace('T', ' ', $value), 0, 19);
    }
    return $value;
}

$mysql->exec('SET FOREIGN_KEY_CHECKS=0');
try {
    try {
        $mysql->exec('ALTER TABLE Showtimes ADD INDEX IX_Showtimes_Hall (HallID)');
    } catch (PDOException $e) {
        if ((int)($e->errorInfo[1] ?? 0) !== 1061) {
            throw $e;
        }
    }
    $mysql->exec('ALTER TABLE Showtimes DROP INDEX UQ_Showtime_Hall_Start');
} catch (PDOException $e) {
    if ((int)($e->errorInfo[1] ?? 0) !== 1091) {
        throw $e;
    }
}

try {
    foreach ($reverseOrder as $table) {
        if (isset($backup[$table])) {
            $mysql->exec("TRUNCATE TABLE `{$table}`");
        }
    }

    foreach ($tableOrder as $table) {
        if (!array_key_exists($table, $backup)) {
            echo "Skipping missing table: {$table}\n";
            continue;
        }

        $rows = $backup[$table];
        if (!is_array($rows) || $rows === []) {
            echo "Imported 0 rows: {$table}\n";
            continue;
        }

        $targetColumns = $mysql->query("SHOW COLUMNS FROM `{$table}`")
            ->fetchAll(PDO::FETCH_COLUMN);
        $sourceColumns = array_keys($rows[0]);
        $columns = array_values(array_intersect($sourceColumns, $targetColumns));

        if ($columns === []) {
            throw new RuntimeException("No matching columns found for {$table}");
        }

        $quotedColumns = implode(', ', array_map(
            static fn(string $column): string => '`' . str_replace('`', '``', $column) . '`',
            $columns
        ));
        $placeholders = implode(', ', array_fill(0, count($columns), '?'));
        $insert = $mysql->prepare(
            "INSERT INTO `{$table}` ({$quotedColumns}) VALUES ({$placeholders})"
        );

        foreach ($rows as $row) {
            $values = array_map(
                static fn(string $column): mixed => mysqlValue($row[$column] ?? null),
                $columns
            );
            $insert->execute($values);
        }

        echo 'Imported ' . count($rows) . " rows: {$table}\n";
    }

    $mysql->exec('SET FOREIGN_KEY_CHECKS=1');
} catch (Throwable $error) {
    $mysql->exec('SET FOREIGN_KEY_CHECKS=1');
    throw $error;
}

echo "Import complete.\n";
