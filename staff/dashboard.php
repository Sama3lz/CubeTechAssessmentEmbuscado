<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

$staff = require_staff([ROLE_ORGANIZER]);

$upcoming = fetch_events('e.ends_at >= NOW()', [], 'e.starts_at ASC');
$recent = array_slice(fetch_events('e.ends_at < NOW()', [], 'e.starts_at DESC'), 0, 5);

/**
 * "Confirmed" here = everyone holding a seat (status Confirmed + Checked in),
 * the same number that counts toward capacity.
 * "No-shows" = still Confirmed (never checked in), shown only after the event has started.
 */
function dashboard_rows(array $events, bool $isPast = false): void
{
    foreach ($events as $e) {
        $noShows = ($e['has_started'] || $isPast) ? (string) $e['n_confirmed'] : '—';
        echo '<tr>'
            . '<td data-label="Event"><strong><a href="' . h(staff_url('attendees.php?event_id=' . $e['id'])) . '">' . h($e['title']) . '</a></strong>'
            . '<br><small class="muted">' . h(fmt_date($e['starts_at']) . ' · ' . fmt_time($e['starts_at'])) . '</small></td>'
            . '<td data-label="Status">' . status_badge($e['status']) . '</td>'
            . '<td data-label="Capacity" class="num">' . $e['capacity'] . '</td>'
            . '<td data-label="Confirmed*" class="num">' . $e['taken'] . '</td>'
            . '<td data-label="Waitlisted" class="num">' . $e['n_waitlisted'] . '</td>'
            . '<td data-label="Cancelled" class="num">' . $e['n_cancelled'] . '</td>'
            . '<td data-label="Checked in" class="num">' . $e['n_checked_in'] . '</td>'
            . '<td data-label="No-shows" class="num">' . $noShows . '</td>'
            . '<td data-label="" class="actions-cell">'
            . '<a class="btn btn-small btn-outline" href="' . h(staff_url('attendees.php?event_id=' . $e['id'])) . '">Attendees</a> '
            . '<a class="btn btn-small btn-outline" href="' . h(staff_url('checkin.php?event_id=' . $e['id'])) . '">Check-in</a>'
            . '</td></tr>';
    }
}

$totals = ['taken' => 0, 'n_waitlisted' => 0, 'n_checked_in' => 0];
foreach ($upcoming as $e) {
    foreach ($totals as $k => $_) {
        $totals[$k] += $e[$k];
    }
}

staff_header('Dashboard');
?>
<div class="page-head">
  <h1>Dashboard</h1>
  <a class="btn btn-primary" href="<?= h(staff_url('event_form.php')) ?>">+ New event</a>
</div>

<div class="stat-row">
  <div class="stat"><span class="stat-num"><?= count($upcoming) ?></span><span class="stat-label">Upcoming events</span></div>
  <div class="stat"><span class="stat-num"><?= $totals['taken'] ?></span><span class="stat-label">Confirmed guests</span></div>
  <div class="stat"><span class="stat-num"><?= $totals['n_waitlisted'] ?></span><span class="stat-label">On waitlists</span></div>
  <div class="stat"><span class="stat-num"><?= $totals['n_checked_in'] ?></span><span class="stat-label">Checked in</span></div>
</div>

<h2 class="section-title">Upcoming events</h2>
<?php if (!$upcoming): ?>
  <div class="card center"><p>No upcoming events. <a href="<?= h(staff_url('event_form.php')) ?>">Create one</a>.</p></div>
<?php else: ?>
  <table class="table table-cards">
    <thead><tr><th>Event</th><th>Status</th><th class="num">Capacity</th><th class="num">Confirmed*</th><th class="num">Waitlisted</th><th class="num">Cancelled</th><th class="num">Checked in</th><th class="num">No-shows</th><th><span class="sr">Actions</span></th></tr></thead>
    <tbody><?php dashboard_rows($upcoming); ?></tbody>
  </table>
  <p class="hint">*Confirmed includes people already checked in (it is the number that counts toward capacity). No-shows are confirmed guests who have not checked in; they appear once the event has started.</p>
<?php endif; ?>

<?php if ($recent): ?>
  <h2 class="section-title">Recently ended</h2>
  <table class="table table-cards">
    <thead><tr><th>Event</th><th>Status</th><th class="num">Capacity</th><th class="num">Confirmed*</th><th class="num">Waitlisted</th><th class="num">Cancelled</th><th class="num">Checked in</th><th class="num">No-shows</th><th><span class="sr">Actions</span></th></tr></thead>
    <tbody><?php dashboard_rows($recent, true); ?></tbody>
  </table>
<?php endif; ?>
<?php staff_footer(); ?>
