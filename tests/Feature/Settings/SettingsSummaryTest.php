<?php

use App\Models\User;
use Laravel\Fortify\Features;
use Livewire\Livewire;

/*
 * The settings page's summary column (A3): the account and, for a reader, where their privacy choices stand, each linking to its section. It
 * follows a saved setting without a reload.
 */

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

    config(['bookflix.ai.enabled' => true, 'bookflix.ai.base_url' => 'https://llm.test/v1']);
});

/**
 * The summary's lines as "text → link".
 *
 * @return list<string>
 */
function summaryRows(string $html): array
{
    return collect(htmlQuery($html, '//*[@data-test="settings-summary"]//li/a'))
        ->map(fn (DOMElement $link) => trim(preg_replace('/\s+/', ' ', $link->textContent)).' → '.$link->getAttribute('href'))
        ->all();
}

test('the summary column shows the account and the current choices, each linking to its section', function () {
    $user = User::factory()->create(['name' => 'Mara Lin', 'email' => 'mara@example.test']);

    $html = Livewire::actingAs($user)->test('pages::settings.summary')->assertSee('Your account')->assertSee('Mara Lin')->assertSee('mara@example.test')->html();

    expect(summaryRows($html))->toBe([
        'Email verified → #profile',
        'Two-factor off → #security',
        'Personalization on → #privacy',
        'AI explanations off → #ai',
        'Mature titles hidden → #privacy',
    ]);
});

test('the summary follows a saved setting', function () {
    $user = User::factory()->create();
    $summary = Livewire::actingAs($user)->test('pages::settings.summary')->assertSee('Personalization on')->assertSee('Two-factor off');

    $user->profile()->update(['personalization_enabled' => false, 'show_mature' => true, 'adult_confirmed_at' => now()]);
    $user->forceFill(['two_factor_secret' => encrypt('secret'), 'two_factor_confirmed_at' => now()])->save();
    $user->refresh();   // the event arrives in a new request, which loads the account afresh

    $summary->dispatch('setting-saved', setting: 'personalizationEnabled')
        ->assertSee('Personalization off')->assertSee('Mature titles shown')->assertSee('Two-factor on');
});

test('a privacy switch saved on the page reaches the summary', function () {
    $user = User::factory()->create();

    Livewire::actingAs($user)->test('pages::settings.privacy')->set('personalizationEnabled', false)->assertDispatched('setting-saved');

    Livewire::actingAs($user)->test('pages::settings.summary')->dispatch('setting-saved')->assertSee('Personalization off');
});

test('turning two-factor on or off reaches the summary', function () {
    $user = User::factory()->create();
    $user->forceFill(['two_factor_secret' => encrypt('secret'), 'two_factor_recovery_codes' => encrypt(json_encode(['a'])), 'two_factor_confirmed_at' => now()])->save();

    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
    session(['auth.password_confirmed_at' => time()]);

    Livewire::test('pages::settings.security')->call('disable')->assertDispatched('setting-saved', setting: 'twoFactor');
    Livewire::test('pages::settings.summary')->dispatch('two-factor-enabled')->assertSee('Two-factor off');
});

test('with AI switched off for the site, the summary leaves out AI explanations', function () {
    config(['bookflix.ai.enabled' => false]);

    expect(summaryRows(Livewire::actingAs(User::factory()->create())->test('pages::settings.summary')->html()))->not->toContain('AI explanations off → #ai');
});

test('an admin gets the account card only', function () {
    $html = Livewire::actingAs(User::factory()->admin()->create())->test('pages::settings.summary')->html();

    expect(htmlQuery($html, '//*[@data-test="summary-account"]')->length)->toBe(1)
        ->and(htmlQuery($html, '//*[@data-test="summary-choices"]')->length)->toBe(0)
        ->and(summaryRows($html))->toBe(['Email verified → #profile', 'Two-factor off → #security']);
});

test('an account that is not verified sees that, with no link to a section it does not have', function () {
    $html = Livewire::actingAs(User::factory()->unverified()->create())->test('pages::settings.summary')->html();

    expect(summaryRows($html))->toBe(['Email not verified → #profile'])
        ->and(htmlQuery($html, '//*[@data-test="summary-choices"]')->length)->toBe(0);
});

test('the summary is the page aside, beside the sections, and every summary line is a 44px link', function () {
    $html = $this->actingAs(User::factory()->create())->get(route('settings.edit'))->assertOk()->getContent();

    expect(htmlQuery($html, '//main//aside[@aria-label="Summary"]//*[@data-test="settings-summary"]')->length)->toBe(1)
        ->and(htmlQuery($html, '//main//div[contains(@class, "lg:grid-cols-[minmax(0,1fr)_22.5rem]")]/aside')->length)->toBe(1)
        ->and(htmlQuery($html, '//*[@data-test="settings-summary"]//li/a[not(contains(@class, "min-h-11"))]')->length)->toBe(0);
});
