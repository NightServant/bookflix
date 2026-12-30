<?php

namespace App\Platforms\Releases;

use App\Catalog\Providers\MangaUpdates\MangaUpdatesProvider;
use App\Catalog\Providers\MetadataProvider;
use App\Catalog\Providers\ProviderBudget;

/**
 * MangaUpdates' `latest_chapter`: the highest chapter it has seen released, for series still running too. It counts releases anywhere, so it can be
 * ahead of the official platform (P9-R17).
 */
final class MangaUpdatesReleases extends ProviderReleases
{
    public function __construct(ProviderBudget $budget, private readonly MangaUpdatesProvider $provider)
    {
        parent::__construct($budget);
    }

    protected function provider(): MetadataProvider
    {
        return $this->provider;
    }

    protected function field(): string
    {
        return 'latest_chapter';
    }
}
