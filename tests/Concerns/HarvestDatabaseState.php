<?php

namespace Tests\Concerns;

/**
 * Whether this test process has already run the harvest migrations (see UsesHarvestDatabase).
 */
final class HarvestDatabaseState
{
    public static bool $migrated = false;
}
