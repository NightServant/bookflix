<?php

namespace App\Harvest\Adapters;

use App\Catalog\Data\NormalizedCreator;
use App\Catalog\Data\NormalizedMedia;
use App\Catalog\Data\ProviderRecord;
use App\Catalog\Providers\MetadataProvider;
use App\Catalog\Providers\ProviderUnavailable;
use App\Catalog\Providers\SendsProviderRequests;
use App\Enums\ContentFormat;
use App\Enums\CreatorRole;
use App\Harvest\Contracts\HarvestAdapter;
use App\Harvest\Data\HarvestBatch;
use App\Harvest\Data\HarvestFileOffer;
use App\Harvest\Data\RightsStatement;
use App\Harvest\ExcludedSources;
use App\Harvest\FileHosts;
use App\Harvest\Models\Source;
use App\Harvest\SourceRefused;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

// TODO(owner): skeleton for a feed shape that is assumed until vetting finds an official machine-readable feed (P8-R9); delete if there is none.

/**
 * A public-domain comics source read from one JSON feed at `base_url` + `vetting.feed_path`: a list of `{id, title, creators[], year, license,
 * file_url, format, url}`. The shape is assumed, not verified (P8-R9). The feed is asked conditionally (If-None-Match, If-Modified-Since from
 * `sources.incremental`), so an unchanged feed costs one short answer. Files come only from the source's own host and the file hosts its
 * vetting lists; an adapter that is not bound to a source owns no host at all. There is no wrapped provider, so a record from here can be
 * harvested and reviewed but not promoted.
 */
final class DigitalComicMuseumAdapter implements HarvestAdapter
{
    use OffersFilesOnOwnHosts, SendsProviderRequests;

    private const MAX_CREATORS = 10;

    private ?Source $source = null;

    public function key(): string
    {
        return 'digitalcomicmuseum';
    }

    public function forSource(Source $source): static
    {
        $bound = clone $this;
        $bound->source = $source;

        return $bound;
    }

    /**
     * The whole feed is one page.
     *
     * @throws SourceRefused when the feed path would leave the source's own host
     */
    public function fetch(Source $source, ?string $pageToken): HarvestBatch
    {
        if ($pageToken !== null) {
            return new HarvestBatch([]);
        }

        $url = $this->feedUrl($source);
        $headers = array_filter([
            'If-None-Match' => $source->incrementalValue('etag'),
            'If-Modified-Since' => $source->incrementalValue('last_modified'),
        ], fn (?string $value): bool => $value !== null);

        $response = $this->send(fn () => $this->client()->timeout(30)->withHeaders($headers)->withOptions(['allow_redirects' => false])->get($url));

        if ($response->status() === 304) {
            return HarvestBatch::notModified(array_filter([
                'etag' => $source->incrementalValue('etag'),
                'last_modified' => $source->incrementalValue('last_modified'),
            ], fn (?string $value): bool => $value !== null));
        }

        $data = $response->status() === 200 ? $response->json() : null;

        if (! is_array($data)) {
            throw new ProviderUnavailable("The comics feed answered HTTP {$response->status()} without a readable list.");
        }

        $items = array_is_list($data) ? $data : ($data['records'] ?? []);
        $records = [];

        foreach (is_array($items) ? $items : [] as $item) {
            $record = is_array($item) ? $this->record($item, $source) : null;

            if ($record === null) {
                Log::warning('A comics feed entry was skipped because it is malformed.', ['source' => $source->key]);

                continue;
            }

            $records[] = $record;
        }

        return new HarvestBatch($records, null, false, array_filter([
            'etag' => trim($response->header('ETag')),
            'last_modified' => trim($response->header('Last-Modified')),
        ], fn (string $value): bool => $value !== ''));
    }

    /**
     * The entry's own licence words, with its page as the evidence and the source's jurisdiction.
     */
    public function rights(ProviderRecord $record): RightsStatement
    {
        $text = $this->string($record->payload['license'] ?? null);

        return new RightsStatement($text, $record->sourceUrl, $text === null ? null : $this->source?->jurisdiction);
    }

    public function fileOffer(ProviderRecord $record): ?HarvestFileOffer
    {
        $format = ContentFormat::tryFrom(strtolower((string) $this->string($record->payload['format'] ?? null)));

        if (! in_array($format, [ContentFormat::Cbz, ContentFormat::Pdf, ContentFormat::Epub], true)) {
            return null;
        }

        return $this->offerOnOwnHost($record->payload['file_url'] ?? null, $format, $record->payload['sha256'] ?? null);
    }

    public function normalize(ProviderRecord $record): NormalizedMedia
    {
        $payload = $record->payload;
        $creators = is_array($payload['creators'] ?? null) ? $payload['creators'] : [];
        $year = $payload['year'] ?? null;

        return new NormalizedMedia(
            title: (string) $this->string($payload['title'] ?? null),
            mediaTypeSlug: 'comic-book',
            creators: array_map(
                fn (string $name) => new NormalizedCreator($name, CreatorRole::Author),
                array_slice(array_values(array_filter(array_map($this->string(...), $creators))), 0, self::MAX_CREATORS),
            ),
            publicationYear: is_int($year) && $year >= 1800 && $year <= 2100 ? $year : null,
            sourceUrl: $record->sourceUrl,
        );
    }

    /**
     * The bound source's own host and the file hosts its vetting lists; none when unbound.
     */
    public function allowedHosts(): array
    {
        if ($this->source === null) {
            return [];
        }

        $hosts = [ExcludedSources::hostOf($this->source->base_url), ...array_map(ExcludedSources::normalizeHost(...), $this->source->fileHosts())];

        return array_values(array_unique(array_filter($hosts, fn (?string $host): bool => $host !== null && $host !== '' && ExcludedSources::hostReason($host) === null)));
    }

    public function metadataProvider(): ?MetadataProvider
    {
        return null;
    }

    /**
     * `base_url` + `vetting.feed_path`, refused unless it stays on the source's own https host.
     */
    private function feedUrl(Source $source): string
    {
        $path = $source->vetting['feed_path'] ?? null;
        $url = is_string($path) && str_starts_with($path, '/') && ! str_starts_with($path, '//') ? rtrim($source->base_url, '/').$path : '';
        $host = ExcludedSources::hostOf($source->base_url);

        if ($url === '' || $host === null || $source->refusal() !== null || ! FileHosts::allows($url, [$host])) {
            throw new SourceRefused(__('The comics feed path must be a path on the source\'s own https address.'));
        }

        return $url;
    }

    /**
     * @param  array<mixed>  $item
     */
    private function record(array $item, Source $source): ?ProviderRecord
    {
        $id = is_int($item['id'] ?? null) ? (string) $item['id'] : $this->string($item['id'] ?? null);
        $title = $this->string($item['title'] ?? null);

        if ($id === null || preg_match('/^[A-Za-z0-9._-]{1,64}$/', $id) !== 1 || $title === null) {
            return null;
        }

        $page = $this->string($item['url'] ?? null);
        $host = ExcludedSources::hostOf($source->base_url);

        return new ProviderRecord(
            provider: $this->key(),
            externalId: $id,
            payload: [
                'id' => $id,
                'title' => mb_substr($title, 0, 500),
                'creators' => is_array($item['creators'] ?? null) ? array_values(array_filter(array_map($this->string(...), $item['creators']))) : [],
                'year' => is_int($item['year'] ?? null) ? $item['year'] : null,
                'license' => $this->string($item['license'] ?? null),
                'file_url' => $this->string($item['file_url'] ?? null),
                'format' => $this->string($item['format'] ?? null),
                'sha256' => $this->string($item['sha256'] ?? null),
            ],
            sourceUrl: $page !== null && $host !== null && FileHosts::allows($page, [$host]) ? $page : null,
            fetchedAt: CarbonImmutable::now(),
        );
    }

    private function string(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
