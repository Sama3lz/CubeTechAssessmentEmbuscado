<?php
/**
 * Staff authentication. Every staff page calls require_staff() on the SERVER,
 * so typing a URL while signed out (or as the wrong role) never works.
 */
declare(strict_types=1);

const ROLE_ORGANIZER = 'organizer';
const ROLE_DOOR = 'door';

const SESSION_IDLE_SECONDS = 8 * 3600;

/** The signed-in, active staff member or null. Re-read from the DB on each request. */
function current_staff(): ?array
{
    static $loaded = false;
    static $staff = null;
    if ($loaded) {
        return $staff;
    }
    $loaded = true;

    if (empty($_SESSION['staff_id'])) {
        return null;
    }
    if (time() - (int) ($_SESSION['staff_seen'] ?? 0) > SESSION_IDLE_SECONDS) {
        unset($_SESSION['staff_id'], $_SESSION['staff_seen']);
        return null;
    }
    $staff = q_one('SELECT id, name, username, role FROM staff_users WHERE id = ? AND is_active = 1', [(int) $_SESSION['staff_id']]);
    if ($staff === null) {
        unset($_SESSION['staff_id'], $_SESSION['staff_seen']);
        return null;
    }
    $_SESSION['staff_seen'] = time();
    return $staff;
}

/**
 * Gate for staff pages. $roles = allowed roles (empty = any staff).
 * Signed out -> sign-in page. Wrong role -> 403.
 */
function require_staff(array $roles = []): array
{
    $staff = current_staff();
    if ($staff === null) {
        $next = $_SERVER['REQUEST_URI'] ?? '';
        flash('error', 'Please sign in to continue.');
        redirect(staff_url('login.php') . ($next !== '' ? '?next=' . rawurlencode($next) : ''));
    }
    if ($roles && !in_array($staff['role'], $roles, true)) {
        http_response_code(403);
        if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
            json_response(['result' => 'error', 'message' => 'You do not have permission to do that.'], 403);
        }
        staff_header('Not allowed');
        echo '<div class="card narrow center"><h1>403</h1><p>Your role (' . h(role_label($staff['role'])) . ') cannot open this page.</p>'
            . '<p><a class="btn" href="' . h(staff_home($staff)) . '">Go to my home</a></p></div>';
        staff_footer();
        exit;
    }
    return $staff;
}

function is_organizer(?array $staff): bool
{
    return $staff !== null && $staff['role'] === ROLE_ORGANIZER;
}

function role_label(string $role): string
{
    return $role === ROLE_ORGANIZER ? 'Organizer' : 'Door staff';
}

function staff_home(array $staff): string
{
    return $staff['role'] === ROLE_ORGANIZER ? staff_url('dashboard.php') : staff_url('checkin.php');
}

/** Returns the staff row on success, null otherwise (constant-ish time for unknown users). */
function attempt_login(string $username, string $password): ?array
{
    $row = q_one('SELECT * FROM staff_users WHERE username = ? AND is_active = 1', [$username]);
    // Always run a hash check so unknown usernames take about as long as wrong passwords.
    $hash = $row['password_hash'] ?? password_hash('not-a-real-account', PASSWORD_DEFAULT);
    $ok = password_verify($password, $hash);
    if (!$row || !$ok) {
        return null;
    }
    if (password_needs_rehash($row['password_hash'], PASSWORD_DEFAULT)) {
        q('UPDATE staff_users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $row['id']]);
    }
    session_regenerate_id(true);
    $_SESSION['staff_id'] = (int) $row['id'];
    $_SESSION['staff_seen'] = time();
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $row;
}

function staff_logout(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 3600, $p['path'], $p['domain'], (bool) $p['secure'], (bool) $p['httponly']);
    }
    session_destroy();
}

/** Remember that this browser proved it owns a ticket (code + email, or a signed email link). */
function grant_ticket_access(string $code): void
{
    $_SESSION['tickets'][$code] = time();
}

function has_ticket_access(string $code): bool
{
    return isset($_SESSION['tickets'][$code]);
}
