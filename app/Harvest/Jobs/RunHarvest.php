<?php

namespace App\Harvest\Jobs;

use App\Catalog\Data\NormalizedMedia;
use App\Catalog\Data\ProviderRecord;
use App\Catalog\Providers\ProviderUnavailable;
use App\Catalog\Providers\RateLimitedByProvider;
use App\Harvest\Contracts\HarvestAdapter;
use App\Harvest\Enums\FileStatus;
use App\Harvest\Enums\RecordState;
use App\Harvest\HarvestAdapters;
use App\Harvest\HarvestDeduplicator;
use App\Harvest\HarvestStore;
use App\Harvest\LicenseGate;
use App\Harvest\MissingHarvestContact;
use App\Harvest\Models\HarvestFile;
use App\Harvest\Models\HarvestRun;
use App\Harvest\Models\RawRecord;
use App\Harvest\Models\Source;
use App\Harvest\Politeness;
use App\Harvest\SourceRefused;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\FailOnException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * One harvest run of one source (brief F5): read the source's pages from where the last walk left off, keep each record once (unchanged ones
 * cost nothing), then send the new ones with a file through the licence gate, which queues the allowed downloads until the source's cap.
 *
 * Every page and every rights lookup spends one of the source's requests for the minute (`Politeness::attempt`). The run first gates what earlier
 * runs left waiting, then walks, then gates what the walk found, so a long walk can never starve the gate. When the requests run out the run
 * ends `deferred` with its place kept in `sources.incremental.page_token`, and the scheduler starts the next one a minute later (P8-R12); a
 * finished walk stores the validators and the time it started as `since`. An attempt that throws is retried with growing pauses; when the
 * retries are spent the failure counts once against the source, which is paused after `bookflix.harvest.breaker_threshold` in a row.
 */
final class RunHarvest implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    private const NO_COUNTS = ['fetched' => 0, 'new' => 0, 'updated' => 0, 'failed' => 0];

    public function __construct(public int $sourceId)
    {
        $this->onQueue((string) config('bookflix.harvest.queue', 'harvest'));
    }

    public function uniqueId(): string
    {
        return (string) $this->sourceId;
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 120, 240, 480];
    }

    /**
     * A refused source or a missing contact address will not fix itself between attempts, so it fails at once.
     *
     * @return list<object>
     */
    public function middleware(): array
    {
        return [new FailOnException([SourceRefused::class, MissingHarvestContact::class])];
    }

    public function handle(): void
    {
        $source = Source::query()->find($this->sourceId);

        if (! config('bookflix.harvest.enabled') || $source === null || ! $source->canRun()) {
            Log::info('A harvest run was not started: the harvester is off, or the source may not run.', ['source' => $this->sourceId]);

            return;
        }

        $userAgent = Politeness::userAgent();
        $adapter = HarvestAdapters::for($source);
        $previous = config('bookflix.provider_user_agent');

        // P8-R6: the wrapped providers read this setting, and the harvest queue runs harvest jobs only.
        // ponytail: global user-agent config swap, per-request agent if the harvest queue ever runs other jobs
        config(['bookflix.provider_user_agent' => $userAgent]);

        $run = HarvestRun::query()->create(['source_id' => $source->id, 'started_at' => now(), 'status' => 'running', 'counts' => self::NO_COUNTS]);

        try {
            $this->run($source, $adapter, $run);
        } catch (Throwable $exception) {
            $run->update(['status' => 'failed', 'finished_at' => now(), 'error' => mb_substr($exception->getMessage(), 0, 1000)]);

            throw $exception;
        } finally {
            config(['bookflix.provider_user_agent' => $previous]);
        }
    }

    /**
     * The retries are spent: count one failed run against the source, and pause it at the threshold. A missing contact address is the
     * harvester's own fault and is not counted.
     */
    public function failed(Throwable $exception): void
    {
        HarvestRun::query()->where('source_id', $this->sourceId)->where('status', 'running')
            ->update(['status' => 'failed', 'finished_at' => now(), 'error' => mb_substr($exception->getMessage(), 0, 1000)]);

        if ($exception instanceof MissingHarvestContact) {
            return;
        }

        // Plain queries: the counters change without the model's save checks, which have nothing to say about them.
        Source::query()->whereKey($this->sourceId)->increment('consecutive_failures');
        $failures = (int) Source::query()->whereKey($this->sourceId)->value('consecutive_failures');

        if ($failures >= (int) config('bookflix.harvest.breaker_threshold', 5)) {
            Source::query()->whereKey($this->sourceId)->whereNull('paused_at')->update(['paused_at' => now()]);
        }

        Log::warning('A harvest run failed.', ['source' => $this->sourceId, 'consecutive_failures' => $failures, 'error' => $exception->getMessage()]);
    }

    private function run(Source $source, HarvestAdapter $adapter, HarvestRun $run): void
    {
        $counts = self::NO_COUNTS;
        $this->requeueStaleDownloads($source);
        $capped = $this->gate($source, $adapter, $counts);
        $finished = $this->walk($source, $adapter, $run, $counts);
        $capped = $this->gate($source, $adapter, $counts) || $capped;

        $run->update([
            'status' => $finished ? 'succeeded' : 'deferred',
            'finished_at' => now(),
            'counts' => $counts,
            'report' => $this->report($source, $capped),
        ]);

        Source::query()->whereKey($source->id)->update(['consecutive_failures' => 0]);
    }

    /**
     * Read pages until the last one, or until the source's requests for the minute are used up (false: the walk goes on in the next run).
     *
     * @param  array{fetched: int, new: int, updated: int, failed: int}  $counts
     */
    private function walk(Source $source, HarvestAdapter $adapter, HarvestRun $run, array &$counts): bool
    {
        $incremental = $source->incremental ?? [];
        $token = $source->incrementalValue('page_token');

        if ($token === null) {
            $incremental['walk_started_at'] = $run->started_at->toIso8601String();
        }

        $validators = null;

        do {
            if (! Politeness::attempt($source)) {
                $this->keep($source, [...$incremental, 'page_token' => $token]);

                return false;
            }

            $batch = $adapter->fetch($source, $token);

            if ($batch->notModified) {
                $validators = [...$this->validators($incremental), ...$batch->validators];

                break;
            }

            foreach ($batch->records as $record) {
                $counts['fetched']++;
                $outcome = $this->store($source, $adapter, $record);

                if ($outcome !== 'unchanged') {
                    $counts[$outcome]++;
                }
            }

            $validators = $batch->validators === [] ? $validators : $batch->validators;
            $token = $batch->nextPageToken;
            // Keep the place after every page, so an attempt that fails or is deferred carries on from here.
            $this->keep($source, [...$incremental, 'page_token' => $token]);
        } while ($token !== null);

        $started = is_string($incremental['walk_started_at'] ?? null) ? $incremental['walk_started_at'] : $run->started_at->toIso8601String();
        $rest = array_diff_key($incremental, array_flip(['page_token', 'walk_started_at', 'etag', 'last_modified']));
        $this->keep($source, [...$rest, ...($validators ?? []), 'since' => $started]);

        return true;
    }

    /**
     * Keep the record once per source and external id. The checksum covers the provider's own record, so an unchanged record is not written
     * again; a changed one is, and goes back through the gate unless an admin already decided on it or its file is already fetched.
     *
     * @return 'new'|'updated'|'unchanged'|'failed'
     */
    private function store(Source $source, HarvestAdapter $adapter, ProviderRecord $record): string
    {
        $checksum = hash('sha256', (string) json_encode(self::sorted($record->payload), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $existing = RawRecord::query()->with('evidence')->where('source_id', $source->id)->where('external_id', $record->externalId)->first();

        if ($existing !== null && hash_equals($existing->checksum, $checksum)) {
            return 'unchanged';
        }

        try {
            $offer = $adapter->fileOffer($record);
            $normalized = $adapter->normalize($record);
        } catch (Throwable $exception) {
            Log::warning('A harvested record could not be read.', ['source' => $source->key, 'external_id' => $record->externalId, 'error' => $exception->getMessage()]);

            return 'failed';
        }

        $payload = [
            'provider' => $record->provider,
            'record' => $record->payload,
            'source_url' => $record->sourceUrl,
            'file' => $offer === null ? null : ['url' => $offer->url, 'format' => $offer->format->value, 'expected_sha256' => $offer->expectedSha256],
            'normalized' => self::summary($normalized),
            'rights' => null,
        ];

        if ($existing === null) {
            RawRecord::query()->create([
                'source_id' => $source->id,
                'external_id' => $record->externalId,
                'payload' => $payload,
                'checksum' => $checksum,
                'fetched_at' => $record->fetchedAt,
                'state' => RecordState::New,
            ]);

            return 'new';
        }

        $regate = in_array($existing->state, [RecordState::New, RecordState::NeedsReview, RecordState::Blocked], true)
            && ($existing->evidence === null || $existing->evidence->decision === 'pending');

        $existing->fill([
            'payload' => [...$existing->payload, ...$payload, 'rights' => $regate ? null : ($existing->payload['rights'] ?? null)],
            'checksum' => $checksum,
            'fetched_at' => $record->fetchedAt,
            'state' => $regate ? RecordState::New : $existing->state,
        ])->save();

        return 'updated';
    }

    /**
     * Send the source's waiting records that have a file through the licence gate, oldest first, until the cap is reached (true) or the
     * source's requests for the minute are used up. The rest wait for the next run.
     *
     * @param  array{fetched: int, new: int, updated: int, failed: int}  $counts
     */
    private function gate(Source $source, HarvestAdapter $adapter, array &$counts): bool
    {
        $capped = false;

        RawRecord::query()->where('source_id', $source->id)->where('state', RecordState::New->value)
            ->chunkById(100, function (Collection $records) use ($source, $adapter, &$counts, &$capped): bool {
                foreach ($records as $record) {
                    /** @var RawRecord $record */
                    if (! is_array($record->payload['file'] ?? null)) {
                        continue;
                    }

                    if (HarvestStore::capReached($source)) {
                        $capped = true;

                        return false;
                    }

                    if (! Politeness::attempt($source)) {
                        return false;
                    }

                    try {
                        $rights = $adapter->rights($this->providerRecord($record));
                    } catch (RateLimitedByProvider|ProviderUnavailable $exception) {
                        $counts['failed']++;
                        Log::warning('A harvested record\'s rights could not be read; it waits for the next run.', ['record' => $record->id, 'error' => $exception->getMessage()]);

                        return false;
                    }

                    $record->update(['payload' => [...$record->payload, 'rights' => [
                        'text' => $rights->text,
                        'evidence_url' => $rights->evidenceUrl,
                        'jurisdiction' => $rights->jurisdiction,
                    ]]]);
                    app(LicenseGate::class)->assess($record);
                }

                return true;
            });

        return $capped;
    }

    /**
     * A file still queued an hour after it was last touched lost its job (a worker died, or the source could not run at the time): queue it
     * again. The job is unique per record, so one already waiting is not doubled.
     */
    private function requeueStaleDownloads(Source $source): void
    {
        $stale = HarvestFile::query()
            ->whereIn('raw_record_id', RawRecord::query()->select('id')->where('source_id', $source->id))
            ->where('status', FileStatus::Queued->value)
            ->where('updated_at', '<', now()->subHour())
            ->pluck('raw_record_id');

        foreach ($stale as $recordId) {
            HarvestFile::query()->where('raw_record_id', $recordId)->update(['updated_at' => now()]);
            DownloadHarvestFile::dispatch((int) $recordId);
        }
    }

    /**
     * The run report (P8-R2 `harvest_runs.report`): whether the cap stopped downloads, what is stored, and a projection at the current average
     * file size. No storage price is invented: without `storage_price_per_gb_month` the line says it is not set.
     *
     * @return array{capped: bool, files_in_store: int, bytes_in_store: int, projected: array{files: int, bytes: ?int, monthly_cost: ?float, line: string}}
     */
    private function report(Source $source, bool $capped): array
    {
        $usage = HarvestStore::usage($source);
        $files = RawRecord::query()->where('source_id', $source->id)
            ->whereRaw("jsonb_typeof(payload->'file') = 'object'")
            ->whereNotIn('state', [RecordState::Blocked->value, RecordState::Duplicate->value])
            ->count();
        $bytes = $usage['downloaded'] > 0 ? (int) round($usage['bytes'] / $usage['downloaded'] * $files) : null;
        $price = config('bookflix.harvest.storage_price_per_gb_month');
        $cost = $bytes !== null && is_numeric($price) ? $bytes / 1073741824 * (float) $price : null;

        $size = $bytes === null ? __('size not known yet') : __(':mb MB', ['mb' => number_format($bytes / 1048576, 1)]);
        $money = ! is_numeric($price) ? __('storage price not set') : ($cost === null ? __('cost not known yet') : __('about :cost a month at the set storage price', ['cost' => number_format($cost, 4)]));

        return [
            'capped' => $capped,
            'files_in_store' => $usage['files'],
            'bytes_in_store' => $usage['bytes'],
            'projected' => [
                'files' => $files,
                'bytes' => $bytes,
                'monthly_cost' => $cost,
                'line' => __('Projected at the current rate: :files files, :size; :money', ['files' => $files, 'size' => $size, 'money' => $money]),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $incremental
     */
    private function keep(Source $source, array $incremental): void
    {
        $source->forceFill(['incremental' => array_filter($incremental, fn (mixed $value): bool => $value !== null)])->save();
    }

    /**
     * @param  array<string, mixed>  $incremental
     * @return array<string, string>
     */
    private function validators(array $incremental): array
    {
        return array_filter(array_intersect_key($incremental, array_flip(['etag', 'last_modified'])), is_string(...));
    }

    private function providerRecord(RawRecord $record): ProviderRecord
    {
        $payload = $record->payload;

        return new ProviderRecord(
            provider: is_string($payload['provider'] ?? null) ? $payload['provider'] : $record->loadMissing('source')->source->adapter,
            externalId: $record->external_id,
            payload: is_array($payload['record'] ?? null) ? $payload['record'] : [],
            sourceUrl: is_string($payload['source_url'] ?? null) ? $payload['source_url'] : null,
            fetchedAt: CarbonImmutable::parse($record->fetched_at),
        );
    }

    /**
     * What dedupe and the review screen read without the provider: title, creator names, ISBNs, media type, year and the dedupe key.
     *
     * @return array{title: string, creators: list<string>, isbns: list<string>, media_type: string, year: ?int, dedupe_key: ?string}
     */
    private static function summary(NormalizedMedia $media): array
    {
        $creators = array_map(fn ($creator): string => $creator->name, $media->creators);

        return [
            'title' => $media->title,
            'creators' => $creators,
            'isbns' => $media->isbns,
            'media_type' => $media->mediaTypeSlug,
            'year' => $media->publicationYear,
            'dedupe_key' => HarvestDeduplicator::key($media->title, $creators),
        ];
    }

    /**
     * Objects with their keys sorted at every level, so the checksum does not depend on key order. Lists keep their order.
     */
    private static function sorted(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        $value = array_map(self::sorted(...), $value);

        if (! array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }
}
