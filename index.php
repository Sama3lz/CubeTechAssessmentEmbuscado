<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

// Only Published events are visible to attendees.
$upcoming = fetch_events("e.status = 'published' AND e.ends_at >= NOW()", [], 'e.starts_at ASC');
$past = array_slice(fetch_events("e.status = 'published' AND e.ends_at < NOW()", [], 'e.starts_at DESC'), 0, 6);

function event_card(array $e): void
{
    $state = registration_state($e);
    $spots = match ($state) {
        'ended' => '<span class="badge badge-muted">Ended</span>',
        'full' => '<span class="badge badge-bad">Full · waitlist open</span>',
        'closed' => '<span class="badge badge-bad">Registration closed</span>',
        default => '<span class="badge ' . ($e['spots_left'] <= 5 ? 'badge-warn' : 'badge-ok') . '">' . h(spots_text($e)) . '</span>',
    };
    echo '<article class="card event-card with-stub' . ($state === 'ended' ? ' is-ended' : '') . '">'
        . date_stub($e['starts_at'])
        . '<div class="event-body">'
        . '<h3><a href="' . h(url('event.php?id=' . $e['id'])) . '">' . h($e['title']) . '</a></h3>'
        . '<ul class="meta">'
        . '<li><span class="sr">Date and time: </span>' . h(fmt_date($e['starts_at'])) . ' · ' . h(fmt_time_range($e['starts_at'], $e['ends_at'])) . '</li>'
        . '<li><span class="sr">Venue: </span>' . h($e['venue']) . '</li>'
        . '</ul>'
        . '<div class="card-foot"><div class="spots">' . $spots . '</div></div>'
        . '</div>'
        . '</article>';
}

page_header('Upcoming events');
?>
<section class="hero">
  <h1>Upcoming events</h1>
  <p>Free to join. Register, get a QR ticket, show it at the door. Times are Cebu time.</p>
</section>

<?php if (!$upcoming): ?>
  <div class="card center"><p>No upcoming events right now. Please check back soon.</p></div>
<?php else: ?>
  <div class="grid-cards">
    <?php foreach ($upcoming as $e) { event_card($e); } ?>
  </div>
<?php endif; ?>

<?php if ($past): ?>
  <h2 class="section-title">Past events</h2>
  <div class="grid-cards">
    <?php foreach ($past as $e) { event_card($e); } ?>
  </div>
<?php endif; ?>
<?php page_footer(); ?>
