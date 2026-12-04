<?php

use App\Enums\AgeRating;
use App\Models\Collection;
use App\Models\CollectionItem;
use App\Models\Creator;
use App\Models\Media;
use App\Models\User;
use Livewire\Livewire;

/*
 * The admin Staff picks page: the collections admins make, each with a switch that shows it to every reader as a themed row, and an editor
 * (a flyout) to make and change them: name, description, the switch, and the stories in order.
 */

beforeEach(function () {
    $this->admin = User::factory()->admin()->create(['name' => 'Bookflix Admin']);
});

function staffPicks(array $query = [])
{
    return Livewire::withQueryParams($query)->test('pages::admin.staff-picks.index');
}

test('only an admin opens the page', function () {
    $this->get(route('admin.staff-picks'))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get(route('admin.staff-picks'))->assertForbidden();
    $this->actingAs($this->admin)->get(route('admin.staff-picks'))->assertOk()->assertSee('Staff picks');
});

test('it lists the collections admins made, shown or not, and never a reader\'s, with filters for each', function () {
    Collection::factory()->editorial()->create(['user_id' => $this->admin->id, 'name' => 'Quiet Sundays', 'updated_at' => now()]);
    Collection::factory()->create(['user_id' => $this->admin->id, 'name' => 'Draft Pick', 'updated_at' => now()->subDay()]);
    Collection::factory()->create(['name' => 'Diary Of Mine']);
    $this->actingAs($this->admin);

    expect(staffPicks()->instance()->collections->pluck('name')->all())->toBe(['Quiet Sundays', 'Draft Pick'])
        ->and(staffPicks(['show' => 'shown'])->instance()->collections->pluck('name')->all())->toBe(['Quiet Sundays'])
        ->and(staffPicks(['show' => 'off'])->instance()->collections->pluck('name')->all())->toBe(['Draft Pick']);

    staffPicks()->assertSee('Bookflix Admin')->assertDontSee('Diary Of Mine')->assertSee('Showing 1–2 of 2 staff picks');
});

test('the switch shows a pick to readers or takes it off, without touching its updated date', function () {
    $pick = Collection::factory()->create(['user_id' => $this->admin->id, 'updated_at' => now()->subWeek()]);
    $this->actingAs($this->admin);

    staffPicks()->call('toggle', $pick->id)->assertOk();
    expect($pick->fresh()->is_editorial)->toBeTrue()->and($pick->fresh()->updated_at->toDateString())->toBe(now()->subWeek()->toDateString());

    staffPicks()->call('toggle', $pick->id);
    expect($pick->fresh()->is_editorial)->toBeFalse();
});

test('a reader collection can never be switched on or edited, and an unknown one is not found', function () {
    $private = Collection::factory()->create();
    $this->actingAs($this->admin);

    staffPicks()->call('toggle', $private->id)->assertNotFound();
    staffPicks()->call('edit', $private->id)->assertNotFound();
    staffPicks()->call('toggle', 999999)->assertNotFound();
    expect($private->fresh()->is_editorial)->toBeFalse();
});

test('the page re-authorizes on every call', function () {
    $pick = Collection::factory()->editorial()->create();
    $page = Livewire::actingAs($this->admin)->test('pages::admin.staff-picks.index');

    $this->admin->forceFill(['is_admin' => false])->save();
    $this->actingAs($this->admin->fresh());

    $page->call('toggle', $pick->id)->assertForbidden();
    expect($pick->fresh()->is_editorial)->toBeTrue();
});

test('an admin makes a new staff pick: name, description, the switch and stories found by title or author, in order', function () {
    $piranesi = Media::factory()->create(['title' => 'Piranesi']);
    $psalm = Media::factory()->create(['title' => 'A Psalm for the Wild-Built']);
    $psalm->creators()->attach(Creator::factory()->create(['name' => 'Becky Chambers']), ['role' => 'author', 'position' => 0]);
    Media::factory()->create(['title' => 'Piranesi Adult', 'age_rating' => AgeRating::Adult]);
    $this->actingAs($this->admin);

    $page = staffPicks()->call('create')
        ->assertSet('editing', true)
        ->set('name', 'Quiet Sundays')
        ->set('description', 'Slow, gentle reads')
        ->set('shown', true)
        ->set('storySearch', 'pirane')
        ->assertSee('Piranesi')->assertDontSee('Piranesi Adult')
        ->call('addStory', $piranesi->id)
        ->set('storySearch', 'chambers')
        ->assertSee('A Psalm for the Wild-Built')
        ->call('addStory', $psalm->id)
        ->call('moveStory', 1, -1)
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('editing', false);

    $pick = Collection::query()->where('name', 'Quiet Sundays')->sole();
    expect($pick->user_id)->toBe($this->admin->id)
        ->and($pick->is_editorial)->toBeTrue()
        ->and($pick->description)->toBe('Slow, gentle reads')
        ->and($pick->items()->orderBy('position')->pluck('media_id')->all())->toBe([$psalm->id, $piranesi->id]);

    $page->assertSee('Quiet Sundays');
});

test('editing loads the pick, and saving keeps only stories every reader may see', function () {
    $pick = Collection::factory()->editorial()->create(['name' => 'Old Name']);
    $first = Media::factory()->create(['title' => 'First Story']);
    $gated = Media::factory()->create(['title' => 'Gated Story', 'age_rating' => AgeRating::Adult]);
    CollectionItem::factory()->for($pick)->for($first, 'media')->create(['position' => 0]);
    CollectionItem::factory()->for($pick)->for($gated, 'media')->create(['position' => 1]);
    $this->actingAs($this->admin);

    staffPicks()->call('edit', $pick->id)
        ->assertSet('name', 'Old Name')
        ->assertSet('storyIds', [$first->id])
        ->set('name', 'New Name')
        ->call('removeStory', $first->id)
        ->call('save')
        ->assertHasNoErrors();

    expect($pick->fresh()->name)->toBe('New Name')->and($pick->items()->count())->toBe(0);
});

test('a staff pick needs a name', function () {
    $this->actingAs($this->admin);

    staffPicks()->call('create')->set('name', '  ')->call('save')->assertHasErrors('name');
    expect(Collection::query()->count())->toBe(0);
});

test('deleting a staff pick removes it and its list, never the stories', function () {
    $pick = Collection::factory()->editorial()->create();
    $story = Media::factory()->create();
    CollectionItem::factory()->for($pick)->for($story, 'media')->create();
    $this->actingAs($this->admin);

    staffPicks()->call('edit', $pick->id)->call('delete')->assertSet('editing', false);

    expect(Collection::query()->find($pick->id))->toBeNull()->and($story->fresh())->not->toBeNull();
});

test('each switch is a named switch with its state, and each mobile cell names its column', function () {
    Collection::factory()->editorial()->create(['name' => 'Quiet Sundays']);
    $this->actingAs($this->admin);

    expect($this->get(route('admin.staff-picks'))->getContent())
        ->toContain('role="switch"')
        ->toContain('aria-checked="true"')
        ->toContain('aria-label="Shown to readers: Quiet Sundays"')
        ->toContain('data-label="Made by"')
        ->toContain('data-label="Shown to readers"');
});

test('the empty state says what to do', function () {
    $this->actingAs($this->admin);

    staffPicks()->assertSee('No staff picks yet')->assertSee('Make one with New staff pick');
});

test('a pick still shown to readers stays listed and can be switched off when its maker is no longer an admin', function () {
    $former = User::factory()->create();
    $pick = Collection::factory()->create(['user_id' => $former->id, 'is_editorial' => true, 'name' => 'Orphaned Pick']);
    $this->actingAs($this->admin);

    staffPicks()->assertSee('Orphaned Pick')->call('toggle', $pick->id)->assertOk();
    expect($pick->fresh()->is_editorial)->toBeFalse();
});

test('the figures count every pick, those shown and those off, and the chart is the ten with the most stories', function () {
    $big = Collection::factory()->editorial()->create(['user_id' => $this->admin->id, 'name' => 'Big Pick']);
    CollectionItem::factory()->count(3)->for($big)->create();
    $small = Collection::factory()->create(['user_id' => $this->admin->id, 'name' => 'Small Pick']);
    CollectionItem::factory()->for($small)->create();
    Collection::factory()->count(10)->create(['user_id' => $this->admin->id]);
    Collection::factory()->create(['name' => 'Diary Of Mine']);
    $this->actingAs($this->admin);

    $page = staffPicks();
    $html = $page->html();
    $chart = $page->instance()->chart;
    $card = fn (string $title) => '//*[@data-test="stat-card"][p[1][normalize-space()="'.$title.'"]]';

    expect(htmlQuery($html, $card('Staff picks').'/p[2][normalize-space()="12"]')->length)->toBe(1)
        ->and(htmlQuery($html, $card('Shown to readers').'/p[2][normalize-space()="1"]')->length)->toBe(1)
        ->and(htmlQuery($html, $card('Off').'/p[2][normalize-space()="11"]')->length)->toBe(1)
        ->and($chart['labels'])->toHaveCount(10)
        ->and(array_slice($chart['labels'], 0, 2))->toBe(['Big Pick', 'Small Pick'])
        ->and(array_slice($chart['datasets'][0]['data'], 0, 2))->toBe([3, 1])
        ->and($chart['labels'])->not->toContain('Diary Of Mine');
});

test('the list shows ten picks a page, searched by name and filtered by the switch together', function () {
    Collection::factory()->editorial()->count(11)->sequence(fn ($sequence) => ['name' => 'Summer '.$sequence->index])->create(['user_id' => $this->admin->id]);
    Collection::factory()->create(['user_id' => $this->admin->id, 'name' => 'Summer Draft']);
    Collection::factory()->editorial()->create(['user_id' => $this->admin->id, 'name' => 'Winter']);
    $this->actingAs($this->admin);

    $page = staffPicks(['q' => 'summer', 'show' => 'shown', 'page' => 2]);

    expect($page->instance()->collections->total())->toBe(11)->and($page->instance()->collections)->toHaveCount(1);
    $page->assertSee('Showing 11–11 of 11 staff picks');
    expect(staffPicks(['sort' => 'name'])->instance()->collections->first()->name)->toBe('Summer 0')
        ->and(staffPicks(['sort' => '-name'])->instance()->collections->first()->name)->toBe('Winter');
});

test('a new pick is the page\'s primary action, and the editor\'s delete asks first in a dialog beside the editor', function () {
    $pick = Collection::factory()->create(['user_id' => $this->admin->id, 'name' => 'Pick B']);
    $this->actingAs($this->admin);

    $page = staffPicks();
    expect(htmlQuery($page->html(), '//button[@*[name()="wire:click"]="create"][contains(@class, "shadow-glow-brand")]')->length)->toBe(1);

    $html = $page->call('edit', $pick->id)->html();

    expect(htmlQuery($html, '//*[@data-test="delete-staff-pick-button"][contains(@*[name()="x-on:click"], "$flux.modal(\'delete-staff-pick\').show()")]')->length)->toBe(1)
        ->and(htmlQuery($html, '//*[@data-modal="delete-staff-pick"]//*[@data-test="confirm-delete-staff-pick"][@*[name()="wire:click"]="delete"]')->length)->toBe(1)
        ->and(htmlQuery($html, '//*[@data-modal="staff-pick-editor"]//*[@data-modal="delete-staff-pick"]')->length)->toBe(0)
        ->and($html)->toContain('Delete Pick B?')->not->toContain('wire:confirm');
});
