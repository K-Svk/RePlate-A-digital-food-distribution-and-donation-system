<?php
/**
 * RePlate Database Connection (PDO MySQL)
 * Supports local XAMPP/MySQL and Cloud env vars (MYSQL_URL, DB_HOST, etc.)
 */

require_once __DIR__ . '/app.php';

function get_db_connection(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host = getenv('DB_HOST') ?: '127.0.0.1';
    $port = getenv('DB_PORT') ?: '3306';
    $db   = getenv('DB_NAME') ?: 'RePlate';
    $user = getenv('DB_USER') ?: 'root';
    $pass = getenv('DB_PASS') !== false ? getenv('DB_PASS') : '';

    // Support Railway / Heroku / Render DATABASE_URL or MYSQL_URL if provided
    $mysqlUrl = getenv('MYSQL_URL') ?: getenv('DATABASE_URL');
    if ($mysqlUrl && str_starts_with($mysqlUrl, 'mysql')) {
        $parts = parse_url($mysqlUrl);
        if ($parts !== false) {
            $host = $parts['host'] ?? $host;
            $port = isset($parts['port']) ? (string)$parts['port'] : $port;
            $db   = isset($parts['path']) ? ltrim($parts['path'], '/') : $db;
            $user = isset($parts['user']) ? urldecode($parts['user']) : $user;
            $pass = isset($parts['pass']) ? urldecode($parts['pass']) : $pass;
        }
    }

    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $db);

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    try {
        $pdo = new PDO($dsn, $user, $pass, $options);
        return $pdo;
    } catch (PDOException $e) {
        error_log('RePlate DB connection error: ' . $e->getMessage());
        throw new RuntimeException('Unable to connect to the RePlate database. Please verify database configuration.');
    }
}
