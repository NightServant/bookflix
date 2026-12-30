<?php

namespace App\Licensing;

use App\Admin\Contracts\WorkQueueSource;
use App\Admin\WorkQueueItem;
use App\Models\ContentLicense;
use Illuminate\Support\Carbon;

/**
 * Licences on the Overview's work queue: a warning while any ends within the warning window (dated by the soonest end), and an error when one has
 * ended and the daily job has not taken its files down yet. Readers cannot open those files either way (LicenseGate).
 */
final class LicenseWorkQueueSource implements WorkQueueSource
{
    public function items(): iterable
    {
        $row = ContentLicense::query()->toBase()->selectRaw(
            'count(*) filter (where ends_on < ? and expired_handled_at is null) as ended,
             min(ends_on) filter (where ends_on < ? and expired_handled_at is null) as first_ended,
             count(*) filter (where ends_on between ? and ?) as expiring,
             min(ends_on) filter (where ends_on between ? and ?) as first_expiring',
            [today(), today(), today(), ContentLicense::warnUntil(), today(), ContentLicense::warnUntil()],
        )->first();

        if ((int) $row?->ended > 0) {
            yield $this->item('error', __('Expired licences not yet unpublished'), (int) $row->ended, (string) $row->first_ended,
                trans_choice(':count licence has ended|:count licences have ended', (int) $row->ended));
        }

        if ((int) $row?->expiring > 0) {
            yield $this->item('warning', __('Licences ending soon'), (int) $row->expiring, (string) $row->first_expiring,
                trans_choice(':count licence ends within :days days|:count licences end within :days days', (int) $row->expiring, ['days' => config('bookflix.licensing.warn_days')]));
        }
    }

    private function item(string $severity, string $label, int $count, string $day, string $status): WorkQueueItem
    {
        return new WorkQueueItem(
            area: 'catalog',
            severity: $severity,
            label: $label,
            count: $count,
            oldestAt: Carbon::parse($day),
            status: $status,
            ctaLabel: __('Review licences'),
            ctaUrl: route('admin.licenses'),
        );
    }
}
