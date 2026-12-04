<?php

namespace App\Admin;

use Carbon\CarbonInterface;

/**
 * One row of the Overview's work queue (A5): something waiting for a decision, or a part of the system and how it is doing. `area` is catalog,
 * review, operations or people; `severity` is error, warning or info; `oldestAt` is when the oldest waiting item arrived (null when nothing
 * waits); the CTA is the one click that reaches it.
 */
final readonly class WorkQueueItem
{
    public const AREAS = ['catalog', 'review', 'operations', 'people'];

    public const SEVERITIES = ['error', 'warning', 'info'];

    public function __construct(
        public string $area,
        public string $severity,
        public string $label,
        public int $count,
        public ?CarbonInterface $oldestAt,
        public string $status,
        public string $ctaLabel,
        public string $ctaUrl,
    ) {}
}
