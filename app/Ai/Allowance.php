<?php

namespace App\Ai;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * One of a reader's AI limits: the tokens they used in its window, its cap, and when the window starts over. Read by the assistant's
 * Usage page, its locked composer and BudgetGuard::check().
 */
final readonly class Allowance
{
    /**
     * @param  'day'|'week'  $period
     */
    public function __construct(
        public string $period,
        public int $used,
        public int $cap,
        public CarbonImmutable $resetsAt,
    ) {}

    public function spent(): bool
    {
        return $this->used >= $this->cap;
    }

    /**
     * 0 to 100, rounded down so it only reads 100 once the limit is really reached.
     */
    public function percent(): int
    {
        return $this->cap > 0 ? min(100, intdiv($this->used * 100, $this->cap)) : 100;
    }

    /**
     * "4 hours 25 minutes": how long until the window starts over.
     */
    public function resetsIn(): string
    {
        return $this->resetsAt->diffForHumans(now(), ['syntax' => CarbonInterface::DIFF_ABSOLUTE, 'parts' => 2]);
    }

    /**
     * "Resets at 12:00 AM (in 4 hours 25 minutes)", or "Resets Mon 12:00 AM (in 2 days 4 hours)" for the week's limit.
     */
    public function resetsText(): string
    {
        $parts = ['at' => $this->resetsAtLabel(), 'wait' => $this->resetsIn()];

        return $this->period === 'day' ? __('Resets at :at (in :wait)', $parts) : __('Resets :at (in :wait)', $parts);
    }

    /**
     * When it starts over, in the reader's time zone: "12:00 AM" for today's limit, "Mon 12:00 AM" for the week's, and "UTC" after it
     * while their zone is not known yet.
     */
    public function resetsAtLabel(): string
    {
        $label = $this->resetsAt->isoFormat($this->period === 'day' ? 'LT' : 'ddd LT');

        return $this->resetsAt->tzName === 'UTC' ? $label.' UTC' : $label;
    }
}
