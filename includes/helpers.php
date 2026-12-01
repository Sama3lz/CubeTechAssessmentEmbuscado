<?php
declare(strict_types=1);

/* ---------- Output / URLs ---------- */

function h(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Web path of the app folder, e.g. "/CubeTech" (works from / or /staff). */
function base_path(): string
{
    static $base = null;
    if ($base === null) {
        $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/index.php');
        $dir = str_replace('\\', '/', dirname($script));
        if (basename($dir) === 'staff') {
            $dir = dirname($dir);
        }
        $base = rtrim($dir === '/' || $dir === '.' ? '' : $dir, '/');
    }
    return $base;
}

function url(string $path = ''): string
{
    return base_path() . '/' . ltrim($path, '/');
}

function staff_url(string $path = ''): string
{
    return base_path() . '/staff/' . ltrim($path, '/');
}

/** Absolute URL for emails. */
function abs_url(string $path = ''): string
{
    $base = rtrim((string) env('APP_URL', 'http://localhost/CubeTech'), '/');
    return $base . '/' . ltrim($path, '/');
}

function redirect(string $location): never
{
    header('Location: ' . $location);
    exit;
}

function json_response(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function abort(int $status, string $message): never
{
    http_response_code($status);
    page_header($status === 404 ? 'Not found' : 'Error');
    echo '<div class="card narrow center"><h1>' . h((string) $status) . '</h1><p>' . h($message) . '</p>'
        . '<p><a class="btn" href="' . h(url('index.php')) . '">Back to events</a></p></div>';
    page_footer();
    exit;
}

/* ---------- Flash messages ---------- */

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function take_flash(): array
{
    $all = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $all;
}

/* ---------- CSRF ---------- */

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
}

function csrf_valid(?string $sent): bool
{
    return is_string($sent) && $sent !== '' && hash_equals(csrf_token(), $sent);
}

/** Call at the top of every POST handler. */
function require_csrf(): void
{
    $sent = $_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
    if (!csrf_valid(is_string($sent) ? $sent : null)) {
        http_response_code(400);
        if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
            json_response(['result' => 'error', 'message' => 'Session expired. Reload the page and try again.'], 400);
        }
        exit('Invalid or expired form. Go back, reload the page and try again.');
    }
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function post_str(string $key): string
{
    $v = $_POST[$key] ?? '';
    return is_string($v) ? trim($v) : '';
}

function get_str(string $key): string
{
    $v = $_GET[$key] ?? '';
    return is_string($v) ? trim($v) : '';
}

/* ---------- Dates (all Cebu time, 12-hour clock) ---------- */

function ts(?string $dt): ?int
{
    if ($dt === null || $dt === '') {
        return null;
    }
    $t = strtotime($dt);
    return $t === false ? null : $t;
}

function fmt_date(?string $dt): string
{
    $t = ts($dt);
    return $t ? date('D, M j, Y', $t) : '—';
}

function fmt_time(?string $dt): string
{
    $t = ts($dt);
    return $t ? date('g:i A', $t) : '—';
}

function fmt_datetime(?string $dt): string
{
    $t = ts($dt);
    return $t ? date('M j, Y · g:i A', $t) : '—';
}

/** "6:00 PM – 9:00 PM" (adds the end date when the event crosses midnight). */
function fmt_time_range(string $start, string $end): string
{
    $s = ts($start);
    $e = ts($end);
    if (!$s || !$e) {
        return '—';
    }
    $endText = date('g:i A', $e);
    if (date('Y-m-d', $s) !== date('Y-m-d', $e)) {
        $endText = date('M j, ', $e) . $endText;
    }
    return date('g:i A', $s) . ' – ' . $endText;
}

function now_sql(): string
{
    return date('Y-m-d H:i:s');
}

function is_today(string $dt): bool
{
    return date('Y-m-d', strtotime($dt)) === date('Y-m-d');
}

/* ---------- Misc ---------- */

function client_ip(): string
{
    // REMOTE_ADDR only: forwarded headers can be spoofed by clients.
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
}

function status_label(string $status): string
{
    return [
        'confirmed' => 'Confirmed',
        'checked_in' => 'Checked in',
        'waitlisted' => 'Waitlisted',
        'cancelled' => 'Cancelled',
        'draft' => 'Draft',
        'published' => 'Published',
        'closed' => 'Closed',
    ][$status] ?? ucfirst($status);
}

function status_badge(string $status): string
{
    $class = [
        'confirmed' => 'info',
        'checked_in' => 'ok',
        'waitlisted' => 'warn',
        'cancelled' => 'bad',
        'draft' => 'muted',
        'published' => 'ok',
        'closed' => 'bad',
    ][$status] ?? 'muted';
    return '<span class="badge badge-' . $class . '">' . h(status_label($status)) . '</span>';
}

function plural(int $n, string $one, ?string $many = null): string
{
    return $n . ' ' . ($n === 1 ? $one : ($many ?? $one . 's'));
}

function log_error(string $message): void
{
    $dir = APP_ROOT . '/storage/logs';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    @file_put_contents($dir . '/app.log', '[' . now_sql() . '] ' . $message . PHP_EOL, FILE_APPEND | LOCK_EX);
}
