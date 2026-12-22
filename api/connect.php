<?php

require_once __DIR__ . '/config.php';

function db(): PDO
{
    static $connection;

    if ($connection instanceof PDO) {
        return $connection;
    }

    if (!extension_loaded('pdo_mysql')) {
        throw new RuntimeException(
            'pdo_mysql is not enabled in the PHP used by Laragon.'
        );
    }

    $dsn = 'mysql:host=' . DB_HOST .
        ';port=' . DB_PORT .
        ';dbname=' . DB_NAME .
        ';charset=utf8mb4';

    try {
        $connection = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);

        return $connection;
    } catch (Throwable $e) {
        error_log('CinemaTaket MySQL connection error: ' . $e->getMessage());

        throw new RuntimeException(
            'MySQL connection failed: ' . $e->getMessage(),
            0,
            $e
        );
    }
}

try {
    $conn = db();
} catch (Throwable $e) {
    http_response_code(500 );
    header('Content-Type: application/json; charset=utf-8');

    echo json_encode([
        'success' => false,
        'error' =>         'Database connection failed.',
        'details' => $e->getMessage(),
    ]);

    exit;
}
