<?php

namespace App\Licensing;

use App\Enums\AccessType;
use App\Models\ContentLicense;
use App\Models\ContentSource;
use App\Models\User;

/**
 * Whether a creator's licence lets this person read a licensed file today, where they are. ContentAccessGate asks it, on top of its own rules, so
 * every page and stream stops the moment a licence ends. (App\Harvest\LicenseGate is another thing: it judges the licence of a file being harvested.)
 */
class LicenseGate
{
    /**
     * A story with no licence on record is open to readers as before (P9-R7: the Creative Commons files have none), but not to a guest, who is
     * only let in by a worldwide licence (D2-25). The licences are read once per story instance: a caller with a list loads them for all of it.
     */
    public function allows(ContentSource $source, ?User $user): bool
    {
        if ($source->access_type !== AccessType::Licensed) {
            return true;
        }

        $licenses = $source->media?->loadMissing('licenses')->licenses;

        if ($licenses === null) {
            return false;
        }

        if ($licenses->isEmpty()) {
            return $user !== null;
        }

        $country = $user?->profile->country;

        return $licenses->contains(fn (ContentLicense $license): bool => $license->isActiveOn(today()) && $license->coversCountry($country));
    }
}
