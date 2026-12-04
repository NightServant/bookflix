<?php

use App\Admin\Metrics\DailySeries;
use App\Models\User;

/*
 * The day-by-day series behind the admin charts (P5-R8): UTC days, 30 ending today, zero-filled, read from timestamps that already exist.
 */

test('count returns one zero-filled key per UTC day, oldest first, ending today', function () {
    User::factory()->count(2)->create(['created_at' => now()->subDays(2)]);
    User::factory()->create(['created_at' => now()->subDays(45)]);

    $series = DailySeries::count(User::query(), 'created_at', 30);

    expect(array_keys($series))->toHaveCount(30)
        ->and(array_key_last($series))->toBe(now()->toDateString())
        ->and(array_key_first($series))->toBe(now()->subDays(29)->toDateString())
        ->and($series[now()->subDays(2)->toDateString()])->toBe(2)
        ->and(array_sum($series))->toBe(2);
});

test('count keeps the query constraints and counts a row from the first and the last day of the window', function () {
    User::factory()->create(['created_at' => now()->subDays(29)->startOfDay(), 'is_admin' => false]);
    User::factory()->create(['created_at' => now(), 'is_admin' => false]);
    User::factory()->create(['created_at' => now()->subDays(30)->endOfDay(), 'is_admin' => false]);
    User::factory()->create(['created_at' => now(), 'is_admin' => true]);

    $series = DailySeries::count(User::query()->where('is_admin', false), 'created_at');

    expect($series[now()->subDays(29)->toDateString()])->toBe(1)
        ->and($series[now()->toDateString()])->toBe(1)
        ->and(array_sum($series))->toBe(2);
});

test('count does not change the query it is given and refuses a column that is not an identifier', function () {
    $query = User::query()->where('is_admin', false);

    DailySeries::count($query, 'created_at');

    expect($query->toBase()->columns)->toBeNull()
        ->and($query->toBase()->groups)->toBeNull()
        ->and(fn () => DailySeries::count($query, 'created_at; drop table users'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => DailySeries::count($query, 'users.created_at'))->toThrow(InvalidArgumentException::class);
});

test('backlog works backwards from today so the last day equals the real pending count', function () {
    $opened = ['2026-11-24' => 3, '2026-11-25' => 0, '2026-11-26' => 1];
    $resolved = ['2026-11-24' => 0, '2026-11-25' => 2, '2026-11-26' => 0];

    expect(DailySeries::backlog(10, $opened, $resolved))->toBe(['2026-11-24' => 11, '2026-11-25' => 9, '2026-11-26' => 10]);
});
