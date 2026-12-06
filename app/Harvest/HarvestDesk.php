<?php

namespace App\Harvest;

use App\Harvest\Enums\FileStatus;
use App\Harvest\Enums\RecordState;
use App\Harvest\Jobs\PromoteRecord;
use App\Harvest\Models\LicenseEvidence;
use App\Harvest\Models\RawRecord;
use App\Models\User;

/**
 * An admin's two harvest steps, checked here once for the internal API and the in-process screen alike: Verify (queue the promotion of a
 * ready item) and the review decision on an item the licence gate could not decide (P8-R5). Each refuses, with a `HarvestRequestRefused`,
 * a record that is gone (404), a person who is not an active admin (403) and a record that is no longer waiting for that step (409).
 */
final class HarvestDesk
{
    public const DECISIONS = ['approved', 'rejected'];

    /**
     * Whether the user id names an admin whose account is active. The app's database is asked on its own; nothing joins the two.
     */
    public static function activeAdmin(int $userId): bool
    {
        return $userId > 0 && User::query()->active()->where('is_admin', true)->whereKey($userId)->exists();
    }

    public function promote(int $recordId, int $adminId): void
    {
        $record = $this->record($recordId, $adminId);

        if ($record->state !== RecordState::Ready || $record->file?->status !== FileStatus::Downloaded) {
            throw new HarvestRequestRefused(__('This harvested item is no longer ready to add.'), 409);
        }

        PromoteRecord::dispatch($record->id, $adminId);
    }

    /**
     * Approval queues the download (the file is then checked like any other); rejection blocks the record for good.
     */
    public function decide(int $recordId, string $decision, int $adminId): void
    {
        if (! in_array($decision, self::DECISIONS, true)) {
            throw new HarvestRequestRefused(__('A decision is approved or rejected.'), 422);
        }

        $record = $this->record($recordId, $adminId);

        // A conditional update, so two admins deciding at once cannot both win.
        $decided = $record->state === RecordState::NeedsReview && LicenseEvidence::query()
            ->where('raw_record_id', $record->id)->where('decision', 'pending')
            ->update(['decision' => $decision, 'reviewer' => $adminId, 'decided_at' => now(), 'updated_at' => now()]) === 1;

        if (! $decided) {
            throw new HarvestRequestRefused(__('This harvested item is no longer waiting for a decision.'), 409);
        }

        if ($decision === 'rejected') {
            $record->update(['state' => RecordState::Blocked]);

            return;
        }

        $record->update(['state' => RecordState::Queued]);
        LicenseGate::queueDownload($record);
    }

    private function record(int $recordId, int $adminId): RawRecord
    {
        $record = RawRecord::query()->with(['file', 'evidence', 'source'])->find($recordId);

        if ($record === null) {
            throw new HarvestRequestRefused(__('This harvested item no longer exists.'), 404);
        }

        if (! self::activeAdmin($adminId)) {
            throw new HarvestRequestRefused(__('Only an active admin can do this.'), 403);
        }

        return $record;
    }
}
