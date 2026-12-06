<?php

namespace App\Harvest;

use App\Harvest\Enums\FileStatus;
use App\Harvest\Enums\LicenseVerdict;
use App\Harvest\Enums\RecordState;
use App\Harvest\Models\RawRecord;

/**
 * Whether a ready record may be promoted with no admin's click (brief F5): only when the owner switched `auto_approve` on, the licence gate
 * allowed it outright, and a scanner found the file clean. The default scanner never says clean, so with it nothing is ever auto-approved (D2-12).
 * Even then the reading file waits for an admin's verification (P8-R15).
 */
final class AutoApproval
{
    public static function allows(RawRecord $record): bool
    {
        if (! config()->boolean('bookflix.harvest.auto_approve')) {
            return false;
        }

        $record->loadMissing(['file', 'evidence']);

        return $record->state === RecordState::Ready
            && $record->evidence?->auto_assessment === LicenseVerdict::Allowed
            && $record->file?->status === FileStatus::Downloaded
            && $record->file->scan_status === 'clean';
    }
}
