<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Application logging: file + system_logs table.
 */
final class Logger
{
    public static function info(string $message, array $context = []): void
    {
        self::log('info', $message, $context);
    }

    public static function warning(string $message, array $context = []): void
    {
        self::log('warning', $message, $context);
    }

    public static function error(string $message, array $context = []): void
    {
        self::log('error', $message, $context);
    }

    public static function security(string $message, array $context = []): void
    {
        self::log('security', $message, $context);
    }

    private static function log(string $level, string $message, array $context): void
    {
        if (!defined('BASE_PATH')) {
            define('BASE_PATH', dirname(__DIR__, 2));
        }
        $line = sprintf(
            "[%s] %s: %s %s\n",
            gmdate('Y-m-d H:i:s'),
            strtoupper($level),
            $message,
            $context !== [] ? json_encode($context, JSON_UNESCAPED_SLASHES) : ''
        );
        @file_put_contents(BASE_PATH . '/storage/logs/app.log', $line, FILE_APPEND | LOCK_EX);

        try {
            if (Database::tableExists('system_logs')) {
                Database::insert('system_logs', [
                    'level' => $level,
                    'channel' => $context['channel'] ?? 'app',
                    'message' => substr($message, 0, 500),
                    'context' => json_encode($context, JSON_UNESCAPED_SLASHES),
                    'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
                    'created_at' => now_utc(),
                ]);
            }
        } catch (\Throwable) {
            // Never let logging break the request.
        }
    }
}
