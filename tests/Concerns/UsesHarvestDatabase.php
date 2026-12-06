<?php

namespace Tests\Concerns;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * The harvest database for a test: its migrations run once per process (plain `migrate`, which only adds), then every test runs inside a
 * transaction on the `harvest` connection that is rolled back afterwards, and the private `harvest-raw` disk is faked. Laravel calls
 * `setUp{Trait}` and `tearDown{Trait}` on the traits a test class uses.
 */
trait UsesHarvestDatabase
{
    private ?Connection $harvestConnection = null;

    protected function setUpUsesHarvestDatabase(): void
    {
        if (! HarvestDatabaseState::$migrated) {
            Artisan::call('migrate', ['--database' => 'harvest', '--path' => 'database/migrations/harvest', '--force' => true]);
            HarvestDatabaseState::$migrated = true;
        }

        $this->harvestConnection = DB::connection('harvest');
        $this->harvestConnection->beginTransaction();

        Storage::fake('harvest-raw');
    }

    protected function tearDownUsesHarvestDatabase(): void
    {
        // A test that points the connection somewhere unreachable has already dropped it; the server rolled the work back when it went.
        try {
            $this->harvestConnection?->rollBack();
        } catch (Throwable) {
        }

        $this->harvestConnection = null;
    }
}
