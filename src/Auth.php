<?php
// src/Auth.php - Authentication and session handling for Nook

declare(strict_types=1);

namespace Nook;

use InvalidArgumentException;

class Auth
{
    private Database $db;

    public const LOGIN_MAX_ATTEMPTS = 5;
    public const LOGIN_LOCKOUT_SECONDS = 900;

    public function __construct(Database $db)
    {
        $this->db = $db;
    }

    public function ensureSessionStarted(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            // Trust proxy headers so cookies stay Secure behind Cloudflare tunnel.
            $forwarded = strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '');
            $cf = $_SERVER['HTTP_CF_VISITOR'] ?? '';
            $secure = $forwarded === 'https'
                || str_contains($cf, '"https"')
                || (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
            session_set_cookie_params([
                'lifetime' => (int) Config::get('SESSION_LIFETIME', 1209600),
                'path' => '/',
                'domain' => '',
                'secure' => $secure,
                'httponly' => true,
                'samesite' => 'Strict',
            ]);
            session_start();
        }
    }

    public function checkLoginRateLimit(string $username): void
    {
        $row = $this->db->fetch(
            'SELECT COUNT(*) AS c, MAX(attempted_at) AS last_attempt
             FROM login_attempts WHERE username = ?',
            [$username]
        );
        if ($row && (int) $row['c'] >= self::LOGIN_MAX_ATTEMPTS) {
            $last = strtotime($row['last_attempt'] ?? '');
            if ($last && time() - $last < self::LOGIN_LOCKOUT_SECONDS) {
                throw new InvalidArgumentException('Too many failed login attempts. Try again later.');
            }
            // Reset stale attempts
            $this->db->delete('login_attempts', 'username = ?', [$username]);
        }
    }

    public function login(string $username, string $password): array
    {
        $this->ensureSessionStarted();
        $this->checkLoginRateLimit($username);

        $user = $this->db->fetch(
            'SELECT * FROM users WHERE username = ?',
            [$username]
        );

        if (!$user || !password_verify($password, $user['password_hash'])) {
            $this->db->insert('login_attempts', [
                'username' => $username,
                'attempted_at' => date('Y-m-d H:i:s'),
            ]);
            throw new InvalidArgumentException('Invalid username or password.');
        }

        $this->db->delete('login_attempts', 'username = ?', [$username]);
        $this->regenerateSession();
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['role'] = $user['role'];
        $_SESSION['logged_in_at'] = time();

        return $user;
    }

    public function logout(): void
    {
        $_SESSION = [];
        if (isset($_COOKIE[session_name()])) {
            setcookie(session_name(), '', time() - 3600, '/');
        }
        session_destroy();
    }

    public function isLoggedIn(): bool
    {
        $this->ensureSessionStarted();
        return !empty($_SESSION['user_id']);
    }

    public function isAdmin(): bool
    {
        return !empty($_SESSION['role']) && $_SESSION['role'] === 'admin';
    }

    public function userId(): int
    {
        return (int) ($_SESSION['user_id'] ?? 0);
    }

    public function username(): string
    {
        return (string) ($_SESSION['username'] ?? '');
    }

    public function requireAuth(): void
    {
        if (!$this->isLoggedIn()) {
            $base = defined('BASE_URL') ? BASE_URL : '';
            $target = $base . '/login.php?redirect=' . rawurlencode($_SERVER['REQUEST_URI'] ?? '/');
            header('Location: ' . $target, true, 302);
            exit;
        }
    }

    public function requireAdmin(): void
    {
        $this->requireAuth();
        if (!$this->isAdmin()) {
            $base = defined('BASE_URL') ? BASE_URL : '';
            header('Location: ' . $base . '/index.php', true, 302);
            exit;
        }
    }

    public function changePassword(int $userId, string $currentPassword, string $newPassword): void
    {
        $user = $this->db->fetch('SELECT password_hash FROM users WHERE id = ?', [$userId]);
        if (!$user || !password_verify($currentPassword, $user['password_hash'])) {
            throw new InvalidArgumentException('Current password is incorrect.');
        }
        if (strlen($newPassword) < 8) {
            throw new InvalidArgumentException('New password must be at least 8 characters.');
        }
        $this->db->update(
            'users',
            ['password_hash' => password_hash($newPassword, PASSWORD_DEFAULT), 'updated_at' => date('Y-m-d H:i:s')],
            'id = ?',
            [$userId]
        );
    }

    public function register(string $username, string $email, string $password): int
    {
        if (strlen($username) < 3) {
            throw new InvalidArgumentException('Username must be at least 3 characters.');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Invalid email address.');
        }
        if (strlen($password) < 8) {
            throw new InvalidArgumentException('Password must be at least 8 characters.');
        }
        if ($this->db->fetch('SELECT id FROM users WHERE username = ?', [$username])) {
            throw new InvalidArgumentException('Username already taken.');
        }
        if ($this->db->fetch('SELECT id FROM users WHERE email = ?', [$email])) {
            throw new InvalidArgumentException('Email already registered.');
        }

        return $this->db->insert('users', [
            'username' => $username,
            'email' => $email,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'role' => 'reader',
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
    }

    private function regenerateSession(): void
    {
        session_regenerate_id(true);
    }
}
