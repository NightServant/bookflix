<?php

namespace App\Harvest\Jobs;

use App\Catalog\Providers\ProviderUnavailable;
use App\Enums\ContentFormat;
use App\Harvest\Contracts\FileScanner;
use App\Harvest\Enums\FileStatus;
use App\Harvest\Enums\RecordState;
use App\Harvest\FileHosts;
use App\Harvest\HarvestAdapters;
use App\Harvest\HarvestPipeline;
use App\Harvest\MissingHarvestContact;
use App\Harvest\Models\HarvestFile;
use App\Harvest\Models\RawRecord;
use App\Harvest\Models\Source;
use App\Harvest\Politeness;
use App\Harvest\Scanning\ScanResult;
use App\Reader\Archives\EpubInspector;
use App\Reader\Archives\UnsafeArchive;
use App\Reader\Archives\ZipGuard;
use App\Reader\ContentFetchRefused;
use App\Reader\SafeDownload;
use Carbon\CarbonInterface;
use finfo;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\FailOnException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Downloads the file of a record the licence gate allowed, one at a time per record, on the harvest queue (brief F5, Review Focus 1 and 3).
 *
 * Before anything is fetched: the harvester is on (P8-R11), the source may run, the address is https on a host the adapter owns and not on the
 * F4 list (`FileHosts`), and one of the source's requests for the minute is spent (otherwise the job waits and comes back). The file is streamed
 * with `SafeDownload` (no redirects, the size cap). A refusal there (wrong host, too large, gone) fails the file and keeps nothing.
 *
 * Then the file is judged by its own bytes, never its name or the host's Content-Type: the type, the archive guard and EPUB layout, a `%PDF`
 * header, the checksum the source published, and the scanner. A file that fails any of these is kept under `quarantine/` and flagged, never
 * deleted and never ready. A good one goes to `raw/{source}/` with its checksum, and an honest `not_scanned` when no scanner looked at it.
 */
final class DownloadHarvestFile implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /** An outage is retried twice more; waiting for the source's rate is not an error and does not count. */
    public int $maxExceptions = 3;

    private const FORMATS = [ContentFormat::Epub, ContentFormat::Cbz, ContentFormat::Pdf];

    private const PAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

    public function __construct(public int $rawRecordId)
    {
        $this->onQueue((string) config('bookflix.harvest.queue', 'harvest'));
    }

    public function uniqueId(): string
    {
        return (string) $this->rawRecordId;
    }

    public function retryUntil(): CarbonInterface
    {
        return now()->addDay();
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300, 900];
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [new FailOnException([MissingHarvestContact::class])];
    }

    public function handle(FileScanner $scanner): void
    {
        $file = HarvestFile::query()->with('rawRecord.source')->where('raw_record_id', $this->rawRecordId)->first();

        if (! config('bookflix.harvest.enabled') || $file === null || $file->status !== FileStatus::Queued) {
            return;
        }

        $record = $file->rawRecord;
        $source = $record->source;

        if (! $source->canRun()) {
            // It stays queued; a later run of the source queues it again once the source may run.
            Log::info('A harvest download waits: its source may not run.', ['record' => $record->id]);

            return;
        }

        if (! in_array($file->format, self::FORMATS, true)) {
            $this->refuse($file, __('Bookflix does not harvest :format files.', ['format' => $file->format->label()]));

            return;
        }

        if (! FileHosts::allows($file->source_url, HarvestAdapters::for($source)->allowedHosts())) {
            $this->refuse($file, __('The file is not at an address this source owns.'));

            return;
        }

        $userAgent = Politeness::userAgent();

        if (! Politeness::attempt($source)) {
            $this->release(60);

            return;
        }

        $temp = tempnam(sys_get_temp_dir(), 'bookflix-harvest-');

        if ($temp === false) {
            throw new ProviderUnavailable('No temporary file could be made.');
        }

        try {
            try {
                SafeDownload::toFile($file->source_url, $temp, max(1, (int) config('bookflix.harvest.max_file_mb', 100)) * 1048576, $userAgent);
            } catch (ContentFetchRefused $refusal) {
                $this->refuse($file, $refusal->getMessage());

                return;
            }

            $this->keep($file, $record, $source, $temp, $scanner);
        } finally {
            @unlink($temp);
        }
    }

    private function keep(HarvestFile $file, RawRecord $record, Source $source, string $temp, FileScanner $scanner): void
    {
        $bytes = (int) filesize($temp);

        if ($bytes === 0) {
            $this->refuse($file, __('The file is empty.'));

            return;
        }

        $sha = (string) hash_file('sha256', $temp);
        $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($temp);
        $problem = $this->problem($file->format, $temp, $mime);
        $expected = $record->payload['file']['expected_sha256'] ?? null;

        if ($problem === null && is_string($expected) && $expected !== '' && ! hash_equals(strtolower($expected), $sha)) {
            $problem = __('The file\'s checksum does not match the one the source published.');
        }

        $scan = $problem === null ? $scanner->scan($temp) : ScanResult::NotScanned;

        if ($scan === ScanResult::Infected) {
            $problem = __('A malware scan flagged the file.');
        }

        $folder = preg_replace('/[^a-z0-9_-]+/i', '-', $source->key);
        $key = $problem === null ? "raw/{$folder}/".Str::ulid().'.'.$file->format->value : 'quarantine/'.Str::ulid();
        $stream = fopen($temp, 'rb');

        if ($stream === false || ! Storage::disk((string) config('bookflix.harvest.disk', 'harvest-raw'))->put($key, $stream)) {
            throw new ProviderUnavailable('The harvested file could not be stored.');
        }

        if (is_resource($stream)) {
            fclose($stream);
        }

        $file->forceFill([
            'storage_key' => $key,
            'sha256' => $sha,
            'bytes' => $bytes,
            'detected_mime' => mb_substr($mime, 0, 128),
            'scan_status' => $scan->value,
            'scanned_at' => $scan === ScanResult::NotScanned ? null : now(),
            'status' => $problem === null ? FileStatus::Downloaded : FileStatus::Quarantined,
            'failure_reason' => $problem,
        ])->save();

        if ($problem !== null) {
            $record->update(['state' => RecordState::Quarantined]);
            Log::warning('A harvested file was quarantined.', ['record' => $record->id, 'reason' => $problem]);

            return;
        }

        HarvestPipeline::afterDownload($record);
    }

    /**
     * What is wrong with the file for its format, judged by its bytes; null when nothing is.
     */
    private function problem(ContentFormat $format, string $path, string $mime): ?string
    {
        try {
            return match ($format) {
                ContentFormat::Epub => $this->epubProblem($path, $mime),
                ContentFormat::Cbz => $this->cbzProblem($path, $mime),
                default => $this->pdfProblem($path, $mime),
            };
        } catch (UnsafeArchive $unsafe) {
            return $unsafe->hostile ? __('The archive is unsafe: :reason', ['reason' => $unsafe->getMessage()]) : $unsafe->getMessage();
        }
    }

    private function epubProblem(string $path, string $mime): ?string
    {
        if (! in_array($mime, ['application/epub+zip', 'application/zip'], true)) {
            return __('The file is not an EPUB (it reads as :type).', ['type' => $mime]);
        }

        app(EpubInspector::class)->check($path);

        return null;
    }

    private function cbzProblem(string $path, string $mime): ?string
    {
        if (! in_array($mime, ['application/zip', 'application/vnd.comicbook+zip', 'application/x-cbz'], true)) {
            return __('The file is not a CBZ comic (it reads as :type).', ['type' => $mime]);
        }

        foreach (app(ZipGuard::class)->inspect($path)->entries as $entry) {
            if (in_array(strtolower(pathinfo($entry->name, PATHINFO_EXTENSION)), self::PAGE_EXTENSIONS, true)) {
                return null;
            }
        }

        return __('The comic archive has no pages.');
    }

    private function pdfProblem(string $path, string $mime): ?string
    {
        $head = (string) file_get_contents($path, false, null, 0, 5);

        if ($head === '%PDF-' && $mime === 'application/pdf') {
            return null;
        }

        return __('The file is not a PDF (it reads as :type).', ['type' => $mime]);
    }

    private function refuse(HarvestFile $file, string $reason): void
    {
        Log::info('A harvested file was refused.', ['file' => $file->id, 'reason' => $reason]);

        $file->forceFill(['status' => FileStatus::Failed, 'failure_reason' => $reason, 'storage_key' => null])->save();
    }
}
