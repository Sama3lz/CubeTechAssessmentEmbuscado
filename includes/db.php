<?php
declare(strict_types=1);

/**
 * Shared PDO connection. Every query in this app uses prepared statements
 * with bound parameters - user input is never concatenated into SQL.
 */
function db(?string $database = '__default__'): PDO
{
    static $pool = [];

    $name = $database === '__default__' ? env('DB_NAME', 'cubetech_events') : $database;
    $key = (string) $name;
    if (isset($pool[$key])) {
        return $pool[$key];
    }

    $dsn = 'mysql:host=' . env('DB_HOST', '127.0.0.1')
        . ';port=' . env('DB_PORT', '3306')
        . ($name !== null && $name !== '' ? ';dbname=' . $name : '')
        . ';charset=utf8mb4';

    $pdo = new PDO($dsn, env('DB_USER', 'root'), env('DB_PASS', ''), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    // Keep NOW() and DEFAULT CURRENT_TIMESTAMP in Cebu time (UTC+8).
    $pdo->exec("SET time_zone = '+08:00'");
    $pdo->exec("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");

    return $pool[$key] = $pdo;
}

/** Run a prepared statement and return it. */
function q(string $sql, array $params = []): PDOStatement
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

function q_one(string $sql, array $params = []): ?array
{
    $row = q($sql, $params)->fetch();
    return $row === false ? null : $row;
}

function q_all(string $sql, array $params = []): array
{
    return q($sql, $params)->fetchAll();
}

function q_val(string $sql, array $params = [])
{
    $v = q($sql, $params)->fetchColumn();
    return $v === false ? null : $v;
}
