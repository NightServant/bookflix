<?php

namespace App\Reader\Uploads;

/**
 * What an uploaded file says about itself (Task 7.7): from its embedded metadata first, then its name. Volume and chapter are numbers kept as
 * text, without leading zeros and with any decimal kept ("013" is "13", "02.5" is "2.5").
 */
final readonly class UploadMetadata
{
    /**
     * @param  list<string>  $creators
     */
    public function __construct(
        public ?string $series,
        public ?string $volume,
        public ?string $chapter,
        public ?string $title,
        public array $creators,
    ) {}
}
