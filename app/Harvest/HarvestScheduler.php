<?php

namespace App\Harvest;

use App\Harvest\Jobs\RunHarvest;
use App\Harvest\Models\HarvestRun;
use App\Harvest\Models\Source;
use Carbon\CarbonInterval;

/**
 * Starts the harvest runs that are due. The schedule calls it every minute, and only while HARVEST_ENABLED is true (routes/console.php). A
 * source is due when it may run (`canRun()`: on, approved, not paused, not excluded) and its last run started longer ago than its cadence, or
 * that run was deferred because the source's requests for the minute were used up.
 */
final class HarvestScheduler
{
    /**
     * A run still marked running after this long was lost with its worker, and no longer holds the source back.
     */
    private const LOST_AFTER_MINUTES = 15;

    /**
     * The ids of the sources whose run was dispatched.
     *
     * @return list<int>
     */
    public static function dispatchDue(): array
    {
        if (! config('bookflix.harvest.enabled')) {
            return [];
        }

        $dispatched = [];

        foreach (Source::query()->where('enabled', true)->whereNull('paused_at')->orderBy('id')->get() as $source) {
            if (! $source->canRun() || ! self::isDue($source)) {
                continue;
            }

            RunHarvest::dispatch($source->id);
            $dispatched[] = $source->id;
        }

        return $dispatched;
    }

    public static function isDue(Source $source): bool
    {
        $last = HarvestRun::query()->where('source_id', $source->id)->orderByDesc('started_at')->orderByDesc('id')->first();

        if ($last === null || $last->status === 'deferred') {
            return true;
        }

        if ($last->status === 'running' && $last->started_at->gt(now()->subMinutes(self::LOST_AFTER_MINUTES))) {
            return false;
        }

        return $last->started_at->lte(now()->sub(self::interval($source->cadence)));
    }

    private static function interval(string $cadence): CarbonInterval
    {
        return match ($cadence) {
            'hourly' => CarbonInterval::hour(),
            'weekly' => CarbonInterval::week(),
            default => CarbonInterval::day(),
        };
    }
}
