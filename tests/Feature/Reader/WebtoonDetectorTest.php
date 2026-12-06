<?php

use App\Models\ContentSource;
use App\Models\Media;
use App\Reader\Cbz\WebtoonDetector;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/*
 * WebtoonDetector (P7-R2): a comic is a strip when the median height over width of its first five pages is 2.0 or more. Only image headers are
 * read; anything that cannot be measured keeps the comic paged.
 */

beforeEach(function () {
    Storage::fake(ContentSource::disk());
    $this->strip = fn (ContentSource $source): bool => app(WebtoonDetector::class)->isStrip($source);
});

test('a comic is a strip when the median of its first five pages is at least twice as tall as wide', function (array $sizes, bool $strip) {
    $source = ContentSource::factory()->for(Media::factory()->manga())->publicDomain()->verified()->cbz(count($sizes), sizes: array_combine(range(1, count($sizes)), $sizes))->create();

    expect(($this->strip)($source))->toBe($strip);
})->with([
    'ordinary comic pages' => [[[100, 150], [100, 150], [100, 150]], false],
    'just under 2.0' => [[[100, 199], [100, 199], [100, 199]], false],
    'exactly 2.0' => [[[100, 200], [100, 200], [100, 200]], true],
    'a tall strip' => [[[80, 400], [80, 400], [80, 400]], true],
    'one tall cover in a normal book' => [[[100, 400], [100, 150], [100, 150], [100, 150], [100, 150]], false],
    'two of four tall: the median of the middle two is 2.75' => [[[100, 400], [100, 400], [100, 150], [100, 150]], true],
    'only the first five count' => [[[100, 150], [100, 150], [100, 150], [100, 150], [100, 150], [100, 500], [100, 500], [100, 500], [100, 500]], false],
]);

test('a file that cannot be read is not a strip, without an error', function () {
    $source = ContentSource::factory()->for(Media::factory()->manga())->publicDomain()->verified()->cbz(3, [80, 400])->create();
    Storage::disk(ContentSource::disk())->put($source->storage_path, 'not a zip at all');

    expect(($this->strip)($source))->toBeFalse();
});

test('a page whose image size cannot be read keeps the comic paged', function () {
    $source = ContentSource::factory()->for(Media::factory()->manga())->publicDomain()->verified()->cbz(3, [80, 400])->create();
    $path = Storage::disk(ContentSource::disk())->path($source->storage_path);
    $zip = new ZipArchive;
    $zip->open($path);
    $zip->addFromString('02.png', 'this is not an image');
    $zip->close();
    $source->forceFill(['checksum' => hash_file('sha256', $path)])->save();

    expect(($this->strip)($source))->toBeFalse();
});

test('only a CBZ is measured', function () {
    $source = ContentSource::factory()->for(Media::factory()->novel())->publicDomain()->verified()->ready()->create();

    expect(($this->strip)($source))->toBeFalse();
});

test('the answer is kept for the stored file, and a replaced file is measured again', function () {
    $source = ContentSource::factory()->for(Media::factory()->manga())->publicDomain()->verified()->cbz(3, [80, 400])->create();

    expect(($this->strip)($source))->toBeTrue();

    // The same file: answered from the cache even though the disk no longer has it.
    Storage::disk(ContentSource::disk())->delete($source->storage_path);
    expect(($this->strip)($source))->toBeTrue();

    $paged = ContentSource::factory()->cbz(3, [100, 150])->make();
    $source->forceFill(['storage_path' => $paged->storage_path, 'checksum' => $paged->checksum])->save();
    expect(($this->strip)($source))->toBeFalse();
});
