<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Loads environment variables from the .env file and exposes config values.
 */
final class Env
{
    private static array $vars = [];
    private static bool $loaded = false;

    public static function load(string $basePath): void
    {
        if (self::$loaded) {
            return;
        }
        self::$loaded = true;

        $envFile = $basePath . '/.env';
        if (!is_file($envFile)) {
            $envFile = $basePath . '/.env.example';
        }
        if (is_file($envFile)) {
            $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
            foreach ($lines as $line) {
                $line = trim($line);
                if ($line === '' || str_starts_with($line, '#')) {
                    continue;
                }
                $pos = strpos($line, '=');
                if ($pos === false) {
                    continue;
                }
                $key = trim(substr($line, 0, $pos));
                $value = trim(substr($line, $pos + 1));
                // Strip surrounding quotes.
                if (strlen($value) >= 2 && (($value[0] === '"' && str_ends_with($value, '"')) || ($value[0] === "'" && str_ends_with($value, "'")))) {
                    $value = substr($value, 1, -1);
                }
                // Real environment variables always win over .env values.
                if (getenv($key) === false) {
                    self::$vars[$key] = $value;
                }
            }
        }
        // Overlay real environment variables / $_ENV.
        foreach (array_merge($_ENV, []) as $k => $v) {
            if (is_string($v)) {
                self::$vars[$k] = $v;
            }
        }
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        $envValue = getenv($key);
        $value = $envValue !== false && $envValue !== '' ? $envValue : (self::$vars[$key] ?? null);
        if ($value === false || $value === null || $value === '') {
            return $default;
        }
        return (string)$value;
    }

    /**
     * Set/override a variable at runtime (used by the test bootstrap).
     */
    public static function set(string $key, string $value): void
    {
        self::load(dirname(__DIR__, 2));
        self::$vars[$key] = $value;
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $v = self::get($key);
        if ($v === null) {
            return $default;
        }
        return in_array(strtolower($v), ['1', 'true', 'yes', 'on'], true);
    }

    public static function int(string $key, int $default = 0): int
    {
        $v = self::get($key);
        return $v === null ? $default : (int)$v;
    }
}
