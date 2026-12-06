<?php

namespace Tests\Support\Harvest;

use App\Catalog\Data\ProviderRecord;
use App\Harvest\Enums\FileStatus;
use App\Harvest\Enums\LicenseVerdict;
use App\Harvest\Enums\RecordState;
use App\Harvest\HarvestDeduplicator;
use App\Harvest\Models\HarvestFile;
use App\Harvest\Models\LicenseEvidence;
use App\Harvest\Models\RawRecord;
use App\Harvest\Models\Source;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Helpers the harvest tests share: the fake adapter, canned records and approved sources. Nothing here reaches the network.
 */
final class HarvestTesting
{
    /**
     * Switch the harvester on for the test, with a contact address, and register the fake adapter as `demo`.
     */
    public static function useFakeAdapter(): void
    {
        FakeHarvestAdapter::reset();
        config([
            'bookflix.harvest.enabled' => true,
            'bookflix.harvest.contact_email' => 'ops@example.test',
            'bookflix.harvest.adapters.demo' => FakeHarvestAdapter::class,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public static function approvedSource(string $key = 'demo', array $attributes = []): Source
    {
        return Source::factory()->approved()->create(['key' => $key, 'adapter' => 'demo', ...$attributes]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function record(string $id, string $title, ?string $rights = 'Public domain in the USA.', array $payload = []): ProviderRecord
    {
        return new ProviderRecord('demo', $id, [
            'title' => $title,
            'creators' => ['Ada Example'],
            'rights' => $rights,
            'file_url' => "https://library.example/books/{$id}.epub",
            ...$payload,
        ], "https://library.example/books/{$id}", now()->toImmutable());
    }

    /**
     * A harvested record in the given state, with its downloaded (not scanned) file on the fake harvest disk and its licence evidence
     * ('Public domain in the USA.', allowed). The `gutenberg` adapter makes it a Project Gutenberg book whose stored record the catalogue
     * import can read; any other adapter is the fake `demo` one.
     *
     * @param  list<string>  $creators
     * @param  list<string>  $isbns
     */
    public static function harvested(string $title, RecordState $state = RecordState::Ready, ?string $sha = null, array $creators = ['Ada Example'], array $isbns = [], string $externalId = '', string $adapter = 'demo'): RawRecord
    {
        $number = (string) fake()->unique()->numberBetween(1, 1_000_000);
        $externalId = $externalId !== '' ? $externalId : $number;
        $source = $adapter === 'gutenberg'
            ? Source::factory()->approved()->create(['key' => 'gutenberg-'.$number, 'adapter' => 'gutenberg', 'base_url' => 'https://www.gutenberg.org'])
            : self::approvedSource('demo-'.$number);
        $gutenberg = [
            'provider' => 'gutenberg',
            'record' => ['Text#' => $externalId, 'Type' => 'Text', 'Issued' => '2024-01-10', 'Title' => $title, 'Language' => 'en', 'Authors' => 'Shelley, Mary Wollstonecraft, 1797-1851', 'Subjects' => 'Horror tales', 'LoCC' => 'PR', 'Bookshelves' => ''],
            'source_url' => "https://www.gutenberg.org/ebooks/{$externalId}",
            'file' => ['url' => "https://www.gutenberg.org/cache/epub/{$externalId}/pg{$externalId}-images-3.epub", 'format' => 'epub', 'expected_sha256' => null],
        ];
        $demo = [
            'provider' => 'demo',
            'record' => ['title' => $title],
            'source_url' => null,
            'file' => ['url' => 'https://library.example/a.epub', 'format' => 'epub', 'expected_sha256' => null],
        ];
        $record = RawRecord::factory()->for($source)->create([
            'external_id' => $externalId,
            'state' => $state,
            'payload' => [
                ...($adapter === 'gutenberg' ? $gutenberg : $demo),
                'rights' => ['text' => 'Public domain in the USA.', 'evidence_url' => null, 'jurisdiction' => 'US'],
                'normalized' => ['title' => $title, 'creators' => $creators, 'isbns' => $isbns, 'media_type' => 'novel', 'year' => null, 'dedupe_key' => HarvestDeduplicator::key($title, $creators)],
            ],
        ]);
        $bytes = 'harvested '.$title.' '.bin2hex(random_bytes(8));
        $key = "raw/{$source->key}/".Str::ulid().'.epub';
        Storage::disk('harvest-raw')->put($key, $bytes);
        HarvestFile::factory()->for($record, 'rawRecord')->create([
            'source_url' => $record->payload['file']['url'],
            'status' => FileStatus::Downloaded,
            'sha256' => $sha ?? hash('sha256', $bytes),
            'bytes' => strlen($bytes),
            'storage_key' => $key,
            'detected_mime' => 'application/epub+zip',
        ]);
        LicenseEvidence::factory()->for($record, 'rawRecord')->create([
            'license' => 'Public domain in the USA.',
            'rights_statement' => 'Public domain in the USA.',
            'evidence_url' => 'https://library.example/rights/'.$externalId,
        ]);

        return $record->fresh(['file', 'source', 'evidence']);
    }

    /**
     * A record the licence gate sent to an admin: no file yet, and its evidence pending with an unclear statement.
     */
    public static function review(string $title = 'Unclear Tales'): RawRecord
    {
        $record = self::harvested($title, RecordState::NeedsReview);
        $record->file?->delete();
        $record->evidence?->update(['auto_assessment' => LicenseVerdict::Review, 'rights_statement' => 'Licensed to the public, see page']);

        return $record->fresh(['file', 'evidence', 'source']);
    }
}
