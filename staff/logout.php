<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

// POST only (with CSRF token) so another site cannot sign you out with an image tag.
if (!is_post()) {
    redirect(staff_url('login.php'));
}
require_csrf();
staff_logout();
redirect(staff_url('login.php'));
