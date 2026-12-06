<?php

namespace App\Enums;

enum ContentFormat: string
{
    case Epub = 'epub';
    /** MOBI, AZW3 and KF8: one PalmDB family that foliate reads with one class (P7-R1). */
    case Mobi = 'mobi';
    case Fb2 = 'fb2';
    case Pdf = 'pdf';
    case Cbz = 'cbz';
    case Cbr = 'cbr';
    case Images = 'images';
    case Url = 'url';

    /**
     * The type a file of this format is served as.
     */
    public function mimeType(): string
    {
        return match ($this) {
            self::Epub => 'application/epub+zip',
            self::Mobi => 'application/x-mobipocket-ebook',
            self::Fb2 => 'application/x-fictionbook+xml',
            self::Pdf => 'application/pdf',
            self::Cbz => 'application/vnd.comicbook+zip',
            self::Cbr => 'application/vnd.comicbook-rar',
            self::Images => 'application/zip',
            self::Url => 'text/uri-list',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Epub => 'EPUB',
            self::Mobi => 'MOBI / AZW3',
            self::Fb2 => 'FB2',
            self::Pdf => 'PDF',
            self::Cbz => 'CBZ',
            self::Cbr => 'CBR',
            self::Images => __('Images'),
            self::Url => __('Link'),
        };
    }
}
