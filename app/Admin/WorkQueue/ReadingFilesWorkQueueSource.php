<?php

namespace App\Admin\WorkQueue;

use App\Admin\Contracts\WorkQueueSource;
use App\Admin\WorkQueueItem;
use App\Enums\ContentStatus;
use App\Models\ContentSource;
use Illuminate\Support\Carbon;
use Illuminate\Support\Number;

/**
 * Reading files waiting to be verified (ContentSource::awaitingVerification, the same rule as the Reading files page). A failed file is not
 * waiting on a decision, so it is not counted; a reader's own upload never is.
 */
final class ReadingFilesWorkQueueSource implements WorkQueueSource
{
    public function items(): iterable
    {
        $row = ContentSource::query()->awaitingVerification()->where('status', '!=', ContentStatus::Failed->value)
            ->toBase()->selectRaw('count(*) as total, min(created_at) as oldest')->first();
        $waiting = (int) ($row->total ?? 0);

        yield new WorkQueueItem(
            area: 'catalog',
            severity: $waiting > 0 ? 'warning' : 'info',
            label: __('Reading files'),
            count: $waiting,
            oldestAt: $waiting > 0 && $row->oldest !== null ? Carbon::parse($row->oldest) : null,
            status: $waiting > 0 ? trans_choice(':count file to verify|:count files to verify', $waiting, ['count' => Number::format($waiting)]) : __('All clear'),
            ctaLabel: __('Verify files'),
            ctaUrl: route('admin.content', ['show' => 'unverified']),
        );
    }
}
