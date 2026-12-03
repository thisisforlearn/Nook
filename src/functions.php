<?php
// src/functions.php - Shared helpers for Nook

declare(strict_types=1);

if (!function_exists('h')) {
    function h(?string $value, bool $attr = false): string
    {
        if ($value === null) {
            return '';
        }
        $flags = $attr ? ENT_QUOTES | ENT_SUBSTITUTE : ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5;
        return htmlspecialchars((string) $value, $flags, 'UTF-8');
    }
}

if (!function_exists('app')) {
    $container = [];

    function app(string $id): mixed
    {
        global $container;
        if (!isset($container[$id])) {
            throw new \RuntimeException("Service '$id' is not registered.");
        }
        return $container[$id];
    }

    function register(string $id, mixed $service): void
    {
        global $container;
        $container[$id] = $service;
    }
}

// Route every session start through Auth so cookie params stay hardened (HttpOnly,
// SameSite, Secure behind TLS). Auth is registered by bootstrap before helpers run.
if (!function_exists('ensure_session')) {
    function ensure_session(): void
    {
        if (session_status() !== PHP_SESSION_NONE) {
            return;
        }
        if (function_exists('app')) {
            try {
                $a = app('auth');
                if ($a instanceof \Nook\Auth) {
                    $a->ensureSessionStarted();
                    return;
                }
            } catch (\Throwable $e) {
                // fall through
            }
        }
        session_start();
    }
}

if (!function_exists('csrfToken')) {
    function csrfToken(): string
    {
        ensure_session();
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
}

if (!function_exists('csrfCheck')) {
    function csrfCheck(string $token): bool
    {
        ensure_session();
        $expected = $_SESSION['csrf_token'] ?? '';
        if (!$token || !$expected || !hash_equals($expected, $token)) {
            return false;
        }
        return true;
    }
}

if (!function_exists('redirect')) {
    function redirect(string $url): void
    {
        header('Location: ' . $url);
        exit;
    }
}

if (!function_exists('flash')) {
    function flash(string $key = 'message', ?string $value = null): ?string
    {
        ensure_session();
        if ($value !== null) {
            $_SESSION['flash'][$key] = $value;
            return null;
        }
        $msg = $_SESSION['flash'][$key] ?? null;
        unset($_SESSION['flash'][$key]);
        return $msg;
    }
}

if (!function_exists('baseUrl')) {
    function baseUrl(): string
    {
        return rtrim(\Nook\Config::string('APP_URL', ''), '/');
    }
}

if (!function_exists('url')) {
    function url(string $path): string
    {
        $base = rtrim(baseUrl(), '/');
        $path = ltrim($path, '/');
        return $base === '' ? '/' . $path : $base . '/' . $path;
    }
}

if (!function_exists('asset')) {
    function asset(string $path): string
    {
        return url($path);
    }
}
