<?php

namespace App\Admin\Contracts;

use App\Admin\WorkQueueItem;

/**
 * Something that puts rows on the Overview's work queue. A source is listed in `bookflix.admin_work_queue_sources`; a later phase adds rows by
 * adding its class there. A source that throws is reported and left out, so one broken part never blanks the queue (WorkQueue).
 */
interface WorkQueueSource
{
    /**
     * @return iterable<WorkQueueItem>
     */
    public function items(): iterable;
}
