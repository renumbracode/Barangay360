<?php
/**
 * Database connection settings.
 * Environment variables take precedence (useful for deployment).
 * DO NOT commit real production credentials to version control.
 */

$env = static function (string $key, string $default): string {
    $value = getenv($key);
    return ($value === false || $value === '') ? $default : $value;
};

return [
    'host'    => $env('B360_DB_HOST', '127.0.0.1'),
    'port'    => $env('B360_DB_PORT', '3306'),
    'name'    => $env('B360_DB_NAME', 'barangay360'),
    'user'    => $env('B360_DB_USER', 'root'),
    'pass'    => $env('B360_DB_PASS', ''),
    'charset' => 'utf8mb4',
];
