<?php

namespace App\Reader;

use Illuminate\Support\Facades\Cache;

/**
 * Keeps requests to one provider host at least `bookflix.reader.fetch.pace_seconds` apart, whichever worker sends them, so a bulk download of
 * thousands of public-domain files is as slow as the provider asks (Project Gutenberg's robot policy waits 2 s between files).
 */
final class FetchPace
{
    /**
     * Waits until the host's last request is `pace_seconds` old, then records this one. Throws LockTimeoutException after a minute in line.
     */
    public static function wait(string $host): void
    {
        $seconds = (float) config('bookflix.reader.fetch.pace_seconds');
        $last = 'fetch-pace:last:'.$host;

        Cache::lock('fetch-pace:'.$host, 30)->block(60, function () use ($seconds, $last): void {
            $wait = (float) Cache::get($last, 0.0) + $seconds - microtime(true);

            if ($wait > 0) {
                usleep((int) ($wait * 1_000_000));
            }

            Cache::put($last, microtime(true), 300);
        });
    }
}
