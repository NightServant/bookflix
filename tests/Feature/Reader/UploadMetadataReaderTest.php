<?php

use App\Enums\ContentFormat;
use App\Reader\Uploads\UploadMetadata;
use App\Reader\Uploads\UploadMetadataReader;

/*
 * What an upload says it is (Task 7.7): embedded metadata first (ComicInfo.xml, the EPUB package document, the FictionBook description), then
 * the file name for anything still unknown. Damaged or hostile metadata is ignored, never an error.
 */

/**
 * Writes the bytes to a temporary file and reads it as `$format` named `$name`.
 */
function readUpload(string $bytes, ContentFormat $format, string $name): UploadMetadata
{
    $path = (string) tempnam(sys_get_temp_dir(), 'meta');
    file_put_contents($path, $bytes);

    try {
        return app(UploadMetadataReader::class)->read($path, $format, $name);
    } finally {
        unlink($path);
    }
}

/**
 * A one-page CBZ with the given ComicInfo.xml (none when null).
 */
function comicWithInfo(?string $comicInfo, string $infoName = 'ComicInfo.xml'): string
{
    $image = imagecreatetruecolor(2, 3);
    ob_start();
    imagepng($image);
    $png = (string) ob_get_clean();

    $temp = (string) tempnam(sys_get_temp_dir(), 'cbz');
    $zip = new ZipArchive;
    $zip->open($temp, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString('01.png', $png);

    if ($comicInfo !== null) {
        $zip->addFromString($infoName, $comicInfo);
    }

    $zip->close();
    $bytes = (string) file_get_contents($temp);
    unlink($temp);

    return $bytes;
}

/**
 * `tinyEpub()` with its package document's metadata replaced.
 */
function epubWithMetadata(string $metadata): string
{
    return epubWith(['OEBPS/content.opf' => <<<XML
        <?xml version="1.0" encoding="UTF-8"?>
        <package xmlns="http://www.idpf.org/2007/opf" version="3.0" unique-identifier="id">
          <metadata xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:opf="http://www.idpf.org/2007/opf">
            <dc:identifier id="id">urn:uuid:3f2b8c1e-0000-4000-8000-000000000002</dc:identifier>
            <dc:language>en</dc:language>
            {$metadata}
          </metadata>
          <manifest>
            <item id="nav" href="nav.xhtml" media-type="application/xhtml+xml" properties="nav"/>
            <item id="c1" href="ch1.xhtml" media-type="application/xhtml+xml"/>
            <item id="c2" href="ch2.xhtml" media-type="application/xhtml+xml"/>
          </manifest>
          <spine><itemref idref="c1"/><itemref idref="c2"/></spine>
        </package>
        XML]);
}

test('filename patterns', function (string $name, ?string $series, ?string $volume, ?string $chapter, ?string $title) {
    $m = readUpload(tinyPdf(1), ContentFormat::Pdf, $name);

    expect([$m->series, $m->volume, $m->chapter, $m->title, $m->creators])->toBe([$series, $volume, $chapter, $title, []]);
})->with([
    'volume and chapter' => ['Tide Cycle v02 c013.cbz', 'Tide Cycle', '2', '13', null],
    'volume word and dot' => ['One Harbour Vol. 05.cbz', 'One Harbour', '5', null, null],
    'decimal volume' => ['Tide Cycle v02.5.cbz', 'Tide Cycle', '2.5', null, null],
    'chapter word' => ['Night Shift Chapter 12.cbz', 'Night Shift', null, '12', null],
    'issue number, tags removed' => ['Saga of Lights #7 (2019) (Digital).cbz', 'Saga of Lights', null, '7', null],
    'trailing number is a volume' => ['Berserk Tides 03 [Group].cbz', 'Berserk Tides', '3', null, null],
    'underscores' => ['Tide_Cycle_v2.cbz', 'Tide Cycle', '2', null, null],
    'no pattern: the stem is the title' => ['The Open Book.epub', null, null, null, 'The Open Book'],
    'a path is dropped first' => ['../../etc/passwd v1.pdf', 'passwd', '1', null, null],
    'a Windows path too' => ['C:\\Books\\Tide Cycle v4.pdf', 'Tide Cycle', '4', null, null],
    'an unknown extension stays in the title' => ['Notes.txt', null, null, null, 'Notes.txt'],
    'control characters are removed' => ["Tide\u{0007} Cycle v2.pdf", 'Tide Cycle', '2', null, null],
]);

test('ComicInfo.xml fills series, volume, number as chapter, title and writers, and beats the filename', function () {
    $info = '<?xml version="1.0"?><ComicInfo xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"><Series>Saga of Lights</Series><Volume>2</Volume><Number>013</Number><Title>Thirteen</Title><Writer>Ada Example, Ben Sample, ,Ada Example</Writer></ComicInfo>';
    $m = readUpload(comicWithInfo($info), ContentFormat::Cbz, 'whatever v9.cbz');

    expect($m)->series->toBe('Saga of Lights')->volume->toBe('2')->chapter->toBe('13')->title->toBe('Thirteen')->creators->toBe(['Ada Example', 'Ben Sample']);
});

test('the filename fills what ComicInfo leaves out, and a comic without one is read from its name', function () {
    $m = readUpload(comicWithInfo('<ComicInfo><Title>Thirteen</Title><Number>Special</Number></ComicInfo>'), ContentFormat::Cbz, 'Saga of Lights v3.cbz');

    expect([$m->series, $m->volume, $m->chapter, $m->title])->toBe(['Saga of Lights', '3', null, 'Thirteen']);

    $bare = readUpload(comicWithInfo(null), ContentFormat::Cbz, 'Saga of Lights c4.cbz');

    expect([$bare->series, $bare->volume, $bare->chapter, $bare->title])->toBe(['Saga of Lights', null, '4', null]);
});

test('EPUB metadata: dc:title, every dc:creator, and calibre series with its index', function () {
    $m = readUpload(epubWithMetadata(<<<'XML'
        <dc:title>The Tide Turns</dc:title>
        <dc:creator>Ada Example</dc:creator>
        <dc:creator> Ben  Sample </dc:creator>
        <meta name="calibre:series" content="Tide Cycle"/>
        <meta name="calibre:series_index" content="2.0"/>
        XML), ContentFormat::Epub, 'download (1).epub');

    expect($m)->title->toBe('The Tide Turns')->creators->toBe(['Ada Example', 'Ben Sample'])->series->toBe('Tide Cycle')->volume->toBe('2')->chapter->toBeNull();
});

test('EPUB 3 belongs-to-collection with its group-position wins over calibre', function () {
    $m = readUpload(epubWithMetadata(<<<'XML'
        <dc:title>The Tide Turns</dc:title>
        <meta property="belongs-to-collection" id="c01">Tide Cycle</meta>
        <meta refines="#c01" property="collection-type">series</meta>
        <meta refines="#c01" property="group-position">3</meta>
        <meta name="calibre:series" content="Something Else"/>
        <meta name="calibre:series_index" content="9"/>
        XML), ContentFormat::Epub, 'book.epub');

    expect([$m->series, $m->volume, $m->title])->toBe(['Tide Cycle', '3', 'The Tide Turns']);
});

test('the plain test EPUB gives its title and no series', function () {
    $m = readUpload(tinyEpub(2), ContentFormat::Epub, 'Tide Cycle v2.epub');

    expect([$m->title, $m->series, $m->volume, $m->creators])->toBe(['The Open Book', 'Tide Cycle', '2', []]);
});

test('FB2 metadata: book-title, author names, sequence name and number', function () {
    $fb2 = str_replace(
        '<author><nickname>bookflix</nickname></author><book-title>The Open Book</book-title>',
        '<author><first-name>Ada</first-name><last-name>Example</last-name></author><author><nickname>bsample</nickname></author><book-title>The Tide Turns</book-title><sequence name="Tide Cycle" number="04"/><coverpage><image l:href="#cover.jpg"/></coverpage>',
        tinyFb2(2),
    );

    $m = readUpload($fb2, ContentFormat::Fb2, 'x.fb2');

    expect($m)->title->toBe('The Tide Turns')->creators->toBe(['Ada Example', 'bsample'])->series->toBe('Tide Cycle')->volume->toBe('4');
});

test('an FB2 in windows-1251 is read in its own encoding', function () {
    $fb2 = mb_convert_encoding(str_replace(['encoding="UTF-8"', 'The Open Book'], ['encoding="windows-1251"', 'Мастер и Маргарита'], tinyFb2(2)), 'windows-1251', 'UTF-8');

    expect(readUpload($fb2, ContentFormat::Fb2, 'x.fb2')->title)->toBe('Мастер и Маргарита');
});

test('MOBI and PDF are read from the filename only', function () {
    expect(readUpload(tinyMobi(), ContentFormat::Mobi, 'Tide Cycle v5.azw3'))->series->toBe('Tide Cycle')->volume->toBe('5')->title->toBeNull()
        ->and(readUpload(tinyPdf(1), ContentFormat::Pdf, 'The Open Book.pdf'))->title->toBe('The Open Book')->series->toBeNull();
});

test('a missing or hostile ComicInfo is ignored, never an exception, and entities are not expanded', function (string $info) {
    $m = readUpload(comicWithInfo($info), ContentFormat::Cbz, 'Fallback Name v1.cbz');

    expect([$m->series, $m->volume, $m->title])->toBe(['Fallback Name', '1', null])
        ->and(json_encode($m))->not->toContain('root:');
})->with([
    'an external entity' => ['<?xml version="1.0"?><!DOCTYPE x [<!ENTITY a SYSTEM "file:///etc/passwd">]><ComicInfo><Series>&a;</Series></ComicInfo>'],
    'entity expansion' => ['<?xml version="1.0"?><!DOCTYPE x [<!ENTITY a "aaaaaaaaaa"><!ENTITY b "&a;&a;&a;&a;&a;&a;&a;&a;&a;&a;">]><ComicInfo><Series>&b;</Series></ComicInfo>'],
    'not XML' => ['<ComicInfo><Series>Broken'],
    'another root' => ['<Book><Series>Wrong Root</Series></Book>'],
    'empty' => [''],
]);

test('a ComicInfo larger than 1 MB is ignored', function () {
    $info = '<ComicInfo><Series>'.str_repeat('a', 1048600).'</Series></ComicInfo>';

    expect(readUpload(comicWithInfo($info), ContentFormat::Cbz, 'Fallback Name v1.cbz')->series)->toBe('Fallback Name');
});

test('an EPUB whose container points outside the zip or at nothing is read from its name', function (string $fullPath) {
    $epub = epubWith(['META-INF/container.xml' => '<container xmlns="urn:oasis:names:tc:opendocument:xmlns:container"><rootfiles><rootfile full-path="'.$fullPath.'"/></rootfiles></container>']);

    expect(readUpload($epub, ContentFormat::Epub, 'Fallback Name v2.epub'))->series->toBe('Fallback Name')->title->toBeNull();
})->with(['../../etc/passwd', 'OEBPS/missing.opf', '']);

test('long text is cut to 255 characters', function () {
    $m = readUpload(comicWithInfo('<ComicInfo><Title>'.str_repeat('Long ', 100).'</Title></ComicInfo>'), ContentFormat::Cbz, 'a.cbz');

    expect(mb_strlen((string) $m->title))->toBe(255);
});
