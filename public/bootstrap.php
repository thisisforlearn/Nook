<?php
// public/bootstrap.php - Nook application bootstrap (global namespace)
// Every public page requires this once.

declare(strict_types=1);

// Ensure a valid timezone even if php.ini has an invalid value (e.g. "IST").
if (!ini_get('date.timezone')) {
    date_default_timezone_set('UTC');
}
// Never expose PHP errors to the browser.
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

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

// Load config: real environment variables take precedence over .env file.
\Nook\Config::load(__DIR__ . '/../.env');

// Respect real env vars first, then fall back to .env values.
$envUsername = getenv('ADMIN_USERNAME') ?: ($_ENV['ADMIN_USERNAME'] ?? null) ?: ($_SERVER['ADMIN_USERNAME'] ?? null);
$envPassword = getenv('ADMIN_PASSWORD') ?: ($_ENV['ADMIN_PASSWORD'] ?? null) ?: ($_SERVER['ADMIN_PASSWORD'] ?? null);
$adminUsername = $envUsername ?: \Nook\Config::string('ADMIN_USERNAME', '');
$adminPassword = $envPassword ?: \Nook\Config::string('ADMIN_PASSWORD', '');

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
    $initFailed = false;
    foreach ($statements as $stmt) {
        if ($stmt !== '') {
            try {
                $database->query($stmt);
            } catch (\Throwable $e) {
                error_log('Nook schema init error: ' . $e->getMessage());
                $initFailed = true;
            }
        }
    }
    if ($initFailed) {
        http_response_code(500);
        echo 'Nook database initialization failed. Check server logs.';
        exit;
    }
}

$auth = new \Nook\Auth($database);
$badge = new \Nook\Badge($database, $auth);
$book = new \Nook\Book($database, $badge, $auth);

register('db', $database);
register('auth', $auth);
register('book', $book);
register('badge', $badge);

// Session start is lazy: helpers and auth call it only when a request actually
// needs session state. This avoids opening/locking a session file on every
// static or anonymous request (a real win on phone storage).

// Shortcut accessors (global namespace)
function db(): \Nook\Database { return app('db'); }
function auth(): \Nook\Auth { return app('auth'); }
function book(): \Nook\Book { return app('book'); }
function badge(): \Nook\Badge { return app('badge'); }

// Seed badge catalog only if empty (avoids 8 queries on every request).
badge()->seedCatalog();

// Admin bootstrap account (created once, only if credentials are explicitly configured).
// Never auto-create with default credentials — that is a security backdoor.
if ($adminUsername && $adminPassword) {
    $adminUser = $database->fetch('SELECT id FROM users WHERE username = ?', [$adminUsername]);
    if (!$adminUser) {
        $adminId = $auth->register(
            $adminUsername,
            'vaibhav@nook.local',
            $adminPassword
        );
        $database->update('users', ['role' => 'admin', 'updated_at' => date('Y-m-d H:i:s')], 'id = ?', [$adminId]);
    } elseif ($database->fetch('SELECT role FROM users WHERE id = ?', [$adminUser['id']])['role'] !== 'admin') {
        $database->update('users', ['role' => 'admin', 'updated_at' => date('Y-m-d H:i:s')], 'id = ?', [$adminUser['id']]);
    }
}

define('APP_NAME', \Nook\Config::string('APP_NAME', 'Nook'));

// BASE_URL: derive from the actual request so Cloudflare tunnel / LAN / localhost
// all work. APP_URL is only an explicit override when deliberately configured.
$explicitBase = baseUrl();
if ($explicitBase !== '') {
    define('BASE_URL', $explicitBase);
} else {
    $forwarded = strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '');
    $scheme = $forwarded !== ''
        ? $forwarded
        : ((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http');
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost:8080';
    define('BASE_URL', $scheme . '://' . rtrim($host, '/'));
}
