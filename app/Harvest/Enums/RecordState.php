<?php

namespace App\Harvest\Enums;

/**
 * Where a harvested record is. `new` (stored, not assessed or no file offered) → the licence gate: `queued` (allowed, download waiting),
 * `needs_review` (an admin decides) or `blocked` → after the download `downloaded`, then `ready` or `duplicate`, or `quarantined` when the file
 * failed a check → `promoted` once an admin verified it into the catalogue.
 */
enum RecordState: string
{
    case New = 'new';
    case NeedsReview = 'needs_review';
    case Blocked = 'blocked';
    case Queued = 'queued';
    case Downloaded = 'downloaded';
    case Duplicate = 'duplicate';
    case Quarantined = 'quarantined';
    case Ready = 'ready';
    case Promoted = 'promoted';
}
