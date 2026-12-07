<?php

namespace App\Harvest;

use App\Enums\ContentStatus;
use App\Harvest\Enums\RecordState;
use App\Harvest\Jobs\PromoteRecord;
use App\Harvest\Models\RawRecord;
use App\Models\ContentSource;

/**
 * What happens to a record once its file is downloaded and passed every check: dedupe, then enrichment, then `duplicate` or `ready`.
 *
 * Any harvest-side match is a duplicate. A production match is one only when that story already has a hosted reading file (P8-R14): the
 * catalogue often holds a public-domain book's details from a metadata provider with no file at all, and the harvested file is what it lacks.
 * Such a record is ready, with the story it matches kept as `production_match` for the review screen. A ready record goes on to an admin's
 * Verify, or, only when `AutoApproval` allows it, to a system promotion.
 */
final class HarvestPipeline
{
    public static function afterDownload(RawRecord $record): void
    {
        $duplicate = app(HarvestDeduplicator::class)->check($record);
        $payload = $record->payload;
        unset($payload['duplicate_of'], $payload['production_match']);

        if ($duplicate !== null && ($duplicate->side === 'harvest' || self::hosted((int) $duplicate->reference))) {
            $record->update(['state' => RecordState::Duplicate, 'payload' => [...$payload, 'duplicate_of' => $duplicate->toArray()]]);

            return;
        }

        $record->update(['payload' => $duplicate === null ? $payload : [...$payload, 'production_match' => (int) $duplicate->reference]]);
        app(HarvestEnricher::class)->enrich($record);
        $record->update(['state' => RecordState::Ready]);

        if (AutoApproval::allows($record)) {
            PromoteRecord::dispatch($record->id, 0);
        }
    }

    /**
     * Whether the production story already has a reading file Bookflix hosts (not a reader's own upload).
     */
    private static function hosted(int $mediaId): bool
    {
        return ContentSource::query()->where('media_id', $mediaId)->whereNull('owner_user_id')
            ->where('status', ContentStatus::Ready->value)->whereNotNull('storage_path')->exists();
    }
}
