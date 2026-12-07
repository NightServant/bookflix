<?php

namespace App\Ai;

use App\Models\AiUsage;
use App\Models\User;
use Carbon\CarbonInterface;

class BudgetGuard
{
    /**
     * A user who spent today's or this week's token cap gets no more calls. Calls without a user (the shared daily features) are not capped per user.
     *
     * @throws LlmUnavailable
     */
    public function check(?User $user, string $feature): void
    {
        $limit = $user === null ? null : $this->spent($user);

        if ($limit !== null) {
            throw new LlmUnavailable("The AI budget for this {$limit->period} is spent ({$feature}).");
        }
    }

    /**
     * A reader's two limits, read in one query: today from their own midnight, and this week from their own Monday midnight (UTC until
     * their time zone is known). The reset times come back in that zone.
     *
     * shortcut: a reader who changes time zone shifts the windows by a few hours, so a change can buy part of a day; the weekly cap still bounds it.
     *
     * @return array{day: Allowance, week: Allowance}
     */
    public function allowances(User $user): array
    {
        $now = now($user->timezone ?: 'UTC')->toImmutable();
        $day = $now->startOfDay();
        $week = $now->startOfWeek(CarbonInterface::MONDAY);

        // Stored times are UTC, and a binding is written without converting its zone, so both bounds go in as UTC.
        $spent = AiUsage::query()->toBase()
            ->where('user_id', $user->id)
            ->where('created_at', '>=', $week->utc())
            ->selectRaw('coalesce(sum(input_tokens + output_tokens), 0) as week, coalesce(sum(case when created_at >= ? then input_tokens + output_tokens end), 0) as day', [$day->utc()])
            ->first();

        return [
            'day' => new Allowance('day', (int) ($spent->day ?? 0), (int) config('bookflix.ai.daily_token_cap'), $day->addDay()),
            'week' => new Allowance('week', (int) ($spent->week ?? 0), (int) config('bookflix.ai.weekly_token_cap'), $week->addWeek()),
        ];
    }

    /**
     * The limit that stops this reader now, the weekly one first as it lasts longer; null while both have room.
     */
    public function spent(User $user): ?Allowance
    {
        $allowances = $this->allowances($user);

        return collect([$allowances['week'], $allowances['day']])->first(fn (Allowance $allowance): bool => $allowance->spent());
    }

    public function record(?User $user, string $feature, string $model, int $input, int $output, int $cached): void
    {
        AiUsage::create([
            'user_id' => $user?->id,
            'feature' => $feature,
            'model' => $model,
            'input_tokens' => $input,
            'output_tokens' => $output,
            'cached_input_tokens' => $cached,
        ]);
    }
}
