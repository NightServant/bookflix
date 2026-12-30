<?php

namespace App\Reader;

use App\Enums\AccessType;
use App\Enums\ContentFormat;
use App\Enums\ContentStatus;
use App\Jobs\ConvertCbrToCbz;
use App\Models\ContentSource;
use App\Models\Media;
use App\Models\User;
use App\Reader\Archives\EpubDrmDetector;
use App\Reader\Archives\EpubInspector;
use App\Reader\Archives\MobiInspector;
use App\Reader\Archives\UnsafeArchive;
use App\Reader\Cbz\CbrConverter;
use App\Reader\Cbz\CbzExtractor;
use App\Reader\Uploads\UploadQuota;
use Closure;
use finfo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Takes a reader's own book (P9-R12). Nothing the client says is believed: the type comes from the bytes (PDF magic with finfo, a zip that
 * passes the EPUB rules or the comic rules, the RAR signature, a Kindle book's PalmDB header, a FictionBook root near the start), the size
 * caps and the per-reader quota come from config, and the file is stored streaming under a server-made name, so the client name never
 * reaches a path. Every attempt counts against the hourly limit, refused or not, and is counted before the file is read. A CBR is saved
 * pending and converted in the background.
 */
class UploadContentSource
{
    private const RAR_SIGNATURES = ["Rar!\x1A\x07\x00", "Rar!\x1A\x07\x01\x00"];

    /**
     * Never mentions removing or getting round the protection (Global Constraints).
     */
    public const PROTECTED_MESSAGE = "This book is copy-protected, so Bookflix can't open it. Add a DRM-free copy instead.";

    public const UNSUPPORTED_MESSAGE = 'This file is not a supported book. Use EPUB, MOBI, AZW3, FB2, PDF, CBZ or CBR.';

    /**
     * How far into a file its FictionBook root may start (after an XML declaration, a byte order mark or a comment).
     */
    private const FB2_HEAD_BYTES = 1024;

    public function __construct(
        private readonly EpubInspector $epubs,
        private readonly EpubDrmDetector $drm,
        private readonly MobiInspector $mobis,
        private readonly CbzExtractor $comics,
        private readonly CbrConverter $converter,
        private readonly UploadQuota $quota,
    ) {}

    /**
     * @throws ValidationException
     */
    public function handle(User $user, Media $media, UploadedFile $file): ContentSource
    {
        if ($user->isDeactivated() || Gate::forUser($user)->denies('use-reader-side')) {
            throw ValidationException::withMessages(['user' => __('Only reader accounts can add files.')]);
        }

        if ($media->trashed() || ! Media::query()->visibleTo($user)->whereKey($media->id)->exists()) {
            throw ValidationException::withMessages(['media' => __('Choose a story from the catalog.')]);
        }

        $this->countAttempt($user);

        return $this->keep($media, $file, "content/{$user->id}", [
            'access_type' => AccessType::UserOwned,
            'owner_user_id' => $user->id,
            'license' => 'user-provided',
            'verified_at' => now(),
            'verified_by' => null,
        ], fn (int $size) => $this->ensureRoom($user, $size));
    }

    /**
     * Check a file as a book and store it for a story, whoever it came from: a reader's own (above) or an admin's licensed one
     * (App\Licensing\UploadLicensedFile), which has made its own checks first. `$attributes` say whose it is and who may read it.
     *
     * @param  array<string, mixed>  $attributes
     * @param  (Closure(int): void)|null  $fits  told the size once the file is known to be a book within its cap; throws to refuse it
     *
     * @throws ValidationException
     */
    public function keep(Media $media, UploadedFile $file, string $directory, array $attributes, ?Closure $fits = null): ContentSource
    {
        // The file's path on this machine. A Livewire temporary upload on a bucket has none: it is copied to a temporary file first, and every check below runs on that copy.
        [$path, $copy] = $this->localPath($file);

        try {
            return $this->store($media, $file, $path, $directory, $attributes, $fits);
        } finally {
            if ($copy) {
                @unlink($path);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  (Closure(int): void)|null  $fits
     *
     * @throws ValidationException
     */
    private function store(Media $media, UploadedFile $file, string $path, string $directory, array $attributes, ?Closure $fits): ContentSource
    {
        $size = (int) filesize($path);

        if ($size === 0) {
            throw $this->refuse(__('This file is empty.'));
        }

        $format = $this->inspect($path);

        $capMb = (float) config('bookflix.reader.upload.'.($format === ContentFormat::Cbr ? 'cbz' : $format->value).'_mb');

        if ($size > $capMb * 1048576) {
            throw $this->refuse(__('This file is larger than :size MB.', ['size' => $capMb]));
        }

        if ($fits !== null) {
            $fits($size);
        }

        $disk = Storage::disk(ContentSource::disk());
        $stored = $directory.'/'.Str::ulid().'.'.$format->value;

        $stream = fopen($path, 'rb');

        if ($stream === false) {
            throw $this->refuse(__('This file could not be read.'));
        }

        try {
            $disk->writeStream($stored, $stream);
        } finally {
            fclose($stream);
        }

        try {
            $source = DB::transaction(fn (): ContentSource => ContentSource::create([
                ...$attributes,
                'media_id' => $media->id,
                'format' => $format,
                'storage_path' => $stored,
                'byte_size' => $size,
                'checksum' => (string) hash_file('sha256', $path),
                'mime_type' => $format->mimeType(),
                'original_name' => $this->displayName($file->getClientOriginalName()),
                'status' => $format === ContentFormat::Cbr ? ContentStatus::Pending : ContentStatus::Ready,
            ]));
        } catch (Throwable $e) {
            $disk->delete($stored);

            throw $e;
        }

        if ($format === ContentFormat::Cbr) {
            ConvertCbrToCbz::dispatch($source->id)->afterCommit();
        }

        return $source;
    }

    /**
     * @throws ValidationException
     */
    private function ensureRoom(User $user, int $size): void
    {
        $quotaMb = (float) config('bookflix.reader.upload.quota_mb');

        if ($this->quota->used($user) + $size > $this->quota->limit()) {
            throw $this->refuse(__('This file would take you over your :size of storage.', ['size' => $quotaMb >= 1024 ? rtrim(rtrim(number_format($quotaMb / 1024, 1), '0'), '.').' GB' : $quotaMb.' MB']));
        }
    }

    /**
     * Where the uploaded file can be read as a plain file: its own path, or, when its disk gives none (a bucket), a copy streamed into a temporary file.
     *
     * @return array{string, bool} the path, and whether it is a copy the caller must remove
     *
     * @throws ValidationException
     */
    private function localPath(UploadedFile $file): array
    {
        try {
            return [(string) $file->getRealPath(), false];
        } catch (RuntimeException $e) {
            if (! method_exists($file, 'readStream')) {
                throw $e;
            }
        }

        $temp = (string) tempnam(sys_get_temp_dir(), 'bookflix-upload-');
        $source = $file->readStream();
        $target = fopen($temp, 'wb');

        if (! is_resource($source) || $target === false || stream_copy_to_stream($source, $target) === false) {
            @unlink($temp);

            throw $this->refuse(__('This file could not be read.'));
        }

        fclose($source);
        fclose($target);

        return [$temp, true];
    }

    private function countAttempt(User $user): void
    {
        $key = 'reader-upload:'.$user->id;
        $max = (int) config('bookflix.reader.upload.per_hour');

        if (RateLimiter::tooManyAttempts($key, $max)) {
            throw $this->refuse(__("You've added :count files this hour. Try again later.", ['count' => $max]));
        }

        RateLimiter::hit($key, 3600);
    }

    /**
     * What the file really is, judged from its content alone.
     *
     * @throws ValidationException
     */
    public function inspect(string $path): ContentFormat
    {
        $handle = fopen($path, 'rb');
        $head = $handle === false ? '' : (string) fread($handle, 8);

        if ($handle !== false) {
            fclose($handle);
        }

        if (str_starts_with($head, '%PDF-') && (new finfo(FILEINFO_MIME_TYPE))->file($path) === 'application/pdf') {
            return ContentFormat::Pdf;
        }

        if (str_starts_with($head, "PK\x03\x04")) {
            return $this->detectZip($path);
        }

        foreach (self::RAR_SIGNATURES as $signature) {
            if (str_starts_with($head, $signature)) {
                if (! $this->converter->available()) {
                    throw $this->refuse(CbrConverter::UNAVAILABLE_MESSAGE);
                }

                return ContentFormat::Cbr;
            }
        }

        if ($this->mobis->matches($path)) {
            // An encrypted Kindle book is refused as DRM (P7-R1): foliate could not open it.
            if ($this->mobis->isEncrypted($path)) {
                throw $this->refuse(__(self::PROTECTED_MESSAGE));
            }

            return ContentFormat::Mobi;
        }

        if ($this->isFictionBook($path)) {
            return ContentFormat::Fb2;
        }

        throw $this->refuse(__(self::UNSUPPORTED_MESSAGE));
    }

    /**
     * XML whose root is `<FictionBook`, within the first 1024 bytes and after nothing but a byte order mark, white space, an XML declaration or comments.
     * A FictionBook inside a zip (`.fbz`) is not taken (P7-R1).
     */
    private function isFictionBook(string $path): bool
    {
        $head = (string) @file_get_contents($path, false, null, 0, self::FB2_HEAD_BYTES);
        $head = ltrim(str_starts_with($head, "\xEF\xBB\xBF") ? substr($head, 3) : $head);

        return (str_starts_with($head, '<?xml') || str_starts_with($head, '<!--') || str_starts_with($head, '<FictionBook'))
            && preg_match('/<FictionBook[\s>]/', $head) === 1;
    }

    /**
     * @throws ValidationException
     */
    private function detectZip(string $path): ContentFormat
    {
        try {
            $this->epubs->check($path);
            $epub = true;
        } catch (UnsafeArchive) {
            // Not an EPUB (or not safe): the comic rules decide next, and their message is the one a hostile archive gets.
            $epub = false;
        }

        if ($epub) {
            // A copy-protected EPUB cannot be opened, so it is refused rather than stored (Task 7.7); font obfuscation alone is not protection.
            if ($this->drm->isProtected($path)) {
                throw $this->refuse(__(self::PROTECTED_MESSAGE));
            }

            return ContentFormat::Epub;
        }

        try {
            $this->comics->indexFile($path);

            return ContentFormat::Cbz;
        } catch (UnsafeArchive $e) {
            if ($e->hostile) {
                throw $this->refuse($e->getMessage());
            }

            throw $this->refuse(__(self::UNSUPPORTED_MESSAGE));
        }
    }

    /**
     * The client name kept only to show: the last path part, control characters removed, at most 255 characters.
     */
    private function displayName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = (string) preg_replace('/[\p{Cc}\p{Cf}]+/u', '', $name);

        return mb_substr($name, 0, 255);
    }

    private function refuse(string $message): ValidationException
    {
        return ValidationException::withMessages(['file' => $message]);
    }
}
