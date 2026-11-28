<?php

declare(strict_types=1);

/**
 * TIMEPULSE front controller.
 * All HTTP requests are routed through this file.
 */

define('TIMEPULSE_START', microtime(true));

// Resolve project root (public/ is the web root).
define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/vendor/autoload.php';

use App\Core\Application;

try {
    $app = new Application(BASE_PATH);
    $app->run();
} catch (Throwable $e) {
    // Last-resort handler: never leak internals to the client.
    http_response_code(500);
    error_log('[TIMEPULSE FATAL] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    if (getenv('APP_DEBUG') === 'true') {
        echo '<pre>' . htmlspecialchars($e->getMessage() . "\n" . $e->getTraceAsString(), ENT_QUOTES, 'UTF-8') . '</pre>';
    } else {
        echo '<!doctype html><html><head><title>Server Error</title></head><body style="font-family:sans-serif;text-align:center;padding:60px"><h1>Something went wrong</h1><p>Please try again later.</p></body></html>';
    }
}
