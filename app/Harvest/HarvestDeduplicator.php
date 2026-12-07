<?php

namespace App\Harvest;

use App\Catalog\Data\NormalizedCreator;
use App\Catalog\Data\NormalizedMedia;
use App\Catalog\Ingestion\Deduplicator;
use App\Enums\CreatorRole;
use App\Harvest\Enums\RecordState;
use App\Harvest\Models\HarvestFile;
use App\Harvest\Models\RawRecord;
use App\Models\MediaExternalId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Whether a downloaded record is a work Bookflix already has. The harvest side asks only the `harvest` connection: the same file checksum, a
 * shared ISBN, or the same dedupe key (through its functional index), against records that got as far as a file. The production side asks the
 * catalogue's own `Deduplicator` on the default connection, with the record's ISBNs and its source id as cross ids. The two are never joined:
 * each answer is read on its own connection and they are compared here (P8-R4).
 */
final class HarvestDeduplicator
{
    /**
     * Records that count as having the work: their file is in, or on its way to the catalogue.
     */
    private const COUNTED = [RecordState::Downloaded, RecordState::Ready, RecordState::Promoted];

    public function __construct(private readonly Deduplicator $production) {}

    /**
     * The title in ASCII, lowercased, without punctuation and single-spaced, then `|` and the first creator's last name. Null without a title.
     *
     * @param  list<string>  $creators
     */
    public static function key(string $title, array $creators): ?string
    {
        $plain = fn (string $text): string => trim((string) preg_replace('/\s+/', ' ', (string) preg_replace('/[^a-z0-9\s]+/', ' ', strtolower(Str::ascii($text)))));
        $title = $plain($title);

        if ($title === '') {
            return null;
        }

        $names = explode(' ', $plain($creators[0] ?? ''));

        return $title.'|'.end($names);
    }

    public function check(RawRecord $record): ?DuplicateOf
    {
        return $this->byChecksum($record) ?? $this->byIsbn($record) ?? $this->byKey($record) ?? $this->inProduction($record);
    }

    /**
     * The record as the catalogue's deduplicator reads it: its normalized summary, with the source's own id as a cross id.
     */
    public static function normalized(RawRecord $record): NormalizedMedia
    {
        $summary = is_array($record->payload['normalized'] ?? null) ? $record->payload['normalized'] : [];
        $provider = is_string($record->payload['provider'] ?? null) ? $record->payload['provider'] : null;
        $creators = array_values(array_filter(is_array($summary['creators'] ?? null) ? $summary['creators'] : [], is_string(...)));

        return new NormalizedMedia(
            title: is_string($summary['title'] ?? null) ? $summary['title'] : '',
            mediaTypeSlug: is_string($summary['media_type'] ?? null) && $summary['media_type'] !== '' ? $summary['media_type'] : 'novel',
            creators: array_map(fn (string $name) => new NormalizedCreator($name, CreatorRole::Author), $creators),
            isbns: self::isbns($record),
            crossIds: $provider === null ? [] : [$provider => $record->external_id],
            publicationYear: is_int($summary['year'] ?? null) ? $summary['year'] : null,
        );
    }

    private function byChecksum(RawRecord $record): ?DuplicateOf
    {
        $sha = HarvestFile::query()->where('raw_record_id', $record->id)->value('sha256');

        if (! is_string($sha) || $sha === '') {
            return null;
        }

        $other = HarvestFile::query()
            ->where('sha256', $sha)
            ->where('raw_record_id', '!=', $record->id)
            ->whereIn('raw_record_id', $this->counted($record)->select('id'))
            ->orderBy('raw_record_id')
            ->value('raw_record_id');

        return $other === null ? null : new DuplicateOf('checksum', 'harvest', (string) $other);
    }

    private function byIsbn(RawRecord $record): ?DuplicateOf
    {
        $isbns = self::isbns($record);

        if ($isbns === []) {
            return null;
        }

        $other = $this->counted($record)
            ->where(function ($query) use ($isbns): void {
                foreach ($isbns as $isbn) {
                    $query->orWhereRaw("payload->'normalized'->'isbns' @> ?::jsonb", [json_encode([$isbn])]);
                }
            })
            ->orderBy('id')
            ->value('id');

        return $other === null ? null : new DuplicateOf('identifier', 'harvest', (string) $other);
    }

    private function byKey(RawRecord $record): ?DuplicateOf
    {
        $key = $record->payload['normalized']['dedupe_key'] ?? null;

        if (! is_string($key) || $key === '') {
            return null;
        }

        $other = $this->counted($record)->whereRaw("payload->'normalized'->>'dedupe_key' = ?", [$key])->orderBy('id')->value('id');

        return $other === null ? null : new DuplicateOf('title_author', 'harvest', (string) $other);
    }

    private function inProduction(RawRecord $record): ?DuplicateOf
    {
        $incoming = self::normalized($record);

        if ($incoming->title === '' && $incoming->isbns === [] && $incoming->crossIds === []) {
            return null;
        }

        $media = $this->production->match($incoming);

        if ($media === null) {
            return null;
        }

        $identifiers = [...$incoming->isbns, ...array_values($incoming->crossIds)];
        $byIdentifier = $identifiers !== [] && MediaExternalId::query()->where('media_id', $media->id)->whereIn('external_id', $identifiers)->exists();

        return new DuplicateOf($byIdentifier ? 'identifier' : 'title_author', 'production', (string) $media->id);
    }

    /**
     * @return Builder<RawRecord>
     */
    private function counted(RawRecord $record): Builder
    {
        return RawRecord::query()->whereKeyNot($record->id)->whereIn('state', array_map(fn (RecordState $state): string => $state->value, self::COUNTED));
    }

    /**
     * @return list<string>
     */
    private static function isbns(RawRecord $record): array
    {
        $isbns = $record->payload['normalized']['isbns'] ?? [];

        return array_values(array_filter(is_array($isbns) ? $isbns : [], fn (mixed $isbn): bool => is_string($isbn) && preg_match('/^\d{13}$/', $isbn) === 1));
    }
}
