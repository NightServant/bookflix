<?php

namespace App\Admin;

use App\Admin\Contracts\WorkQueueSource;
use Illuminate\Support\Collection;
use Throwable;

/**
 * The Overview's work queue (A5): the rows every configured source gives, what needs action first. Errors, then warnings, then the rest; within
 * a severity what has something waiting before what is clear, then the oldest first, then by label. A source that throws is reported and
 * skipped, so the Overview still opens when (say) a harvest database is down.
 */
final class WorkQueue
{
    /** @var Collection<int, WorkQueueItem>|null */
    private ?Collection $items = null;

    /**
     * @return Collection<int, WorkQueueItem>
     */
    public function items(): Collection
    {
        return $this->items ??= collect(config()->array('bookflix.admin_work_queue_sources', []))
            ->flatMap(fn (mixed $class): array => $this->itemsFrom($class))
            ->sort(function (WorkQueueItem $a, WorkQueueItem $b): int {
                return [self::rank($a->severity), $a->count > 0 ? 0 : 1, $a->oldestAt === null ? 1 : 0, $a->oldestAt?->getTimestamp() ?? 0, $a->label]
                    <=> [self::rank($b->severity), $b->count > 0 ? 0 : 1, $b->oldestAt === null ? 1 : 0, $b->oldestAt?->getTimestamp() ?? 0, $b->label];
            })
            ->values();
    }

    /**
     * The queue narrowed to one area and one severity; null (or a value that is neither) keeps all.
     *
     * @return Collection<int, WorkQueueItem>
     */
    public function filtered(?string $area, ?string $severity): Collection
    {
        return $this->items()
            ->when(in_array($area, WorkQueueItem::AREAS, true), fn (Collection $items) => $items->where('area', $area))
            ->when(in_array($severity, WorkQueueItem::SEVERITIES, true), fn (Collection $items) => $items->where('severity', $severity))
            ->values();
    }

    /**
     * One source's rows, or none when it is not a work-queue source or throws (reported, so the rest of the queue still shows).
     *
     * @return list<WorkQueueItem>
     */
    private function itemsFrom(mixed $class): array
    {
        try {
            $source = is_string($class) ? app($class) : null;
            $items = [];

            foreach ($source instanceof WorkQueueSource ? $source->items() : [] as $item) {
                $items[] = $item;
            }

            return $items;
        } catch (Throwable $e) {
            report($e);

            return [];
        }
    }

    private static function rank(string $severity): int
    {
        return match ($severity) {
            'error' => 0,
            'warning' => 1,
            default => 2,
        };
    }
}
