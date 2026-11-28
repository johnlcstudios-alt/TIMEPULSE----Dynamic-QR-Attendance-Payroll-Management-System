<?php

declare(strict_types=1);

use App\Core\Env;
use App\Core\Session;

if (!function_exists('e')) {
    /** HTML-escape a value for safe output. */
    function e(mixed $value): string
    {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('config')) {
    function config(string $key, mixed $default = null): mixed
    {
        static $configs = [];
        $parts = explode('.', $key, 2);
        $file = $parts[0];
        if (!isset($configs[$file])) {
            $path = BASE_PATH . '/config/' . $file . '.php';
            $configs[$file] = is_file($path) ? require $path : [];
        }
        if (count($parts) === 1) {
            return $configs[$file];
        }
        $value = $configs[$file];
        foreach (explode('.', $parts[1]) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }
        return $value;
    }
}

if (!function_exists('env')) {
    function env(string $key, ?string $default = null): ?string
    {
        return Env::get($key, $default);
    }
}

if (!function_exists('base_url')) {
    /** Base URL of the public directory, e.g. /TIMEPULSE/public */
    function base_url(): string
    {
        static $base = null;
        if ($base === null) {
            $script = $_SERVER['SCRIPT_NAME'] ?? '/index.php';
            $dir = rtrim(str_replace('\\', '/', dirname($script)), '/');
            if ($dir === '/' || $dir === '.') {
                $dir = '';
            }
            $base = $dir;
        }
        return $base;
    }
}

if (!function_exists('url')) {
    function url(string $path = '/'): string
    {
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }
        $path = '/' . ltrim($path, '/');
        if ($path === '/index.php' || $path === '/') {
            return base_url() . '/';
        }
        return base_url() . $path;
    }
}

if (!function_exists('asset')) {
    function asset(string $path): string
    {
        return base_url() . '/assets/' . ltrim($path, '/');
    }
}

if (!function_exists('old')) {
    /** Get previously submitted (flash) input for form repopulation. */
    function old(string $key, mixed $default = ''): mixed
    {
        $old = Session::get('_old_input', []);
        return $old[$key] ?? $default;
    }
}

if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        return Session::csrfToken();
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        return '<input type="hidden" name="_token" value="' . e(csrf_token()) . '">';
    }
}

if (!function_exists('auth_user')) {
    function auth_user(): ?array
    {
        return \App\Core\Auth::user();
    }
}

if (!function_exists('money')) {
    /** Format a decimal amount for display. */
    function money(mixed $amount, string $currency = 'PHP'): string
    {
        return $currency . ' ' . number_format((float)$amount, 2);
    }
}

if (!function_exists('now_utc')) {
    function now_utc(): string
    {
        return gmdate('Y-m-d H:i:s');
    }
}
