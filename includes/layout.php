<?php
/**
 * Page chrome for the public site and the staff area.
 * Mobile-first: everything below is designed for a phone screen first.
 */
declare(strict_types=1);

function render_flashes(): void
{
    foreach (take_flash() as $f) {
        $type = in_array($f['type'], ['ok', 'error', 'warn', 'info'], true) ? $f['type'] : 'info';
        $icon = ['ok' => '✔', 'error' => '✖', 'warn' => '⚠', 'info' => 'ℹ'][$type];
        echo '<div class="flash flash-' . $type . '" role="status"><span aria-hidden="true">' . $icon . '</span> ' . h($f['message']) . '</div>';
    }
}

function head_open(string $title): void
{
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">'
        . '<meta name="theme-color" content="#0b6e62">'
        . '<title>' . h($title) . ' · ' . h(APP_NAME) . '</title>'
        . '<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns=%27http://www.w3.org/2000/svg%27 viewBox=%270 0 32 32%27%3E%3Crect width=%2732%27 height=%2732%27 rx=%277%27 fill=%27%230b6e62%27/%3E%3Cpath d=%27M5 9h22v14H5z%27 fill=%27%23fff%27/%3E%3Cpath d=%27M16 9v14%27 stroke=%27%230b6e62%27 stroke-width=%272%27 stroke-dasharray=%272 2%27/%3E%3C/svg%3E">'
        . '<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>'
        . '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:wght@500..800&amp;family=Hanken+Grotesk:wght@400..700&amp;display=swap">'
        . '<link rel="stylesheet" href="' . h(url('assets/css/style.css')) . '?v=' . (int) @filemtime(APP_ROOT . '/assets/css/style.css') . '">'
        . '</head><body>';
}

/** Attendee-facing header. */
function page_header(string $title): void
{
    head_open($title);
    $current = basename($_SERVER['SCRIPT_NAME'] ?? '');
    $nav = ['index.php' => 'Events', 'lookup.php' => 'Find my ticket'];
    echo '<a class="skip" href="#main">Skip to content</a><header class="topbar"><div class="wrap topbar-inner">'
        . '<a class="brand" href="' . h(url('index.php')) . '"><span class="logo" aria-hidden="true"><svg viewBox="0 0 24 24" width="20" height="20" focusable="false"><path d="M5 5.5h14A1.5 1.5 0 0 1 20.5 7v2.5a2.5 2.5 0 0 0 0 5V17a1.5 1.5 0 0 1-1.5 1.5H5A1.5 1.5 0 0 1 3.5 17v-2.5a2.5 2.5 0 0 0 0-5V7A1.5 1.5 0 0 1 5 5.5z" fill="#fff"/><path d="M14.5 8v8" stroke="#0b6e62" stroke-width="1.5" stroke-dasharray="1.5 1.5"/></svg></span>' . h(APP_NAME) . '</a><nav class="nav" aria-label="Main">';
    foreach ($nav as $file => $label) {
        echo '<a href="' . h(url($file)) . '"' . ($current === $file ? ' class="active" aria-current="page"' : '') . '>' . h($label) . '</a>';
    }
    echo '<a href="' . h(staff_url('login.php')) . '" class="nav-staff">Staff</a></nav></div></header>'
        . '<main id="main" class="wrap main">';
    render_flashes();
}

function page_footer(): void
{
    echo '</main><footer class="footer"><div class="wrap">'
        . '<span>' . h(APP_NAME) . ' · Free events · All times in Cebu time (Asia/Manila, UTC+8)</span></div></footer>'
        . '<script src="' . h(url('assets/js/app.js')) . '" defer></script></body></html>';
}

/** Staff-facing header with role-aware navigation. */
function staff_header(string $title): void
{
    $staff = current_staff();
    head_open($title);
    $current = basename($_SERVER['SCRIPT_NAME'] ?? '');
    $links = [];
    if ($staff) {
        if (is_organizer($staff)) {
            $links = [
                'dashboard.php' => 'Dashboard',
                'events.php' => 'Events',
                'attendees.php' => 'Attendees',
                'checkin.php' => 'Check-in',
                'staff_users.php' => 'Staff',
                'audit.php' => 'Audit log',
            ];
        } else {
            $links = ['checkin.php' => 'Check-in', 'attendees.php' => 'Attendees'];
        }
    }
    echo '<a class="skip" href="#main">Skip to content</a><header class="topbar topbar-staff"><div class="wrap topbar-inner">'
        . '<a class="brand" href="' . h($staff ? staff_home($staff) : staff_url('login.php')) . '"><span class="logo" aria-hidden="true"><svg viewBox="0 0 24 24" width="20" height="20" focusable="false"><path d="M5 5.5h14A1.5 1.5 0 0 1 20.5 7v2.5a2.5 2.5 0 0 0 0 5V17a1.5 1.5 0 0 1-1.5 1.5H5A1.5 1.5 0 0 1 3.5 17v-2.5a2.5 2.5 0 0 0 0-5V7A1.5 1.5 0 0 1 5 5.5z" fill="#fff"/><path d="M14.5 8v8" stroke="#0b6e62" stroke-width="1.5" stroke-dasharray="1.5 1.5"/></svg></span>' . h(APP_NAME) . ' <small>Staff</small></a>';
    if ($staff) {
        echo '<nav class="nav" aria-label="Staff">';
        foreach ($links as $file => $label) {
            $active = $current === $file || ($file === 'events.php' && $current === 'event_form.php');
            echo '<a href="' . h(staff_url($file)) . '"' . ($active ? ' class="active" aria-current="page"' : '') . '>' . h($label) . '</a>';
        }
        echo '</nav><form method="post" action="' . h(staff_url('logout.php')) . '" class="userbox">' . csrf_field()
            . '<span class="who">' . h($staff['name']) . ' <em>' . h(role_label($staff['role'])) . '</em></span>'
            . '<button class="btn btn-small btn-ghost" type="submit">Sign out</button></form>';
    }
    echo '</div></header><main id="main" class="wrap main">';
    render_flashes();
}

function staff_footer(string $extraScripts = ''): void
{
    echo '</main><footer class="footer"><div class="wrap"><span>' . h(APP_NAME) . ' staff area · Cebu time (UTC+8)</span> · '
        . '<a href="' . h(url('index.php')) . '">Public site</a></div></footer>'
        . '<script src="' . h(url('assets/js/app.js')) . '" defer></script>' . $extraScripts . '</body></html>';
}

/** The date column of a ticket-stub listing: day numeral over the month. */
function date_stub(?string $dt): string
{
    $t = ts($dt);
    if (!$t) {
        return '';
    }
    return '<div class="stub-date" aria-hidden="true"><span class="stub-day">' . date('j', $t)
        . '</span><span class="stub-month">' . date('M', $t) . '</span></div>';
}

/** Inline error text for a form field. */
function field_error(array $errors, string $key): string
{
    return isset($errors[$key]) ? '<p class="field-error" id="err-' . h($key) . '" role="alert">' . h($errors[$key]) . '</p>' : '';
}

/** aria + css attributes for an invalid input. */
function field_attrs(array $errors, string $key): string
{
    return isset($errors[$key]) ? ' class="invalid" aria-invalid="true" aria-describedby="err-' . h($key) . '"' : '';
}
