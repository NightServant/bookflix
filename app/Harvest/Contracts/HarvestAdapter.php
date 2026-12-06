<?php

namespace App\Harvest\Contracts;

use App\Catalog\Data\NormalizedMedia;
use App\Catalog\Data\ProviderRecord;
use App\Catalog\Providers\MetadataProvider;
use App\Catalog\Providers\ProviderUnavailable;
use App\Catalog\Providers\RateLimitedByProvider;
use App\Harvest\Data\HarvestBatch;
use App\Harvest\Data\HarvestFileOffer;
use App\Harvest\Data\RightsStatement;
use App\Harvest\Models\Source;

/**
 * How the harvester reads one kind of source. The adapters for catalogues Bookflix already imports wrap the existing provider and add no
 * parsing of their own. `HarvestAdapters::for()` hands out an adapter bound to its source, so `allowedHosts()` and `fileOffer()` can follow
 * the hosts that source's vetting lists.
 */
interface HarvestAdapter
{
    public function key(): string;

    /**
     * This adapter bound to one source. Adapters that do not depend on the source row return themselves.
     */
    public function forSource(Source $source): static;

    /**
     * One page of records, from the source's incremental state (`sources.incremental`) and the previous page's token (null to start).
     *
     * @throws RateLimitedByProvider
     * @throws ProviderUnavailable
     */
    public function fetch(Source $source, ?string $pageToken): HarvestBatch;

    /**
     * The source's own statement of the record's rights. May read the source's official record of it.
     *
     * @throws RateLimitedByProvider
     * @throws ProviderUnavailable
     */
    public function rights(ProviderRecord $record): RightsStatement;

    /**
     * The record's file, or null when it has none or it is not on a host this adapter owns. Pure mapping, no I/O.
     */
    public function fileOffer(ProviderRecord $record): ?HarvestFileOffer;

    /**
     * Pure mapping, no I/O.
     */
    public function normalize(ProviderRecord $record): NormalizedMedia;

    /**
     * The only hosts a file may be fetched from, lowercased.
     *
     * @return list<string>
     */
    public function allowedHosts(): array;

    /**
     * The wrapped provider the ingestion pipeline imports with on promotion; null for a skeleton with none.
     */
    public function metadataProvider(): ?MetadataProvider;
}
