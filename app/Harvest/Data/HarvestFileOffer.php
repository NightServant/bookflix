<?php

namespace App\Harvest\Data;

use App\Enums\ContentFormat;

/**
 * The file a source offers for one record. Only an address on a host the adapter owns ever becomes an offer, and nothing is downloaded until
 * the licence gate allows the record.
 */
final readonly class HarvestFileOffer
{
    public function __construct(
        public string $url,
        public ContentFormat $format,
        public ?string $expectedSha256 = null,
    ) {}
}
