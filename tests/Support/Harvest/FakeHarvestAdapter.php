<?php

namespace Tests\Support\Harvest;

use App\Catalog\Data\NormalizedCreator;
use App\Catalog\Data\NormalizedMedia;
use App\Catalog\Data\ProviderRecord;
use App\Catalog\Providers\MetadataProvider;
use App\Enums\ContentFormat;
use App\Enums\CreatorRole;
use App\Harvest\Adapters\OffersFilesOnOwnHosts;
use App\Harvest\Contracts\HarvestAdapter;
use App\Harvest\Data\HarvestBatch;
use App\Harvest\Data\HarvestFileOffer;
use App\Harvest\Data\RightsStatement;
use App\Harvest\Models\Source;
use Throwable;

/**
 * A harvest adapter for tests, registered as `demo` (`HarvestTesting::useFakeAdapter()`): it returns the canned records in `$records`, in pages of
 * `$pageSize`, and never touches the network. A record's payload carries its own `rights`, `jurisdiction` and `file_url`.
 */
final class FakeHarvestAdapter implements HarvestAdapter
{
    use OffersFilesOnOwnHosts;

    /** @var list<ProviderRecord> */
    public static array $records = [];

    public static bool $notModified = false;

    public static ?Throwable $throws = null;

    public static ?int $pageSize = null;

    /** @var array{etag?: string, last_modified?: string} */
    public static array $validators = [];

    /** @var list<?string> */
    public static array $pageTokens = [];

    public static ?MetadataProvider $provider = null;

    public static int $rightsLookups = 0;

    /** @var list<mixed> */
    public static array $userAgents = [];

    public static function reset(): void
    {
        self::$records = [];
        self::$notModified = false;
        self::$throws = null;
        self::$pageSize = null;
        self::$validators = [];
        self::$pageTokens = [];
        self::$provider = null;
        self::$rightsLookups = 0;
        self::$userAgents = [];
    }

    public function key(): string
    {
        return 'demo';
    }

    public function forSource(Source $source): static
    {
        return $this;
    }

    public function fetch(Source $source, ?string $pageToken): HarvestBatch
    {
        self::$pageTokens[] = $pageToken;
        self::$userAgents[] = config('bookflix.provider_user_agent');

        if (self::$throws !== null) {
            throw self::$throws;
        }

        if (self::$notModified) {
            return HarvestBatch::notModified(self::$validators);
        }

        $size = self::$pageSize ?? max(1, count(self::$records));
        $offset = (int) ($pageToken ?? 0);
        $next = $offset + $size < count(self::$records) ? (string) ($offset + $size) : null;

        return new HarvestBatch(array_slice(self::$records, $offset, $size), $next, false, self::$validators);
    }

    public function rights(ProviderRecord $record): RightsStatement
    {
        self::$rightsLookups++;
        $text = $record->payload['rights'] ?? null;
        $jurisdiction = $record->payload['jurisdiction'] ?? 'US';

        return new RightsStatement(is_string($text) && trim($text) !== '' ? $text : null, 'https://library.example/rights/'.$record->externalId, is_string($jurisdiction) ? $jurisdiction : null);
    }

    public function fileOffer(ProviderRecord $record): ?HarvestFileOffer
    {
        $format = ContentFormat::tryFrom((string) ($record->payload['format'] ?? 'epub')) ?? ContentFormat::Epub;

        return $this->offerOnOwnHost($record->payload['file_url'] ?? null, $format, $record->payload['sha256'] ?? null);
    }

    public function normalize(ProviderRecord $record): NormalizedMedia
    {
        $creators = $record->payload['creators'] ?? [];

        return new NormalizedMedia(
            title: (string) ($record->payload['title'] ?? ''),
            mediaTypeSlug: (string) ($record->payload['media_type'] ?? 'novel'),
            creators: array_map(fn (string $name) => new NormalizedCreator($name, CreatorRole::Author), is_array($creators) ? array_values($creators) : []),
            isbns: is_array($record->payload['isbns'] ?? null) ? array_values($record->payload['isbns']) : [],
            sourceUrl: $record->sourceUrl,
        );
    }

    public function allowedHosts(): array
    {
        return ['library.example'];
    }

    public function metadataProvider(): ?MetadataProvider
    {
        return self::$provider;
    }
}
