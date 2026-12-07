<?php

namespace App\Harvest;

use App\Catalog\Ingestion\Deduplicator;
use App\Harvest\Models\RawRecord;

/**
 * Fills in what the metadata-only providers already gave the catalogue: the description and the cover URL of the matching production story,
 * found by the catalogue's own deduplicator. Nothing is fetched; a record with no match is left as it is.
 */
final class HarvestEnricher
{
    public function __construct(private readonly Deduplicator $production) {}

    public function enrich(RawRecord $record): void
    {
        $media = $this->production->match(HarvestDeduplicator::normalized($record));

        if ($media === null) {
            return;
        }

        $record->update(['payload' => [...$record->payload, 'enriched' => ['description' => $media->description, 'cover_url' => $media->coverSourceUrl()]]]);
    }
}
