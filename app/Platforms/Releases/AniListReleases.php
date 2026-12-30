<?php

namespace App\Platforms\Releases;

use App\Catalog\Providers\AniList\AniListProvider;
use App\Catalog\Providers\MetadataProvider;
use App\Catalog\Providers\ProviderBudget;

/**
 * AniList's `chapters`: the chapter count, which it gives only once a series is complete.
 */
final class AniListReleases extends ProviderReleases
{
    public function __construct(ProviderBudget $budget, private readonly AniListProvider $provider)
    {
        parent::__construct($budget);
    }

    protected function provider(): MetadataProvider
    {
        return $this->provider;
    }

    protected function field(): string
    {
        return 'chapters';
    }
}
