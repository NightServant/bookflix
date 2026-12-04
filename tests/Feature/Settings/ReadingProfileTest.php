<?php

use App\Enums\ReadingLength;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake(config('filesystems.default'));
    Storage::fake(config('bookflix.avatar_disk'));
});

test('reading profile can be updated', function () {
    $this->actingAs($user = User::factory()->create());

    Livewire::test('pages::settings.profile')
        ->set('bio', 'I read everything.')
        ->call('updateReadingProfile')
        ->assertHasNoErrors();

    expect($user->refresh()->profile->bio)->toBe('I read everything.');
});

test('languages and reading length are saved from the Reading section (P4-R2)', function () {
    $this->actingAs($user = User::factory()->create());

    Livewire::test('pages::settings.preferences')
        ->assertSet('readingLength', $user->profile->reading_length->value)
        ->set('preferredLanguages', ['en', 'ja'])
        ->set('readingLength', 'short')
        ->call('save')
        ->assertHasNoErrors();

    $profile = $user->refresh()->profile;
    expect($profile->preferred_languages)->toBe(['en', 'ja'])
        ->and($profile->reading_length)->toBe(ReadingLength::Short);

    Livewire::test('pages::settings.preferences')->assertSet('preferredLanguages', ['en', 'ja'])->assertSet('readingLength', 'short');
});

test('unsupported languages and lengths are rejected', function () {
    $this->actingAs($user = User::factory()->create());

    Livewire::test('pages::settings.preferences')
        ->set('preferredLanguages', ['xx'])
        ->set('readingLength', 'endless')
        ->call('save')
        ->assertHasErrors(['preferredLanguages.0', 'readingLength']);

    expect($user->refresh()->profile->preferred_languages)->not->toContain('xx');
});

test('the profile section no longer saves languages or reading length', function () {
    $this->actingAs(User::factory()->create());

    expect(fn () => Livewire::test('pages::settings.profile')->set('preferredLanguages', ['ja']))->toThrow(Exception::class);
});

test('bio is limited to 1000 characters', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test('pages::settings.profile')
        ->set('bio', str_repeat('a', 1001))
        ->call('updateReadingProfile')
        ->assertHasErrors(['bio' => 'max']);
});

test('the headline is saved trimmed, optional, and limited to 120 characters', function () {
    $this->actingAs($user = User::factory()->create());

    Livewire::test('pages::settings.profile')
        ->set('headline', '  Slow science fiction and short manga  ')
        ->call('updateReadingProfile')
        ->assertHasNoErrors();

    expect($user->refresh()->profile->headline)->toBe('Slow science fiction and short manga');

    // Blank clears it.
    Livewire::test('pages::settings.profile')->assertSet('headline', 'Slow science fiction and short manga')
        ->set('headline', '   ')->call('updateReadingProfile')->assertHasNoErrors();
    expect($user->refresh()->profile->headline)->toBeNull();

    // 120 characters fit, even with spaces around them; 121 do not.
    Livewire::test('pages::settings.profile')->set('headline', ' '.str_repeat('é', 120).' ')->call('updateReadingProfile')->assertHasNoErrors();
    expect($user->refresh()->profile->headline)->toBe(str_repeat('é', 120));

    Livewire::test('pages::settings.profile')->set('headline', str_repeat('a', 121))->call('updateReadingProfile')->assertHasErrors(['headline' => 'max']);
    expect($user->refresh()->profile->headline)->toBe(str_repeat('é', 120));
});

test('the headline field is labelled and explained on the page', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test('pages::settings.profile')->assertSee('Headline (optional)')
        ->assertSee('Shown under your name on your profile and next to reviews you post. Up to 120 characters.')
        ->assertSee('Shown on your profile and next to reviews you post.');

    // The section's own line is on the settings page, above the component.
    $this->get(route('settings.edit'))->assertSee('What your own profile page shows. Only you can see it.');
});

test('a new avatar replaces the previous file', function () {
    $this->actingAs($user = User::factory()->create());
    $disk = Storage::disk(config('bookflix.avatar_disk'));

    Livewire::test('pages::settings.profile')->set('avatar', UploadedFile::fake()->image('a.jpg', 400, 400))->call('updateReadingProfile');
    $first = $user->refresh()->profile->avatar_path;
    Livewire::test('pages::settings.profile')->set('avatar', UploadedFile::fake()->image('b.png', 400, 400))->call('updateReadingProfile');

    $disk->assertMissing($first);
    $disk->assertExists($user->refresh()->profile->avatar_path);
});

test('avatar must be a jpg, png or webp under 2 MB', function (UploadedFile $file) {
    $this->actingAs(User::factory()->create());

    Livewire::test('pages::settings.profile')
        ->set('avatar', $file)
        ->call('updateReadingProfile')
        ->assertHasErrors(['avatar']);
})->with([
    'pdf' => fn () => UploadedFile::fake()->create('cv.pdf', 100, 'application/pdf'),
    'too big' => fn () => UploadedFile::fake()->image('big.jpg')->size(3000),
]);

test('the uploaded avatar is shown in the profile component', function () {
    $this->actingAs($user = User::factory()->create());

    $component = Livewire::test('pages::settings.profile')
        ->set('avatar', UploadedFile::fake()->image('a.jpg', 400, 400))
        ->call('updateReadingProfile');

    $component->assertSeeHtml(User::find($user->id)->avatarUrl());
});

test('the avatar shown is refreshed after every save', function () {
    $this->actingAs($user = User::factory()->create());
    $component = Livewire::test('pages::settings.profile');

    $component->set('avatar', UploadedFile::fake()->image('a.jpg', 400, 400))->call('updateReadingProfile');
    $first = User::find($user->id)->avatarUrl();

    $component->set('avatar', UploadedFile::fake()->image('b.jpg', 400, 400))->call('updateReadingProfile');
    $second = User::find($user->id)->avatarUrl();

    expect($second)->not->toBe($first);
    $component->assertSeeHtml($second)->assertDontSeeHtml($first);
});

/**
 * Livewire swaps in a throwaway disk while testing, so assert the disk it resolves to outside tests.
 */
test('livewire temporary uploads resolve to a private disk, never the avatar disk', function () {
    $disk = config('livewire.temporary_file_upload.disk') ?: config('filesystems.default');

    expect($disk)->not->toBe(config('bookflix.avatar_disk'))
        ->and(config("filesystems.disks.{$disk}.visibility"))->not->toBe('public')
        ->and(config("filesystems.disks.{$disk}.url"))->toBeNull();
});

test('the avatar url comes from the configured avatar disk', function () {
    config([
        'filesystems.disks.cdn' => ['driver' => 'local', 'root' => storage_path('framework/testing/disks/cdn'), 'url' => 'https://cdn.test'],
        'bookflix.avatar_disk' => 'cdn',
    ]);
    $user = User::factory()->create();
    $user->profile()->updateOrCreate([], ['avatar_path' => 'avatars/1/a.jpg']);

    expect($user->avatarUrl())->toBe('https://cdn.test/avatars/1/a.jpg');
});
