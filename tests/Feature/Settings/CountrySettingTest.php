<?php

use App\Licensing\Countries;
use App\Models\User;
use Livewire\Livewire;

test('a reader saves their country, stored uppercase, and can clear it', function () {
    $user = User::factory()->create();

    Livewire::actingAs($user)->test('pages::settings.privacy')
        ->assertSet('country', '')->assertSee('Not set')
        ->set('country', 'jp')->assertHasNoErrors()->assertSet('country', 'JP')->assertSee('Saved.');
    expect($user->profile->fresh()->country)->toBe('JP');

    Livewire::actingAs($user->fresh())->test('pages::settings.privacy')->assertSet('country', 'JP')->set('country', '')->assertHasNoErrors();
    expect($user->profile->fresh()->country)->toBeNull();
});

test('a code that is not an assigned ISO code is refused and nothing is stored', function (string $bad) {
    $user = User::factory()->create();
    $user->profile()->updateOrCreate([], ['country' => 'PH']);

    Livewire::actingAs($user->fresh())->test('pages::settings.privacy')->set('country', $bad)->assertHasErrors('country');

    expect($user->profile->fresh()->country)->toBe('PH');
})->with(['XX', 'USA', 'U1', "US'--", 'ZZ']);

test('the list holds the 249 assigned codes with English names, sorted by name', function () {
    $countries = Countries::all();

    expect($countries)->toHaveCount(249)
        ->and($countries['PH'])->toBe('Philippines')
        ->and(array_filter($countries, fn (string $name, string $code): bool => $name === '' || $name === $code, ARRAY_FILTER_USE_BOTH))->toBe([])
        ->and(array_search('France', array_values($countries), true))->toBeLessThan(array_search('Philippines', array_values($countries), true))
        ->and(Countries::isValid('PH'))->toBeTrue()
        ->and(Countries::isValid('ph'))->toBeFalse()
        ->and(Countries::isValid('EU'))->toBeFalse();
});

test('an admin and an unverified account cannot set a country', function (Closure $account) {
    Livewire::actingAs($account())->test('pages::settings.privacy')->assertForbidden();
})->with([fn () => User::factory()->admin()->create(), fn () => User::factory()->unverified()->create()]);
