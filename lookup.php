<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$codeInput = '';
$contactInput = '';
$notFound = false;
$blocked = false;

if (is_post()) {
    require_csrf();
    $codeInput = post_str('code');
    $contactInput = post_str('contact');

    // Basic rate limit: only FAILED lookups count toward the limit.
    if (rate_blocked('lookup:' . client_ip(), 10, 600)) {
        $blocked = true;
    } else {
        $code = normalize_ticket_code($codeInput);
        $reg = null;
        if ($code !== null && $contactInput !== '') {
            $email = strtolower($contactInput);
            $mobile = normalize_mobile($contactInput);
            // Needs the code AND a matching email or mobile. Parameterised query.
            $reg = q_one(
                'SELECT id, ticket_code FROM registrations WHERE ticket_code = ? AND (email = ? OR mobile = ?)',
                [$code, $email, preg_match('/^09\d{9}$/', $mobile) ? $mobile : '-']
            );
        }
        if ($reg !== null) {
            grant_ticket_access($reg['ticket_code']);
            redirect(url('ticket.php?code=' . rawurlencode($reg['ticket_code'])));
        }
        rate_hit('lookup:' . client_ip(), 600);
        $notFound = true;
    }
}

page_header('Find my ticket');
?>
<div class="card form-card">
  <h1>Find my ticket</h1>
  <p class="muted">Enter the ticket code from your confirmation and the email or mobile number you registered with. From here you can also cancel your registration.</p>

  <?php if ($blocked): ?>
    <div class="flash flash-error" role="alert"><span aria-hidden="true">✖</span> Too many tries. Please wait about 10 minutes and try again.</div>
  <?php elseif ($notFound): ?>
    <div class="flash flash-error" role="alert"><span aria-hidden="true">✖</span> <strong>Ticket not found.</strong> Check the code and the email or mobile number, then try again.</div>
  <?php endif; ?>

  <form method="post" action="<?= h(url('lookup.php')) ?>" class="form" novalidate>
    <?= csrf_field() ?>
    <div class="field">
      <label for="code">Ticket code</label>
      <input id="code" name="code" type="text" autocomplete="off" autocapitalize="characters" spellcheck="false"
             class="mono" placeholder="CDM-7K3P-9QX2-M4TH" required maxlength="40" value="<?= h($codeInput) ?>">
    </div>
    <div class="field">
      <label for="contact">Email or mobile number</label>
      <input id="contact" name="contact" type="text" autocomplete="email" autocapitalize="none" required maxlength="190"
             placeholder="you@example.com or 09171234567" value="<?= h($contactInput) ?>">
    </div>
    <button class="btn btn-primary btn-block" type="submit">Find my ticket</button>
  </form>
</div>
<?php page_footer(); ?>
