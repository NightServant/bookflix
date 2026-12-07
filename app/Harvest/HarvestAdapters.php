<?php

namespace App\Harvest;

use App\Harvest\Contracts\HarvestAdapter;
use App\Harvest\Models\Source;
use InvalidArgumentException;

/**
 * The adapter a source names (`sources.adapter`), from `bookflix.harvest.adapters`, bound to that source.
 */
final class HarvestAdapters
{
    public static function for(Source $source): HarvestAdapter
    {
        $class = config()->array('bookflix.harvest.adapters', [])[$source->adapter] ?? null;

        if (! is_string($class) || ! is_a($class, HarvestAdapter::class, true)) {
            throw new InvalidArgumentException("No harvest adapter is configured for \"{$source->adapter}\".");
        }

        return app($class)->forSource($source);
    }
}
