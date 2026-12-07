<?php

namespace App\Harvest\Data;

use App\Catalog\Data\ProviderRecord;

/**
 * One page of a source, as an adapter read it. A conditional request the source answered "not modified" is a batch with no records and
 * `notModified` set; `validators` are what the next conditional request sends (an ETag and a Last-Modified date), kept on the source.
 */
final readonly class HarvestBatch
{
    /**
     * @param  list<ProviderRecord>  $records
     * @param  array{etag?: string, last_modified?: string}  $validators
     */
    public function __construct(
        public array $records,
        public ?string $nextPageToken = null,
        public bool $notModified = false,
        public array $validators = [],
    ) {}

    /**
     * @param  array{etag?: string, last_modified?: string}  $validators
     */
    public static function notModified(array $validators = []): self
    {
        return new self([], null, true, $validators);
    }
}
