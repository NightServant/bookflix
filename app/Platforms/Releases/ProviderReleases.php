<?php

namespace App\Platforms\Releases;

use App\Catalog\Providers\MetadataProvider;
use App\Catalog\Providers\ProviderBudget;
use App\Catalog\Providers\RateLimitedByProvider;
use App\Models\MediaExternalId;
use App\Models\PlatformLink;
use App\Platforms\FollowProgress;
use Illuminate\Support\Sleep;

/**
 * The newest chapter a metadata provider lists for the story behind a link. It asks only a provider an admin left enabled, only for a story it knows
 * under its own id, within the provider's requests per minute, and once per story: a story on two platforms has one answer.
 */
abstract class ProviderReleases implements ReleaseSource
{
    /** @var array<string, int|null> */
    private array $answers = [];

    public function __construct(private readonly ProviderBudget $budget) {}

    abstract protected function provider(): MetadataProvider;

    /**
     * The payload's own field that holds the number.
     */
    abstract protected function field(): string;

    public function latestEpisode(PlatformLink $link): ?int
    {
        $key = $this->provider()->key();
        $known = $link->media?->externalIds->first(fn (MediaExternalId $id): bool => $id->externalSource->key === $key && $id->externalSource->enabled);

        if ($known === null) {
            return null;
        }

        if (! array_key_exists($known->external_id, $this->answers)) {
            $this->waitForTurn($key);

            $number = $this->provider()->find($known->external_id)?->payload[$this->field()] ?? null;

            // Zero, text or a number past any real series is no answer.
            $this->answers[$known->external_id] = is_int($number) && $number > 0 && $number <= FollowProgress::MAX_EPISODE ? $number : null;
        }

        return $this->answers[$known->external_id];
    }

    /**
     * Wait at most once for the provider's next free minute.
     */
    private function waitForTurn(string $key): void
    {
        if ($this->budget->take($key)) {
            return;
        }

        Sleep::for(max(1, $this->budget->wait($key)))->seconds();

        if (! $this->budget->take($key)) {
            throw new RateLimitedByProvider($this->budget->wait($key));
        }
    }
}
