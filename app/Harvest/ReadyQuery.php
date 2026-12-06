<?php

namespace App\Harvest;

use App\Harvest\Enums\FileStatus;
use App\Harvest\Enums\RecordState;
use App\Harvest\Models\RawRecord;
use Illuminate\Database\Eloquent\Builder;

/**
 * What waits for an admin, oldest first, read from the harvest database alone: `ready` items (a downloaded file that passed every check and is
 * no duplicate) and `review` items (the licence gate could not decide, and no admin has yet).
 */
final class ReadyQuery
{
    /** At most this many of each; the rest wait their turn. */
    public const LIMIT = 100;

    /**
     * @return array{ready: list<ReadyItem>, review: list<ReadyItem>}
     */
    public function ready(): array
    {
        $ready = RawRecord::query()->with(['source', 'file', 'evidence'])
            ->where('state', RecordState::Ready->value)
            ->whereHas('file', fn (Builder $query) => $query->where('status', FileStatus::Downloaded->value))
            ->oldest('id')->limit(self::LIMIT)->get();

        $review = RawRecord::query()->with(['source', 'file', 'evidence'])
            ->where('state', RecordState::NeedsReview->value)
            ->whereHas('evidence', fn (Builder $query) => $query->where('decision', 'pending'))
            ->oldest('id')->limit(self::LIMIT)->get();

        return [
            'ready' => array_values($ready->map(ReadyItem::fromRecord(...))->all()),
            'review' => array_values($review->map(ReadyItem::fromRecord(...))->all()),
        ];
    }
}
