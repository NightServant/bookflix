<?php

namespace App\Support\Logging;

use Monolog\Formatter\JsonFormatter;
use Monolog\Handler\BufferHandler;
use Monolog\Handler\StreamHandler;
use Monolog\Level;
use Monolog\Logger;

/**
 * Builds the `security` log channel for a host without a writable log file (Vercel): every line goes to stderr, which shows in the platform's runtime logs, and,
 * when a Loki URL is configured, also to Loki, buffered so one request makes one push (flushed when the request ends: see SecurityLog::flush()).
 * With no Loki URL the channel is stderr alone. Use it with `LOG_SECURITY_CHANNEL_DRIVER=custom`, the default when APP_ENV is production.
 */
class SecurityChannel
{
    /** @param  array<string, mixed>  $config */
    public function __invoke(array $config): Logger
    {
        $level = Level::Info; // the security log is always info and up: its lines are warnings
        $logger = new Logger('security');

        $stderr = new StreamHandler((string) ($config['stream'] ?? 'php://stderr'), $level);
        $stderr->setFormatter(new JsonFormatter);
        $logger->pushHandler($stderr);

        if (filled($config['url'] ?? null)) {
            $loki = new LokiHandler(
                (string) $config['url'],
                $config['user'] ?? null,
                $config['token'] ?? null,
                ['app' => 'bookflix', 'env' => (string) config('app.env'), 'channel' => 'security'],
                $level,
            );

            // 50 records at most are held; a request logs a handful. The buffer also flushes itself when PHP shuts down.
            $logger->pushHandler(new BufferHandler($loki, 50, $level, true, true));
        }

        return $logger;
    }
}
