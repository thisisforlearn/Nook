<?php
// public/bootstrap.php - Nook application bootstrap (global namespace)
// Every public page requires this once.

declare(strict_types=1);

require __DIR__ . '/../src/functions.php';
if (file_exists(__DIR__ . '/../vendor/autoload.php')) {
    require __DIR__ . '/../vendor/autoload.php';
}

spl_autoload_register(function (string $class): void {
    $prefix = 'Nook\\';
    if (str_starts_with($class, $prefix)) {
        $relative = str_replace($prefix, '', $class);
        $file = __DIR__ . '/../src/' . str_replace('\\', '/', $relative) . '.php';
        if (file_exists($file)) {
            require $file;
        }
    }
});

\Nook\Config::load(__DIR__ . '/../.env');

$database = new \Nook\Database();

// Auto-initialize the SQLite database from schema.sql if tables are missing.
$schemaFile = __DIR__ . '/../schema.sql';
if (file_exists($schemaFile) && !$database->fetch("SELECT name FROM sqlite_master WHERE type='table' AND name='users'")) {
    $sql = file_get_contents($schemaFile);
    // Strip full-line SQL comments so preceding remarks don't break statement splitting.
    $lines = [];
    foreach (explode("\n", $sql) as $line) {
        $t = ltrim($line);
        if ($t === '' || str_starts_with($t, '--')) {
            continue;
        }
        $lines[] = $line;
    }
    $sql = implode("\n", $lines);
    $statements = array_map('trim', explode(';', $sql));
    foreach ($statements as $stmt) {
        if ($stmt !== '') {
            try {
                $database->query($stmt);
            } catch (\Throwable $e) {
                // Non-fatal during auto-init; table may already exist.
            }
        }
    }
}
$auth = new \Nook\Auth($database);
$badge = new \Nook\Badge($database, $auth);
$book = new \Nook\Book($database, $badge, $auth);

register('db', $database);
register('auth', $auth);
register('book', $book);
register('badge', $badge);

$auth->ensureSessionStarted();

// Shortcut accessors (global namespace)
function db(): \Nook\Database { return app('db'); }
function auth(): \Nook\Auth { return app('auth'); }
function book(): \Nook\Book { return app('book'); }
function badge(): \Nook\Badge { return app('badge'); }

// Seed badge catalog on first request
badge()->seedCatalog();

// Admin bootstrap account (created once)
$adminUser = $database->fetch('SELECT id FROM users WHERE username = ?', [\Nook\Config::string('ADMIN_USERNAME', 'vaibhav')]);
if (!$adminUser) {
    $adminId = $auth->register(
        \Nook\Config::string('ADMIN_USERNAME', 'vaibhav'),
        'vaibhav@nook.local',
        \Nook\Config::string('ADMIN_PASSWORD', 'thisisforbooks1234db')
    );
    $database->update('users', ['role' => 'admin', 'updated_at' => date('Y-m-d H:i:s')], 'id = ?', [$adminId]);
}

define('APP_NAME', \Nook\Config::string('APP_NAME', 'Nook'));
define('BASE_URL', baseUrl());
