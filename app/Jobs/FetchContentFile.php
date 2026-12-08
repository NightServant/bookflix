<?php

namespace App\Jobs;

use App\Catalog\Providers\Gutenberg\GutenbergRights;
use App\Catalog\Providers\ProviderUnavailable;
use App\Enums\AccessType;
use App\Enums\ContentStatus;
use App\Models\ContentSource;
use App\Reader\Archives\EpubInspector;
use App\Reader\Archives\UnsafeArchive;
use App\Reader\ContentFetchRefused;
use App\Reader\FetchPace;
use App\Reader\SafeDownload;
use finfo;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Downloads the file of a verified public-domain source from its provider and keeps it on the private reader disk. Everything about the file
 * is checked before it is kept: the host (only the provider's own), the size, the type by content (not by name), the archive guard and the EPUB
 * layout. Gutenberg's own record of the book is read first, because a few Gutenberg books are still under copyright (P9-R7). Gutenberg files and
 * records come from its official mirror, and every request to a host waits its turn (FetchPace). A refusal marks the source `failed` with a
 * short reason and stores nothing; a provider outage is retried, and re-saving the source on the admin page starts over.
 */
class FetchContentFile implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $contentSourceId)
    {
        $this->onQueue('downloads');
    }

    /**
     * One download per source at a time.
     */
    public function uniqueId(): string
    {
        return (string) $this->contentSourceId;
    }

    /**
     * Only a provider outage is retried, with growing pauses; a refused file never is.
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function handle(): void
    {
        $source = ContentSource::find($this->contentSourceId);

        if ($source === null || ! $this->wanted($source)) {
            return;
        }

        $temp = tempnam(sys_get_temp_dir(), 'bookflix-fetch-');

        if ($temp === false) {
            throw new ProviderUnavailable('No temporary file could be made.');
        }

        try {
            $this->fetch($source, $temp);
        } catch (ContentFetchRefused|UnsafeArchive $refusal) {
            $this->fail($source, $refusal->getMessage());
        } finally {
            @unlink($temp);
        }
    }

    /**
     * The retries are spent: leave the source failed so the admin sees it and can save it again.
     */
    public function failed(Throwable $exception): void
    {
        $source = ContentSource::find($this->contentSourceId);

        if ($source !== null && $source->status !== ContentStatus::Ready) {
            $this->fail($source, __('The provider could not be reached. Save the source again to retry.'));
        }
    }

    private function wanted(ContentSource $source): bool
    {
        if ($source->access_type !== AccessType::PublicDomain || ! $source->isVerified() || $source->url === null || $source->url === '') {
            return false;
        }

        $present = $source->status === ContentStatus::Ready
            && $source->storage_path !== null
            && Storage::disk(ContentSource::disk())->exists($source->storage_path);

        return ! $present;
    }

    /**
     * @throws ContentFetchRefused
     * @throws UnsafeArchive
     * @throws ProviderUnavailable
     */
    private function fetch(ContentSource $source, string $temp): void
    {
        [$provider, $id] = $this->provider($source);
        $url = $this->allowedUrl($source, $provider);

        if ($provider === 'gutenberg') {
            $this->requirePublicDomain($id);
        }

        FetchPace::wait((string) parse_url($url, PHP_URL_HOST));
        SafeDownload::toFile($url, $temp, (int) config('bookflix.reader.fetch.max_mb') * 1048576, (string) config('bookflix.provider_user_agent'));

        $size = (int) filesize($temp);
        $max = (int) config('bookflix.reader.fetch.max_mb') * 1048576;

        if ($size === 0 || $size > $max) {
            throw new ContentFetchRefused($size === 0 ? __('The file is empty.') : __('The file is too large.'));
        }

        $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($temp);

        if (! in_array($mime, ['application/epub+zip', 'application/zip'], true)) {
            throw new ContentFetchRefused(__('The file is not an EPUB.'));
        }

        app(EpubInspector::class)->check($temp);

        $path = 'content/pd/'.Str::ulid().'.epub';
        $stream = fopen($temp, 'rb');

        if ($stream === false || ! Storage::disk(ContentSource::disk())->put($path, $stream)) {
            throw new ProviderUnavailable('The file could not be stored.');
        }

        fclose($stream);

        $source->forceFill([
            'storage_path' => $path,
            'byte_size' => $size,
            'checksum' => hash_file('sha256', $temp),
            'mime_type' => 'application/epub+zip',
            'status' => ContentStatus::Ready,
            'failure_reason' => null,
        ])->save();
    }

    /**
     * The provider and book id named by the source's external key (`gutenberg:123`).
     *
     * @return array{0: string, 1: string}
     *
     * @throws ContentFetchRefused
     */
    private function provider(ContentSource $source): array
    {
        [$provider, $id] = array_pad(explode(':', (string) $source->external_key, 2), 2, '');

        if (! in_array($provider, ['gutenberg', 'standardebooks'], true) || $id === '' || ($provider === 'gutenberg' && ! ctype_digit($id))) {
            throw new ContentFetchRefused(__('This source does not name a known provider.'));
        }

        return [$provider, $id];
    }

    /**
     * @throws ContentFetchRefused
     */
    private function allowedUrl(ContentSource $source, string $provider): string
    {
        $url = (string) $source->url;
        $parts = parse_url($url);
        $hosts = (array) config("bookflix.providers.{$provider}.allowed_hosts");

        if (($parts['scheme'] ?? '') !== 'https' || ! in_array(strtolower((string) ($parts['host'] ?? '')), $hosts, true)) {
            throw new ContentFetchRefused(__('The file is not at an address this provider owns.'));
        }

        // The same book folder on Gutenberg's official EPUB mirror: its robot policy keeps automated downloads off www.gutenberg.org.
        if ($provider === 'gutenberg') {
            if (preg_match('#^/cache/epub/(\d+)/([^/]+)$#', (string) ($parts['path'] ?? ''), $match) !== 1) {
                throw new ContentFetchRefused(__('The file is not at an address this provider owns.'));
            }

            return config()->string('bookflix.providers.gutenberg.epub_mirror')."/{$match[1]}/{$match[2]}";
        }

        return $url;
    }

    /**
     * Reads the book's official record and refuses unless it says public domain in the USA.
     *
     * @throws ContentFetchRefused
     * @throws ProviderUnavailable
     */
    private function requirePublicDomain(string $id): void
    {
        FetchPace::wait((string) parse_url(GutenbergRights::url($id), PHP_URL_HOST));

        $response = SafeDownload::send(fn () => Http::withUserAgent((string) config('bookflix.provider_user_agent'))
            ->timeout(30)
            ->retry(0)
            ->get(GutenbergRights::url($id)));

        if ($response->status() === 404) {
            throw new ContentFetchRefused(__('Project Gutenberg has no record of this book.'));
        }

        $rights = GutenbergRights::parse($response->body());

        if (! collect($rights)->contains(fn (string $text) => str_contains($text, 'Public domain in the USA'))) {
            throw new ContentFetchRefused(__('Project Gutenberg marks this book as copyrighted.'));
        }
    }

    private function fail(ContentSource $source, string $reason): void
    {
        Log::info('Content file refused.', ['content_source' => $source->id, 'reason' => $reason]);

        $source->forceFill(['status' => ContentStatus::Failed, 'failure_reason' => $reason])->save();
    }
}
