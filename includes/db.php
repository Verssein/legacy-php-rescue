<?php

function env_or(string $name, string $default): string
{
    $value = getenv($name);

    return $value === false || $value === '' ? $default : $value;
}

function db_connect(): mysqli
{
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $db = new mysqli(
        env_or('DB_HOST', 'db'),
        env_or('DB_USER', 'rescue'),
        env_or('DB_PASSWORD', ''),
        env_or('DB_NAME', 'rescue'),
        (int) env_or('DB_PORT', '3306')
    );
    $db->set_charset('utf8mb4');

    return $db;
}

/**
 * @param list<int|string|null> $params
 * @return list<array<string, mixed>>
 */
function db_all(mysqli $db, string $sql, array $params = []): array
{
    $result = $db->execute_query($sql, $params);

    return $result instanceof mysqli_result ? $result->fetch_all(MYSQLI_ASSOC) : [];
}

/**
 * @param list<int|string|null> $params
 * @return array<string, mixed>|null
 */
function db_one(mysqli $db, string $sql, array $params = []): ?array
{
    return db_all($db, $sql, $params)[0] ?? null;
}

/**
 * Runs a write and returns the number of affected rows.
 *
 * @param list<int|string|null> $params
 */
function db_run(mysqli $db, string $sql, array $params = []): int
{
    $db->execute_query($sql, $params);

    return (int) $db->affected_rows;
}
