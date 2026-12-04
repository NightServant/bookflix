<?php

namespace App\Reader\Uploads;

use App\Enums\ContentFormat;
use App\Reader\Archives\SafeXml;
use App\Reader\Archives\ZipEntry;
use App\Reader\Archives\ZipGuard;
use App\Reader\Archives\ZipInventory;
use Closure;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Str;
use Throwable;
use ZipArchive;

/**
 * Reads what an uploaded file says it is (Task 7.7): the metadata inside it first (a comic's ComicInfo.xml, an EPUB's package document, a
 * FictionBook's description; MOBI and PDF carry none Bookflix reads, P7-R12), then its file name fills whatever is still unknown. The file has
 * already passed the upload checks. Every read is capped at 1 MB and parsed by SafeXml; anything missing, damaged or hostile is ignored, never
 * an error, so an upload never fails because of its metadata.
 */
class UploadMetadataReader
{
    /**
     * Tried in order on the cleaned file name, case-insensitively; the first that matches wins.
     */
    private const PATTERNS = [
        '/^(?<s>.+?)\s+(?:v|vol|volume)\.?\s*(?<v>\d+(?:\.\d+)?)\s+(?:c|ch|chapter)\.?\s*(?<c>\d+(?:\.\d+)?)/iu',
        '/^(?<s>.+?)\s+(?:v|vol|volume)\.?\s*(?<v>\d+(?:\.\d+)?)/iu',
        '/^(?<s>.+?)\s+(?:c|ch|chapter)\.?\s*(?<c>\d+(?:\.\d+)?)/iu',
        '/^(?<s>.+?)\s+#(?<c>\d+)/iu',
        '/^(?<s>.+?)\s+(?<v>\d{1,3})$/iu',
    ];

    private const EXTENSIONS = '/\.(?:cbz|cbr|epub|pdf|mobi|azw3|fb2)$/i';

    private const MAX_TEXT = 255;

    private const MAX_CREATORS = 10;

    private const DC = 'http://purl.org/dc/elements/1.1/';

    public function __construct(private readonly ZipGuard $guard) {}

    public function read(string $path, ContentFormat $format, string $originalName): UploadMetadata
    {
        $embedded = $this->embedded($path, $format);
        $named = $this->fromName($originalName);

        return new UploadMetadata(
            series: $embedded['series'] ?? $named['series'],
            volume: $embedded['volume'] ?? $named['volume'],
            chapter: $embedded['chapter'] ?? $named['chapter'],
            title: $embedded['title'] ?? $named['title'],
            creators: $embedded['creators'] ?? [],
        );
    }

    /**
     * @return array{series?: ?string, volume?: ?string, chapter?: ?string, title?: ?string, creators?: list<string>}
     */
    private function embedded(string $path, ContentFormat $format): array
    {
        try {
            return match ($format) {
                ContentFormat::Cbz => $this->comicInfo($path),
                ContentFormat::Epub => $this->epub($path),
                ContentFormat::Fb2 => $this->fictionBook($path),
                default => [],
            };
        } catch (Throwable) {
            // A damaged or hostile file says nothing about itself; the name still may.
            return [];
        }
    }

    /**
     * ComicInfo.xml (the ComicRack schema): Series, Volume, Number as the chapter, Title, and Writer split on commas.
     *
     * @return array{series?: ?string, volume?: ?string, chapter?: ?string, title?: ?string, creators?: list<string>}
     */
    private function comicInfo(string $path): array
    {
        return $this->inZip($path, function (ZipInventory $inventory, Closure $read): array {
            $entry = $inventory->find('ComicInfo.xml')
                ?? collect($inventory->entries)->first(fn (ZipEntry $entry): bool => strcasecmp($entry->name, 'ComicInfo.xml') === 0);
            $document = $entry === null ? null : SafeXml::load($read($entry));

            if ($document === null || $document->documentElement?->localName !== 'ComicInfo') {
                return [];
            }

            $field = fn (string $name): ?string => $this->childText($document->documentElement, $name);

            return [
                'series' => $this->text($field('Series')),
                'volume' => $this->number($field('Volume')),
                'chapter' => $this->number($field('Number')),
                'title' => $this->text($field('Title')),
                'creators' => $this->creators(explode(',', (string) $field('Writer'))),
            ];
        });
    }

    /**
     * The package document named by `META-INF/container.xml`: `dc:title`, every `dc:creator`, and the series from EPUB 3's
     * `belongs-to-collection` (with the `group-position` that refines it) or, failing that, calibre's `calibre:series` and `calibre:series_index`.
     *
     * @return array{series?: ?string, volume?: ?string, title?: ?string, creators?: list<string>}
     */
    private function epub(string $path): array
    {
        return $this->inZip($path, function (ZipInventory $inventory, Closure $read): array {
            $container = ($entry = $inventory->find('META-INF/container.xml')) === null ? null : SafeXml::load($read($entry));
            $rootfile = $container === null ? null : SafeXml::elements(new DOMXPath($container), "//*[local-name()='rootfile']")[0] ?? null;
            $opfPath = $rootfile === null ? '' : ltrim($rootfile->getAttribute('full-path'), '/');

            if ($opfPath === '' || in_array('..', explode('/', $opfPath), true) || ($opf = $inventory->find($opfPath)) === null) {
                return [];
            }

            $package = SafeXml::load($read($opf));

            if ($package === null) {
                return [];
            }

            $xpath = new DOMXPath($package);
            $xpath->registerNamespace('dc', self::DC);
            $metas = SafeXml::elements($xpath, "//*[local-name()='metadata']/*[local-name()='meta']");
            [$series, $volume] = $this->collection($metas) ?? $this->calibreSeries($metas);

            return [
                'title' => $this->text((SafeXml::elements($xpath, '//dc:title')[0] ?? null)?->textContent),
                'creators' => $this->creators(array_map(fn (DOMElement $creator): string => $creator->textContent, SafeXml::elements($xpath, '//dc:creator'))),
                'series' => $this->text($series),
                'volume' => $this->number($volume),
            ];
        });
    }

    /**
     * EPUB 3: the first `belongs-to-collection` and the `group-position` whose `refines` points at it.
     *
     * @param  list<DOMElement>  $metas
     * @return array{?string, ?string}|null
     */
    private function collection(array $metas): ?array
    {
        $collection = collect($metas)->first(fn (DOMElement $meta): bool => $meta->getAttribute('property') === 'belongs-to-collection');

        if ($collection === null) {
            return null;
        }

        $id = $collection->getAttribute('id');
        $position = $id === '' ? null : collect($metas)->first(fn (DOMElement $meta): bool => $meta->getAttribute('property') === 'group-position'
            && $meta->getAttribute('refines') === '#'.$id);

        return [$collection->textContent, $position?->textContent];
    }

    /**
     * calibre's own OPF 2 metadata: `<meta name="calibre:series" content="…"/>` and `calibre:series_index`.
     *
     * @param  list<DOMElement>  $metas
     * @return array{?string, ?string}
     */
    private function calibreSeries(array $metas): array
    {
        $content = fn (string $name): ?string => collect($metas)->first(fn (DOMElement $meta): bool => $meta->getAttribute('name') === $name)?->getAttribute('content');

        return [$content('calibre:series'), $content('calibre:series_index')];
    }

    /**
     * FictionBook 2: the `title-info` inside `description`, read from the first megabyte only (the images come last in the file), so the
     * description is cut out and parsed on its own, converted to UTF-8 from the encoding the XML declaration names.
     *
     * @return array{series?: ?string, volume?: ?string, title?: ?string, creators?: list<string>}
     */
    private function fictionBook(string $path): array
    {
        $head = (string) @file_get_contents($path, false, null, 0, SafeXml::MAX_BYTES);

        if (stripos($head, '<!DOCTYPE') !== false || stripos($head, '<!ENTITY') !== false || preg_match('#<description\b.*?</description>#s', $head, $match) !== 1) {
            return [];
        }

        $description = $match[0];

        if (preg_match('/^\s*(?:\xEF\xBB\xBF)?<\?xml[^>]*encoding=["\']([A-Za-z0-9._-]+)["\']/', $head, $encoding) === 1 && strcasecmp($encoding[1], 'UTF-8') !== 0) {
            if (! in_array(strtolower($encoding[1]), array_map('strtolower', mb_list_encodings()), true)) {
                return [];
            }

            $description = (string) mb_convert_encoding($description, 'UTF-8', $encoding[1]);
        }

        $document = SafeXml::load('<?xml version="1.0" encoding="UTF-8"?><root xmlns:l="http://www.w3.org/1999/xlink" xmlns:xlink="http://www.w3.org/1999/xlink">'.$description.'</root>');

        if ($document === null) {
            return [];
        }

        $xpath = new DOMXPath($document);
        $info = SafeXml::elements($xpath, "//*[local-name()='title-info']")[0] ?? null;

        if ($info === null) {
            return [];
        }

        $authors = array_map(function (DOMElement $author): string {
            $name = implode(' ', array_filter(array_map(fn (string $part): ?string => $this->childText($author, $part), ['first-name', 'middle-name', 'last-name'])));

            return $name !== '' ? $name : (string) $this->childText($author, 'nickname');
        }, SafeXml::elements($xpath, "*[local-name()='author']", $info));

        $sequence = SafeXml::elements($xpath, "*[local-name()='sequence']", $info)[0] ?? null;

        return [
            'title' => $this->text($this->childText($info, 'book-title')),
            'creators' => $this->creators($authors),
            'series' => $this->text($sequence?->getAttribute('name')),
            'volume' => $this->number($sequence?->getAttribute('number')),
        ];
    }

    /**
     * Opens the zip after ZipGuard has accepted it and hands the callback its inventory and a reader capped at 1 MB per entry.
     *
     * @param  Closure(ZipInventory, Closure(ZipEntry): string): array{series?: ?string, volume?: ?string, chapter?: ?string, title?: ?string, creators?: list<string>}  $callback
     * @return array{series?: ?string, volume?: ?string, chapter?: ?string, title?: ?string, creators?: list<string>}
     */
    private function inZip(string $path, Closure $callback): array
    {
        $inventory = $this->guard->inspect($path);
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return [];
        }

        try {
            return $callback($inventory, fn (ZipEntry $entry): string => $this->guard->readEntry($zip, $entry->index, SafeXml::MAX_BYTES));
        } finally {
            $zip->close();
        }
    }

    /**
     * The file name's own story: the last path part without its extension, underscores as spaces, every `(…)` and `[…]` group removed, then the
     * first pattern that matches gives the series and its number; when none does, the whole stem is the title.
     *
     * @return array{series: ?string, volume: ?string, chapter: ?string, title: ?string}
     */
    private function fromName(string $name): array
    {
        $stem = Str::afterLast(str_replace('\\', '/', $name), '/');
        $stem = (string) preg_replace(self::EXTENSIONS, '', $stem);
        $stem = Str::squish((string) preg_replace('/\([^)]*\)|\[[^\]]*\]/u', ' ', str_replace('_', ' ', $stem)));

        foreach (self::PATTERNS as $pattern) {
            if (preg_match($pattern, $stem, $match) === 1) {
                return [
                    'series' => $this->text($match['s']),
                    'volume' => $this->number($match['v'] ?? null),
                    'chapter' => $this->number($match['c'] ?? null),
                    'title' => null,
                ];
            }
        }

        return ['series' => null, 'volume' => null, 'chapter' => null, 'title' => $this->text($stem)];
    }

    private function childText(DOMElement $parent, string $name): ?string
    {
        foreach ($parent->childNodes as $child) {
            if ($child instanceof DOMElement && $child->localName === $name) {
                return $child->textContent;
            }
        }

        return null;
    }

    /**
     * One line of plain text: control and format characters removed, white space collapsed, at most 255 characters; null when nothing is left.
     */
    private function text(?string $value): ?string
    {
        $value = Str::squish((string) preg_replace('/[\p{Cc}\p{Cf}]+/u', ' ', (string) $value));

        return $value === '' ? null : mb_substr($value, 0, self::MAX_TEXT);
    }

    /**
     * A volume or chapter number as text: digits with an optional decimal, leading zeros dropped ("013" is "13"), trailing decimal zeros dropped
     * ("2.50" is "2.5", "2.0" is "2"). Null for anything that is not a plain number ("13a", "Special").
     */
    private function number(?string $value): ?string
    {
        $value = trim((string) $value);

        if (preg_match('/^(\d+)(?:\.(\d+))?$/', $value, $parts) !== 1) {
            return null;
        }

        $whole = ltrim($parts[1], '0') ?: '0';
        $fraction = rtrim($parts[2] ?? '', '0');

        return $fraction === '' ? $whole : $whole.'.'.$fraction;
    }

    /**
     * @param  array<int, string>  $names
     * @return list<string>
     */
    private function creators(array $names): array
    {
        // array_slice renumbers the keys that array_filter and array_unique left gaps in.
        return array_slice(array_unique(array_filter(array_map(fn (string $name): ?string => $this->text($name), $names), fn (?string $name): bool => $name !== null)), 0, self::MAX_CREATORS);
    }
}
