<?php

declare(strict_types=1);

/**
 * TIMEPULSE mail queue flusher.
 * Sends queued emails from email_outbox over SMTP when MAIL_ENABLED=true.
 * Schedule via cron: * * * * * php /path/to/timepulse/bin/mail.php
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use App\Core\Env;
use App\Services\Mailer;

Env::load(dirname(__DIR__));
if (!defined('BASE_PATH')) {
    define('BASE_PATH', dirname(__DIR__));
}

if (!Mailer::enabled()) {
    echo "SMTP is not enabled (MAIL_ENABLED=false or MAIL_HOST empty). ",
        count(\App\Core\Database::select('SELECT id FROM email_outbox WHERE status = "queued"')),
        " email(s) remain queued in the database.\n";
    exit(0);
}

$sent = Mailer::flushQueue((int)($argv[1] ?? 25));
echo "Sent {$sent} email(s).\n";
