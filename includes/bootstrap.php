<?php
/**
 * Include this first in every page: config, database, helpers, session, security headers.
 */
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/domain.php';
require_once __DIR__ . '/mail.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/layout.php';

if (APP_DEBUG) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
}

// Friendly error page instead of a stack trace (details go to storage/logs/app.log).
set_exception_handler(static function (Throwable $e): void {
    log_error(get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    if (!headers_sent()) {
        http_response_code(500);
    }
    if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
        echo json_encode(['result' => 'error', 'message' => 'Server error. Please try again.']);
        return;
    }
    echo '<!DOCTYPE html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<body style="font-family:sans-serif;max-width:480px;margin:15vh auto;padding:0 16px;text-align:center">'
        . '<h1>Something went wrong</h1><p>Please try again in a moment.</p>'
        . (APP_DEBUG ? '<pre style="text-align:left;white-space:pre-wrap">' . htmlspecialchars((string) $e) . '</pre>' : '')
        . '</body>';
});

// Security headers. Camera is allowed for this site only (QR scanning at the door).
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: same-origin');
header('Permissions-Policy: camera=(self), microphone=(), geolocation=()');

$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https' && env_bool('TRUST_PROXY', false));
if ($https) {
    header('Strict-Transport-Security: max-age=15552000');
}

session_name('cubetech_sid');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => $https,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();
