<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

$staff = require_staff([ROLE_ORGANIZER]);

// Quick status changes: publish / close / reopen.
if (is_post()) {
    require_csrf();
    $id = (int) post_str('id');
    $to = post_str('status');
    $event = fetch_event($id);
    if (!$event || !in_array($to, ['draft', 'published', 'closed'], true)) {
        flash('error', 'Event not found.');
    } elseif ($event['status'] === $to) {
        flash('info', 'Nothing changed.');
    } else {
        q('UPDATE events SET status = ? WHERE id = ?', [$to, $id]);
        audit('event_updated', (int) $staff['id'], $id, $id, 'Status ' . $event['status'] . ' → ' . $to . ' for ' . $event['title']);
        flash('ok', '“' . $event['title'] . '” is now ' . strtolower(status_label($to)) . '.');
    }
    redirect(staff_url('events.php'));
}

$events = fetch_events('1=1', [], 'e.starts_at DESC');

staff_header('Events');
?>
<div class="page-head">
  <h1>Events</h1>
  <a class="btn btn-primary" href="<?= h(staff_url('event_form.php')) ?>">+ New event</a>
</div>

<?php if (!$events): ?>
  <div class="card center"><p>No events yet.</p></div>
<?php else: ?>
<table class="table table-cards">
  <thead><tr><th>Event</th><th>When (Cebu time)</th><th>Venue</th><th class="num">Seats</th><th>Status</th><th><span class="sr">Actions</span></th></tr></thead>
  <tbody>
  <?php foreach ($events as $e): ?>
    <tr>
      <td data-label="Event"><strong><?= h($e['title']) ?></strong><?= $e['has_ended'] ? ' <span class="badge badge-muted">Ended</span>' : '' ?></td>
      <td data-label="When"><?= h(fmt_date($e['starts_at'])) ?><br><small class="muted"><?= h(fmt_time_range($e['starts_at'], $e['ends_at'])) ?></small></td>
      <td data-label="Venue"><?= h($e['venue']) ?></td>
      <td data-label="Seats" class="num"><?= $e['taken'] ?> / <?= $e['capacity'] ?><?= $e['n_waitlisted'] ? '<br><small class="muted">+' . $e['n_waitlisted'] . ' waiting</small>' : '' ?></td>
      <td data-label="Status"><?= status_badge($e['status']) ?></td>
      <td data-label="" class="actions-cell">
        <a class="btn btn-small btn-outline" href="<?= h(staff_url('event_form.php?id=' . $e['id'])) ?>">Edit</a>
        <a class="btn btn-small btn-outline" href="<?= h(staff_url('attendees.php?event_id=' . $e['id'])) ?>">Attendees</a>
        <form method="post" class="inline-form">
          <?= csrf_field() ?>
          <input type="hidden" name="id" value="<?= (int) $e['id'] ?>">
          <?php if ($e['status'] === 'draft'): ?>
            <button class="btn btn-small" name="status" value="published" type="submit">Publish</button>
          <?php elseif ($e['status'] === 'published'): ?>
            <button class="btn btn-small btn-danger" name="status" value="closed" type="submit" data-confirm-btn="Close registration for this event? New people will not be able to register.">Close</button>
          <?php else: ?>
            <button class="btn btn-small" name="status" value="published" type="submit">Reopen</button>
          <?php endif; ?>
        </form>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>
<?php staff_footer(); ?>
