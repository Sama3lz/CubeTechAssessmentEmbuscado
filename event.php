<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$event = fetch_event((int) get_str('id'));
// Draft events do not exist as far as attendees are concerned.
if ($event === null || $event['status'] === 'draft') {
    abort(404, 'We could not find that event.');
}

$state = registration_state($event);
$regUrl = url('register.php?event=' . $event['id']);

page_header($event['title']);
?>
<p class="crumbs"><a href="<?= h(url('index.php')) ?>">&larr; All events</a></p>

<article class="card event-detail">
  <div class="detail-top">
  <?= date_stub($event['starts_at']) ?>
  <div class="detail-head">
    <h1><?= h($event['title']) ?></h1>
    <div class="spots">
      <?php if ($state === 'ended'): ?>
        <span class="badge badge-muted">Ended</span>
      <?php elseif ($state === 'closed'): ?>
        <span class="badge badge-bad">Registration closed</span>
      <?php elseif ($state === 'full'): ?>
        <span class="badge badge-bad">Full</span>
      <?php else: ?>
        <span class="badge <?= $event['spots_left'] <= 5 ? 'badge-warn' : 'badge-ok' ?>"><?= h(spots_text($event)) ?></span>
      <?php endif; ?>
    </div>
  </div>
  </div>

  <dl class="facts">
    <div><dt>Date</dt><dd><?= h(fmt_date($event['starts_at'])) ?></dd></div>
    <div><dt>Time</dt><dd><?= h(fmt_time_range($event['starts_at'], $event['ends_at'])) ?> <small>(Cebu time)</small></dd></div>
    <div><dt>Venue</dt><dd><?= h($event['venue']) ?></dd></div>
    <div><dt>Spots</dt><dd><?= h($event['taken'] . ' of ' . $event['capacity'] . ' taken') ?><?= $event['n_waitlisted'] > 0 && $state === 'full' ? ' · ' . h(plural($event['n_waitlisted'], 'person') . ' on the waitlist') : '' ?></dd></div>
  </dl>

  <h2>About this event</h2>
  <p class="prose"><?= nl2br(h($event['description'])) ?></p>

  <div class="cta">
    <?php if ($state === 'open'): ?>
      <a class="btn btn-primary btn-block" href="<?= h($regUrl) ?>">Register</a>
    <?php elseif ($state === 'full'): ?>
      <button class="btn btn-primary btn-block" type="button" disabled aria-disabled="true">Register — event is full</button>
      <a class="btn btn-block btn-outline" href="<?= h($regUrl . '&waitlist=1') ?>">Join the waitlist</a>
      <p class="hint">Waitlisted people get a ticket only if a spot opens up and the organizers confirm them.</p>
    <?php elseif ($state === 'closed'): ?>
      <button class="btn btn-block" type="button" disabled aria-disabled="true">Registration closed</button>
    <?php else: ?>
      <button class="btn btn-block" type="button" disabled aria-disabled="true">This event has ended</button>
    <?php endif; ?>
    <a class="btn btn-block btn-ghost" href="<?= h(url('lookup.php')) ?>">Already registered? Find my ticket</a>
  </div>
</article>
<?php page_footer(); ?>
