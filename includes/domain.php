<?php
/**
 * Business rules: events, registrations, waitlist, cancellation, check-in.
 *
 * Every rule is enforced HERE (server side). The screens only reflect it.
 *
 * Concurrency approach (see README):
 *  - Registration, promotion and capacity edits lock the event row with
 *    SELECT ... FOR UPDATE inside a transaction, so two people grabbing the last
 *    spot are processed one after the other.
 *  - Check-in / cancel / undo are single atomic
 *    "UPDATE ... WHERE id = ? AND status = '<expected>'" statements. Only one
 *    caller can see "1 row affected", so only one gets "Checked in".
 *  - A generated UNIQUE column (event_id + email for non-cancelled rows) is a
 *    last line of defence against duplicate active registrations.
 */
declare(strict_types=1);

/** No I, L, O, 0 or 1 - easier to read aloud and type at the door. */
const TICKET_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
const TICKET_BODY_LENGTH = 12;

/* ===================== Ticket codes ===================== */

/** "Cebu Dev Meetup 2026" -> "CDM". */
function ticket_prefix_for(string $title): string
{
    $prefix = '';
    foreach (preg_split('/[^A-Za-z0-9]+/', $title, -1, PREG_SPLIT_NO_EMPTY) as $word) {
        if (ctype_alpha($word[0])) {
            $prefix .= strtoupper($word[0]);
        }
        if (strlen($prefix) === 3) {
            break;
        }
    }
    return strlen($prefix) >= 2 ? $prefix : 'EVT';
}

/** CDM-7K3P-9QX2-M4TH : 12 random characters (about 59 bits) from a CSPRNG. */
function generate_ticket_code(string $prefix): string
{
    $max = strlen(TICKET_ALPHABET) - 1;
    $body = '';
    for ($i = 0; $i < TICKET_BODY_LENGTH; $i++) {
        $body .= TICKET_ALPHABET[random_int(0, $max)];
    }
    return $prefix . '-' . implode('-', str_split($body, 4));
}

/** Accepts "cdm 7k3p-9qx2 m4th" and friends. Returns null if it cannot be a ticket code. */
function normalize_ticket_code(string $raw): ?string
{
    $clean = preg_replace('/[^A-Z0-9]/', '', strtoupper($raw)) ?? '';
    $len = strlen($clean);
    if ($len < TICKET_BODY_LENGTH + 2 || $len > TICKET_BODY_LENGTH + 5) {
        return null;
    }
    $prefix = substr($clean, 0, $len - TICKET_BODY_LENGTH);
    $body = substr($clean, -TICKET_BODY_LENGTH);
    if (!ctype_alpha($prefix)) {
        return null;
    }
    return $prefix . '-' . implode('-', str_split($body, 4));
}

/** Signed value used in emailed links so a ticket page opens without retyping the email. */
function ticket_sig(string $code): string
{
    return substr(hash_hmac('sha256', $code, app_key()), 0, 32);
}

function app_key(): string
{
    $key = (string) env('APP_KEY', '');
    if ($key === '' || str_starts_with($key, 'change-me')) {
        // Not configured: derive a per-installation key from the DB name so links still work locally.
        return hash('sha256', 'cubetech-fallback|' . env('DB_NAME', 'cubetech_events') . '|' . APP_ROOT);
    }
    return $key;
}

function normalize_mobile(string $raw): string
{
    return preg_replace('/[\s\-().]/', '', $raw) ?? '';
}

/* ===================== Rate limiting ===================== */

function rate_blocked(string $bucket, int $max, int $windowSeconds): bool
{
    $row = q_one(
        'SELECT hits FROM rate_limits WHERE bucket = ? AND window_start > (NOW() - INTERVAL ' . (int) $windowSeconds . ' SECOND)',
        [substr($bucket, 0, 190)]
    );
    return $row !== null && (int) $row['hits'] >= $max;
}

function rate_hit(string $bucket, int $windowSeconds): int
{
    $w = (int) $windowSeconds;
    q(
        'INSERT INTO rate_limits (bucket, hits, window_start) VALUES (?, 1, NOW())
         ON DUPLICATE KEY UPDATE
            hits = IF(window_start < (NOW() - INTERVAL ' . $w . ' SECOND), 1, hits + 1),
            window_start = IF(window_start < (NOW() - INTERVAL ' . $w . ' SECOND), NOW(), window_start)',
        [substr($bucket, 0, 190)]
    );
    return (int) q_val('SELECT hits FROM rate_limits WHERE bucket = ?', [substr($bucket, 0, 190)]);
}

/* ===================== Audit log ===================== */

function audit(string $action, ?int $staffId, ?int $eventId, ?int $targetId, string $details = ''): void
{
    try {
        q(
            'INSERT INTO audit_logs (staff_user_id, action, event_id, target_id, details, created_at)
             VALUES (?, ?, ?, ?, ?, NOW())',
            [$staffId, $action, $eventId, $targetId, mb_substr($details, 0, 500)]
        );
    } catch (Throwable $e) {
        log_error('audit failed: ' . $e->getMessage());
    }
}

/* ===================== Events ===================== */

/** Events with registration counts and derived flags. $where uses alias "e". */
function fetch_events(string $where = '1=1', array $params = [], string $order = 'e.starts_at ASC'): array
{
    $sql = "SELECT e.*,
                COALESCE(SUM(r.status = 'confirmed'), 0)  AS n_confirmed,
                COALESCE(SUM(r.status = 'checked_in'), 0) AS n_checked_in,
                COALESCE(SUM(r.status = 'waitlisted'), 0) AS n_waitlisted,
                COALESCE(SUM(r.status = 'cancelled'), 0)  AS n_cancelled
            FROM events e
            LEFT JOIN registrations r ON r.event_id = e.id
            WHERE $where
            GROUP BY e.id
            ORDER BY $order";
    return array_map('decorate_event', q_all($sql, $params));
}

function fetch_event(int $id): ?array
{
    $rows = fetch_events('e.id = ?', [$id]);
    return $rows[0] ?? null;
}

function decorate_event(array $e): array
{
    foreach (['n_confirmed', 'n_checked_in', 'n_waitlisted', 'n_cancelled', 'capacity'] as $k) {
        $e[$k] = (int) $e[$k];
    }
    // Capacity counts Confirmed + Checked in. Waitlisted and Cancelled do not count.
    $e['taken'] = $e['n_confirmed'] + $e['n_checked_in'];
    $e['spots_left'] = max(0, $e['capacity'] - $e['taken']);
    $e['is_full'] = $e['taken'] >= $e['capacity'];
    $e['has_ended'] = strtotime($e['ends_at']) < time();
    $e['has_started'] = strtotime($e['starts_at']) <= time();
    return $e;
}

/** open | full | closed | ended - what an attendee can do right now. */
function registration_state(array $e): string
{
    if ($e['has_ended']) {
        return 'ended';
    }
    if ($e['status'] !== 'published') {
        return 'closed';
    }
    return $e['is_full'] ? 'full' : 'open';
}

/** Short text for a card/badge, e.g. "12 of 30 spots left". */
function spots_text(array $e): string
{
    return $e['spots_left'] . ' of ' . $e['capacity'] . ' ' . ($e['spots_left'] === 1 ? 'spot' : 'spots') . ' left';
}

/** Can check-in happen for this event today? (rule: only on the event day) */
function checkin_day_open(array $e): bool
{
    if (env_bool('CHECKIN_ANY_DAY', false)) {
        return true;
    }
    $today = date('Y-m-d');
    return $today >= date('Y-m-d', strtotime($e['starts_at'])) && $today <= date('Y-m-d', strtotime($e['ends_at']));
}

/* ===================== Registration ===================== */

/**
 * Validate the public registration form. Returns [cleanValues, errorsByField].
 */
function validate_registration(array $input): array
{
    $name = trim(preg_replace('/\s+/', ' ', (string) ($input['full_name'] ?? '')) ?? '');
    $email = strtolower(trim((string) ($input['email'] ?? '')));
    $mobile = normalize_mobile((string) ($input['mobile'] ?? ''));
    $errors = [];

    if ($name === '') {
        $errors['full_name'] = 'Please enter your full name.';
    } elseif (mb_strlen($name) < 2 || mb_strlen($name) > 120) {
        $errors['full_name'] = 'Your name must be between 2 and 120 characters.';
    }

    if ($email === '') {
        $errors['email'] = 'Please enter your email address.';
    } elseif (strlen($email) > 190 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        $errors['email'] = 'Enter a valid email address, like juan@example.com.';
    }

    if ($mobile === '') {
        $errors['mobile'] = 'Please enter your mobile number.';
    } elseif (!preg_match('/^09\d{9}$/', $mobile)) {
        $errors['mobile'] = 'Enter an 11-digit mobile number starting with 09, like 09171234567.';
    }

    return [['full_name' => $name, 'email' => $email, 'mobile' => $mobile], $errors];
}

/**
 * Create a registration. Capacity and duplicates are re-checked inside a transaction
 * that holds a lock on the event row.
 *
 * @return array{ok:bool, errors?:array, code?:string, status?:string, id?:int, full?:bool}
 */
function register_attendee(int $eventId, array $clean, bool $joinWaitlist): array
{
    $pdo = db();

    for ($attempt = 0; $attempt < 5; $attempt++) {
        $pdo->beginTransaction();
        try {
            // Serialise everyone registering for this event.
            $stmt = $pdo->prepare('SELECT * FROM events WHERE id = ? FOR UPDATE');
            $stmt->execute([$eventId]);
            $event = $stmt->fetch();

            if (!$event || $event['status'] === 'draft') {
                $pdo->rollBack();
                return ['ok' => false, 'errors' => ['_form' => 'That event could not be found.']];
            }
            if ($event['status'] !== 'published') {
                $pdo->rollBack();
                return ['ok' => false, 'errors' => ['_form' => 'Registration for this event is closed.']];
            }
            if (strtotime($event['ends_at']) < time()) {
                $pdo->rollBack();
                return ['ok' => false, 'errors' => ['_form' => 'This event has already ended.']];
            }

            // One active registration per email per event (cancelled ones do not block).
            $stmt = $pdo->prepare("SELECT status FROM registrations WHERE event_id = ? AND email = ? AND status <> 'cancelled' LIMIT 1");
            $stmt->execute([$eventId, $clean['email']]);
            $existing = $stmt->fetch();
            if ($existing) {
                $pdo->rollBack();
                $where = $existing['status'] === 'waitlisted' ? 'on the waitlist for' : 'registered for';
                return ['ok' => false, 'errors' => [
                    'email' => 'This email is already ' . $where . ' this event. Use "Find my ticket" to see your ticket.',
                ]];
            }

            $stmt = $pdo->prepare("SELECT COUNT(*) FROM registrations WHERE event_id = ? AND status IN ('confirmed','checked_in')");
            $stmt->execute([$eventId]);
            $taken = (int) $stmt->fetchColumn();

            if ($taken < (int) $event['capacity']) {
                $status = 'confirmed';
            } elseif ($joinWaitlist) {
                $status = 'waitlisted';
            } else {
                $pdo->rollBack();
                return ['ok' => false, 'full' => true, 'errors' => ['_form' => 'Sorry, this event just filled up. You can join the waitlist instead.']];
            }

            $code = generate_ticket_code((string) $event['ticket_prefix']);
            try {
                $stmt = $pdo->prepare(
                    'INSERT INTO registrations (event_id, full_name, email, mobile, ticket_code, status, registered_at)
                     VALUES (?, ?, ?, ?, ?, ?, NOW())'
                );
                $stmt->execute([$eventId, $clean['full_name'], $clean['email'], $clean['mobile'], $code, $status]);
            } catch (PDOException $e) {
                if ($e->getCode() === '23000') {
                    // Either the ticket code collided (retry) or the unique "active email" key fired.
                    $pdo->rollBack();
                    if (stripos($e->getMessage(), 'uq_active_email') !== false) {
                        return ['ok' => false, 'errors' => ['email' => 'This email is already registered for this event.']];
                    }
                    continue;
                }
                throw $e;
            }
            $id = (int) $pdo->lastInsertId();
            $pdo->commit();

            return ['ok' => true, 'code' => $code, 'status' => $status, 'id' => $id];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
    return ['ok' => false, 'errors' => ['_form' => 'Something went wrong. Please try again.']];
}

function find_registration_by_code(string $code): ?array
{
    return q_one(
        'SELECT r.*, e.title AS event_title, e.venue, e.starts_at, e.ends_at, e.status AS event_status, e.capacity
         FROM registrations r JOIN events e ON e.id = r.event_id
         WHERE r.ticket_code = ?',
        [$code]
    );
}

/** Position on the waitlist, 1 = next in line. */
function waitlist_position(array $reg): int
{
    return (int) q_val(
        "SELECT COUNT(*) FROM registrations WHERE event_id = ? AND status = 'waitlisted' AND id <= ?",
        [$reg['event_id'], $reg['id']]
    );
}

/**
 * Cancel a registration. $staffId null = the attendee cancelled it themself.
 * Checked-in registrations cannot be cancelled.
 *
 * @return array{ok:bool, message:string}
 */
function cancel_registration(int $regId, ?int $staffId): array
{
    $reg = q_one('SELECT * FROM registrations WHERE id = ?', [$regId]);
    if (!$reg) {
        return ['ok' => false, 'message' => 'Registration not found.'];
    }

    // Atomic: only a confirmed/waitlisted row can flip to cancelled.
    $stmt = q(
        "UPDATE registrations SET status = 'cancelled', cancelled_at = NOW(), cancelled_by = ?
         WHERE id = ? AND status IN ('confirmed', 'waitlisted')",
        [$staffId, $regId]
    );
    if ($stmt->rowCount() === 1) {
        audit(
            'registration_cancelled',
            $staffId,
            (int) $reg['event_id'],
            $regId,
            ($staffId === null ? 'Cancelled by attendee: ' : 'Cancelled by staff: ') . $reg['full_name'] . ' (' . $reg['ticket_code'] . ')'
        );
        return ['ok' => true, 'message' => 'Registration cancelled.'];
    }

    $now = q_val('SELECT status FROM registrations WHERE id = ?', [$regId]);
    if ($now === 'checked_in') {
        return ['ok' => false, 'message' => 'This registration is already checked in and cannot be cancelled.'];
    }
    return ['ok' => false, 'message' => 'This registration is already cancelled.'];
}

/**
 * Promote the first person on the waitlist (needs a free spot).
 *
 * @return array{ok:bool, message:string, reg_id?:int}
 */
function promote_next(int $eventId, int $staffId): array
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT * FROM events WHERE id = ? FOR UPDATE');
        $stmt->execute([$eventId]);
        $event = $stmt->fetch();
        if (!$event) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Event not found.'];
        }

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM registrations WHERE event_id = ? AND status IN ('confirmed','checked_in')");
        $stmt->execute([$eventId]);
        if ((int) $stmt->fetchColumn() >= (int) $event['capacity']) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'No spot is free yet. Cancel a registration or raise the capacity first.'];
        }

        $stmt = $pdo->prepare("SELECT * FROM registrations WHERE event_id = ? AND status = 'waitlisted' ORDER BY id ASC LIMIT 1 FOR UPDATE");
        $stmt->execute([$eventId]);
        $next = $stmt->fetch();
        if (!$next) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'The waitlist is empty.'];
        }

        $stmt = $pdo->prepare("UPDATE registrations SET status = 'confirmed', promoted_at = NOW() WHERE id = ? AND status = 'waitlisted'");
        $stmt->execute([$next['id']]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    audit('waitlist_promoted', $staffId, $eventId, (int) $next['id'], 'Promoted ' . $next['full_name'] . ' (' . $next['ticket_code'] . ')');
    try {
        send_promotion_email((int) $next['id']);
    } catch (Throwable $e) {
        log_error('promotion email failed: ' . $e->getMessage());
    }
    return ['ok' => true, 'message' => $next['full_name'] . ' was promoted and now has a confirmed ticket.', 'reg_id' => (int) $next['id']];
}

/* ===================== Check-in ===================== */

/** @return array{checked_in:int, total:int} total = confirmed + checked in (the people expected). */
function checkin_counts(int $eventId): array
{
    $row = q_one(
        "SELECT COALESCE(SUM(status = 'checked_in'), 0) AS c, COALESCE(SUM(status IN ('confirmed','checked_in')), 0) AS t
         FROM registrations WHERE event_id = ?",
        [$eventId]
    );
    return ['checked_in' => (int) $row['c'], 'total' => (int) $row['t']];
}

/**
 * Two checks in order: (1) does the code belong to THIS event, (2) what is its status.
 * Only a Confirmed ticket on the event day is checked in.
 *
 * result: ok | already | invalid | waitlisted | cancelled | wrong_day | rate_limited
 */
function perform_checkin(int $eventId, string $rawCode, array $staff): array
{
    $staffId = (int) $staff['id'];

    // Brute-force guards: scans per minute, and invalid codes per 5 minutes.
    if (rate_blocked('checkin_bad:' . $staffId, 25, 300) || rate_hit('checkin:' . $staffId, 60) > 120) {
        return [
            'result' => 'rate_limited',
            'title' => 'Slow down',
            'message' => 'Too many invalid or rapid scans. Wait a minute, then try again.',
        ];
    }

    $invalid = [
        'result' => 'invalid',
        'title' => 'Invalid ticket',
        'message' => 'This code is not a ticket for this event.',
    ];

    $code = normalize_ticket_code($rawCode);
    if ($code === null) {
        rate_hit('checkin_bad:' . $staffId, 300);
        return $invalid;
    }

    $reg = q_one(
        'SELECT r.*, e.starts_at, e.ends_at FROM registrations r JOIN events e ON e.id = r.event_id
         WHERE r.ticket_code = ? AND r.event_id = ?',
        [$code, $eventId]
    );
    if (!$reg) {
        rate_hit('checkin_bad:' . $staffId, 300);
        return $invalid;
    }

    $base = ['name' => $reg['full_name'], 'code' => $reg['ticket_code']];

    $alreadyResult = static fn(array $r): array => $base + [
        'result' => 'already',
        'title' => 'Already checked in',
        'message' => 'First checked in at ' . fmt_datetime($r['checked_in_at']) . '.',
        'time' => fmt_datetime($r['checked_in_at']),
    ];

    switch ($reg['status']) {
        case 'checked_in':
            return $alreadyResult($reg);
        case 'waitlisted':
            return $base + ['result' => 'waitlisted', 'title' => 'On waitlist — not confirmed', 'message' => 'This person is on the waitlist and has no confirmed spot.'];
        case 'cancelled':
            return $base + ['result' => 'cancelled', 'title' => 'Cancelled', 'message' => 'This registration was cancelled.'];
    }

    // Status is confirmed. Event-day rule.
    if (!checkin_day_open($reg)) {
        return $base + [
            'result' => 'wrong_day',
            'title' => 'Not event day',
            'message' => 'Check-in is only open on the event day (' . fmt_date($reg['starts_at']) . ').',
        ];
    }

    // Atomic: if two phones scan at once, exactly one UPDATE changes a row.
    $stmt = q(
        "UPDATE registrations SET status = 'checked_in', checked_in_at = NOW(), checked_in_by = ?
         WHERE id = ? AND status = 'confirmed'",
        [$staffId, $reg['id']]
    );
    if ($stmt->rowCount() === 1) {
        $fresh = q_one('SELECT checked_in_at FROM registrations WHERE id = ?', [$reg['id']]);
        audit('checkin', $staffId, $eventId, (int) $reg['id'], 'Checked in ' . $reg['full_name'] . ' (' . $reg['ticket_code'] . ')');
        return $base + [
            'result' => 'ok',
            'title' => 'Checked in',
            'message' => 'Welcome! Checked in at ' . fmt_time($fresh['checked_in_at']) . '.',
            'time' => fmt_datetime($fresh['checked_in_at']),
            'reg_id' => (int) $reg['id'],
        ];
    }

    // Lost the race (or it was cancelled a moment ago): report the real state.
    $now = q_one('SELECT * FROM registrations WHERE id = ?', [$reg['id']]);
    if ($now && $now['status'] === 'checked_in') {
        return $alreadyResult($now);
    }
    return $base + ['result' => 'cancelled', 'title' => 'Cancelled', 'message' => 'This registration is no longer confirmed.'];
}

/** @return array{ok:bool, message:string} */
function undo_checkin(int $regId, int $staffId): array
{
    $reg = q_one('SELECT * FROM registrations WHERE id = ?', [$regId]);
    if (!$reg) {
        return ['ok' => false, 'message' => 'Registration not found.'];
    }
    $stmt = q(
        "UPDATE registrations
         SET status = 'confirmed', checked_in_at = NULL, checked_in_by = NULL,
             checkin_undone_at = NOW(), checkin_undone_by = ?
         WHERE id = ? AND status = 'checked_in'",
        [$staffId, $regId]
    );
    if ($stmt->rowCount() !== 1) {
        return ['ok' => false, 'message' => 'This ticket is not checked in, so there is nothing to undo.'];
    }
    audit('checkin_undone', $staffId, (int) $reg['event_id'], $regId, 'Undid check-in for ' . $reg['full_name'] . ' (' . $reg['ticket_code'] . ')');
    return ['ok' => true, 'message' => 'Check-in undone for ' . $reg['full_name'] . '.'];
}
