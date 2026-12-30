<?php

use App\Models\User;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

/*
 * Fields in Settings › Profile that check themselves when the reader leaves them (Masterplan 2, G): a value that passes gets a green check and
 * "Looks good" for a screen reader, one that fails gets its error at once, and nothing is saved either way. And the "Saved." line's check mark.
 */

beforeEach(function () {
    $this->user = User::factory()->create(['name' => 'Ada Reader', 'email' => 'ada@example.com']);
    $this->actingAs($this->user);
    $this->check = fn ($page, string $field): int => htmlQuery($page->html(), '//*[@data-field-valid="'.$field.'"]')->length;
});

test('a field that passes gets a check, and nothing is saved until Save', function (string $field, string $value) {
    $page = Livewire::test('pages::settings.profile');

    expect(($this->check)($page, $field))->toBe(0);

    $page->set($field, $value)->assertHasNoErrors()->assertSee('Looks good');

    expect(($this->check)($page, $field))->toBe(1)
        ->and($this->user->refresh()->name)->toBe('Ada Reader')
        ->and($this->user->email)->toBe('ada@example.com');
})->with([
    'name' => ['name', 'Ada Lovelace'],
    'email' => ['email', 'lovelace@example.com'],
    'headline' => ['headline', 'Reads on trains'],
]);

test('a field that fails shows its error at once and loses its check', function (string $field, string $bad, string $rule) {
    User::factory()->create(['email' => 'taken@example.com']);

    $page = Livewire::test('pages::settings.profile')->set($field, $field === 'email' ? 'lovelace@example.com' : 'Fine');
    expect(($this->check)($page, $field))->toBe(1);

    $page->set($field, $bad)->assertHasErrors([$field => $rule]);
    expect(($this->check)($page, $field))->toBe(0);
})->with([
    'an empty name' => ['name', '', 'required'],
    'no address' => ['email', 'not an address', 'email'],
    'another account\'s address' => ['email', 'taken@example.com', 'unique'],
    'a long headline' => ['headline', str_repeat('a', 121), 'max'],
]);

test('an empty optional field gets no check, and the checks go once the form is saved', function () {
    $page = Livewire::test('pages::settings.profile')->set('headline', 'Reads on trains')->set('headline', '');
    expect(($this->check)($page, 'headline'))->toBe(0);

    $page->set('name', 'Ada Lovelace')->call('updateProfileInformation')->assertHasNoErrors()->assertSee('Saved.');
    expect(($this->check)($page, 'name'))->toBe(0)
        ->and($this->user->refresh()->name)->toBe('Ada Lovelace');
});

test('the checks are the server\'s to give', function () {
    Livewire::test('pages::settings.profile')->set('checked', ['name' => true]);
})->throws(CannotUpdateLockedPropertyException::class);

test('an admin, who has no headline here, cannot have one checked', function () {
    $this->actingAs(User::factory()->admin()->create());

    $page = Livewire::test('pages::settings.profile')->set('headline', str_repeat('a', 500))->assertHasNoErrors();

    expect(($this->check)($page, 'headline'))->toBe(0);
});

test('"Saved." comes with a check mark that pops in, inside a live region of a fixed height, and an error has none', function () {
    $saved = renderedComponent('<x-settings.toggle-status :result="[\'ok\' => true, \'n\' => 1]" />');
    $failed = renderedComponent('<x-settings.toggle-status :result="[\'ok\' => false, \'n\' => 2]" />');

    expect(htmlQuery($saved, '//*[@role="status"][@aria-live="polite"][contains(@class, "min-h-6")]//*[local-name()="svg"][contains(concat(" ", @class, " "), " pop ")]')->length)->toBe(1)
        ->and($saved)->toContain('Saved.')
        ->and($failed)->not->toContain(' pop ');
});
