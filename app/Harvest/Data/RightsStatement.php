<?php

namespace App\Harvest\Data;

/**
 * What a source itself says about a record's rights: its own words (null when it says nothing), where that can be checked, and the country
 * the statement is about. The licence gate reads it; nothing here decides.
 */
final readonly class RightsStatement
{
    public function __construct(
        public ?string $text,
        public ?string $evidenceUrl = null,
        public ?string $jurisdiction = null,
    ) {}
}
