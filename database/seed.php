<?php
/**
 * Demo data. Dates are relative to the day you install, so the demo always works:
 *  - "Cebu Dev Meetup 2026" happens TODAY (check-in only works on the event day).
 *  - "Cebu Product & Design Night" is FULL and has a waitlist.
 *  - One Draft event, one Closed event and one event that already ended.
 *
 * Staff passwords are hashed with password_hash() (bcrypt) - never stored in plain text.
 */
declare(strict_types=1);

function seed_demo_data(PDO $pdo): array
{
    $day = static fn(int $offset, string $time): string => date('Y-m-d', strtotime(($offset >= 0 ? "+$offset" : (string) $offset) . ' day')) . ' ' . $time;

    /* ---------- Staff ---------- */
    $ins = $pdo->prepare('INSERT INTO staff_users (name, username, password_hash, role) VALUES (?, ?, ?, ?)');
    $ins->execute(['Maria Santos', 'organizer', password_hash('Organizer@2026', PASSWORD_DEFAULT), 'organizer']);
    $organizerId = (int) $pdo->lastInsertId();
    $ins->execute(['Jose Reyes', 'door', password_hash('Door@2026', PASSWORD_DEFAULT), 'door']);
    $doorId = (int) $pdo->lastInsertId();

    /* ---------- Events ---------- */
    $evIns = $pdo->prepare(
        'INSERT INTO events (title, description, venue, starts_at, ends_at, capacity, status, ticket_prefix, created_by)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $events = [
        'meetup' => [
            'Cebu Dev Meetup 2026',
            "Cebu's friendly developer meetup. Expect two lightning talks, a live-coding demo, and plenty of time to meet other developers, designers and students over snacks.\n\nBring a laptop if you want to join the open hack table. Entry is free, but seats are limited to 30.",
            'Ayala Center Cebu, Function Room 2',
            $day(0, '18:00:00'), $day(0, '21:00:00'), 30, 'published',
        ],
        'design' => [
            'Cebu Product & Design Night',
            "An evening of short case studies from Cebu product teams, followed by open portfolio reviews. Great for designers, PMs and anyone curious about how apps get built.\n\nThis event is full. Join the waitlist and we will email you if a spot opens up.",
            'IT Park Creative Hub, Lahug, Cebu City',
            $day(7, '17:30:00'), $day(7, '20:30:00'), 15, 'published',
        ],
        'pitch' => [
            'Cebu Startup Pitch Night',
            'Five early-stage Cebu startups pitch to a panel of local founders and investors. Still being planned - this draft is not visible to attendees yet.',
            'SM Seaside City, Function Hall B',
            $day(21, '18:00:00'), $day(21, '21:00:00'), 50, 'draft',
        ],
        'cloud' => [
            'Cebu Cloud Study Jam',
            'A hands-on study session for cloud certifications. Registration for this event has been closed by the organizers.',
            'USC Talamban Campus, Computer Lab 3',
            $day(14, '09:00:00'), $day(14, '16:00:00'), 25, 'closed',
        ],
        'hack' => [
            'Cebu Hack Day 2026',
            'A one-day community hackathon. This event has already ended.',
            'Cebu IT Park, Innovation Hall',
            $day(-40, '09:00:00'), $day(-40, '18:00:00'), 40, 'published',
        ],
    ];
    $eventIds = [];
    foreach ($events as $key => [$title, $desc, $venue, $start, $end, $cap, $status]) {
        $evIns->execute([$title, $desc, $venue, $start, $end, $cap, $status, ticket_prefix_for($title), $organizerId]);
        $eventIds[$key] = (int) $pdo->lastInsertId();
    }

    /* ---------- Registrations ---------- */
    $names = [
        'Juan Dela Cruz', 'Maria Clara Reyes', 'Jose Rizal Santos', 'Ana Marie Lim', 'Carlo Villanueva',
        'Katrina Ocampo', 'Miguel Bautista', 'Patricia Gonzales', 'Rafael Mendoza', 'Isabella Torres',
        'Gabriel Navarro', 'Angelica Flores', 'Mark Anthony Tan', 'Jasmine Aquino', 'Christian Ramos',
        'Sofia Castillo', 'Daniel Garcia', 'Bianca Domingo', 'Joshua Cabrera', 'Nicole Pascual',
    ];

    $regIns = $pdo->prepare(
        'INSERT INTO registrations
            (event_id, full_name, email, mobile, ticket_code, status, registered_at, promoted_at, cancelled_at, checked_in_at, checked_in_by)
         VALUES (?, ?, ?, ?, ?, ?, ?, NULL, ?, ?, ?)'
    );
    $n = 0;
    $sample = ['code' => '', 'email' => ''];
    $add = static function (string $eventKey, string $status, ?string $checkedAt = null) use (&$n, &$sample, $regIns, $eventIds, $names, $events, $doorId): void {
        $name = $names[$n % count($names)];
        $first = strtolower(preg_replace('/[^A-Za-z]/', '', explode(' ', $name)[0]));
        $email = $first . ($n + 1) . '@example.com';
        $mobile = '0917' . str_pad((string) (1000000 + $n * 7919), 7, '0', STR_PAD_LEFT);
        $code = generate_ticket_code(ticket_prefix_for($events[$eventKey][0]));
        $registered = date('Y-m-d H:i:s', strtotime('-' . (60 - $n) . ' hours'));
        $cancelledAt = $status === 'cancelled' ? date('Y-m-d H:i:s', strtotime('-5 hours')) : null;
        $regIns->execute([
            $eventIds[$eventKey], $name, $email, $mobile, $code, $status, $registered,
            $cancelledAt, $checkedAt, $checkedAt ? $doorId : null,
        ]);
        if ($eventKey === 'meetup' && $status === 'confirmed' && $sample['code'] === '') {
            $sample = ['code' => $code, 'email' => $email];
        }
        $n++;
    };

    // Meetup: 12 spots taken (10 confirmed + 2 already checked in), 1 cancelled -> 18 of 30 left.
    $now = date('Y-m-d H:i:s');
    for ($i = 0; $i < 10; $i++) {
        $add('meetup', 'confirmed');
    }
    $add('meetup', 'checked_in', $now);
    $add('meetup', 'checked_in', $now);
    $add('meetup', 'cancelled');

    // Design night: FULL (15 of 15) + 3 on the waitlist + 1 cancelled.
    for ($i = 0; $i < 15; $i++) {
        $add('design', 'confirmed');
    }
    $add('design', 'waitlisted');
    $add('design', 'waitlisted');
    $add('design', 'waitlisted');
    $add('design', 'cancelled');

    // Closed event.
    for ($i = 0; $i < 5; $i++) {
        $add('cloud', 'confirmed');
    }

    // Past event.
    $past = date('Y-m-d H:i:s', strtotime($events['hack'][3]) + 3600);
    for ($i = 0; $i < 4; $i++) {
        $add('hack', 'checked_in', $past);
    }
    $add('hack', 'confirmed');
    $add('hack', 'confirmed');

    // A few audit entries so the log is not empty on first open.
    $aud = $pdo->prepare('INSERT INTO audit_logs (staff_user_id, action, event_id, target_id, details) VALUES (?, ?, ?, ?, ?)');
    foreach ($eventIds as $key => $id) {
        $aud->execute([$organizerId, 'event_created', $id, $id, 'Created event: ' . $events[$key][0]]);
    }

    return $sample;
}
