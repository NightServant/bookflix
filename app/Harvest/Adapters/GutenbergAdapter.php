<?php

namespace App\Harvest\Adapters;

use App\Catalog\Data\NormalizedMedia;
use App\Catalog\Data\ProviderRecord;
use App\Catalog\Providers\Gutenberg\GutenbergProvider;
use App\Catalog\Providers\Gutenberg\GutenbergRights;
use App\Catalog\Providers\MetadataProvider;
use App\Catalog\Providers\SendsProviderRequests;
use App\Harvest\Contracts\HarvestAdapter;
use App\Harvest\Data\HarvestBatch;
use App\Harvest\Data\HarvestFileOffer;
use App\Harvest\Data\RightsStatement;
use App\Harvest\Models\Source;
use App\Reader\ContentFetchRefused;
use Illuminate\Support\Facades\Http;

/**
 * Project Gutenberg through the existing provider: its official catalogue file for the records and each book's own RDF record for the rights.
 * The site itself is never crawled.
 */
final class GutenbergAdapter implements HarvestAdapter
{
    use OffersFilesOnOwnHosts, SendsProviderRequests;

    public function __construct(private readonly GutenbergProvider $provider) {}

    public function key(): string
    {
        return 'gutenberg';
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
     * The `dcterms:rights` of the book's RDF record, about the USA. No record, or one that cannot be read, is no statement at all, which the
     * licence gate sends to review.
     */
    public function rights(ProviderRecord $record): RightsStatement
    {
        if (! ctype_digit($record->externalId)) {
            return new RightsStatement(null);
        }

        $url = GutenbergRights::url($record->externalId);
        $response = $this->send(fn () => Http::withUserAgent((string) config('bookflix.provider_user_agent'))->timeout(30)->retry(0)->get($url));

        if ($response->status() === 404) {
            return new RightsStatement(null, $url);
        }

        try {
            $text = trim(implode("\n", GutenbergRights::parse($response->body())));
        } catch (ContentFetchRefused) {
            return new RightsStatement(null, $url);
        }

        return $text === '' ? new RightsStatement(null, $url) : new RightsStatement($text, $url, 'US');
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
        return array_values(array_filter(config()->array('bookflix.providers.gutenberg.allowed_hosts', []), is_string(...)));
    }

    public function metadataProvider(): MetadataProvider
    {
        return $this->provider;
    }
}
