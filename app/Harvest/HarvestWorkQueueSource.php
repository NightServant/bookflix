<?php

namespace App\Harvest;

use App\Admin\Contracts\WorkQueueSource;
use App\Admin\WorkQueueItem;
use App\Harvest\Models\Source;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use PDOException;

/**
 * The harvester on the Overview's work queue: one error row per source the circuit breaker paused, and one when the harvest database cannot be
 * read. Nothing while the harvester is off.
 */
final class HarvestWorkQueueSource implements WorkQueueSource
{
    public function items(): iterable
    {
        if (! config('bookflix.harvest.enabled')) {
            return;
        }

        try {
            $paused = Source::query()->whereNotNull('paused_at')->orderBy('paused_at')->get();
        } catch (QueryException|PDOException $exception) {
            Log::warning('The harvest database could not be reached for the work queue.', ['error' => $exception->getMessage()]);

            yield new WorkQueueItem(
                area: 'operations',
                severity: 'error',
                label: __('Harvest database unreachable'),
                count: 1,
                oldestAt: null,
                status: __('Cannot be reached'),
                ctaLabel: __('Open reading files'),
                ctaUrl: route('admin.content'),
            );

            return;
        }

        foreach ($paused as $source) {
            yield new WorkQueueItem(
                area: 'operations',
                severity: 'error',
                label: __('Harvest paused: :name', ['name' => $source->name]),
                count: $source->consecutive_failures,
                oldestAt: $source->paused_at,
                status: __('Paused'),
                ctaLabel: __('Open reading files'),
                ctaUrl: route('admin.content'),
            );
        }
    }
}
