<?php

namespace App\Catalog\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\RateLimiter;

/**
 * One provider's requests per minute (`provider:{key}`, the bucket its sync jobs draw from), for a caller that asks a provider outside a sync.
 */
class ProviderBudget
{
    /**
     * Take one request. False when none is left this minute; a provider with no limit always has one.
     *
     * @phpstan-impure
     */
    public function take(string $key): bool
    {
        $limit = $this->limit($key);

        if ($limit === null) {
            return true;
        }

        if (RateLimiter::tooManyAttempts($this->bucket($key, $limit), $limit->maxAttempts)) {
            return false;
        }

        RateLimiter::hit($this->bucket($key, $limit), $limit->decaySeconds);

        return true;
    }

    /**
     * Seconds until the next request may be made, 0 when one may be made now.
     */
    public function wait(string $key): int
    {
        $limit = $this->limit($key);

        return $limit !== null && RateLimiter::tooManyAttempts($this->bucket($key, $limit), $limit->maxAttempts)
            ? RateLimiter::availableIn($this->bucket($key, $limit))
            : 0;
    }

    private function limit(string $key): ?Limit
    {
        $limiter = RateLimiter::limiter("provider:{$key}");
        $limit = $limiter === null ? null : $limiter();

        return $limit instanceof Limit ? $limit : null;
    }

    private function bucket(string $key, Limit $limit): string
    {
        return md5("provider:{$key}".$limit->key);
    }
}
