<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

/**
 * A ticket page opens only for someone who proved ownership:
 *  - they just registered in this browser, or
 *  - they used "Find my ticket" (code + email/mobile), or
 *  - they followed the signed link from their confirmation email.
 * Everyone else is sent to the lookup page, whether the code exists or not.
 */
$code = normalize_ticket_code(is_post() ? post_str('code') : get_str('code'));
$reg = $code !== null ? find_registration_by_code($code) : null;

if ($reg !== null && !has_ticket_access($code)) {
    $sig = get_str('sig');
    if ($sig !== '' && hash_equals(ticket_sig($code), $sig)) {
        grant_ticket_access($code);
    }
}
if ($reg === null || !has_ticket_access($code)) {
    flash('warn', 'To open a ticket, enter your ticket code and the email or mobile number you registered with.');
    redirect(url('lookup.php'));
}

if (is_post()) {
    require_csrf();
    if (post_str('action') === 'cancel') {
        $res = cancel_registration((int) $reg['id'], null);
        flash($res['ok'] ? 'ok' : 'error', $res['ok'] ? 'Your registration was cancelled and your spot was released.' : $res['message']);
    }
    redirect(url('ticket.php?code=' . rawurlencode($code)));
}

$status = $reg['status'];
$hasQr = in_array($status, ['confirmed', 'checked_in'], true);
$ended = strtotime($reg['ends_at']) < time();
$canCancel = in_array($status, ['confirmed', 'waitlisted'], true) && !$ended;

page_header('Your ticket');
?>
<div class="ticket-wrap">
  <div class="card ticket status-<?= h($status) ?>">
    <div class="ticket-banner">
      <?php if ($status === 'confirmed'): ?>
        <span aria-hidden="true">✔</span> Confirmed — show this QR at the door
      <?php elseif ($status === 'checked_in'): ?>
        <span aria-hidden="true">✔</span> Checked in at <?= h(fmt_time($reg['checked_in_at'])) ?>
      <?php elseif ($status === 'waitlisted'): ?>
        <span aria-hidden="true">⏳</span> You are #<?= (int) waitlist_position($reg) ?> on the waitlist
      <?php else: ?>
        <span aria-hidden="true">✖</span> Cancelled
      <?php endif; ?>
    </div>

    <div class="ticket-body">
      <h1><?= h($reg['event_title']) ?></h1>
      <p class="ticket-name"><?= h($reg['full_name']) ?></p>

      <?php if ($hasQr): ?>
        <div class="qr-panel">
          <div id="qr" class="qr-box" data-qr="<?= h($reg['ticket_code']) ?>" role="img"
               aria-label="QR code for ticket <?= h($reg['ticket_code']) ?>"></div>
          <noscript><p class="hint">Turn on JavaScript to see your QR code. You can also read your ticket code to the door staff.</p></noscript>
          <p class="qr-fallback hint" id="qr-fallback" hidden>The QR image could not load. Show the ticket code below to the door staff instead.</p>
        </div>
      <?php endif; ?>

      <p class="code-label"><?= $hasQr ? 'Ticket code' : 'Reference code' ?></p>
      <p class="code" translate="no"><?= h($reg['ticket_code']) ?></p>

      <dl class="facts facts-compact">
        <div><dt>Date</dt><dd><?= h(fmt_date($reg['starts_at'])) ?></dd></div>
        <div><dt>Time</dt><dd><?= h(fmt_time_range($reg['starts_at'], $reg['ends_at'])) ?> <small>(Cebu time)</small></dd></div>
        <div><dt>Venue</dt><dd><?= h($reg['venue']) ?></dd></div>
        <div><dt>Attendee</dt><dd><?= h($reg['full_name']) ?></dd></div>
      </dl>

      <?php if ($status === 'waitlisted'): ?>
        <div class="flash flash-warn"><span aria-hidden="true">⚠</span> This is <strong>not</strong> a working ticket yet. If a spot opens, the organizers will confirm you and email you. Come back to this page to see your status.</div>
      <?php elseif ($status === 'cancelled'): ?>
        <div class="flash flash-error"><span aria-hidden="true">✖</span> This ticket was cancelled and will not work at the door.</div>
      <?php endif; ?>
    </div>

    <div class="ticket-actions">
      <?php if ($hasQr): ?>
        <button type="button" class="btn btn-outline btn-block" data-print>Print / save</button>
      <?php endif; ?>
      <?php if ($canCancel): ?>
        <form method="post" action="<?= h(url('ticket.php')) ?>" data-confirm="<?= $status === 'waitlisted' ? 'Leave the waitlist?' : 'Cancel your registration? This frees your spot and your QR code will stop working.' ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="code" value="<?= h($reg['ticket_code']) ?>">
          <input type="hidden" name="action" value="cancel">
          <button type="submit" class="btn btn-danger btn-block"><?= $status === 'waitlisted' ? 'Leave the waitlist' : 'Cancel my registration' ?></button>
        </form>
      <?php elseif ($status === 'checked_in'): ?>
        <p class="hint center">Checked-in registrations cannot be cancelled.</p>
      <?php endif; ?>
    </div>
  </div>
  <p class="center hint"><a href="<?= h(url('lookup.php')) ?>">Find a different ticket</a> · <a href="<?= h(url('index.php')) ?>">Browse events</a></p>
</div>
<?php page_footer(); ?>
