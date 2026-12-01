<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

$staff = require_staff([ROLE_ORGANIZER]);
$errors = [];
$values = ['name' => '', 'username' => '', 'role' => ROLE_DOOR];

if (is_post()) {
    require_csrf();
    $action = post_str('action');

    if ($action === 'create') {
        $values = ['name' => post_str('name'), 'username' => strtolower(post_str('username')), 'role' => post_str('role')];
        $password = (string) ($_POST['password'] ?? '');

        if ($values['name'] === '' || mb_strlen($values['name']) > 120) {
            $errors['name'] = 'Enter a name (up to 120 characters).';
        }
        if (!preg_match('/^[a-z0-9._-]{3,40}$/', $values['username'])) {
            $errors['username'] = 'Use 3–40 characters: lowercase letters, numbers, dot, dash or underscore.';
        }
        if (!in_array($values['role'], [ROLE_ORGANIZER, ROLE_DOOR], true)) {
            $errors['role'] = 'Choose a role.';
        }
        if (strlen($password) < 8) {
            $errors['password'] = 'The password must be at least 8 characters.';
        }
        if (!$errors && q_one('SELECT id FROM staff_users WHERE username = ?', [$values['username']])) {
            $errors['username'] = 'That username is already taken.';
        }

        if (!$errors) {
            q(
                'INSERT INTO staff_users (name, username, password_hash, role) VALUES (?, ?, ?, ?)',
                [$values['name'], $values['username'], password_hash($password, PASSWORD_DEFAULT), $values['role']]
            );
            $newId = (int) db()->lastInsertId();
            audit('staff_created', (int) $staff['id'], null, $newId, 'Created ' . role_label($values['role']) . ' account: ' . $values['username']);
            flash('ok', 'Account “' . $values['username'] . '” created.');
            redirect(staff_url('staff_users.php'));
        }
    } else {
        $targetId = (int) post_str('id');
        $target = q_one('SELECT * FROM staff_users WHERE id = ?', [$targetId]);
        if (!$target) {
            flash('error', 'Account not found.');
        } elseif ($action === 'toggle') {
            if ($targetId === (int) $staff['id']) {
                flash('error', 'You cannot deactivate your own account.');
            } else {
                $new = $target['is_active'] ? 0 : 1;
                q('UPDATE staff_users SET is_active = ? WHERE id = ?', [$new, $targetId]);
                audit('staff_updated', (int) $staff['id'], null, $targetId, ($new ? 'Reactivated ' : 'Deactivated ') . $target['username']);
                flash('ok', $target['username'] . ($new ? ' can sign in again.' : ' was deactivated.'));
            }
        } elseif ($action === 'password') {
            $pw = (string) ($_POST['new_password'] ?? '');
            if (strlen($pw) < 8) {
                flash('error', 'The new password must be at least 8 characters.');
            } else {
                q('UPDATE staff_users SET password_hash = ? WHERE id = ?', [password_hash($pw, PASSWORD_DEFAULT), $targetId]);
                audit('staff_updated', (int) $staff['id'], null, $targetId, 'Reset password for ' . $target['username']);
                flash('ok', 'Password updated for ' . $target['username'] . '.');
            }
        }
        redirect(staff_url('staff_users.php'));
    }
}

$users = q_all('SELECT * FROM staff_users ORDER BY is_active DESC, role ASC, name ASC');

staff_header('Staff accounts');
?>
<div class="page-head"><h1>Staff accounts</h1></div>

<table class="table table-cards">
  <thead><tr><th>Name</th><th>Username</th><th>Role</th><th>Status</th><th>Reset password</th><th><span class="sr">Actions</span></th></tr></thead>
  <tbody>
  <?php foreach ($users as $u): ?>
    <tr>
      <td data-label="Name"><strong><?= h($u['name']) ?></strong><?= (int) $u['id'] === (int) $staff['id'] ? ' <span class="badge badge-info">you</span>' : '' ?></td>
      <td data-label="Username"><code><?= h($u['username']) ?></code></td>
      <td data-label="Role"><?= h(role_label($u['role'])) ?></td>
      <td data-label="Status"><?= $u['is_active'] ? '<span class="badge badge-ok">Active</span>' : '<span class="badge badge-muted">Deactivated</span>' ?></td>
      <td data-label="New password">
        <form method="post" class="inline-form pw-form">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="password">
          <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
          <label class="sr" for="pw<?= (int) $u['id'] ?>">New password for <?= h($u['username']) ?></label>
          <input id="pw<?= (int) $u['id'] ?>" name="new_password" type="password" minlength="8" autocomplete="new-password" placeholder="New password" required>
          <button class="btn btn-small btn-outline" type="submit">Set</button>
        </form>
      </td>
      <td data-label="" class="actions-cell">
        <?php if ((int) $u['id'] !== (int) $staff['id']): ?>
          <form method="post" class="inline-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="toggle">
            <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
            <button class="btn btn-small <?= $u['is_active'] ? 'btn-danger' : '' ?>" type="submit"><?= $u['is_active'] ? 'Deactivate' : 'Reactivate' ?></button>
          </form>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>

<div class="card form-card">
  <h2>Add a staff account</h2>
  <form method="post" class="form" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="create">
    <div class="field">
      <label for="name">Full name</label>
      <input id="name" name="name" type="text" maxlength="120" required value="<?= h($values['name']) ?>"<?= field_attrs($errors, 'name') ?>>
      <?= field_error($errors, 'name') ?>
    </div>
    <div class="row-2">
      <div class="field">
        <label for="username">Username</label>
        <input id="username" name="username" type="text" autocapitalize="none" maxlength="40" required value="<?= h($values['username']) ?>"<?= field_attrs($errors, 'username') ?>>
        <?= field_error($errors, 'username') ?>
      </div>
      <div class="field">
        <label for="role">Role</label>
        <select id="role" name="role"<?= field_attrs($errors, 'role') ?>>
          <option value="door"<?= $values['role'] === ROLE_DOOR ? ' selected' : '' ?>>Door staff — check-in only</option>
          <option value="organizer"<?= $values['role'] === ROLE_ORGANIZER ? ' selected' : '' ?>>Organizer — manages events and staff</option>
        </select>
        <?= field_error($errors, 'role') ?>
      </div>
    </div>
    <div class="field">
      <label for="password">Password</label>
      <input id="password" name="password" type="password" minlength="8" autocomplete="new-password" required<?= field_attrs($errors, 'password') ?>>
      <p class="hint">At least 8 characters. Stored hashed, never in plain text.</p>
      <?= field_error($errors, 'password') ?>
    </div>
    <button class="btn btn-primary" type="submit">Create account</button>
  </form>
</div>
<?php staff_footer(); ?>
