<?php
/**
 * Loads configuration from the .env file (or real environment variables)
 * and sets the app-wide time zone. No session, no output.
 */
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));

// Event times are stored and shown in Cebu local time.
date_default_timezone_set('Asia/Manila');

/** Read .env once into an array. */
function env_file_values(): array
{
    static $values = null;
    if ($values !== null) {
        return $values;
    }
    $values = [];
    $path = APP_ROOT . '/.env';
    if (is_readable($path)) {
        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) {
                continue;
            }
            [$key, $val] = explode('=', $line, 2);
            $val = trim($val);
            if (strlen($val) >= 2 && ($val[0] === '"' || $val[0] === "'") && substr($val, -1) === $val[0]) {
                $val = substr($val, 1, -1);
            }
            $values[trim($key)] = $val;
        }
    }
    return $values;
}

/** Real environment variables win over the .env file. */
function env(string $key, ?string $default = null): ?string
{
    $real = getenv($key);
    if ($real !== false && $real !== '') {
        return $real;
    }
    $file = env_file_values();
    if (isset($file[$key]) && $file[$key] !== '') {
        return $file[$key];
    }
    return $default;
}

function env_bool(string $key, bool $default = false): bool
{
    $v = env($key);
    if ($v === null) {
        return $default;
    }
    return in_array(strtolower($v), ['1', 'true', 'yes', 'on'], true);
}

define('APP_DEBUG', env_bool('APP_DEBUG', false));
define('APP_NAME', env('APP_NAME', 'CubeTech Events'));
