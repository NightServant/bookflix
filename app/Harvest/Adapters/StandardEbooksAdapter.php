<?php

namespace App\Harvest\Adapters;

use App\Catalog\Data\NormalizedMedia;
use App\Catalog\Data\ProviderRecord;
use App\Catalog\Providers\MetadataProvider;
use App\Catalog\Providers\StandardEbooks\StandardEbooksProvider;
use App\Harvest\Contracts\HarvestAdapter;
use App\Harvest\Data\HarvestBatch;
use App\Harvest\Data\HarvestFileOffer;
use App\Harvest\Data\RightsStatement;
use App\Harvest\Models\Source;

/**
 * Standard Ebooks through the existing provider's public feed. Each entry carries its own rights text, so `rights()` reads nothing more.
 */
final class StandardEbooksAdapter implements HarvestAdapter
{
    use OffersFilesOnOwnHosts;

    public function __construct(private readonly StandardEbooksProvider $provider) {}

    public function key(): string
    {
        return 'standardebooks';
    }

    public function forSource(Source $source): static
    {
        return $this;
    }

    public function fetch(Source $source, ?string $pageToken): HarvestBatch
    {
        $page = $this->provider->page($source->since(), $pageToken);

        return new HarvestBatch($page->records, $page->nextPageToken);
    }

    /**
     * The entry's own rights text, about the US, with the ebook's page as the evidence.
     */
    public function rights(ProviderRecord $record): RightsStatement
    {
        $text = is_string($record->payload['rights'] ?? null) ? trim($record->payload['rights']) : '';

        return $text === '' ? new RightsStatement(null, $record->sourceUrl) : new RightsStatement($text, $record->sourceUrl, 'US');
    }

    public function fileOffer(ProviderRecord $record): ?HarvestFileOffer
    {
        $offer = $this->provider->contentFile($record);

        return $offer === null ? null : $this->offerOnOwnHost($offer->url, $offer->format);
    }

    public function normalize(ProviderRecord $record): NormalizedMedia
    {
        return $this->provider->normalize($record);
    }

    public function allowedHosts(): array
    {
        return array_values(array_filter(config()->array('bookflix.providers.standardebooks.allowed_hosts', []), is_string(...)));
    }

    public function metadataProvider(): MetadataProvider
    {
        return $this->provider;
    }
}
