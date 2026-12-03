<?php

use Illuminate\Support\Facades\DB;

/*
 * The privacy policy is written from `config('bookflix.legal.collected')`. A new table that points at an account must land in one of its groups, or this
 * test names it, so personal data cannot be added without the policy saying so.
 */
test('every table that points at users is covered by a group of the privacy inventory', function () {
    $linked = collect(DB::select(<<<'SQL'
        select distinct tc.table_name as t from information_schema.table_constraints tc
        join information_schema.constraint_column_usage ccu on ccu.constraint_name = tc.constraint_name and ccu.constraint_schema = tc.constraint_schema
        where tc.constraint_type = 'FOREIGN KEY' and ccu.table_name = 'users' and tc.table_schema = current_schema()
        SQL))->pluck('t')->merge(['users', 'sessions', 'password_reset_tokens'])->unique()->sort()->values()->all();

    $listed = collect(config('bookflix.legal.collected'))->pluck('tables')->flatten()->unique()->sort()->values()->all();

    expect(array_values(array_diff($linked, $listed)))->toBe([]);
});

test('the inventory names only tables that exist', function () {
    $tables = collect(DB::select('select table_name as t from information_schema.tables where table_schema = current_schema()'))->pluck('t')->all();

    $listed = collect(config('bookflix.legal.collected'))->pluck('tables')->flatten()->unique()->values()->all();

    expect(array_values(array_diff($listed, $tables)))->toBe([]);
});

test('each inventory group says what, why and how long, in plain words', function () {
    expect(config('bookflix.legal.collected'))->not->toBeEmpty();

    foreach (config('bookflix.legal.collected') as $group) {
        expect($group)->toHaveKeys(['key', 'title', 'what', 'why', 'kept', 'tables'])
            ->and(array_filter([$group['title'], $group['what'], $group['why'], $group['kept']], fn ($v) => trim($v) === ''))->toBe([]);
    }

    expect(collect(config('bookflix.legal.collected'))->pluck('key')->duplicates()->all())->toBe([]);
});

test('the operator and hosting values default to unset and are never invented, and the contact is the owner\'s published address', function () {
    expect(config('bookflix.legal.operator_name'))->toBeNull()
        ->and(config('bookflix.legal.hosting_provider'))->toBeNull()
        ->and(config('bookflix.legal.contact_email'))->toBe('bookflixadmin@gmail.com');
});
