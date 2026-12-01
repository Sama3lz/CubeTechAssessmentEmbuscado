<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

$staff = require_staff([ROLE_ORGANIZER]);

$id = (int) get_str('id');
$event = $id > 0 ? fetch_event($id) : null;
if ($id > 0 && $event === null) {
    abort(404, 'Event not found.');
}

$values = [
    'title' => $event['title'] ?? '',
    'description' => $event['description'] ?? '',
    'venue' => $event['venue'] ?? '',
    'date' => $event ? date('Y-m-d', strtotime($event['starts_at'])) : date('Y-m-d', strtotime('+14 day')),
    'start_time' => $event ? date('H:i', strtotime($event['starts_at'])) : '18:00',
    'end_time' => $event ? date('H:i', strtotime($event['ends_at'])) : '21:00',
    'capacity' => (string) ($event['capacity'] ?? '30'),
    'status' => $event['status'] ?? 'draft',
];
$errors = [];

if (is_post()) {
    require_csrf();
    foreach ($values as $k => $_) {
        $values[$k] = post_str($k);
    }

    if ($values['title'] === '') {
        $errors['title'] = 'Please enter a title.';
    } elseif (mb_strlen($values['title']) > 160) {
        $errors['title'] = 'The title can be at most 160 characters.';
    }
    if ($values['description'] === '') {
        $errors['description'] = 'Please add a short description.';
    }
    if ($values['venue'] === '') {
        $errors['venue'] = 'Please enter the venue.';
    } elseif (mb_strlen($values['venue']) > 200) {
        $errors['venue'] = 'The venue can be at most 200 characters.';
    }

    $dateOk = (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $values['date']) && strtotime($values['date']) !== false;
    $startOk = (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $values['start_time']);
    $endOk = (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $values['end_time']);
    if (!$dateOk) {
        $errors['date'] = 'Pick a valid date.';
    }
    if (!$startOk) {
        $errors['start_time'] = 'Pick a start time.';
    }
    if (!$endOk) {
        $errors['end_time'] = 'Pick an end time.';
    }
    if ($dateOk && $startOk && $endOk && $values['end_time'] <= $values['start_time']) {
        $errors['end_time'] = 'End time must be after the start time.';
    }

    if (!preg_match('/^\d{1,6}$/', $values['capacity']) || (int) $values['capacity'] < 1) {
        $errors['capacity'] = 'Capacity must be a whole number, at least 1.';
    }
    if (!in_array($values['status'], ['draft', 'published', 'closed'], true)) {
        $errors['status'] = 'Choose a status.';
    }

    if (!$errors) {
        $startsAt = $values['date'] . ' ' . $values['start_time'] . ':00';
        $endsAt = $values['date'] . ' ' . $values['end_time'] . ':00';
        $capacity = (int) $values['capacity'];

        if ($event === null) {
            q(
                'INSERT INTO events (title, description, venue, starts_at, ends_at, capacity, status, ticket_prefix, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$values['title'], $values['description'], $values['venue'], $startsAt, $endsAt, $capacity, $values['status'],
                    ticket_prefix_for($values['title']), $staff['id']]
            );
            $newId = (int) db()->lastInsertId();
            audit('event_created', (int) $staff['id'], $newId, $newId, 'Created event: ' . $values['title']);
            flash('ok', 'Event created.');
            redirect(staff_url('events.php'));
        }

        // Editing: lock the event row so the "capacity >= already registered" check cannot race
        // with someone registering at the same moment.
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $pdo->prepare('SELECT id FROM events WHERE id = ? FOR UPDATE')->execute([$id]);
            $cnt = $pdo->prepare("SELECT COUNT(*) FROM registrations WHERE event_id = ? AND status IN ('confirmed','checked_in')");
            $cnt->execute([$id]);
            $taken = (int) $cnt->fetchColumn();

            if ($capacity < $taken) {
                $pdo->rollBack();
                $errors['capacity'] = 'Capacity cannot be lower than the ' . plural($taken, 'person') . ' already registered. Cancel some registrations first, or choose ' . $taken . ' or more.';
            } else {
                $pdo->prepare(
                    'UPDATE events SET title = ?, description = ?, venue = ?, starts_at = ?, ends_at = ?, capacity = ?, status = ? WHERE id = ?'
                )->execute([$values['title'], $values['description'], $values['venue'], $startsAt, $endsAt, $capacity, $values['status'], $id]);
                $pdo->commit();

                $changes = [];
                $new = ['title' => $values['title'], 'venue' => $values['venue'], 'starts_at' => $startsAt, 'ends_at' => $endsAt,
                    'capacity' => (string) $capacity, 'status' => $values['status'], 'description' => $values['description']];
                foreach ($new as $field => $val) {
                    if ((string) $event[$field] !== $val) {
                        $changes[] = $field === 'description' ? 'description' : $field . ': ' . $event[$field] . ' → ' . $val;
                    }
                }
                audit('event_updated', (int) $staff['id'], $id, $id, 'Edited ' . $values['title'] . ($changes ? ' (' . implode('; ', $changes) . ')' : ' (no changes)'));
                flash('ok', 'Event saved.');
                redirect(staff_url('events.php'));
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}

$taken = $event['taken'] ?? 0;
staff_header($event ? 'Edit event' : 'New event');
?>
<p class="crumbs"><a href="<?= h(staff_url('events.php')) ?>">&larr; Events</a></p>
<div class="card form-card">
  <h1><?= $event ? 'Edit event' : 'New event' ?></h1>
  <?php if ($errors): ?>
    <div class="flash flash-error" role="alert"><span aria-hidden="true">✖</span> Please fix the highlighted fields.</div>
  <?php endif; ?>

  <form method="post" class="form" novalidate>
    <?= csrf_field() ?>
    <div class="field">
      <label for="title">Title</label>
      <input id="title" name="title" type="text" maxlength="160" required value="<?= h($values['title']) ?>"<?= field_attrs($errors, 'title') ?>>
      <?= field_error($errors, 'title') ?>
    </div>
    <div class="field">
      <label for="description">Description</label>
      <textarea id="description" name="description" rows="5" required<?= field_attrs($errors, 'description') ?>><?= h($values['description']) ?></textarea>
      <?= field_error($errors, 'description') ?>
    </div>
    <div class="field">
      <label for="venue">Venue</label>
      <input id="venue" name="venue" type="text" maxlength="200" required value="<?= h($values['venue']) ?>"<?= field_attrs($errors, 'venue') ?>>
      <?= field_error($errors, 'venue') ?>
    </div>
    <div class="row-3">
      <div class="field">
        <label for="date">Date</label>
        <input id="date" name="date" type="date" required value="<?= h($values['date']) ?>"<?= field_attrs($errors, 'date') ?>>
        <?= field_error($errors, 'date') ?>
      </div>
      <div class="field">
        <label for="start_time">Start time</label>
        <input id="start_time" name="start_time" type="time" required value="<?= h($values['start_time']) ?>"<?= field_attrs($errors, 'start_time') ?>>
        <?= field_error($errors, 'start_time') ?>
      </div>
      <div class="field">
        <label for="end_time">End time</label>
        <input id="end_time" name="end_time" type="time" required value="<?= h($values['end_time']) ?>"<?= field_attrs($errors, 'end_time') ?>>
        <?= field_error($errors, 'end_time') ?>
      </div>
    </div>
    <p class="hint">Times are Cebu time (Asia/Manila, UTC+8).</p>
    <div class="row-2">
      <div class="field">
        <label for="capacity">Capacity</label>
        <input id="capacity" name="capacity" type="number" inputmode="numeric" min="1" step="1" required value="<?= h($values['capacity']) ?>"<?= field_attrs($errors, 'capacity') ?>>
        <?php if ($event): ?><p class="hint"><?= h(plural($taken, 'person')) ?> registered now. You cannot go below that.</p><?php endif; ?>
        <?= field_error($errors, 'capacity') ?>
      </div>
      <div class="field">
        <label for="status">Status</label>
        <select id="status" name="status"<?= field_attrs($errors, 'status') ?>>
          <?php foreach (['draft' => 'Draft — hidden from attendees', 'published' => 'Published — open for registration', 'closed' => 'Closed — no new registrations'] as $k => $label): ?>
            <option value="<?= h($k) ?>"<?= $values['status'] === $k ? ' selected' : '' ?>><?= h($label) ?></option>
          <?php endforeach; ?>
        </select>
        <?= field_error($errors, 'status') ?>
      </div>
    </div>
    <div class="btn-row">
      <button class="btn btn-primary" type="submit"><?= $event ? 'Save changes' : 'Create event' ?></button>
      <a class="btn btn-ghost" href="<?= h(staff_url('events.php')) ?>">Cancel</a>
    </div>
  </form>
</div>
<?php staff_footer(); ?>
