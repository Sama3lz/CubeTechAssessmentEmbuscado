<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

$staff = require_staff(); // organizers and door staff (door staff get a read-only list + undo check-in)
$organizer = is_organizer($staff);

$allEvents = fetch_events($organizer ? '1=1' : "e.status <> 'draft'", [], 'e.starts_at DESC');
if (!$allEvents) {
    staff_header('Attendees');
    echo '<div class="card center"><p>There are no events yet.</p></div>';
    staff_footer();
    exit;
}

// Pick the event: ?event_id=, otherwise today's / next upcoming / most recent.
$event = null;
$wanted = (int) get_str('event_id');
foreach ($allEvents as $e) {
    if ($e['id'] === $wanted) {
        $event = $e;
    }
}
if ($event === null) {
    $pick = null;
    foreach (array_reverse($allEvents) as $e) {      // earliest first
        if (!$e['has_ended']) {
            $pick = $e;
            break;
        }
    }
    $event = $pick ?? $allEvents[0];
}
$eventId = (int) $event['id'];

$q = get_str('q');
$filter = get_str('status');
$validFilters = ['confirmed', 'checked_in', 'waitlisted', 'cancelled'];

$where = 'r.event_id = ?';
$params = [$eventId];
if ($q !== '') {
    $like = '%' . addcslashes($q, '\\%_') . '%';
    $where .= ' AND (r.full_name LIKE ? OR r.ticket_code LIKE ? OR r.email LIKE ? OR r.mobile LIKE ?)';
    array_push($params, $like, $like, $like, $like);
}
if (in_array($filter, $validFilters, true)) {
    $where .= ' AND r.status = ?';
    $params[] = $filter;
}

$rows = q_all(
    "SELECT r.*, s.name AS checked_by_name, u.name AS undone_by_name
     FROM registrations r
     LEFT JOIN staff_users s ON s.id = r.checked_in_by
     LEFT JOIN staff_users u ON u.id = r.checkin_undone_by
     WHERE $where
     ORDER BY r.registered_at ASC, r.id ASC",
    $params
);

// Waitlist positions (1 = next in line).
$positions = [];
$waitIds = array_column(q_all("SELECT id FROM registrations WHERE event_id = ? AND status = 'waitlisted' ORDER BY id ASC", [$eventId]), 'id');
foreach ($waitIds as $i => $wid) {
    $positions[(int) $wid] = $i + 1;
}
$nextWaiting = $waitIds ? q_one('SELECT full_name FROM registrations WHERE id = ?', [$waitIds[0]]) : null;

$registered = $event['taken'];

staff_header('Attendees · ' . $event['title']);
?>
<div class="page-head">
  <h1>Attendees</h1>
  <?php if ($organizer): ?>
    <a class="btn btn-outline" href="<?= h(staff_url('export.php?event_id=' . $eventId)) ?>">Export CSV</a>
  <?php endif; ?>
</div>

<form method="get" class="toolbar" role="search">
  <div class="field grow">
    <label for="event_id">Event</label>
    <select id="event_id" name="event_id" data-autosubmit>
      <?php foreach ($allEvents as $e): ?>
        <option value="<?= (int) $e['id'] ?>"<?= $e['id'] === $eventId ? ' selected' : '' ?>><?= h($e['title'] . ' — ' . fmt_date($e['starts_at'])) ?><?= $e['status'] !== 'published' ? ' [' . h(status_label($e['status'])) . ']' : '' ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="field grow">
    <label for="q">Search name, ticket code, email or mobile</label>
    <input id="q" name="q" type="search" value="<?= h($q) ?>" placeholder="e.g. Juan or CDM-7K3P">
  </div>
  <div class="field">
    <label for="status">Show</label>
    <select id="status" name="status" data-autosubmit>
      <option value="">All</option>
      <?php foreach ($validFilters as $f): ?>
        <option value="<?= h($f) ?>"<?= $filter === $f ? ' selected' : '' ?>><?= h(status_label($f)) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="field"><button class="btn btn-primary" type="submit">Search</button></div>
</form>

<div class="stat-row">
  <div class="stat"><span class="stat-num"><?= $registered ?> / <?= $event['capacity'] ?></span><span class="stat-label">Registered / capacity</span></div>
  <div class="stat"><span class="stat-num"><?= $event['n_checked_in'] ?> / <?= $registered ?></span><span class="stat-label">Checked in / registered</span></div>
  <div class="stat"><span class="stat-num"><?= $event['n_waitlisted'] ?></span><span class="stat-label">Waitlisted</span></div>
  <div class="stat"><span class="stat-num"><?= $event['n_cancelled'] ?></span><span class="stat-label">Cancelled</span></div>
</div>

<?php if ($organizer && $nextWaiting): ?>
  <div class="card promote-box">
    <div>
      <strong>Waitlist:</strong> next in line is <strong><?= h($nextWaiting['full_name']) ?></strong>
      (<?= h(plural(count($waitIds), 'person', 'people')) ?> waiting).
      <?php if ($event['is_full']): ?><br><small class="muted">No free spot right now — cancel a registration or raise the capacity, then promote.</small><?php endif; ?>
    </div>
    <form method="post" action="<?= h(staff_url('registration_action.php')) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="promote">
      <input type="hidden" name="event_id" value="<?= $eventId ?>">
      <button class="btn btn-primary" type="submit"<?= $event['is_full'] ? ' disabled' : '' ?>>Promote first on waitlist</button>
    </form>
  </div>
<?php endif; ?>

<?php if (!$rows): ?>
  <div class="card center"><p><?= ($q !== '' || $filter !== '') ? 'No registrations match your search.' : 'No registrations yet.' ?></p></div>
<?php else: ?>
<table class="table table-cards">
  <thead><tr><th>Name</th><th>Email</th><th>Mobile</th><th>Ticket code</th><th>Registered at</th><th>Status</th><th><span class="sr">Actions</span></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td data-label="Name"><strong><?= h($r['full_name']) ?></strong></td>
      <td data-label="Email" class="break"><?= h($r['email']) ?></td>
      <td data-label="Mobile"><?= h($r['mobile']) ?></td>
      <td data-label="Ticket code"><code><?= h($r['ticket_code']) ?></code></td>
      <td data-label="Registered at"><?= h(fmt_datetime($r['registered_at'])) ?></td>
      <td data-label="Status">
        <?= status_badge($r['status']) ?>
        <?php if ($r['status'] === 'waitlisted'): ?><br><small>#<?= (int) ($positions[(int) $r['id']] ?? 0) ?> in line</small><?php endif; ?>
        <?php if ($r['status'] === 'checked_in'): ?><br><small><?= h(fmt_time($r['checked_in_at'])) ?><?= $r['checked_by_name'] ? ' by ' . h($r['checked_by_name']) : '' ?></small><?php endif; ?>
        <?php if ($r['checkin_undone_at'] && $r['status'] === 'confirmed'): ?><br><small class="muted">check-in undone by <?= h((string) $r['undone_by_name']) ?>, <?= h(fmt_time($r['checkin_undone_at'])) ?></small><?php endif; ?>
        <?php if ($r['status'] === 'cancelled'): ?><br><small class="muted"><?= $r['cancelled_by'] ? 'by staff' : 'by attendee' ?></small><?php endif; ?>
      </td>
      <td data-label="" class="actions-cell">
        <?php if ($r['status'] === 'checked_in'): ?>
          <form method="post" action="<?= h(staff_url('registration_action.php')) ?>" data-confirm="Undo the check-in for <?= h($r['full_name']) ?>?" class="inline-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="undo">
            <input type="hidden" name="reg_id" value="<?= (int) $r['id'] ?>">
            <input type="hidden" name="event_id" value="<?= $eventId ?>">
            <input type="hidden" name="q" value="<?= h($q) ?>"><input type="hidden" name="status" value="<?= h($filter) ?>">
            <button class="btn btn-small btn-outline" type="submit">Undo check-in</button>
          </form>
        <?php elseif ($organizer && in_array($r['status'], ['confirmed', 'waitlisted'], true)): ?>
          <form method="post" action="<?= h(staff_url('registration_action.php')) ?>" data-confirm="Cancel the registration for <?= h($r['full_name']) ?>?" class="inline-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="cancel">
            <input type="hidden" name="reg_id" value="<?= (int) $r['id'] ?>">
            <input type="hidden" name="event_id" value="<?= $eventId ?>">
            <input type="hidden" name="q" value="<?= h($q) ?>"><input type="hidden" name="status" value="<?= h($filter) ?>">
            <button class="btn btn-small btn-danger" type="submit">Cancel</button>
          </form>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<p class="hint">Showing <?= count($rows) ?> row<?= count($rows) === 1 ? '' : 's' ?>.</p>
<?php endif; ?>
<?php staff_footer(); ?>
