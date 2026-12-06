<?php

namespace App\Harvest\Jobs;

use App\Actions\Reader\RecordContentFile;
use App\Catalog\Ingestion\IngestionPipeline;
use App\Catalog\Providers\OffersContentFiles;
use App\Catalog\Providers\ProviderUnavailable;
use App\Enums\ContentStatus;
use App\Harvest\Enums\FileStatus;
use App\Harvest\Enums\RecordState;
use App\Harvest\HarvestAdapters;
use App\Harvest\HarvestDesk;
use App\Harvest\Models\HarvestFile;
use App\Harvest\Models\Promotion;
use App\Harvest\Models\RawRecord;
use App\Models\ContentSource;
use App\Models\ExternalSource;
use App\Reader\ContentFetchRefused;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\FailOnException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Copies a ready harvested file into the catalogue (Task 8.7, brief F5), once per record, on the harvest queue.
 *
 * The record goes through the catalogue's own import with its source's provider, exactly as a catalogue sync would bring it in, so the story
 * is found or created by the same rules; the provider's file offer becomes the reading file (`RecordContentFile`). The file is then copied,
 * never moved, from the harvest store to `content/pd/` on the reader disk, its checksum checked again on the way, and the reading file is
 * marked ready with the evidence's licence and jurisdiction. An admin's promotion verifies it; a system promotion (`$adminId` 0, auto-approve)
 * leaves it for an admin to verify (P8-R15). The `promotions` row is written last, so a crash part way leaves the record ready to try again.
 *
 * Refused with a plain `ContentFetchRefused`, never retried: a record that is not ready with a downloaded file, a person who is not an active
 * admin, a source now on the F4 list, a source whose adapter has no catalogue provider yet (the comics skeleton), a provider the catalogue
 * does not know, a record the import will not take, and a harvested file that is missing or no longer matches its checksum.
 */
final class PromoteRecord implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** 0 is the system (auto-approve); any other value is the admin who clicked Verify. */
    public function __construct(public int $rawRecordId, public int $adminId)
    {
        $this->onQueue((string) config('bookflix.harvest.queue', 'harvest'));
    }

    public function uniqueId(): string
    {
        return (string) $this->rawRecordId;
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300];
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [new FailOnException([ContentFetchRefused::class])];
    }

    public function handle(IngestionPipeline $pipeline): void
    {
        if (! config('bookflix.harvest.enabled')) {
            return;
        }

        $record = RawRecord::query()->with(['source', 'file', 'evidence', 'promotion'])->find($this->rawRecordId);

        // Already promoted: a second click, or the job ran twice. Nothing changes.
        if ($record === null || $record->promotion !== null) {
            return;
        }

        $file = $record->file;

        if ($record->state !== RecordState::Ready || $file === null || $file->status !== FileStatus::Downloaded || $file->storage_key === null) {
            throw new ContentFetchRefused(__('Only a ready harvested file can be added to the catalogue.'));
        }

        if ($this->adminId !== 0 && ! HarvestDesk::activeAdmin($this->adminId)) {
            throw new ContentFetchRefused(__('Only an active admin can add a harvested file to the catalogue.'));
        }

        // A source put on the F4 list after its file was harvested: nothing from it reaches the catalogue (the reason says which entry).
        $refusal = $record->source->refusal();

        if ($refusal !== null) {
            throw new ContentFetchRefused($refusal);
        }

        $provider = HarvestAdapters::for($record->source)->metadataProvider();

        if (! $provider instanceof OffersContentFiles) {
            throw new ContentFetchRefused(__('This source has no catalogue import yet, so its files cannot be added to the catalogue.'));
        }

        $external = ExternalSource::query()->where('key', $provider->key())->first();

        if ($external === null) {
            throw new ContentFetchRefused(__('The catalogue does not know :provider yet.', ['provider' => $provider->key()]));
        }

        $providerRecord = $record->providerRecord();
        $pipeline->import($providerRecord, $provider);
        $offer = $provider->contentFile($providerRecord);
        $content = $offer === null ? null : app(RecordContentFile::class)->handle($external, $providerRecord, $offer);

        if ($offer === null || $content === null) {
            throw new ContentFetchRefused(__('The catalogue did not take this record, so there is no story to add the file to.'));
        }

        if ($content->format !== $file->format) {
            throw new ContentFetchRefused(__('The harvested file is not the format the catalogue expects for this book.'));
        }

        $this->publish($content, $file, $record, $offer->license);

        // The record is promoted only once the reading file is in place; both rows are on the harvest connection.
        DB::connection('harvest')->transaction(function () use ($record, $content): void {
            Promotion::query()->create([
                'raw_record_id' => $record->id,
                'bookflix_media_id' => $content->media_id,
                'promoted_by' => $this->adminId > 0 ? $this->adminId : null,
                'promoted_at' => now(),
            ]);
            $record->update(['state' => RecordState::Promoted]);
        });
    }

    public function failed(Throwable $exception): void
    {
        Log::warning('A harvested record was not promoted.', ['record' => $this->rawRecordId, 'reason' => $exception->getMessage()]);
    }

    /**
     * Copy the file to the reader disk unless the reading file already has one, then stamp what the evidence says, and the admin's verification,
     * on a reading file no admin has verified yet.
     */
    private function publish(ContentSource $content, HarvestFile $file, RawRecord $record, string $offeredLicense): void
    {
        $disk = Storage::disk(ContentSource::disk());
        $present = $content->status === ContentStatus::Ready && $content->storage_path !== null && $disk->exists($content->storage_path);
        $attributes = $present ? [] : $this->copy($file);

        if (! $content->isVerified()) {
            $evidence = $record->evidence;
            $attributes['license'] = $evidence?->rights_statement ?: ($evidence?->license ?: $offeredLicense);
            $attributes['jurisdiction'] = $evidence?->jurisdiction !== null ? mb_substr($evidence->jurisdiction, 0, 120) : $content->jurisdiction;

            if ($this->adminId > 0) {
                $attributes['verified_by'] = $this->adminId;
                $attributes['verified_at'] = now();
            }
        }

        if ($attributes !== []) {
            $content->forceFill($attributes)->save();
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function copy(HarvestFile $file): array
    {
        $temp = tempnam(sys_get_temp_dir(), 'bookflix-promote-');

        if ($temp === false) {
            throw new ProviderUnavailable('No temporary file could be made.');
        }

        try {
            $store = Storage::disk((string) config('bookflix.harvest.disk', 'harvest-raw'));
            $source = $store->exists((string) $file->storage_key) ? $store->readStream((string) $file->storage_key) : null;

            if (! is_resource($source)) {
                throw new ContentFetchRefused(__('The harvested file is missing from the harvest store.'));
            }

            $target = fopen($temp, 'wb');

            if ($target === false) {
                throw new ProviderUnavailable('The temporary file could not be opened.');
            }

            stream_copy_to_stream($source, $target);
            fclose($source);
            fclose($target);

            $sha = (string) hash_file('sha256', $temp);

            if ($file->sha256 === null || ! hash_equals($file->sha256, $sha)) {
                throw new ContentFetchRefused(__('The harvested file no longer matches its checksum.'));
            }

            $path = 'content/pd/'.Str::ulid().'.'.$file->format->value;
            $stream = fopen($temp, 'rb');

            if ($stream === false || ! Storage::disk(ContentSource::disk())->put($path, $stream)) {
                throw new ProviderUnavailable('The file could not be stored.');
            }

            if (is_resource($stream)) {
                fclose($stream);
            }

            return [
                'storage_path' => $path,
                'byte_size' => (int) filesize($temp),
                'checksum' => $sha,
                'mime_type' => $file->format->mimeType(),
                'status' => ContentStatus::Ready,
                'failure_reason' => null,
            ];
        } finally {
            @unlink($temp);
        }
    }
}
