<?php

use App\Enums\AccessType;
use App\Models\ContentSource;
use App\Models\Media;
use App\Models\User;
use Livewire\Livewire;

/*
 * The Settings summary card for a reader's own files (Task 7.8): the same numbers as the upload page, and a way there. Readers only.
 */

afterEach(fn () => Livewire::flushState());

test('Settings shows the upload quota with the same numbers as the upload page', function () {
    $reader = User::factory()->create();
    ContentSource::factory()->for(Media::factory()->novel())->create(['access_type' => AccessType::UserOwned, 'owner_user_id' => $reader->id, 'byte_size' => 38 * 1048576]);

    $this->actingAs($reader)->get(route('settings.edit'))->assertOk()
        ->assertSee('38 MB of 2 GB used')->assertSee('Your files')->assertSee('Manage your files')
        ->assertSeeHtml(e(route('library.upload')))->assertSeeHtml('data-test="summary-files"')->assertSeeHtml('aria-valuenow="2"');

    Livewire::actingAs($reader)->test('pages::library.upload')->assertSee('38 MB of 2 GB used')->assertSeeHtml('aria-valuenow="2"');
});

test('an admin, who has no reader side, does not see the card', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->get(route('settings.edit'))->assertRedirect(route('admin.settings'));
    $this->actingAs($admin)->get(route('admin.settings'))->assertOk()
        ->assertDontSeeHtml('data-test="summary-files"')->assertDontSee('Manage your files');
});

test('livewire temporary uploads stay on a private disk by default', function () {
    expect(config('livewire.temporary_file_upload.disk'))->toBe('local')
        ->and(config('filesystems.disks.local.url'))->toBeNull();
});
