<?php
/**
 * Creates the database + tables and loads demo data.
 *
 *   php database/install.php            install (skips seeding if staff already exist)
 *   php database/install.php --fresh    DROP the app's tables first, then install + seed again
 *
 * It can also be opened in a browser from the same computer (localhost only):
 *   http://localhost/CubeTech/database/install.php
 */
declare(strict_types=1);

$isCli = PHP_SAPI === 'cli';
if (!$isCli && !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    exit('The installer only runs from localhost.');
}

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/domain.php';

$fresh = $isCli && in_array('--fresh', $argv ?? [], true);
$lines = [];
$say = static function (string $s) use (&$lines, $isCli): void {
    $lines[] = $s;
    if ($isCli) {
        echo $s . PHP_EOL;
    }
};

try {
    $dbName = (string) env('DB_NAME', 'cubetech_events');
    if (!preg_match('/^[A-Za-z0-9_]+$/', $dbName)) {
        throw new RuntimeException('DB_NAME may only contain letters, numbers and underscores.');
    }

    // 1. Create the database if needed.
    $root = db(null);
    $root->exec("CREATE DATABASE IF NOT EXISTS `$dbName` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $say("Database `$dbName` ready.");

    $pdo = db();

    // 2. Optionally wipe.
    if ($fresh) {
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach (['audit_logs', 'registrations', 'events', 'staff_users', 'rate_limits'] as $t) {
            $pdo->exec("DROP TABLE IF EXISTS `$t`");
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        $say('Dropped existing tables (--fresh).');
    }

    // 3. Run schema.sql (skip its CREATE DATABASE / USE lines; we already selected the DB).
    $sql = (string) file_get_contents(__DIR__ . '/schema.sql');
    $sql = preg_replace('/^--.*$/m', '', $sql);
    foreach (array_filter(array_map('trim', explode(";\n", $sql))) as $statement) {
        if (preg_match('/^(CREATE DATABASE|USE)\b/i', $statement)) {
            continue;
        }
        $pdo->exec($statement);
    }
    $say('Tables created.');

    // 4. Seed demo data once.
    $staffCount = (int) $pdo->query('SELECT COUNT(*) FROM staff_users')->fetchColumn();
    if ($staffCount > 0) {
        $say('Staff accounts already exist - demo data NOT loaded. Use --fresh to reset.');
    } else {
        require __DIR__ . '/seed.php';
        $sample = seed_demo_data($pdo);
        $say('Demo data loaded.');
        $say('');
        $say('Staff sign-in:  organizer / Organizer@2026   (Organizer: everything)');
        $say('                door      / Door@2026        (Door staff: check-in only)');
        $say('');
        $say('Sample ticket to try on the lookup page:');
        $say('  code:  ' . $sample['code']);
        $say('  email: ' . $sample['email']);
    }
    $say('');
    $say('Done. Open ' . env('APP_URL', 'http://localhost/CubeTech'));
} catch (Throwable $e) {
    $say('INSTALL FAILED: ' . $e->getMessage());
    if ($isCli) {
        exit(1);
    }
}

if (!$isCli) {
    header('Content-Type: text/plain; charset=utf-8');
    echo implode("\n", $lines) . "\n";
}
