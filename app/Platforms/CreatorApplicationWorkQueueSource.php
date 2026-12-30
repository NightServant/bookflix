<?php

namespace App\Platforms;

use App\Admin\Contracts\WorkQueueSource;
use App\Admin\WorkQueueItem;
use App\Models\CreatorApplication;
use Illuminate\Support\Carbon;

/**
 * "Publish on Bookflix" applications nobody has looked at yet, on the Overview's work queue. Nothing while none waits.
 */
final class CreatorApplicationWorkQueueSource implements WorkQueueSource
{
    public function items(): iterable
    {
        $row = CreatorApplication::query()->where('status', 'pending')->toBase()->selectRaw('count(*) as total, min(created_at) as oldest')->first();
        $waiting = (int) $row?->total;

        if ($waiting === 0) {
            return;
        }

        yield new WorkQueueItem(
            area: 'catalog',
            severity: 'info',
            label: __('Creator applications'),
            count: $waiting,
            oldestAt: Carbon::parse((string) $row->oldest),
            status: trans_choice(':count application waiting|:count applications waiting', $waiting),
            ctaLabel: __('Review applications'),
            ctaUrl: route('admin.applications'),
        );
    }
}
