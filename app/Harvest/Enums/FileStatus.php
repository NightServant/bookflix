<?php

namespace App\Harvest\Enums;

/**
 * A harvested file. `failed` stores nothing (wrong host, too large, gone); `quarantined` keeps the bytes under `quarantine/` and never offers them.
 */
enum FileStatus: string
{
    case Queued = 'queued';
    case Downloaded = 'downloaded';
    case Failed = 'failed';
    case Quarantined = 'quarantined';
}
