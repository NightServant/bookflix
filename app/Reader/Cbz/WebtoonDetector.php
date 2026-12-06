<?php

namespace App\Reader\Cbz;

use App\Enums\ContentFormat;
use App\Models\ContentSource;
use App\Reader\Archives\UnsafeArchive;
use Illuminate\Support\Facades\Cache;
use ZipArchive;

/**
 * Tells a comic drawn as one long strip from one drawn in pages, by the shape of its first pages (P7-R2): the median height over width of the first
 * five is 2.0 or more. Only the start of each image is read, enough for its header, and the answer is cached for the stored file (path and
 * checksum), so the reader page does not open the zip again. Anything that cannot be measured (an unsafe or damaged archive, an image whose size
 * cannot be read, a zero width) is not a strip: the comic stays paged.
 */
class WebtoonDetector
{
    public const RATIO = 2.0;

    private const SAMPLE = 5;

    // Image headers sit at the start of the file; a JPEG's size comes after its EXIF and colour profile, which this leaves room for.
    private const HEADER_BYTES = 262144;

    public function __construct(private readonly CbzExtractor $extractor) {}

    public function isStrip(ContentSource $source): bool
    {
        if ($source->format !== ContentFormat::Cbz || blank($source->storage_path)) {
            return false;
        }

        $key = 'reader:cbz-strip:'.$source->id.':'.hash('xxh128', $source->storage_path.'|'.$source->checksum);

        return (bool) Cache::remember($key, now()->addDays(30), fn (): bool => $this->measure($source));
    }

    private function measure(ContentSource $source): bool
    {
        try {
            $pages = array_slice($this->extractor->index($source)->pages, 0, self::SAMPLE);
            $ratios = $this->extractor->open($source, fn (ZipArchive $zip): array => array_map(fn (CbzPage $page): ?float => $this->ratio($zip, $page->index), $pages));
        } catch (UnsafeArchive) {
            return false;
        }

        if ($ratios === [] || in_array(null, $ratios, true)) {
            return false;
        }

        sort($ratios);
        $middle = intdiv(count($ratios), 2);
        $median = count($ratios) % 2 === 1 ? $ratios[$middle] : ($ratios[$middle - 1] + $ratios[$middle]) / 2;

        return $median >= self::RATIO;
    }

    /**
     * Height over width of one page, from the start of its image only; null when the size cannot be read.
     */
    private function ratio(ZipArchive $zip, int $index): ?float
    {
        $stream = $zip->getStreamIndex($index);

        if ($stream === false) {
            return null;
        }

        try {
            $head = (string) stream_get_contents($stream, self::HEADER_BYTES);
        } finally {
            fclose($stream);
        }

        $size = $head === '' ? false : @getimagesizefromstring($head);

        if ($size === false || $size[0] < 1 || $size[1] < 1) {
            return null;
        }

        return $size[1] / $size[0];
    }
}
