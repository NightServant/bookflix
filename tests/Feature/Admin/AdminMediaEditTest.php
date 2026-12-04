<?php

use App\Enums\PublicationStatus;
use App\Models\Media;
use App\Models\User;
use Livewire\Livewire;

test('admins can search media and list removed ones', function () {
    $kept = Media::factory()->create(['title' => 'Monster Kept']);
    $gone = Media::factory()->create(['title' => 'Monster Gone']);
    Media::factory()->create(['title' => 'Berserk']);
    $gone->delete();
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::admin.media.index')
        ->set('search', 'monster')
        ->assertSee('Monster Kept')->assertDontSee('Monster Gone')->assertDontSee('Berserk')
        ->set('trashed', true)
        ->assertSee('Monster Gone')->assertDontSee('Monster Kept');
});

test('a search term is matched literally', function () {
    Media::factory()->create(['title' => '100% Wolf']);
    Media::factory()->create(['title' => 'Other']);
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::admin.media.index')->set('search', '%')->assertSee('100% Wolf')->assertDontSee('Other');
});

test('editing a field locks it', function () {
    $media = Media::factory()->create();
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::admin.media.edit', ['media' => $media])->set('title', 'Fixed')->call('save');

    expect($media->fresh()->title)->toBe('Fixed')->and($media->fresh()->locked_fields)->toContain('title')
        ->and($media->fresh()->search_text)->toContain('fixed');
});

test('an unedited field is not locked', function () {
    $media = Media::factory()->create();
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::admin.media.edit', ['media' => $media])->set('title', 'Fixed')->call('save');

    expect($media->fresh()->locked_fields)->toBe(['title']);
});

test('saving an unchanged form locks nothing', function () {
    $media = Media::factory()->create();
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::admin.media.edit', ['media' => $media])->call('save');

    expect($media->fresh()->locked_fields)->toBe([]);
});

test('status and age rating save as enums and an emptied description becomes null', function () {
    $media = Media::factory()->create();
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::admin.media.edit', ['media' => $media])
        ->set('status', 'completed')->set('age_rating', 'mature')->set('description', '  ')->call('save')
        ->assertHasNoErrors();

    $media = $media->fresh();
    expect($media->status)->toBe(PublicationStatus::Completed)->and($media->description)->toBeNull()
        ->and($media->locked_fields)->toEqualCanonicalizing(['status', 'age_rating', 'description']);
});

test('invalid input is rejected without writing', function () {
    $media = Media::factory()->create(['title' => 'Keep']);
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::admin.media.edit', ['media' => $media])->set('title', '')->set('status', 'bogus')->call('save')
        ->assertHasErrors(['title', 'status']);

    expect($media->fresh()->title)->toBe('Keep')->and($media->fresh()->locked_fields)->toBe([]);
});

test('unlocking a field removes only that lock', function () {
    $media = Media::factory()->create(['locked_fields' => ['title', 'description']]);
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::admin.media.edit', ['media' => $media])->call('unlock', 'title');

    expect($media->fresh()->locked_fields)->toBe(['description']);
});

test('removing an invalid record soft deletes it', function () {
    $media = Media::factory()->create();
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::admin.media.edit', ['media' => $media])->call('remove')->assertRedirect(route('admin.media.index'));

    expect($media->fresh()->trashed())->toBeTrue();
});

test('non admins cannot open the edit page or run its actions', function () {
    $media = Media::factory()->create(['locked_fields' => ['title']]);
    $this->actingAs(User::factory()->create());

    $this->get(route('admin.media.edit', $media))->assertForbidden();
    Livewire::test('pages::admin.media.edit', ['media' => $media])->assertForbidden();
});

test('a removed record cannot be opened for editing', function () {
    $media = Media::factory()->create();
    $media->delete();

    $this->actingAs(User::factory()->admin()->create())->get(route('admin.media.edit', $media->id))->assertNotFound();
});

test('the list shows ten stories a page, filtered by type and title together', function () {
    Media::factory()->ofType('manga')->count(12)->sequence(fn ($sequence) => ['title' => 'Monster '.str_pad((string) $sequence->index, 2, '0', STR_PAD_LEFT)])->create();
    Media::factory()->ofType('novel')->create(['title' => 'Monster Novel']);
    Media::factory()->ofType('manga')->create(['title' => 'Pluto']);
    $this->actingAs(User::factory()->admin()->create());

    $page = Livewire::withQueryParams(['q' => 'monster', 'type' => 'manga', 'page' => 2])->test('pages::admin.media.index');

    expect($page->instance()->media->total())->toBe(12)
        ->and($page->instance()->media->pluck('title')->all())->toBe(['Monster 10', 'Monster 11']);
    $page->assertSee('Showing 11–12 of 12 stories');

    expect(Livewire::withQueryParams(['type' => 'not-a-type'])->test('pages::admin.media.index')->instance()->media->total())->toBe(14);
});

test('the list sorts by title, year or date added, and nothing else', function () {
    Media::factory()->create(['title' => 'Beta', 'publication_year' => 1990, 'created_at' => now()->subDay()]);
    Media::factory()->create(['title' => 'Alpha', 'publication_year' => 2020, 'created_at' => now()]);
    $this->actingAs(User::factory()->admin()->create());

    $titles = fn (array $query) => Livewire::withQueryParams($query)->test('pages::admin.media.index')->instance()->media->pluck('title')->all();

    expect($titles([]))->toBe(['Alpha', 'Beta'])
        ->and($titles(['sort' => '-publication_year']))->toBe(['Alpha', 'Beta'])
        ->and($titles(['sort' => 'publication_year']))->toBe(['Beta', 'Alpha'])
        ->and($titles(['sort' => '-created_at']))->toBe(['Alpha', 'Beta'])
        ->and($titles(['sort' => 'search_text']))->toBe(['Alpha', 'Beta']);
});

test('the media figures count live and removed stories and the stories added each day', function () {
    Media::factory()->count(3)->create();
    Media::factory()->create(['created_at' => now()->subDays(60)]);
    Media::factory()->create()->delete();
    $this->actingAs(User::factory()->admin()->create());

    $page = Livewire::test('pages::admin.media.index');
    $html = $page->html();
    $chart = $page->instance()->chart;
    $card = fn (string $title) => '//*[@data-test="stat-card"][p[1][normalize-space()="'.$title.'"]]';

    expect(htmlQuery($html, $card('Stories').'/p[2][normalize-space()="4"]')->length)->toBe(1)
        ->and(htmlQuery($html, $card('Stories').'/p[3][normalize-space()="3 added in the last 30 days"]')->length)->toBe(1)
        ->and(htmlQuery($html, $card('Removed or merged').'/p[2][normalize-space()="1"]')->length)->toBe(1)
        ->and(array_column($chart['datasets'], 'label'))->toBe(['Stories added'])
        ->and(end($chart['datasets'][0]['data']))->toBe(4);
});

test('each story opens its edit page from a quiet outline button', function () {
    $media = Media::factory()->create(['title' => 'Dune']);
    $this->actingAs(User::factory()->admin()->create());

    $html = Livewire::test('pages::admin.media.index')->html();

    expect(htmlQuery($html, '//a[@href="'.route('admin.media.edit', $media).'"][@aria-label="Edit Dune"][contains(@class, "border-hairline!")]')->length)->toBe(1);
});

test('removing a record and clearing its AI summary each ask first in a dialog of their own', function () {
    $media = Media::factory()->create(['title' => 'Dune']);
    $media->aiSummary()->create(['summary' => 'A desert planet.', 'source_hash' => hash('sha256', 'x'), 'generated_at' => now()]);
    $this->actingAs(User::factory()->admin()->create());

    $html = Livewire::test('pages::admin.media.edit', ['media' => $media])->html();

    expect(htmlQuery($html, '//*[@data-modal="remove-media"]//*[@data-test="confirm-remove-media"][@*[name()="wire:click"]="remove"]')->length)->toBe(1)
        ->and(htmlQuery($html, '//*[@data-test="confirm-remove-media"][contains(@class, "text-red-400!")]')->length)->toBe(1)
        ->and(htmlQuery($html, '//*[@data-modal="clear-ai-summary"]//*[@data-test="confirm-clear-ai-summary"][@*[name()="wire:click"]="clearAiSummary"]')->length)->toBe(1)
        ->and(htmlQuery($html, '//*[@data-test="confirm-clear-ai-summary"][contains(@class, "text-red-400!")]')->length)->toBe(0)
        ->and($html)->toContain('Readers stop seeing “Dune” anywhere.')->not->toContain('wire:confirm');
});
