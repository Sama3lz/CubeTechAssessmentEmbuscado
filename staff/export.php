<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

$staff = require_staff([ROLE_ORGANIZER]);

$event = fetch_event((int) get_str('event_id'));
if ($event === null) {
    abort(404, 'Event not found.');
}

$rows = q_all(
    "SELECT r.*, s.name AS checked_by_name
     FROM registrations r LEFT JOIN staff_users s ON s.id = r.checked_in_by
     WHERE r.event_id = ?
     ORDER BY r.registered_at ASC, r.id ASC",
    [$event['id']]
);

/** Stop spreadsheet formula injection: a cell that starts with = + - @ is treated as text. */
function csv_safe(string $v): string
{
    return $v !== '' && strpbrk($v[0], "=+-@\t\r") !== false ? "'" . $v : $v;
}

audit('attendees_exported', (int) $staff['id'], (int) $event['id'], (int) $event['id'], 'Exported ' . count($rows) . ' rows to CSV');

$slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($event['title'])), '-');
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="attendees-' . $slug . '-' . date('Ymd') . '.csv"');
header('Cache-Control: no-store');

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel reads accents/Ñ correctly
fputcsv($out, ['Name', 'Email', 'Mobile', 'Ticket code', 'Status', 'Registered at', 'Checked in at', 'Checked in by', 'Waitlist position']);

$waitPos = [];
foreach (q_all("SELECT id FROM registrations WHERE event_id = ? AND status = 'waitlisted' ORDER BY id", [$event['id']]) as $i => $w) {
    $waitPos[(int) $w['id']] = $i + 1;
}

foreach ($rows as $r) {
    fputcsv($out, [
        csv_safe($r['full_name']),
        csv_safe($r['email']),
        '="' . preg_replace('/\D/', '', $r['mobile']) . '"',   // keeps the leading 0 in Excel
        $r['ticket_code'],
        status_label($r['status']),
        $r['registered_at'],
        $r['checked_in_at'] ?? '',
        csv_safe((string) $r['checked_by_name']),
        $waitPos[(int) $r['id']] ?? '',
    ]);
}
fclose($out);
exit;
