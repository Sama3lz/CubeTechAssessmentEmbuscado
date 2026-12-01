<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

/**
 * Staff actions on a registration: cancel, promote the waitlist, undo a check-in.
 * Roles are checked on the server: door staff may only undo a check-in.
 */
if (!is_post()) {
    redirect(staff_url('attendees.php'));
}
$staff = require_staff();
require_csrf();

$action = post_str('action');
$eventId = (int) post_str('event_id');
$regId = (int) post_str('reg_id');

$back = staff_url('attendees.php?' . http_build_query(array_filter([
    'event_id' => $eventId ?: null,
    'q' => post_str('q') ?: null,
    'status' => post_str('status') ?: null,
])));

switch ($action) {
    case 'undo':
        $res = undo_checkin($regId, (int) $staff['id']);
        flash($res['ok'] ? 'ok' : 'error', $res['message']);
        break;

    case 'cancel':
        if (!is_organizer($staff)) {
            http_response_code(403);
            exit('Only organizers can cancel registrations.');
        }
        $res = cancel_registration($regId, (int) $staff['id']);
        flash($res['ok'] ? 'ok' : 'error', $res['message']);
        break;

    case 'promote':
        if (!is_organizer($staff)) {
            http_response_code(403);
            exit('Only organizers can promote people from the waitlist.');
        }
        $res = promote_next($eventId, (int) $staff['id']);
        flash($res['ok'] ? 'ok' : 'error', $res['message']);
        break;

    default:
        flash('error', 'Unknown action.');
}
redirect($back);
