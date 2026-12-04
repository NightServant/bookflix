<?php

use App\Models\ContentSource;
use App\Models\User;
use App\Reader\Cbz\CbzPageUrl;
use App\Reader\ContentUrl;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/*
 * With a private bucket (Supabase Storage over its S3 API) a book file or an export is not streamed through PHP (a Vercel function cannot return more than
 * 4.5 MB): after every existing check, the signed route answers a 302 to a short-lived presigned bucket URL. A disk that cannot presign keeps streaming.
 * Presigning is simulated here with `buildTemporaryUrlsUsing`; no request leaves the machine.
 */

beforeEach(function () {
    // The reader and export disks are the bucket (`s3`); the disk is faked locally and `presign` stands in for the S3 signer.
    config(['bookflix.reader.disk' => 's3', 'bookflix.exports.disk' => 's3']);
    Storage::fake('s3');

    $this->presign = function (string $disk) {
        Storage::disk($disk)->buildTemporaryUrlsUsing(fn (string $path, $expiration, array $options) => 'https://bucket.example.test/'.$path.'?expires='.now()->diffInSeconds($expiration, true).'&'.http_build_query($options).'&signature=abc');
    };

    $this->reader = User::factory()->create();
    $this->source = ContentSource::factory()->publicDomain()->verified()->ready()->create(['storage_path' => 'content/test/book', 'byte_size' => 1000]);
    Storage::disk(ContentSource::disk())->put('content/test/book', str_repeat('x', 1000));
});

/**
 * A config file as it reads under the given environment (null unsets a name), restoring the real one afterwards: the running app reads this machine's .env.
 *
 * @param  array<string, string|null>  $env
 * @return array<string, mixed>
 */
function configUnder(string $file, array $env): array
{
    $keep = array_map(fn (string $name) => [$_ENV[$name] ?? null, $_SERVER[$name] ?? null, getenv($name)], array_combine(array_keys($env), array_keys($env)));

    foreach ($env as $name => $value) {
        unset($_ENV[$name], $_SERVER[$name]);
        putenv($name);

        if ($value !== null) {
            $_ENV[$name] = $_SERVER[$name] = $value;
            putenv("{$name}={$value}");
        }
    }

    try {
        return require config_path($file);
    } finally {
        foreach ($keep as $name => [$fromEnv, $fromServer, $fromProcess]) {
            unset($_ENV[$name], $_SERVER[$name]);
            putenv($fromProcess === false ? $name : "{$name}={$fromProcess}");

            if ($fromEnv !== null) {
                $_ENV[$name] = $fromEnv;
            }

            if ($fromServer !== null) {
                $_SERVER[$name] = $fromServer;
            }
        }
    }
}

test('an authorized reader is sent to a presigned url for a book file, valid five minutes, typed and inline', function () {
    ($this->presign)(ContentSource::disk());

    $response = $this->actingAs($this->reader)->get(ContentUrl::for($this->reader, $this->source));

    $response->assertRedirect()->assertStatus(302);
    $location = $response->headers->get('Location');
    parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

    expect($location)->toStartWith('https://bucket.example.test/content/test/book?')
        ->and((int) $query['expires'])->toBeBetween(298, 300)
        ->and($query['ResponseContentType'])->toBe('application/epub+zip')
        ->and($query['ResponseContentDisposition'])->toBe('inline')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')->toContain('private')
        ->and($response->getContent())->not->toContain('xxxxxxxx');
});

test('the link lifetime is a setting', function () {
    config(['bookflix.storage.link_minutes' => 2]);
    ($this->presign)(ContentSource::disk());

    $location = $this->actingAs($this->reader)->get(ContentUrl::for($this->reader, $this->source))->headers->get('Location');
    parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

    expect((int) $query['expires'])->toBeBetween(118, 120);
});

test('every refusal is the same with a presigning disk, and no bucket address leaks', function () {
    ($this->presign)(ContentSource::disk());
    $url = ContentUrl::for($this->reader, $this->source);

    // Another reader, a guest, an unsigned and a tampered address.
    $this->actingAs(User::factory()->create())->get($url)->assertForbidden()->assertHeaderMissing('Location');
    auth()->forgetGuards();
    $this->get($url)->assertForbidden()->assertHeaderMissing('Location');
    $this->actingAs($this->reader)->get(route('reader.stream', $this->source).'?user='.$this->reader->id)->assertForbidden()->assertHeaderMissing('Location');
    $this->actingAs($this->reader)->get($url.'x')->assertForbidden()->assertHeaderMissing('Location');

    // A source that is no longer verified stops at once, and a file that is gone is a 404, not a redirect.
    $this->source->update(['verified_at' => null, 'verified_by' => null]);
    $this->actingAs($this->reader)->get($url)->assertForbidden()->assertHeaderMissing('Location');

    $gone = ContentSource::factory()->publicDomain()->verified()->ready()->create(['storage_path' => 'content/test/gone', 'byte_size' => 10]);
    $this->actingAs($this->reader)->get(ContentUrl::for($this->reader, $gone))->assertNotFound()->assertHeaderMissing('Location');
});

test('a local disk keeps streaming the file through the app', function () {
    config(['bookflix.reader.disk' => 'local']);
    Storage::fake('local');
    Storage::disk('local')->put('content/test/book', str_repeat('x', 1000));

    $response = $this->actingAs($this->reader)->get(ContentUrl::for($this->reader, $this->source));

    $response->assertOk()->assertHeaderMissing('Location');
    expect($response->streamedContent())->toBe(str_repeat('x', 1000));
});

test('a comic page is still streamed out of its archive, as no single object holds it', function () {
    $comic = ContentSource::factory()->publicDomain()->verified()->cbz(3)->create();
    ($this->presign)(ContentSource::disk());

    $this->actingAs($this->reader)->get(CbzPageUrl::for($this->reader, $comic, 1))->assertOk()->assertHeaderMissing('Location')->assertHeader('Content-Type', 'image/png');
})->skip(fn () => ! method_exists(ContentSource::factory(), 'cbz'), 'no cbz factory state');

test('an export download is a presigned attachment for its owner, and refused for anyone else', function () {
    $disk = 's3';
    ($this->presign)($disk);
    $file = '01ARZ3NDEKTSV4RRFFQ69G5FAV';
    Storage::disk($disk)->put("exports/{$this->reader->id}/{$file}.zip", 'zipbytes');
    $link = URL::temporarySignedRoute('exports.download', now()->addDay(), ['user' => $this->reader->id, 'file' => $file]);

    $response = $this->actingAs($this->reader)->get($link)->assertStatus(302);
    parse_str((string) parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);

    expect($response->headers->get('Location'))->toStartWith("https://bucket.example.test/exports/{$this->reader->id}/{$file}.zip?")
        ->and($query['ResponseContentType'])->toBe('application/zip')
        ->and($query['ResponseContentDisposition'])->toContain('attachment')->toContain('bookflix-export')
        ->and((int) $query['expires'])->toBeBetween(298, 300);

    $this->actingAs(User::factory()->create())->get($link)->assertForbidden()->assertHeaderMissing('Location');

    Storage::disk($disk)->delete("exports/{$this->reader->id}/{$file}.zip");
    $this->actingAs($this->reader)->get($link)->assertNotFound();
});

test('the page policy allows the bucket origin for the reader page only, and only when one is configured', function () {
    $epub = epubSource();
    $readerPage = route('reader.show', $epub->media->slug);
    $connect = fn (string $url) => (string) preg_replace('/^.*(connect-src [^;]*);.*$/', '$1', (string) $this->actingAs($this->reader)->get($url)->headers->get('Content-Security-Policy'));

    expect($connect($readerPage))->toBe("connect-src 'self'");

    config(['bookflix.storage.bucket_origin' => 'https://abc.storage.supabase.co']);

    expect($connect($readerPage))->toBe("connect-src 'self' https://abc.storage.supabase.co")
        ->and($connect(route('search')))->toBe("connect-src 'self'");
});

test('the private bucket disk is private, path-style by default, and throws', function () {
    $disk = configUnder('filesystems.php', ['AWS_USE_PATH_STYLE_ENDPOINT' => null])['disks']['s3'];

    expect($disk['driver'])->toBe('s3')->and($disk['visibility'])->toBe('private')->and($disk['use_path_style_endpoint'])->toBeTrue()->and($disk['throw'])->toBeTrue();
});

test('the reader, export and upload disks and the bucket origin come from the environment', function () {
    $bookflix = configUnder('bookflix.php', ['BOOKFLIX_READER_DISK' => 's3', 'BOOKFLIX_EXPORT_DISK' => 's3', 'AWS_ENDPOINT' => 'https://abc.storage.supabase.co/storage/v1/s3']);
    $livewire = configUnder('livewire.php', ['LIVEWIRE_TEMPORARY_UPLOAD_DISK' => 's3']);

    expect($bookflix['reader']['disk'])->toBe('s3')->and($bookflix['exports']['disk'])->toBe('s3')
        ->and($bookflix['storage']['bucket_origin'])->toBe('https://abc.storage.supabase.co')
        ->and($livewire['temporary_file_upload']['disk'])->toBe('s3');
});

test('with local disks there is no bucket origin and the defaults are unchanged', function () {
    $bookflix = configUnder('bookflix.php', ['BOOKFLIX_READER_DISK' => null, 'BOOKFLIX_EXPORT_DISK' => null, 'AWS_ENDPOINT' => 'https://abc.storage.supabase.co/storage/v1/s3', 'BOOKFLIX_STORAGE_LINK_MINUTES' => null]);
    $livewire = configUnder('livewire.php', ['LIVEWIRE_TEMPORARY_UPLOAD_DISK' => null]);

    // An endpoint alone (a bucket used for something else) opens nothing in the page policy.
    expect($bookflix['storage']['bucket_origin'])->toBeNull()->and($bookflix['storage']['link_minutes'])->toBe(5)
        ->and($bookflix['reader']['disk'])->toBe('local')->and($bookflix['exports']['disk'])->toBe('local')->and($livewire['temporary_file_upload']['disk'])->toBe('local');
});
