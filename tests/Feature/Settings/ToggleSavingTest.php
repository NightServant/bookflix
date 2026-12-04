<?php

use App\Access\MatureAccess;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Support\Facades\Exceptions;
use Livewire\Livewire;

/*
 * Settings that save the moment they change (A3, SavesToggles): each privacy switch saves on its own and says "Saved."; a save that fails puts the
 * switch back, says so, stores nothing and is reported. The forms keep a Save button and confirm with a line under it as well as the toast.
 */

const TOGGLE_ERROR = 'We could not save that. Your choice was put back.';

beforeEach(function () {
    config(['bookflix.ai.enabled' => true, 'bookflix.ai.base_url' => 'https://llm.test/v1']);
});

/** Every save of a profile fails from here on, as a full disk would. */
function failProfileSaves(): void
{
    Profile::saving(fn () => throw new RuntimeException('disk full'));
}

test('turning personalization off saves at once and says so', function () {
    Livewire::actingAs($user = User::factory()->create())->test('pages::settings.privacy')
        ->set('personalizationEnabled', false)
        ->assertSet('toggleResult.personalizationEnabled.ok', true)
        ->assertDispatched('setting-saved', setting: 'personalizationEnabled')
        ->assertSee('Saved.');

    expect($user->refresh()->profile->personalization_enabled)->toBeFalse();
});

test('a failed personalization save puts the switch back, says so, stores nothing and is reported', function () {
    Exceptions::fake();
    $user = User::factory()->create();
    failProfileSaves();

    Livewire::actingAs($user)->test('pages::settings.privacy')
        ->set('personalizationEnabled', false)
        ->assertSet('personalizationEnabled', true)
        ->assertSet('toggleResult.personalizationEnabled.ok', false)
        ->assertNotDispatched('setting-saved')
        ->assertSee(TOGGLE_ERROR)
        ->assertDontSee('Saved.');

    expect($user->profile()->value('personalization_enabled'))->toBeTrue();
    Exceptions::assertReported(fn (RuntimeException $exception) => $exception->getMessage() === 'disk full');
});

test('turning AI explanations on saves at once', function () {
    Livewire::actingAs($user = User::factory()->create())->test('pages::settings.privacy')
        ->set('aiExplanationsEnabled', true)
        ->assertSet('toggleResult.aiExplanationsEnabled.ok', true)
        ->assertDispatched('setting-saved', setting: 'aiExplanationsEnabled');

    expect($user->refresh()->profile->ai_explanations_enabled)->toBeTrue();
});

test('with personalization off the AI switch is disabled, and AI explanations are saved off', function () {
    $user = User::factory()->create();
    $user->profile()->update(['personalization_enabled' => false]);

    $page = Livewire::actingAs($user)->test('pages::settings.privacy');

    expect(htmlQuery($page->html(), '//*[@data-test="ai-setting"]//ui-switch[@disabled]')->length)->toBe(1);

    $page->set('aiExplanationsEnabled', true)->assertSet('aiExplanationsEnabled', false)->assertSet('toggleResult.aiExplanationsEnabled.ok', true);

    expect($user->refresh()->profile->ai_explanations_enabled)->toBeFalse();
});

test('turning personalization off disables the AI switch in the same answer', function () {
    $page = Livewire::actingAs(User::factory()->create())->test('pages::settings.privacy');

    expect(htmlQuery($page->html(), '//*[@data-test="ai-setting"]//ui-switch[@disabled]')->length)->toBe(0);

    $page->set('personalizationEnabled', false)->assertSee('Turn on Personalization to use this.');

    expect(htmlQuery($page->html(), '//*[@data-test="ai-setting"]//ui-switch[@disabled]')->length)->toBe(1);
});

test('a failed AI save puts the switch back and stores nothing', function () {
    Exceptions::fake();
    $user = User::factory()->create();
    failProfileSaves();

    Livewire::actingAs($user)->test('pages::settings.privacy')
        ->set('aiExplanationsEnabled', true)
        ->assertSet('aiExplanationsEnabled', false)
        ->assertSet('toggleResult.aiExplanationsEnabled.ok', false)
        ->assertSee(TOGGLE_ERROR);

    expect($user->profile()->value('ai_explanations_enabled'))->toBeFalse();
});

test('turning mature titles on without the confirmation saves nothing and asks for it', function () {
    Livewire::actingAs($user = User::factory()->create())->test('pages::settings.privacy')
        ->set('showMature', true)
        ->assertHasErrors(['confirmAdult'])
        ->assertSee('Confirm that you are 18 or older to show mature and adult titles.')
        ->assertSet('showMature', true)
        ->assertSet('toggleResult', [])
        ->assertNotDispatched('setting-saved');

    expect(MatureAccess::allows($user->refresh()))->toBeFalse()
        ->and($user->profile->show_mature)->toBeFalse()
        ->and($user->profile->adult_confirmed_at)->toBeNull();
});

test('ticking the confirmation then saves both, and turning them off saves at once and forgets it', function () {
    $user = User::factory()->create();

    $page = Livewire::actingAs($user)->test('pages::settings.privacy')
        ->set('showMature', true)
        ->set('confirmAdult', true)
        ->assertHasNoErrors()
        ->assertSet('toggleResult.showMature.ok', true)
        ->assertDispatched('setting-saved', setting: 'showMature');

    $user->refresh();
    expect(MatureAccess::allows($user))->toBeTrue()->and($user->profile->adult_confirmed_at)->not->toBeNull();

    $page->set('showMature', false)
        ->assertSet('confirmAdult', false)
        ->assertSet('toggleResult.showMature.ok', true)
        ->assertSet('toggleResult.showMature.n', 2);

    $user->refresh();
    expect(MatureAccess::allows($user))->toBeFalse()->and($user->profile->adult_confirmed_at)->toBeNull();
});

test('the confirmation box does nothing on its own while the switch is off', function () {
    Livewire::actingAs($user = User::factory()->create())->test('pages::settings.privacy')
        ->set('confirmAdult', true)
        ->assertSet('toggleResult', [])
        ->assertNotDispatched('setting-saved');

    expect(MatureAccess::allows($user->refresh()))->toBeFalse();
});

test('a failed save after the confirmation turns the switch back off and unticks the box', function () {
    Exceptions::fake();
    $user = User::factory()->create();
    failProfileSaves();

    Livewire::actingAs($user)->test('pages::settings.privacy')
        ->set('showMature', true)
        ->set('confirmAdult', true)
        ->assertSet('showMature', false)
        ->assertSet('confirmAdult', false)
        ->assertSet('toggleResult.showMature.ok', false)
        ->assertSee(TOGGLE_ERROR);

    expect(MatureAccess::allows($user->refresh()))->toBeFalse()->and($user->profile->adult_confirmed_at)->toBeNull();
});

test('a failed save while turning mature titles off leaves them on', function () {
    Exceptions::fake();
    $user = User::factory()->create();
    $user->profile()->update(['show_mature' => true, 'adult_confirmed_at' => now()]);
    failProfileSaves();

    Livewire::actingAs($user)->test('pages::settings.privacy')
        ->assertSet('showMature', true)
        ->set('showMature', false)
        ->assertSet('showMature', true)
        ->assertSet('confirmAdult', true)
        ->assertSee(TOGGLE_ERROR);

    expect(MatureAccess::allows($user->refresh()))->toBeTrue();
});

test('the privacy switches have no Save buttons, and each has its own announced status line', function () {
    $html = $this->actingAs(User::factory()->create())->get(route('settings.edit'))->getContent();

    foreach (['update-privacy-button', 'update-ai-button', 'update-mature-button'] as $button) {
        expect(htmlQuery($html, '//*[@data-test="'.$button.'"]')->length)->toBe(0);
    }

    foreach (['personalization-setting', 'ai-setting', 'mature-setting'] as $setting) {
        expect(htmlQuery($html, '//*[@data-test="'.$setting.'"]//*[@role="status"][@aria-live="polite"]')->length)->toBe(1)
            ->and(htmlQuery($html, '//*[@data-test="'.$setting.'"]//*[@*[name()="wire:model.live"]]')->length)->toBeGreaterThan(0);
    }
});

test('each save draws its status line anew, so it is announced and timed again', function () {
    $page = Livewire::actingAs(User::factory()->create())->test('pages::settings.privacy')->set('personalizationEnabled', false);

    expect(htmlQuery($page->html(), '//*[@*[name()="wire:key"]="toggle-status-1"][@x-data="settingToggle(true)"]')->length)->toBe(1);

    $page->set('personalizationEnabled', true);

    expect(htmlQuery($page->html(), '//*[@*[name()="wire:key"]="toggle-status-2"]')->length)->toBe(1)
        ->and(htmlQuery($page->html(), '//*[@*[name()="wire:key"]="toggle-status-1"]')->length)->toBe(0);
});

test('the profile forms save with a white button and confirm under it', function () {
    Livewire::actingAs(User::factory()->create())->test('pages::settings.profile')
        ->set('name', 'Mara Lin')
        ->call('updateProfileInformation')
        ->assertSet('toggleResult.profile.ok', true)
        ->assertDispatched('setting-saved', setting: 'profile')
        ->assertSee('Saved.')
        ->set('headline', 'Reads at night')
        ->call('updateReadingProfile')
        ->assertSet('toggleResult.readingProfile.ok', true);
});

test('the reading form saves with a white button and confirms under it', function () {
    Livewire::actingAs(User::factory()->create())->test('pages::settings.preferences')
        ->set('readingLength', 'short')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('toggleResult.preferences.ok', true)
        ->assertDispatched('setting-saved', setting: 'preferences')
        ->assertSee('Saved.');
});

test('a form that does not validate says nothing was saved', function () {
    Livewire::actingAs(User::factory()->create())->test('pages::settings.profile')
        ->set('name', '')
        ->call('updateProfileInformation')
        ->assertHasErrors(['name'])
        ->assertSet('toggleResult', [])
        ->assertDontSee('Saved.');
});

test('the explicit Save buttons are the white light variant', function (string $component, string $dataTest) {
    $html = Livewire::actingAs(User::factory()->create())->test($component)->html();

    expect(htmlQuery($html, '//button[@data-test="'.$dataTest.'"][contains(@class, "bg-ink!")]')->length)->toBe(1);
})->with([
    ['pages::settings.profile', 'update-profile-button'],
    ['pages::settings.profile', 'update-reading-profile-button'],
    ['pages::settings.preferences', 'update-preferences-button'],
]);
