<?php

namespace App\Admin\WorkQueue;

use App\Admin\AdminCounts;
use App\Admin\Contracts\WorkQueueSource;
use App\Admin\WorkQueueItem;
use App\Enums\ReportStatus;
use App\Models\Report;
use Illuminate\Support\Carbon;
use Illuminate\Support\Number;

/**
 * Reported things waiting for a decision (the People badge's count, P5-R10); the oldest is the oldest open report.
 */
final class ReportWorkQueueSource implements WorkQueueSource
{
    public function items(): iterable
    {
        $waiting = (int) (AdminCounts::get()['reports'] ?? 0);
        $oldest = $waiting > 0 ? Report::query()->where('status', ReportStatus::Open->value)->min('created_at') : null;

        yield new WorkQueueItem(
            area: 'people',
            severity: $waiting > 0 ? 'warning' : 'info',
            label: __('Reports'),
            count: $waiting,
            oldestAt: $oldest === null ? null : Carbon::parse($oldest),
            status: $waiting > 0 ? trans_choice(':count reported thing|:count reported things', $waiting, ['count' => Number::format($waiting)]) : __('All clear'),
            ctaLabel: __('Open reports'),
            ctaUrl: route('admin.moderation'),
        );
    }
}
