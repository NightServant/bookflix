<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

test('non admins get 403', function () {
    $this->actingAs(User::factory()->create())->get(route('admin.users'))->assertForbidden();
});

test('guests are redirected to login', function () {
    $this->get(route('admin.users'))->assertRedirect(route('login'));
});

test('the admin index links to the users page', function () {
    $this->actingAs(User::factory()->admin()->create())->get(route('admin.index'))->assertSee(route('admin.users'), false);
});

test('admin sees active and deactivated users with the right status', function () {
    $active = User::factory()->create(['name' => 'Alice Active']);
    $gone = User::factory()->deactivated()->create(['name' => 'Dan Deactivated', 'deactivated_at' => '2026-03-05 10:00:00']);
    $unverified = User::factory()->unverified()->create(['name' => 'Una Unverified']);
    $this->actingAs($admin = User::factory()->admin()->create(['name' => 'Root Boss']));

    $page = Livewire::test('pages::admin.users.index')
        ->assertSee('Alice Active')->assertSee($active->email)
        ->assertSee('Dan Deactivated')->assertSee('Mar 5, 2026')
        ->assertSee('Una Unverified');

    $rows = collect(explode('<tr', $page->html()))
        ->mapWithKeys(fn (string $row) => preg_match('/wire:key="user-(\d+)"/', $row, $m) ? [(int) $m[1] => preg_replace('/\s+/', ' ', strip_tags($row))] : []);

    expect($rows[$active->id])->toMatch('/\bActive\b/')->not->toContain('Deactivated')->toContain('Yes')->not->toMatch('/\bAdmin\b/')
        ->and($rows[$gone->id])->toContain('Deactivated')->toContain('Mar 5, 2026')->not->toMatch('/\bActive\b/')
        ->and($rows[$unverified->id])->toContain('No')
        ->and($rows[$admin->id])->toMatch('/\bAdmin\b/');
});

test('search narrows by email and name', function () {
    User::factory()->create(['name' => 'Zed Findme', 'email' => 'zed@example.com']);
    User::factory()->create(['name' => 'Other Person', 'email' => 'needle@example.org']);
    User::factory()->create(['name' => 'Bystander', 'email' => 'bystander@example.net']);
    $this->actingAs(User::factory()->admin()->create(['name' => 'Root', 'email' => 'root@example.test']));

    Livewire::test('pages::admin.users.index')
        ->set('search', 'findme')->assertSee('Zed Findme')->assertDontSee('Other Person')->assertDontSee('Bystander')
        ->set('search', 'NEEDLE@')->assertSee('Other Person')->assertDontSee('Zed Findme')
        ->set('search', '%')->assertSee('No users found');
});

test('the list shows ten accounts a page', function () {
    User::factory()->count(30)->sequence(fn ($sequence) => ['created_at' => now()->subDays(31 - $sequence->index)])->create();
    $this->actingAs(User::factory()->admin()->create());

    $page = Livewire::test('pages::admin.users.index');

    expect($page->instance()->users)->toHaveCount(10)->and($page->instance()->users->total())->toBe(31);

    // The count line names accounts.
    $page->assertSee('Showing 1–10 of 31 accounts')->assertDontSee('stories');

    $page->call('gotoPage', 4);

    expect($page->instance()->users)->toHaveCount(1);
});

test('no passwords, remember tokens or two factor secrets reach the html', function () {
    $user = User::factory()->withTwoFactor()->create(['remember_token' => 'remember-me-token-123']);
    $secret = $user->getRawOriginal('two_factor_secret');
    $codes = $user->getRawOriginal('two_factor_recovery_codes');
    $this->actingAs(User::factory()->admin()->create());

    $html = $this->get(route('admin.users'))->assertOk()->getContent();

    expect($html)->toContain($user->email)
        ->not->toContain($user->getRawOriginal('password'))
        ->not->toContain('remember-me-token-123')
        ->not->toContain($secret)
        ->not->toContain($codes)
        ->not->toContain('two_factor');
});

test('the query count stays bounded', function () {
    User::factory()->count(25)->create();
    $this->actingAs(User::factory()->admin()->create());

    DB::enableQueryLog();
    Livewire::test('pages::admin.users.index');
    $queries = count(DB::getQueryLog());

    // Two for the page of accounts (its count and its rows), one for the four figures, one for the chart.
    expect($queries)->toBeLessThanOrEqual(4);
});

test('a demoted admin is refused on the next livewire request', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);
    $page = Livewire::test('pages::admin.users.index');

    $admin->forceFill(['is_admin' => false])->save();

    $page->set('search', 'x')->assertForbidden();
});

test('the user figures count accounts, readers, admins and deactivated ones, and the chart counts reader sign-ups', function () {
    User::factory()->count(3)->create();
    User::factory()->create(['created_at' => now()->subDays(60)]);
    User::factory()->deactivated()->create();
    $this->actingAs(User::factory()->admin()->create());

    $page = Livewire::test('pages::admin.users.index');
    $html = $page->html();
    $chart = $page->instance()->chart;
    $card = fn (string $title) => '//*[@data-test="stat-card"][p[1][normalize-space()="'.$title.'"]]';

    expect(htmlQuery($html, $card('Accounts').'/p[2][normalize-space()="6"]')->length)->toBe(1)
        ->and(htmlQuery($html, $card('Accounts').'/p[3][normalize-space()="5 in the last 30 days"]')->length)->toBe(1)
        ->and(htmlQuery($html, $card('Readers').'/p[2][normalize-space()="5"]')->length)->toBe(1)
        ->and(htmlQuery($html, $card('Admins').'/p[2][normalize-space()="1"]')->length)->toBe(1)
        ->and(htmlQuery($html, $card('Deactivated').'/p[2][normalize-space()="1"]')->length)->toBe(1)
        ->and(array_column($chart['datasets'], 'label'))->toBe(['Sign-ups'])
        ->and(end($chart['datasets'][0]['data']))->toBe(4);
});

test('the search, the role and the status narrow the accounts together, with the page', function () {
    User::factory()->count(12)->sequence(fn ($sequence) => ['name' => 'Ada '.$sequence->index])->create();
    User::factory()->deactivated()->create(['name' => 'Ada Gone']);
    User::factory()->admin()->create(['name' => 'Ada Admin']);
    User::factory()->create(['name' => 'Bea', 'email' => 'bea@example.test']);
    $this->actingAs(User::factory()->admin()->create(['name' => 'Root', 'email' => 'root@example.test']));

    $users = fn (array $query) => Livewire::withQueryParams($query)->test('pages::admin.users.index')->instance()->users;

    expect($users(['q' => 'ada', 'role' => 'reader', 'status' => 'active', 'page' => 2])->total())->toBe(12)
        ->and($users(['q' => 'ada', 'role' => 'reader', 'status' => 'active', 'page' => 2]))->toHaveCount(2)
        ->and($users(['q' => 'ada', 'status' => 'deactivated'])->pluck('name')->all())->toBe(['Ada Gone'])
        ->and($users(['q' => 'ada', 'role' => 'admin'])->pluck('name')->all())->toBe(['Ada Admin'])
        ->and($users(['role' => 'owner', 'status' => 'gone'])->total())->toBe(16);
});

test('a long email stays on one line in its cell, with the whole address in its title', function () {
    $email = str_repeat('a', 48).'@example.test';
    User::factory()->create(['email' => $email]);
    $this->actingAs(User::factory()->admin()->create());

    $html = Livewire::test('pages::admin.users.index')->html();

    expect(htmlQuery($html, '//td[@data-label="Email"]/span[contains(@class, "admin-truncate")][@title="'.$email.'"]')->length)->toBe(1);
});
