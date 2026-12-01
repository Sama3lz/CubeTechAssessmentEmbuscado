<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

$staff = require_staff([ROLE_ORGANIZER]);

$perPage = 50;
$page = max(1, (int) get_str('page'));
$offset = ($page - 1) * $perPage;
$total = (int) q_val('SELECT COUNT(*) FROM audit_logs');
$pages = max(1, (int) ceil($total / $perPage));

// LIMIT/OFFSET are plain integers we computed ourselves.
$rows = q_all(
    'SELECT a.*, s.name AS staff_name, e.title AS event_title
     FROM audit_logs a
     LEFT JOIN staff_users s ON s.id = a.staff_user_id
     LEFT JOIN events e ON e.id = a.event_id
     ORDER BY a.id DESC LIMIT ' . (int) $perPage . ' OFFSET ' . (int) $offset
);

$labels = [
    'event_created' => 'Event created',
    'event_updated' => 'Event edited',
    'registration_cancelled' => 'Registration cancelled',
    'waitlist_promoted' => 'Waitlist promotion',
    'checkin' => 'Check-in',
    'checkin_undone' => 'Check-in undone',
    'attendees_exported' => 'CSV export',
    'staff_created' => 'Staff account created',
    'staff_updated' => 'Staff account changed',
];

staff_header('Audit log');
?>
<div class="page-head"><h1>Audit log</h1><span class="muted"><?= number_format($total) ?> entries</span></div>

<?php if (!$rows): ?>
  <div class="card center"><p>Nothing recorded yet.</p></div>
<?php else: ?>
<table class="table table-cards">
  <thead><tr><th>When</th><th>Who</th><th>What</th><th>Event</th><th>Details</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td data-label="When"><?= h(fmt_datetime($r['created_at'])) ?></td>
      <td data-label="Who"><?= $r['staff_name'] !== null ? h($r['staff_name']) : '<span class="muted">Attendee / system</span>' ?></td>
      <td data-label="What"><span class="badge badge-info"><?= h($labels[$r['action']] ?? $r['action']) ?></span></td>
      <td data-label="Event"><?= h((string) $r['event_title']) ?></td>
      <td data-label="Details" class="break"><?= h($r['details']) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>

<?php if ($pages > 1): ?>
  <nav class="pager" aria-label="Pages">
    <?php if ($page > 1): ?><a class="btn btn-small btn-outline" href="?page=<?= $page - 1 ?>">&larr; Newer</a><?php endif; ?>
    <span>Page <?= $page ?> of <?= $pages ?></span>
    <?php if ($page < $pages): ?><a class="btn btn-small btn-outline" href="?page=<?= $page + 1 ?>">Older &rarr;</a><?php endif; ?>
  </nav>
<?php endif; ?>
<?php endif; ?>
<?php staff_footer(); ?>
