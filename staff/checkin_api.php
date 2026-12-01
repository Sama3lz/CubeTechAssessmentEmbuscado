<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

/**
 * JSON endpoint used by the check-in screen (camera scans, typed codes, live counter).
 *   POST {event_id, code}  -> check in; header X-CSRF-Token required
 *   GET  ?counts=1&event_id=  -> live counter
 */
$staff = current_staff();
if ($staff === null) {
    json_response(['result' => 'error', 'message' => 'Your session ended. Sign in again.'], 401);
}

if (is_post()) {
    require_csrf();
    $payload = json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($payload)) {
        $payload = $_POST;
    }
    $eventId = (int) ($payload['event_id'] ?? 0);
    $code = is_string($payload['code'] ?? null) ? trim($payload['code']) : '';

    $event = fetch_event($eventId);
    if ($event === null || $event['status'] === 'draft') {
        json_response(['result' => 'error', 'message' => 'Choose an event first.'], 400);
    }
    if ($code === '' || strlen($code) > 100) {
        json_response(['result' => 'invalid', 'title' => 'Invalid ticket', 'message' => 'Enter or scan a ticket code.'] + checkin_counts($eventId));
    }

    $result = perform_checkin($eventId, $code, $staff);
    json_response($result + checkin_counts($eventId));
}

$eventId = (int) get_str('event_id');
if (fetch_event($eventId) === null) {
    json_response(['result' => 'error', 'message' => 'Event not found.'], 404);
}
json_response(['result' => 'counts'] + checkin_counts($eventId));
