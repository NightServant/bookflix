<?php

namespace App\Enums;

/**
 * What a licence lets Bookflix do with a story. There is no download for readers, so the two differ only on record (P9-R8).
 */
enum LicenseRights: string
{
    case Stream = 'stream';
    case StreamDownload = 'stream_download';

    public function label(): string
    {
        return match ($this) {
            self::Stream => __('Read online'),
            self::StreamDownload => __('Read online and download'),
        };
    }
}
