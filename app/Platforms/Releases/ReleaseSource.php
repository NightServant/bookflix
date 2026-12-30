<?php

namespace App\Platforms\Releases;

use App\Catalog\Providers\ProviderUnavailable;
use App\Catalog\Providers\RateLimitedByProvider;
use App\Models\PlatformLink;

/**
 * Somewhere a series' newest episode number can be read from: release data of a provider with an official API, never the platform's own pages.
 */
interface ReleaseSource
{
    /**
     * The newest episode, or null when this source does not know the series or its number.
     *
     * @throws RateLimitedByProvider
     * @throws ProviderUnavailable
     */
    public function latestEpisode(PlatformLink $link): ?int;
}
