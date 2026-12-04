<?php

use App\Models\Genre;
use App\Models\MediaType;
use App\Models\Theme;
use App\Models\User;
use Laravel\Fortify\Features;
use Livewire\Livewire;

/*
 * The one settings page (A3, P4-R1): every setting from the four old pages is on it, in sections profile, reading, privacy, security and account;
 * each account sees the sections it may use; the old URLs keep their names, guards and answers and redirect to their section (P4-R8); and a
 * section refuses an account that may not use it even when its action is called directly.
 */

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

    Features::twoFactorAuthentication(['confirm' => true, 'confirmPassword' => true]);
    Features::passkeys(['confirmPassword' => true]);

    config(['bookflix.ai.enabled' => true, 'bookflix.ai.base_url' => 'https://llm.test/v1']);
});

dataset('reader fields', [
    'name', 'email', 'avatar', 'headline', 'bio', 'preferredLanguages', 'readingLength', 'mediaTypes', 'genres', 'themes',
    'personalizationEnabled', 'aiExplanationsEnabled', 'showMature', 'confirmAdult',
]);

dataset('reader controls', [
    'update-profile-button', 'update-reading-profile-button', 'update-preferences-button', 'retake-onboarding', 'export-data-button',
    'deactivate-account-button', 'confirm-deactivate-account-button',
]);

/**
 * The names every `wire:model` on the page binds to.
 *
 * @return list<string>
 */
function settingsModelNames(string $html): array
{
    return collect(htmlQuery($html, '//*[@*[starts-with(name(), "wire:model")]]'))
        ->map(fn (DOMElement $node) => collect($node->attributes)->first(fn (DOMAttr $attribute) => str_starts_with($attribute->name, 'wire:model'))->value)
        ->values()
        ->all();
}

/**
 * The ids of the page's sections, in order.
 *
 * @return list<string>
 */
function settingsSections(string $html): array
{
    return collect(htmlQuery($html, '//main//section[@data-settings-section]/@id'))->pluck('value')->all();
}

test('every setting that exists today is on the one page for a reader', function (string $field) {
    // The format, genre and theme pickers list what the catalog has.
    MediaType::factory()->create();
    Genre::factory()->create();
    Theme::factory()->create();

    $html = $this->actingAs(User::factory()->create())->get(route('settings.edit'))->assertOk()->getContent();

    expect(settingsModelNames($html))->toContain($field);
})->with('reader fields');

test('every control from today is on the page', function (string $dataTest) {
    $html = $this->actingAs(User::factory()->create())->get(route('settings.edit'))->getContent();

    expect(htmlQuery($html, '//*[@data-test="'.$dataTest.'"]')->length)->toBe(1);
})->with('reader controls');

test('the texts of the four old pages are all still on it', function () {
    $this->actingAs(User::factory()->create())->get(route('settings.edit'))->assertOk()
        ->assertSee('Name and Email')->assertSee('Reading Profile')->assertSee('Preferred languages')->assertSee('Preferred reading length')
        ->assertSee('Formats')->assertSee('Genres')->assertSee('Themes')->assertSee('Start Over')
        ->assertSee('Personalization')->assertSee('AI explanations')->assertSee('Mature and Adult Titles')->assertSee('Export Your Data')
        ->assertSee('Two-Factor Authentication')->assertSee('Turn on two-factor')->assertSee('Passkeys')->assertSee('No passkeys yet')
        ->assertSee('Deactivate account')->assertSee('Please enter your password to confirm.');
});

test('the page names its sections in order and the nav links to each', function () {
    $html = $this->actingAs(User::factory()->create())->get(route('settings.edit'))->getContent();

    expect(settingsSections($html))->toBe(['profile', 'reading', 'privacy', 'security', 'account'])
        ->and(collect(htmlQuery($html, '//nav[@aria-label="Settings"]//a/@href'))->pluck('value')->all())->toBe(['#profile', '#reading', '#privacy', '#security', '#account'])
        ->and(htmlQuery($html, '//section[@id="privacy"]//*[@id="ai"]')->length)->toBe(1)
        ->and(htmlQuery($html, '//section[@id="privacy"]//*[@id="export"]')->length)->toBe(1)
        ->and(htmlQuery($html, '//main//h1')->length)->toBe(1)
        ->and(collect(htmlQuery($html, '//main//section[@data-settings-section]/header/h2'))->map(fn (DOMNode $heading) => trim($heading->textContent))->all())
        ->toBe(['Profile', 'Reading', 'Privacy', 'Security', 'Account']);
});

test('an admin is sent to the admin settings page: profile and security only, no email field and no reader fields', function () {
    $this->actingAs(User::factory()->admin()->create())->get(route('settings.edit'))->assertRedirect(route('admin.settings'));

    $html = $this->get(route('admin.settings'))->assertOk()->getContent();

    expect(settingsSections($html))->toBe(['profile', 'security'])
        ->and(settingsModelNames($html))->toContain('name')->not->toContain('email')->not->toContain('current_password')
        ->not->toContain('bio')->not->toContain('genres')->not->toContain('personalizationEnabled')->not->toContain('showMature')->not->toContain('preferredLanguages');
});

test('an unverified reader sees the profile section only', function () {
    $html = $this->actingAs(User::factory()->unverified()->create())->get(route('settings.edit'))->assertOk()->getContent();

    expect(settingsSections($html))->toBe(['profile'])
        ->and($html)->toContain('Your email address is unverified.')
        ->and(htmlQuery($html, '//*[@data-test="deactivate-account-button"]')->length)->toBe(0);
});

test('the old pages keep their names and redirect to their section', function (string $name, string $anchor) {
    $this->actingAs(User::factory()->create())->get(route($name))->assertRedirect("/settings#{$anchor}");
})->with([['profile.edit', 'profile'], ['preferences.edit', 'reading'], ['privacy.edit', 'privacy'], ['security.edit', 'security']]);

test('the old routes keep their guards', function () {
    foreach (['profile.edit', 'preferences.edit', 'privacy.edit', 'security.edit', 'settings.edit'] as $name) {
        $this->get(route($name))->assertRedirect(route('login'));
    }

    $unverified = User::factory()->unverified()->create();

    foreach (['preferences.edit', 'privacy.edit', 'security.edit'] as $name) {
        $this->actingAs($unverified)->get(route($name))->assertRedirect(route('verification.notice'));
    }

    $this->actingAs($unverified)->get(route('profile.edit'))->assertRedirect('/settings#profile');

    // An admin is sent to the admin area from the reader-only URLs, as before (EnsureReaderAccount).
    $admin = User::factory()->admin()->create();

    foreach (['preferences.edit', 'privacy.edit'] as $name) {
        $this->actingAs($admin)->get(route($name))->assertRedirect(route('admin.index'));
    }

    // The profile URL sends an admin to the admin settings page; the security URL keeps its fragment through /settings, which does the same.
    $this->actingAs($admin)->get(route('profile.edit'))->assertRedirect(route('admin.settings'));
    $this->actingAs($admin)->get(route('security.edit'))->assertRedirect('/settings#security');

    // The passkey endpoints point at the section.
    $this->getJson(route('well-known.passkeys'))->assertExactJson([
        'enroll' => route('settings.edit').'#security',
        'manage' => route('settings.edit').'#security',
    ]);
});

test('a reader who has not finished onboarding can still open the settings page', function () {
    $reader = User::factory()->create();
    $reader->profile()->update(['onboarded_at' => null]);

    $this->actingAs($reader)->get(route('settings.edit'))->assertOk();
});

test('a section action refuses an account that may not use it, even called directly', function (string $component, string $method, string $who) {
    // Mounted for a reader, then called by an admin or an account that is not verified: the guard is in boot(), so it runs on every request.
    $section = Livewire::actingAs(User::factory()->create())->test($component);

    $this->actingAs($who === 'admin' ? User::factory()->admin()->create() : User::factory()->unverified()->create());

    $section->call($method)->assertForbidden();
})->with([
    ['pages::settings.preferences', 'save'],
    ['pages::settings.privacy', 'updatePrivacy'],
    ['pages::settings.privacy', 'updateAi'],
    ['pages::settings.privacy', 'updateMature'],
    ['pages::settings.privacy', 'exportData'],
])->with(['admin', 'unverified']);

test('sections that need a verified email refuse an account that is not verified when they mount', function (string $component) {
    Livewire::actingAs(User::factory()->unverified()->create())->test($component)->assertForbidden();
})->with(['pages::settings.preferences', 'pages::settings.privacy', 'pages::settings.security', 'pages::settings.deactivate-account-form', 'pages::settings.deactivate-account-modal']);

test('reader sections refuse an admin when they mount', function (string $component) {
    Livewire::actingAs(User::factory()->admin()->create())->test($component)->assertForbidden();
})->with(['pages::settings.preferences', 'pages::settings.privacy']);
