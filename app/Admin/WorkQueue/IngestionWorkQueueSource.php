<?php

namespace App\Admin\WorkQueue;

use App\Admin\AdminCounts;
use App\Admin\Contracts\WorkQueueSource;
use App\Admin\WorkQueueItem;
use App\Enums\IngestionStatus;
use App\Models\ExternalSource;
use App\Models\IngestionRun;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Number;

/**
 * The sync (P5-R10): an error when an enabled provider's latest run failed (its count is the providers failing, its age the oldest of those
 * runs), otherwise one line saying how the sync is doing. No "stale source" threshold is invented.
 */
final class IngestionWorkQueueSource implements WorkQueueSource
{
    public function items(): iterable
    {
        // Each enabled provider's latest run, then only those that failed.
        $latest = IngestionRun::query()->toBase()
            ->selectRaw('distinct on (external_source_id) external_source_id, id, status, started_at')
            ->whereIn('external_source_id', ExternalSource::providers()->where('enabled', true)->select('id'))
            ->orderBy('external_source_id')
            ->orderByDesc('started_at')
            ->orderByDesc('id');

        $failing = DB::query()->fromSub($latest, 'latest')->where('status', IngestionStatus::Failed->value)->get();

        if ($failing->isNotEmpty()) {
            yield new WorkQueueItem(
                area: 'operations',
                severity: 'error',
                label: __('Sync'),
                count: $failing->count(),
                oldestAt: Carbon::parse($failing->min('started_at')),
                status: trans_choice(':count source failing|:count sources failing', $failing->count(), ['count' => Number::format($failing->count())]),
                ctaLabel: __('Open sync'),
                ctaUrl: route('admin.providers'),
            );

            return;
        }

        $last = AdminCounts::get()['lastRun'] ?? null;

        yield new WorkQueueItem(
            area: 'operations',
            severity: 'info',
            label: __('Sync'),
            count: 0,
            oldestAt: null,
            status: match (true) {
                $last === null => __('Never synced'),
                // A partial run is not a failure (P5-R10), but the row must not call it healthy beside a "Last sync: Partial" figure.
                $last['status'] === IngestionStatus::Partial->value => __('Last sync partial, :when', ['when' => $last['at']]),
                default => __('Healthy, last sync :when', ['when' => $last['at']]),
            },
            ctaLabel: __('Open sync'),
            ctaUrl: route('admin.providers'),
        );
    }
}
