<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

if (($me = current_staff()) !== null) {
    redirect(staff_home($me));
}

$username = '';
$error = '';

if (is_post()) {
    require_csrf();
    $username = post_str('username');
    $password = (string) ($_POST['password'] ?? '');
    $ipKey = 'login_ip:' . client_ip();
    $userKey = 'login_user:' . strtolower($username);

    if (rate_blocked($ipKey, 10, 600) || rate_blocked($userKey, 6, 600)) {
        $error = 'Too many failed sign-in attempts. Please wait about 10 minutes and try again.';
    } else {
        $staff = ($username !== '' && $password !== '') ? attempt_login($username, $password) : null;
        if ($staff !== null) {
            // Only follow "next" links that stay inside the staff area (no open redirect).
            $next = get_str('next');
            $prefix = staff_url('');
            if ($next !== '' && str_starts_with($next, $prefix) && !str_contains($next, '//', strlen($prefix) - 1) && !preg_match('/[\r\n]/', $next)) {
                redirect($next);
            }
            redirect(staff_home($staff));
        }
        rate_hit($ipKey, 600);
        rate_hit($userKey, 600);
        $error = 'Wrong username or password.';
    }
}

staff_header('Staff sign in');
?>
<div class="card form-card narrow-card">
  <h1>Staff sign in</h1>
  <p class="muted">For organizers and door staff only.</p>

  <?php if ($error !== ''): ?>
    <div class="flash flash-error" role="alert"><span aria-hidden="true">✖</span> <?= h($error) ?></div>
  <?php endif; ?>

  <form method="post" class="form" action="<?= h(staff_url('login.php') . (get_str('next') !== '' ? '?next=' . rawurlencode(get_str('next')) : '')) ?>">
    <?= csrf_field() ?>
    <div class="field">
      <label for="username">Username</label>
      <input id="username" name="username" type="text" autocomplete="username" autocapitalize="none" required value="<?= h($username) ?>">
    </div>
    <div class="field">
      <label for="password">Password</label>
      <input id="password" name="password" type="password" autocomplete="current-password" required>
    </div>
    <button class="btn btn-primary btn-block" type="submit">Sign in</button>
  </form>
</div>
<?php staff_footer(); ?>
