<?php

use App\Models\ContentSource;
use App\Models\Media;
use App\Models\User;
use App\Reader\UploadContentSource;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/*
 * With Livewire's temporary uploads on a bucket (direct-to-bucket uploads, so a large file never crosses a Vercel function), the uploaded file has no path on this
 * machine: `getRealPath()` is refused, `readStream()` works. The upload step copies it to a temporary local file and then runs every check it always ran
 * (type from the bytes, caps, quota, archive guard) on that copy, which is removed afterwards.
 */

beforeEach(function () {
    Storage::fake(ContentSource::disk());
    Queue::fake();

    $this->user = User::factory()->create();
    $this->media = Media::factory()->create();

    /** A stand-in for a Livewire temporary file on a bucket: no real path, a stream. */
    $this->bucketFile = function (string $bytes, string $name = 'book.epub') {
        $source = tempnam(sys_get_temp_dir(), 'bucket-src');
        file_put_contents($source, $bytes);

        return new class($source, $name) extends UploadedFile
        {
            public function __construct(private string $source, string $name)
            {
                parent::__construct($source, $name, null, null, true);
            }

            public function getRealPath(): string
            {
                throw new RuntimeException('This driver does not support retrieving paths.');
            }

            /** @return resource */
            public function readStream()
            {
                return fopen($this->source, 'rb');
            }
        };
    };

    $this->leftovers = fn () => glob(sys_get_temp_dir().'/bookflix-upload-*') ?: [];
});

test('a file that has no local path is checked and stored all the same, and the local copy goes', function () {
    $before = count(($this->leftovers)());
    // Built once: a zip records the time, so two calls a second apart differ.
    $bytes = tinyEpub();

    $source = app(UploadContentSource::class)->handle($this->user, $this->media, ($this->bucketFile)($bytes));

    expect($source->format->value)->toBe('epub')->and($source->byte_size)->toBe(strlen($bytes))->and($source->checksum)->toBe(hash('sha256', $bytes))
        ->and(Storage::disk(ContentSource::disk())->exists($source->storage_path))->toBeTrue()
        ->and(count(($this->leftovers)()))->toBe($before);
});

test('every check still applies to a file without a local path', function () {
    $refused = fn (string $bytes, string $name) => (function () use ($bytes, $name) {
        try {
            app(UploadContentSource::class)->handle($this->user, $this->media, ($this->bucketFile)($bytes, $name));
        } catch (ValidationException $e) {
            return $e->errors()['file'][0] ?? 'refused';
        }

        return 'accepted';
    })();

    expect($refused('', 'empty.pdf'))->toBe('This file is empty.')
        ->and($refused('<html><script>alert(1)</script></html>', 'book.epub'))->toBe('This file is not a supported book. Use EPUB, MOBI, AZW3, FB2, PDF, CBZ or CBR.');

    config(['bookflix.reader.upload.epub_mb' => 0.0001]);

    expect($refused(tinyEpub(), 'big.epub'))->toContain('larger than');
});
