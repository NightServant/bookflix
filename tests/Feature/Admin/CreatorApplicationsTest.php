<?php

use App\Models\CreatorApplication;
use App\Models\User;
use App\Platforms\CreatorApplicationWorkQueueSource;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->page = fn () => Livewire::actingAs($this->admin)->test('pages::admin.applications.index');
});

test('an admin sets a status and a note, stamping who and when, and a demoted admin is refused', function () {
    $application = CreatorApplication::factory()->create();
    $page = ($this->page)()->call('review', $application->id, 'accepted', 'Follow up by email.')->assertHasNoErrors();

    expect($application->fresh())->status->toBe('accepted')->reviewed_by->toBe($this->admin->id)->reviewed_at->not->toBeNull()->admin_note->toBe('Follow up by email.');

    $this->admin->forceFill(['is_admin' => false])->save();
    $page->call('review', $application->id, 'declined', '')->assertForbidden();
    expect($application->fresh()->status)->toBe('accepted');
});

test('a status that is not one of the four is refused', function () {
    $application = CreatorApplication::factory()->create();

    ($this->page)()->call('review', $application->id, 'published', '')->assertHasErrors('reviewStatus');
    expect($application->fresh())->status->toBe('pending')->reviewed_by->toBeNull();
});

test('an application opens in full, as text, and is answered from there', function () {
    $application = CreatorApplication::factory()->create(['works' => '<b>Bold</b> work', 'links' => 'https://example.com/<x>', 'rights_held' => 'All of them']);

    ($this->page)()->assertDontSee('All of them')->call('open', $application->id)
        ->assertSee('<b>Bold</b> work')->assertDontSeeHtml('<b>Bold</b>')->assertDontSeeHtml('href="https://example.com')->assertSee('All of them')
        ->set('reviewStatus', 'contacted')->set('reviewNote', 'Wrote back.')->call('save')->assertHasNoErrors()->assertSet('openId', null);

    expect($application->fresh())->status->toBe('contacted')->admin_note->toBe('Wrote back.');
});

test('the list starts with what waits, and is searched by name and email', function () {
    CreatorApplication::factory()->create(['name' => 'Ada Waiting', 'email' => 'ada@example.com']);
    CreatorApplication::factory()->create(['name' => 'Bo Declined', 'email' => 'bo@example.com', 'status' => 'declined']);

    ($this->page)()->assertSee('Ada Waiting')->assertDontSee('Bo Declined')
        ->set('status', 'all')->assertSee(['Ada Waiting', 'Bo Declined'])
        ->set('search', 'bo@example')->assertSee('Bo Declined')->assertDontSee('Ada Waiting')
        ->set('search', 'ada w')->assertSee('Ada Waiting')->assertDontSee('Bo Declined');
});

test('the work queue shows pending applications with the oldest age', function () {
    CreatorApplication::factory()->create(['created_at' => now()->subDays(3)]);
    CreatorApplication::factory()->create();
    CreatorApplication::factory()->create(['status' => 'declined', 'created_at' => now()->subYear()]);
    $item = collect(app(CreatorApplicationWorkQueueSource::class)->items())->sole();

    expect($item->count)->toBe(2)->and($item->area)->toBe('catalog')->and($item->severity)->toBe('info')
        ->and($item->oldestAt->toDateString())->toBe(now()->subDays(3)->toDateString())->and($item->ctaUrl)->toBe(route('admin.applications'))
        ->and(config('bookflix.admin_work_queue_sources'))->toContain(CreatorApplicationWorkQueueSource::class);

    CreatorApplication::query()->delete();
    expect(iterator_to_array(app(CreatorApplicationWorkQueueSource::class)->items()))->toBe([]);
});
