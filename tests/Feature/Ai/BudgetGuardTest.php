<?php

use App\Ai\BudgetGuard;
use App\Ai\LlmUnavailable;
use App\Models\AiUsage;
use App\Models\User;
use Carbon\CarbonImmutable;

beforeEach(fn () => config()->set('bookflix.ai.daily_token_cap', 1000));

it('allows a user under the cap', function () {
    $user = User::factory()->create();
    AiUsage::factory()->create(['user_id' => $user->id, 'input_tokens' => 400, 'output_tokens' => 100]);

    app(BudgetGuard::class)->check($user, 'intent');

    expect(true)->toBeTrue();
});

it('blocks a user at or over the cap, counting input and output together', function () {
    $user = User::factory()->create();
    AiUsage::factory()->create(['user_id' => $user->id, 'input_tokens' => 800, 'output_tokens' => 200]);

    expect(fn () => app(BudgetGuard::class)->check($user, 'intent'))->toThrow(LlmUnavailable::class);
});

it('counts only that user and allows them again the next day', function () {
    $user = User::factory()->create();
    AiUsage::factory()->create(['user_id' => User::factory()->create()->id, 'input_tokens' => 5000]);
    AiUsage::factory()->create(['user_id' => $user->id, 'input_tokens' => 2000]);

    expect(fn () => app(BudgetGuard::class)->check($user, 'intent'))->toThrow(LlmUnavailable::class);

    $this->travelTo(now()->addDay()->startOfDay()->addHour());

    app(BudgetGuard::class)->check($user, 'intent');

    expect(true)->toBeTrue();
});

it('does not cap a call without a user and records it with a null user', function () {
    AiUsage::factory()->create(['user_id' => null, 'input_tokens' => 99999]);
    $guard = app(BudgetGuard::class);

    $guard->check(null, 'summary');
    $guard->record(null, 'summary', 'big-model', 10, 5, 2);

    expect(AiUsage::whereNull('user_id')->count())->toBe(2);
});

it('blocks a reader at the weekly cap with room left today, until their week starts over', function () {
    config()->set('bookflix.ai.weekly_token_cap', 3000);
    $this->travelTo(CarbonImmutable::parse('2026-12-09 12:00', 'UTC'));
    $user = User::factory()->create();
    AiUsage::factory()->create(['user_id' => $user->id, 'input_tokens' => 3000, 'output_tokens' => 0, 'created_at' => '2026-12-07 10:00:00']);

    expect(app(BudgetGuard::class)->spent($user)?->period)->toBe('week')
        ->and(fn () => app(BudgetGuard::class)->check($user, 'intent'))->toThrow(LlmUnavailable::class);

    $this->travelTo(CarbonImmutable::parse('2026-12-14 00:30', 'UTC'));

    expect(app(BudgetGuard::class)->spent($user))->toBeNull();
});

it('starts a reader\'s day and week at their own midnight and says when each resets in their time zone', function () {
    // 09:00 on Wednesday in Manila (UTC+8).
    $this->travelTo(CarbonImmutable::parse('2026-12-09 01:00', 'UTC'));
    $user = User::factory()->create(['timezone' => 'Asia/Manila']);
    AiUsage::factory()->create(['user_id' => $user->id, 'input_tokens' => 300, 'output_tokens' => 0, 'created_at' => '2026-12-08 17:00:00']);
    AiUsage::factory()->create(['user_id' => $user->id, 'input_tokens' => 200, 'output_tokens' => 0, 'created_at' => '2026-12-08 15:00:00']);

    ['day' => $day, 'week' => $week] = app(BudgetGuard::class)->allowances($user);

    expect([$day->used, $week->used])->toBe([300, 500])
        ->and($day->percent())->toBe(30)
        ->and($day->resetsText())->toBe('Resets at 12:00 AM (in 15 hours)')
        ->and($week->resetsText())->toBe('Resets Mon 12:00 AM (in 4 days 15 hours)');
});
