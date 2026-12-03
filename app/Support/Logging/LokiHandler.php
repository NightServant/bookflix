<?php

namespace App\Support\Logging;

use Illuminate\Support\Facades\Http;
use Monolog\Handler\AbstractProcessingHandler;
use Monolog\Level;
use Monolog\LogRecord;
use Throwable;

/**
 * Pushes log records to a Loki endpoint (Grafana Cloud's free plan, or a self-hosted Loki) over its HTTP push API, with Laravel's HTTP client.
 *
 * Wrap it in a BufferHandler: `handleBatch()` then sends everything a request logged as ONE push. Labels are few and low-cardinality (app, env, channel, level
 * and the event name); everything that varies (route, IP, user id, status) is in the line, which is the record's JSON context as it is. Authentication is
 * basic (Grafana Cloud: the numeric user id and a token) or, with no user, a bearer token, or none.
 *
 * A security event must never break or slow a response, so a push has short timeouts and any failure (connection, timeout, a 4xx or 5xx) is swallowed and
 * reported as one short line through error_log(): the status or the exception's class, never the payload, the URL's credentials or the token.
 */
class LokiHandler extends AbstractProcessingHandler
{
    /** @param  array<string, string>  $labels  labels every stream carries; the level and the event are added per record */
    public function __construct(
        private readonly string $url,
        private readonly ?string $user,
        private readonly ?string $token,
        private readonly array $labels = [],
        int|string|Level $level = Level::Info,
        bool $bubble = true,
    ) {
        parent::__construct($level, $bubble);
    }

    protected function write(LogRecord $record): void
    {
        $this->handleBatch([$record]);
    }

    /**
     * @param  list<LogRecord>  $records
     */
    public function handleBatch(array $records): void
    {
        $streams = [];

        foreach ($records as $record) {
            if (! $this->isHandling($record)) {
                continue;
            }

            $labels = [...$this->labels, 'level' => strtolower($record->level->getName()), 'event' => (string) ($record->context['event'] ?? 'unknown')];
            ksort($labels);
            $key = json_encode($labels);

            $streams[$key] ??= ['stream' => $labels, 'values' => []];
            $streams[$key]['values'][] = [$this->nanoseconds($record), (string) json_encode($record->context, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)];
        }

        if ($streams !== []) {
            $this->push(array_values($streams));
        }
    }

    /**
     * @param  list<array{stream: array<string, string>, values: list<array{string, string}>}>  $streams
     */
    private function push(array $streams): void
    {
        try {
            $request = Http::connectTimeout(2)->timeout(3)->asJson();

            $request = match (true) {
                filled($this->user) && filled($this->token) => $request->withBasicAuth((string) $this->user, (string) $this->token),
                filled($this->token) => $request->withToken((string) $this->token),
                default => $request,
            };

            $response = $request->post(rtrim($this->url, '/').'/loki/api/v1/push', ['streams' => $streams]);

            if ($response->failed()) {
                error_log("Loki push refused the security log: HTTP {$response->status()}");
            }
        } catch (Throwable $e) {
            error_log('Loki push of the security log failed: '.$e::class);
        }
    }

    /** Loki wants the time as a string of nanoseconds since the epoch. */
    private function nanoseconds(LogRecord $record): string
    {
        return sprintf('%d%09d', $record->datetime->getTimestamp(), (int) $record->datetime->format('u') * 1000);
    }
}
