<?php

namespace App\Harvest\Jobs;

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Downloads the file of a record the licence gate allowed, one at a time per record, on the harvest queue.
 */
class DownloadHarvestFile implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public function __construct(public int $rawRecordId)
    {
        $this->onQueue((string) config('bookflix.harvest.queue', 'harvest'));
    }

    public function uniqueId(): string
    {
        return (string) $this->rawRecordId;
    }

    public function handle(): void
    {
        // The download, checks and quarantine arrive with the next commit; until then a queued file stays queued.
    }
}
