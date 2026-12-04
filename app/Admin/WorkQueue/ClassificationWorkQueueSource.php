<?php

namespace App\Admin\WorkQueue;

use App\Admin\AdminCounts;
use App\Admin\Contracts\WorkQueueSource;
use App\Admin\WorkQueueItem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Number;

/**
 * Suggested classes waiting for a decision (the same count as the Classification tab's badge, P5-R10).
 */
final class ClassificationWorkQueueSource implements WorkQueueSource
{
    public function items(): iterable
    {
        $counts = AdminCounts::get();
        $waiting = (int) ($counts['classifications'] ?? 0);

        yield new WorkQueueItem(
            area: 'review',
            severity: $waiting > 0 ? 'warning' : 'info',
            label: __('Classification'),
            count: $waiting,
            oldestAt: $waiting > 0 && isset($counts['oldestClassification']) ? Carbon::parse($counts['oldestClassification']) : null,
            status: $waiting > 0 ? trans_choice(':count class waiting|:count classes waiting', $waiting, ['count' => Number::format($waiting)]) : __('All clear'),
            ctaLabel: __('Review classes'),
            ctaUrl: route('admin.classifications'),
        );
    }
}
