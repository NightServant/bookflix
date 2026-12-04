<?php

namespace App\Admin\WorkQueue;

use App\Admin\AdminCounts;
use App\Admin\Contracts\WorkQueueSource;
use App\Admin\WorkQueueItem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Number;

/**
 * Duplicate pairs waiting for a decision (the sidebar's Review badge reads the same count, P5-R10).
 */
final class DuplicateWorkQueueSource implements WorkQueueSource
{
    public function items(): iterable
    {
        $counts = AdminCounts::get();
        $waiting = (int) ($counts['duplicates'] ?? 0);

        yield new WorkQueueItem(
            area: 'review',
            severity: $waiting > 0 ? 'warning' : 'info',
            label: __('Duplicates'),
            count: $waiting,
            oldestAt: $waiting > 0 && isset($counts['oldestDuplicate']) ? Carbon::parse($counts['oldestDuplicate']) : null,
            status: $waiting > 0 ? trans_choice(':count pair waiting|:count pairs waiting', $waiting, ['count' => Number::format($waiting)]) : __('All clear'),
            ctaLabel: __('Review duplicates'),
            ctaUrl: route('admin.duplicates'),
        );
    }
}
