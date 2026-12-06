<?php

namespace App\Harvest;

/**
 * Starts the harvest runs that are due. The schedule calls it every minute, and only while HARVEST_ENABLED is true (routes/console.php).
 */
final class HarvestScheduler
{
    /**
     * The ids of the sources whose run was dispatched.
     *
     * @return list<int>
     */
    public static function dispatchDue(): array
    {
        return [];
    }
}
