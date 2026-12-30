<?php

namespace App\Licensing;

use App\Actions\Reader\UnverifyContentSource;
use App\Enums\AccessType;
use App\Models\ContentLicense;
use App\Models\ContentSource;
use Illuminate\Support\Facades\DB;

/**
 * Take down the licensed files of stories no licence in force covers any more, because the licence ended (ExpireLicenses) or an admin took the story
 * off it. Without this, a story left with no licence at all would be open to every reader again (LicenseGate, P9-R7). Only the verification is
 * withdrawn; the files stay.
 */
class WithdrawUncoveredFiles
{
    public function __construct(private readonly UnverifyContentSource $unverify) {}

    /**
     * @param  array<int, int>  $mediaIds
     * @return int how many files were taken down
     */
    public function handle(array $mediaIds): int
    {
        $sources = ContentSource::query()
            ->where('access_type', AccessType::Licensed->value)
            ->whereNotNull('verified_at')
            ->whereIn('media_id', $mediaIds)
            ->whereNotIn('media_id', DB::table('content_license_media')
                ->whereIn('content_license_id', ContentLicense::query()->active()->select('id'))
                ->select('media_id'))
            ->get();

        $sources->each(fn (ContentSource $source) => $this->unverify->handle($source));

        return $sources->count();
    }
}
