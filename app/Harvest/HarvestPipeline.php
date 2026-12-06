<?php

namespace App\Harvest;

use App\Harvest\Enums\RecordState;
use App\Harvest\Models\RawRecord;

/**
 * What happens to a record once its file is downloaded and passed every check.
 */
final class HarvestPipeline
{
    public static function afterDownload(RawRecord $record): void
    {
        $record->update(['state' => RecordState::Downloaded]);
    }
}
