<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Run this migration from the command line only.\n");
}

const SOURCE_DSN = 'sqlsrv:Server=localhost\SQLEXPRESS;Database=CinemaTaket;TrustServerCertificate=1';
const MYSQL_DSN = 'mysql:host=127.0.0.1;port=3306;charset=utf8mb4';
const MYSQL_USER = 'root';
const MYSQL_PASS = '';

$source = new PDO(SOURCE_DSN, null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

$mysql = new PDO(MYSQL_DSN, MYSQL_USER, MYSQL_PASS, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

$schemaFile = __DIR__ . '/mysql_schema.sql';
$statements = array_filter(
    array_map('trim', explode(';', (string)file_get_contents($schemaFile))),
    static fn(string $statement): bool => $statement !== ''
);

$mysql->exec('CREATE DATABASE IF NOT EXISTS CinemaTaket CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$mysql->exec('USE CinemaTaket');

$bookingColumns = $mysql->query('SHOW COLUMNS FROM Bookings')->fetchAll(PDO::FETCH_COLUMN);
foreach ([
    'OriginalAmount' => 'DECIMAL(10,2) NULL',
    'DiscountCode' => 'VARCHAR(40) NULL',
    'DiscountAmount' => 'DECIMAL(10,2) NULL',
] as $column => $definition) {
    if (!in_array($column, $bookingColumns, true)) {
        $mysql->exec("ALTER TABLE Bookings ADD COLUMN `{$column}` {$definition}");
    }
}

$mysqlSchema = array_values(array_filter(
    $statements,
    static fn(string $statement): bool => !preg_match('/^(CREATE DATABASE|USE )/i', $statement)
));

foreach ($mysqlSchema as $statement) {
    $mysql->exec($statement);
}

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

$backup = [];
$mysql->exec('SET FOREIGN_KEY_CHECKS=0');

try {
    foreach ($tableOrder as $table) {
        $sourceTable = $source->query(
            "SELECT COUNT(*) AS TableCount
             FROM INFORMATION_SCHEMA.TABLES
             WHERE TABLE_SCHEMA = 'dbo'
               AND TABLE_NAME = " . $source->quote($table)
        )->fetchColumn();

        if (!$sourceTable) {
            echo "Skipping missing table: {$table}\n";
            continue;
        }

        $rows = $source->query("SELECT * FROM [dbo].[{$table}]")->fetchAll(PDO::FETCH_ASSOC);
        $backup[$table] = $rows;

        if ($rows === []) {
            echo "Migrated 0 rows: {$table}\n";
            continue;
        }

        $targetColumns = $mysql->query("SHOW COLUMNS FROM `{$table}`")
            ->fetchAll(PDO::FETCH_COLUMN);
        $columns = array_values(array_intersect(array_keys($rows[0]), $targetColumns));
        $mysql->exec("TRUNCATE TABLE `{$table}`");

        $quotedColumns = implode(', ', array_map(
            static fn(string $column): string => '`' . str_replace('`', '``', $column) . '`',
            $columns
        ));
        $placeholders = implode(', ', array_fill(0, count($columns), '?'));
        $insert = $mysql->prepare("INSERT INTO `{$table}` ({$quotedColumns}) VALUES ({$placeholders})");

        foreach ($rows as $row) {
            $values = array_map(static function ($value) {
                if (is_bool($value)) {
                    return (int)$value;
                }
                if ($value instanceof DateTimeInterface) {
                    return $value->format('Y-m-d H:i:s');
                }
                if (is_object($value) || is_array($value)) {
                    return (string)$value;
                }
                return $value;
            }, array_map(
                static fn(string $column): mixed => $row[$column],
                $columns
            ));
            $insert->execute($values);
        }

        $identityColumn = match ($table) {
            'Halls' => 'HallID',
            'Movies' => 'MovieID',
            'Seats' => 'SeatID',
            'Showtimes' => 'ShowtimeID',
            'Bookings' => 'BookingID',
            'BookingSeats' => 'BookingSeatID',
            'Concessions' => 'ConcessionID',
            'BookingConcessions' => 'BookingConcessionID',
            'AdminUsers' => 'AdminID',
            'Discounts' => 'DiscountID',
            'TeamMembers' => 'TeamMemberID',
        };
        $mysql->exec(
            "ALTER TABLE `{$table}` AUTO_INCREMENT = " .
            ((int)$mysql->query("SELECT COALESCE(MAX(`{$identityColumn}`), 0) + 1 FROM `{$table}`")->fetchColumn())
        );

        echo 'Migrated ' . count($rows) . " rows: {$table}\n";
    }

    $mysql->exec("
        UPDATE Seats
        SET SeatType = CASE
            WHEN RowLabel IN ('A', 'B') THEN 'Premium'
            ELSE 'Standard'
        END
    ");

} catch (Throwable $error) {
    $mysql->exec('SET FOREIGN_KEY_CHECKS=1');
    throw $error;
}

$mysql->exec('SET FOREIGN_KEY_CHECKS=1');

$backupFile = __DIR__ . '/sqlserver_backup_' . date('Y-m-d_H-i-s') . '.json';
file_put_contents(
    $backupFile,
    json_encode($backup, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
);

echo "Migration complete.\n";
echo "SQL Server backup saved to: {$backupFile}\n";
