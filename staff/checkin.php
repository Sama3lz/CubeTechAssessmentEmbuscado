<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

$staff = require_staff(); // organizers and door staff

// Events you can check in: published or closed (not drafts), ending today or later.
$events = fetch_events("e.status IN ('published','closed') AND DATE(e.ends_at) >= CURDATE()", [], 'e.starts_at ASC');

$event = null;
$wanted = (int) (is_post() ? post_str('event_id') : get_str('event_id'));
foreach ($events as $e) {
    if ($e['id'] === $wanted) {
        $event = $e;
    }
}

/* ---------- Choose an event ---------- */
if ($event === null) {
    staff_header('Check-in');
    echo '<div class="page-head"><h1>Check-in</h1></div><p class="muted">Choose the event you are checking people into.</p>';
    if (!$events) {
        echo '<div class="card center"><p>No events are open for check-in right now.</p></div>';
    } else {
        echo '<div class="grid-cards">';
        foreach ($events as $e) {
            $today = checkin_day_open($e);
            echo '<a class="card event-card pick" href="' . h(staff_url('checkin.php?event_id=' . $e['id'])) . '">'
                . '<h3>' . h($e['title']) . '</h3>'
                . '<p class="meta-line">' . h(fmt_date($e['starts_at'])) . ' · ' . h(fmt_time_range($e['starts_at'], $e['ends_at'])) . '</p>'
                . '<p class="meta-line">' . h($e['venue']) . '</p>'
                . '<div class="card-foot"><span class="badge ' . ($today ? 'badge-ok' : 'badge-muted') . '">' . ($today ? 'Today' : 'Opens ' . h(fmt_date($e['starts_at']))) . '</span>'
                . '<span class="muted">' . $e['n_checked_in'] . ' / ' . $e['taken'] . ' in</span></div></a>';
        }
        echo '</div>';
    }
    staff_footer();
    exit;
}

/* ---------- No-JavaScript fallback: a normal form post also works ---------- */
$result = null;
if (is_post()) {
    require_csrf();
    $result = perform_checkin((int) $event['id'], post_str('code'), $staff);
    $event = fetch_event((int) $event['id']) ?? $event;
}

$counts = checkin_counts((int) $event['id']);
$open = checkin_day_open($event);
$pct = $counts['total'] > 0 ? (int) round($counts['checked_in'] / $counts['total'] * 100) : 0;

$resultClass = static fn(?array $r): string => $r === null ? 'idle' : match ($r['result']) {
    'ok' => 'ok',
    'already' => 'warn',
    default => 'bad',
};
$resultIcon = static fn(?array $r): string => $r === null ? '⌖' : match ($r['result']) {
    'ok' => '✔',
    'already' => '⚠',
    default => '✖',
};

staff_header('Check-in · ' . $event['title']);
?>
<section id="checkin" class="checkin"
         data-event="<?= (int) $event['id'] ?>"
         data-endpoint="<?= h(staff_url('checkin_api.php')) ?>"
         data-csrf="<?= h(csrf_token()) ?>"
         data-asset-base="<?= h(url('assets/js/')) ?>">

  <div class="checkin-head">
    <div>
      <p class="crumbs"><a href="<?= h(staff_url('checkin.php')) ?>">&larr; Change event</a></p>
      <h1><?= h($event['title']) ?></h1>
      <p class="muted"><?= h(fmt_date($event['starts_at'])) ?> · <?= h(fmt_time_range($event['starts_at'], $event['ends_at'])) ?> · <?= h($event['venue']) ?></p>
    </div>
    <div class="counter" aria-live="polite">
      <div class="counter-num"><span id="count-in"><?= $counts['checked_in'] ?></span> / <span id="count-total"><?= $counts['total'] ?></span></div>
      <div class="counter-label">checked in</div>
      <div class="progress" aria-hidden="true"><span id="count-bar" style="width: <?= $pct ?>%"></span></div>
    </div>
  </div>

  <?php if (!$open): ?>
    <div class="flash flash-warn"><span aria-hidden="true">⚠</span> Check-in only works on the event day (<?= h(fmt_date($event['starts_at'])) ?>). Scans before then will be rejected.</div>
  <?php endif; ?>

  <div id="result" class="result result-<?= $resultClass($result) ?>" role="status" aria-live="assertive">
    <div class="result-icon" id="result-icon" aria-hidden="true"><?= $resultIcon($result) ?></div>
    <div class="result-body">
      <div class="result-title" id="result-title"><?= $result ? h($result['title']) : 'Ready to check in' ?></div>
      <div class="result-name" id="result-name"><?= $result && !empty($result['name']) ? h($result['name']) : '' ?></div>
      <div class="result-msg" id="result-msg"><?= $result ? h($result['message']) : 'Scan a QR code with the camera or type a ticket code below.' ?></div>
      <div class="result-code" id="result-code" translate="no"><?= $result && !empty($result['code']) ? h($result['code']) : '' ?></div>
    </div>
  </div>

  <div class="two-col">
    <div class="card">
      <h2>Type or scan a code</h2>
      <form id="manual-form" method="post" action="<?= h(staff_url('checkin.php')) ?>" class="form" autocomplete="off">
        <?= csrf_field() ?>
        <input type="hidden" name="event_id" value="<?= (int) $event['id'] ?>">
        <div class="field">
          <label for="code">Ticket code</label>
          <input id="code" name="code" type="text" class="mono big-input" placeholder="CDM-7K3P-9QX2-M4TH"
                 autocapitalize="characters" autocorrect="off" spellcheck="false" autocomplete="off" autofocus required maxlength="60">
          <p class="hint">A USB or phone scanner that types the code and presses Enter works here too.</p>
        </div>
        <button class="btn btn-primary btn-block" type="submit">Check in</button>
      </form>
    </div>

    <div class="card">
      <h2>Camera scanner</h2>
      <div id="camera-box" class="camera-box" hidden>
        <video id="cam" playsinline muted></video>
        <div class="camera-frame" aria-hidden="true"></div>
      </div>
      <canvas id="cam-canvas" hidden></canvas>
      <p id="camera-status" class="hint">Use your phone or laptop camera to scan ticket QR codes. Needs HTTPS (or localhost) and camera permission. Typing a code still works if the camera is blocked.</p>
      <div class="btn-row">
        <button id="camera-toggle" class="btn btn-outline btn-block" type="button" hidden>Start camera</button>
      </div>
      <noscript><p class="hint">Camera scanning needs JavaScript. Use the code box instead.</p></noscript>
    </div>
  </div>

  <div class="card">
    <h2>Recent scans</h2>
    <ol id="recent" class="recent"><li class="muted" id="recent-empty">Nothing scanned yet.</li></ol>
  </div>
</section>
<?php staff_footer('<script src="' . h(url('assets/js/checkin.js')) . '?v=' . (int) @filemtime(APP_ROOT . '/assets/js/checkin.js') . '" defer></script>'); ?>
