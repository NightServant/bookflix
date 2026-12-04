<?php

namespace App\Reader\Uploads;

use App\Enums\AccessType;
use App\Models\ContentSource;
use App\Models\User;

/**
 * A reader's storage for their own files: what they use (the sizes of their uploads) and the limit (`bookflix.reader.upload.quota_mb`). One place
 * for the numbers the upload checks, the upload page and the Settings card all show.
 */
class UploadQuota
{
    /** Bytes the reader's own uploads take. */
    public function used(User $user): int
    {
        return (int) ContentSource::query()
            ->where('access_type', AccessType::UserOwned)
            ->where('owner_user_id', $user->id)
            ->sum('byte_size');
    }

    /** The limit in bytes. */
    public function limit(): int
    {
        return (int) ((float) config('bookflix.reader.upload.quota_mb') * 1048576);
    }
}
