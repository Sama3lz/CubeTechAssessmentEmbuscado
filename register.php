<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$eventId = (int) (is_post() ? post_str('event') : get_str('event'));
$event = fetch_event($eventId);
if ($event === null || $event['status'] === 'draft') {
    abort(404, 'We could not find that event.');
}

$joinWaitlist = is_post() ? post_str('waitlist') === '1' : get_str('waitlist') === '1';
$values = ['full_name' => '', 'email' => '', 'mobile' => ''];
$errors = [];

if (is_post()) {
    require_csrf();
    $values = [
        'full_name' => post_str('full_name'),
        'email' => post_str('email'),
        'mobile' => post_str('mobile'),
    ];

    if (rate_blocked('register:' . client_ip(), 20, 600)) {
        $errors['_form'] = 'Too many attempts from this connection. Please wait a few minutes and try again.';
    } else {
        rate_hit('register:' . client_ip(), 600);
        [$clean, $errors] = validate_registration($values);

        if (!$errors) {
            // The server re-checks capacity and duplicates inside a locked transaction.
            $result = register_attendee($eventId, $clean, $joinWaitlist);
            if ($result['ok']) {
                grant_ticket_access($result['code']);
                try {
                    send_ticket_email((int) $result['id']);
                } catch (Throwable $e) {
                    log_error('ticket email failed: ' . $e->getMessage());
                }
                flash('ok', $result['status'] === 'waitlisted'
                    ? 'You are on the waitlist.'
                    : 'You are registered! Show this QR code at the door.');
                redirect(url('ticket.php?code=' . rawurlencode($result['code'])));
            }
            $errors = $result['errors'] ?? ['_form' => 'Could not register you.'];
            if (!empty($result['full'])) {
                $event = fetch_event($eventId) ?? $event; // refresh so the page shows "Full"
            }
        }
    }
    $event = fetch_event($eventId) ?? $event;
}

$state = registration_state($event);
// Waitlist mode only applies while the event is full. If a spot opened up in the meantime,
// the person simply registers for a seat.
$waitlistMode = $state === 'full' && $joinWaitlist;

page_header(($waitlistMode ? 'Join the waitlist' : 'Register') . ' · ' . $event['title']);
?>
<p class="crumbs"><a href="<?= h(url('event.php?id=' . $event['id'])) ?>">&larr; <?= h($event['title']) ?></a></p>

<div class="card form-card">
  <h1><?= $waitlistMode ? 'Join the waitlist' : 'Register' ?></h1>
  <p class="muted"><strong><?= h($event['title']) ?></strong><br>
    <?= h(fmt_date($event['starts_at'])) ?> · <?= h(fmt_time_range($event['starts_at'], $event['ends_at'])) ?> (Cebu time)<br>
    <?= h($event['venue']) ?></p>

  <?php if (isset($errors['_form'])): ?>
    <div class="flash flash-error" role="alert"><span aria-hidden="true">✖</span> <?= h($errors['_form']) ?></div>
  <?php endif; ?>

  <?php if ($state === 'ended' || $state === 'closed'): ?>
    <div class="flash flash-warn"><span aria-hidden="true">⚠</span> <?= $state === 'ended' ? 'This event has ended.' : 'Registration for this event is closed.' ?></div>
    <a class="btn" href="<?= h(url('index.php')) ?>">Back to events</a>
  <?php elseif ($state === 'full' && !$waitlistMode): ?>
    <div class="flash flash-warn"><span aria-hidden="true">⚠</span> This event is full.</div>
    <a class="btn btn-primary btn-block" href="<?= h(url('register.php?event=' . $event['id'] . '&waitlist=1')) ?>">Join the waitlist instead</a>
  <?php else: ?>
    <?php if ($waitlistMode): ?>
      <div class="flash flash-info"><span aria-hidden="true">ℹ</span> This event is full. You will get a waitlist position, not a ticket. If a spot opens and you are promoted, you will be emailed your QR ticket.</div>
    <?php endif; ?>

    <form method="post" action="<?= h(url('register.php')) ?>" novalidate class="form">
      <?= csrf_field() ?>
      <input type="hidden" name="event" value="<?= (int) $event['id'] ?>">
      <input type="hidden" name="waitlist" value="<?= $waitlistMode ? '1' : '0' ?>">

      <div class="field">
        <label for="full_name">Full name</label>
        <input id="full_name" name="full_name" type="text" autocomplete="name" required maxlength="120"
               value="<?= h($values['full_name']) ?>"<?= field_attrs($errors, 'full_name') ?>>
        <?= field_error($errors, 'full_name') ?>
      </div>

      <div class="field">
        <label for="email">Email</label>
        <input id="email" name="email" type="email" inputmode="email" autocomplete="email" required maxlength="190"
               value="<?= h($values['email']) ?>"<?= field_attrs($errors, 'email') ?>>
        <?= field_error($errors, 'email') ?>
      </div>

      <div class="field">
        <label for="mobile">Mobile number</label>
        <input id="mobile" name="mobile" type="tel" inputmode="numeric" autocomplete="tel" required maxlength="20"
               placeholder="09171234567" value="<?= h($values['mobile']) ?>"<?= field_attrs($errors, 'mobile') ?>>
        <p class="hint" id="hint-mobile">Philippine format: 11 digits starting with 09.</p>
        <?= field_error($errors, 'mobile') ?>
      </div>

      <button class="btn btn-primary btn-block" type="submit"><?= $waitlistMode ? 'Join the waitlist' : 'Register' ?></button>
    </form>
  <?php endif; ?>
</div>
<?php page_footer(); ?>
