<?php

use App\Enums\DuplicateStatus;
use App\Models\Creator;
use App\Models\DuplicateCandidate;
use App\Models\Media;
use App\Models\MediaExternalId;
use App\Models\User;
use Livewire\Livewire;

test('pending candidates show side by side with their score', function () {
    $candidate = DuplicateCandidate::factory()->create(['score' => 0.82]);
    $candidate->media->creators()->attach(Creator::factory()->create(['name' => 'Naoki Urasawa']), ['role' => 'author', 'position' => 0]);
    DuplicateCandidate::factory()->create(['status' => DuplicateStatus::Dismissed, 'media_id' => Media::factory()->create(['title' => 'Hidden Pair'])]);
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::admin.duplicates.index')
        ->assertSee($candidate->media->title)->assertSee($candidate->duplicateMedia->title)
        ->assertSee('82% similar')->assertSee('Naoki Urasawa')->assertDontSee('Hidden Pair');
});

test('a pair matched by an alternative title shows the alternative titles', function () {
    DuplicateCandidate::factory()->create([
        'media_id' => Media::factory()->create(['title' => 'The Apothecary Diaries', 'alternative_titles' => ['Kusuriya no Hitorigoto', 'Les carnets de l\'apothicaire']]),
        'duplicate_media_id' => Media::factory()->create(['title' => 'Kusuriya no Hitorigoto']),
    ]);
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::admin.duplicates.index')->assertSee('Also known as Kusuriya no Hitorigoto · Les carnets de l&#039;apothicaire', false);
});

test('merging a duplicate candidate moves ids and the loser slug resolves to the winner', function () {
    [$winner, $loser] = Media::factory()->count(2)->create();
    $loser->externalIds()->save(MediaExternalId::factory()->make());
    $candidate = DuplicateCandidate::factory()->create(['media_id' => $winner->id, 'duplicate_media_id' => $loser->id, 'score' => 0.82]);
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test('pages::admin.duplicates.index')->call('merge', $candidate->id);

    expect($winner->externalIds()->count())->toBe(1)
        ->and($candidate->fresh()->status)->toBe(DuplicateStatus::Merged)
        ->and($candidate->fresh()->resolved_by)->toBe($admin->id)
        ->and($loser->fresh()->trashed())->toBeTrue()
        ->and(Media::resolveSlug($loser->slug)?->is($winner))->toBeTrue();
});

test('the admin picks which side wins', function () {
    $candidate = DuplicateCandidate::factory()->create();
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::admin.duplicates.index')->call('merge', $candidate->id, $candidate->duplicate_media_id);

    $first = Media::withTrashed()->find($candidate->media_id);

    expect($first->trashed())->toBeTrue()
        ->and($first->merged_into_id)->toBe($candidate->duplicate_media_id)
        ->and(Media::find($candidate->duplicate_media_id))->not->toBeNull();
});

test('a winner outside the pair is rejected', function () {
    $candidate = DuplicateCandidate::factory()->create();
    $outsider = Media::factory()->create();
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::admin.duplicates.index')->call('merge', $candidate->id, $outsider->id)->assertStatus(422);

    expect($candidate->fresh()->status)->toBe(DuplicateStatus::Pending)->and(Media::count())->toBe(3);
});

test('a resolved candidate or one with a removed record cannot be merged', function () {
    $resolved = DuplicateCandidate::factory()->create(['status' => DuplicateStatus::Dismissed]);
    $removed = DuplicateCandidate::factory()->create();
    $removed->media->delete();
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::admin.duplicates.index')->call('merge', $resolved->id)->assertNotFound();
    Livewire::test('pages::admin.duplicates.index')->call('merge', $removed->id)->assertNotFound();
});

test('dismissing a candidate keeps both records', function () {
    $c = DuplicateCandidate::factory()->create();
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test('pages::admin.duplicates.index')->call('dismiss', $c->id);

    expect($c->fresh()->status)->toBe(DuplicateStatus::Dismissed)->and($c->fresh()->resolved_by)->toBe($admin->id)->and(Media::count())->toBe(2);
});

test('duplicate actions re-authorize on every call', function () {
    $c = DuplicateCandidate::factory()->create();
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);
    $merge = Livewire::test('pages::admin.duplicates.index');
    $dismiss = Livewire::test('pages::admin.duplicates.index');

    $admin->forceFill(['is_admin' => false])->save();

    $merge->call('merge', $c->id)->assertForbidden();
    $dismiss->call('dismiss', $c->id)->assertForbidden();

    expect($c->fresh()->status)->toBe(DuplicateStatus::Pending)->and(Media::withTrashed()->count())->toBe(2);
});

test('a merged away slug answers 301 to the winner and unknown slugs 404', function () {
    $candidate = DuplicateCandidate::factory()->create();
    [$winner, $loser] = [$candidate->media, $candidate->duplicateMedia];
    $this->actingAs(User::factory()->admin()->create());
    Livewire::test('pages::admin.duplicates.index')->call('merge', $candidate->id);

    $this->actingAs(User::factory()->create());
    $this->get(route('stories.show', $loser->slug))
        ->assertStatus(301)
        ->assertRedirect(route('stories.show', $winner->slug));
    $this->get(route('stories.show', 'no-such-story'))->assertNotFound();
});

test('every row button names the records it acts on, each cell names its column, and the compare panel is named by its heading', function () {
    $candidate = DuplicateCandidate::factory()->create([
        'media_id' => Media::factory()->create(['title' => 'Othello']),
        'duplicate_media_id' => Media::factory()->create(['title' => 'Othello Deluxe']),
    ]);
    $this->actingAs(User::factory()->admin()->create());

    $page = Livewire::test('pages::admin.duplicates.index');

    expect($page->html())
        ->toContain('aria-label="Keep the first record, Othello"')
        ->toContain('aria-label="Keep the second record, Othello Deluxe"')
        ->toContain('aria-label="Othello and Othello Deluxe are not duplicates"')
        ->toContain('aria-label="Compare Othello with Othello Deluxe"')
        ->toContain('data-label="Similarity"')
        ->toContain('data-label="First record"')
        ->toContain('data-label="Second record"');

    expect($page->call('compare', $candidate->id)->html())->toContain('role="group" aria-labelledby="compare-title"')->toContain('id="compare-title"');
});

test('waiting pairs show ten a page with the count of all of them', function () {
    DuplicateCandidate::factory()->count(12)->create();
    $this->actingAs(User::factory()->admin()->create());

    $page = Livewire::test('pages::admin.duplicates.index');

    expect($page->instance()->candidates)->toHaveCount(10)
        ->and($page->instance()->candidates->total())->toBe(12);
    $page->assertSee('Showing 1–10 of 12 pairs');
});

test('the status tabs, the band and the search narrow the pairs together', function () {
    DuplicateCandidate::factory()->create(['score' => 0.97, 'media_id' => Media::factory()->create(['title' => 'Monster Perfect'])]);
    DuplicateCandidate::factory()->create(['score' => 0.80, 'duplicate_media_id' => Media::factory()->create(['title' => 'Monster Kanzenban'])]);
    DuplicateCandidate::factory()->create(['score' => 0.99, 'media_id' => Media::factory()->create(['title' => 'Pluto'])]);
    DuplicateCandidate::factory()->create(['status' => DuplicateStatus::Merged, 'media_id' => Media::factory()->create(['title' => 'Merged Monster'])]);
    $this->actingAs(User::factory()->admin()->create());

    expect(Livewire::withQueryParams(['q' => 'monster'])->test('pages::admin.duplicates.index')->instance()->candidates->total())->toBe(2)
        ->and(Livewire::withQueryParams(['q' => 'monster', 'band' => 'high'])->test('pages::admin.duplicates.index')->instance()->candidates->total())->toBe(1)
        ->and(Livewire::withQueryParams(['band' => 'low'])->test('pages::admin.duplicates.index')->instance()->candidates->total())->toBe(1)
        ->and(Livewire::withQueryParams(['status' => 'merged'])->test('pages::admin.duplicates.index')->instance()->candidates->pluck('media.title')->all())->toBe(['Merged Monster'])
        ->and(Livewire::withQueryParams(['status' => 'nonsense'])->test('pages::admin.duplicates.index')->instance()->candidates->total())->toBe(3);
});

test('a merged pair lists both records, the removed one included, with no actions', function () {
    $candidate = DuplicateCandidate::factory()->create();
    [$kept, $removed] = [$candidate->media->title, $candidate->duplicateMedia->title];
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::admin.duplicates.index')->call('merge', $candidate->id);

    Livewire::withQueryParams(['status' => 'merged'])->test('pages::admin.duplicates.index')
        ->assertSee($kept)->assertSee($removed)
        ->assertSee('Merged')->assertDontSee('Keep first');
});

test('the figures count what waits, since when, and what was settled', function () {
    DuplicateCandidate::factory()->count(12)->create(['created_at' => now()->subWeeks(3)]);
    DuplicateCandidate::factory()->count(2)->create(['status' => DuplicateStatus::Merged, 'updated_at' => now()->subDays(2)]);
    DuplicateCandidate::factory()->create(['status' => DuplicateStatus::Merged, 'updated_at' => now()->subDays(60)]);
    DuplicateCandidate::factory()->create(['status' => DuplicateStatus::Dismissed]);
    $this->actingAs(User::factory()->admin()->create());

    $html = Livewire::test('pages::admin.duplicates.index')->html();
    $card = fn (string $title) => '//*[@data-test="stat-card"][p[1][normalize-space()="'.$title.'"]]';

    expect(htmlQuery($html, $card('Pairs waiting').'/p[2][normalize-space()="12"]')->length)->toBe(1)
        ->and(htmlQuery($html, $card('Pairs waiting').'/p[3][normalize-space()="oldest waiting 3 weeks"]')->length)->toBe(1)
        ->and(htmlQuery($html, $card('Merged').'/p[2][normalize-space()="3"]')->length)->toBe(1)
        ->and(htmlQuery($html, $card('Merged').'/p[3][normalize-space()="2 in the last 30 days"]')->length)->toBe(1)
        ->and(htmlQuery($html, $card('Not duplicates').'/p[2][normalize-space()="1"]')->length)->toBe(1);
});

test('the chart has a Found and a Resolved series of 30 days', function () {
    DuplicateCandidate::factory()->count(2)->create();
    DuplicateCandidate::factory()->create(['status' => DuplicateStatus::Dismissed]);
    $this->actingAs(User::factory()->admin()->create());

    $chart = Livewire::test('pages::admin.duplicates.index')->instance()->chart;

    expect(array_column($chart['datasets'], 'label'))->toBe(['Found', 'Resolved'])
        ->and(array_sum($chart['datasets'][0]['data']))->toBe(3)
        ->and(array_sum($chart['datasets'][1]['data']))->toBe(1)
        ->and($chart['labels'])->toHaveCount(30);
});

test('each keep button opens its own dialog whose confirm merges that pair into that side', function () {
    $candidate = DuplicateCandidate::factory()->create();
    $this->actingAs(User::factory()->admin()->create());

    $html = Livewire::test('pages::admin.duplicates.index')->html();

    expect(htmlQuery($html, '//*[@data-test="confirm-merge-first-'.$candidate->id.'"][@*[name()="wire:click"]="merge('.$candidate->id.', '.$candidate->media_id.')"]')->length)->toBe(1)
        ->and(htmlQuery($html, '//*[@data-test="confirm-merge-second-'.$candidate->id.'"][@*[name()="wire:click"]="merge('.$candidate->id.', '.$candidate->duplicate_media_id.')"]')->length)->toBe(1)
        ->and($html)->not->toContain('wire:confirm');
});

test('the sort is by similarity or by when the pair was found, and nothing else', function () {
    $old = DuplicateCandidate::factory()->create(['score' => 0.99, 'created_at' => now()->subDays(5)]);
    $new = DuplicateCandidate::factory()->create(['score' => 0.80, 'created_at' => now()]);
    $this->actingAs(User::factory()->admin()->create());

    expect(Livewire::test('pages::admin.duplicates.index')->instance()->candidates->pluck('id')->all())->toBe([$old->id, $new->id])
        ->and(Livewire::withQueryParams(['sort' => '-created_at'])->test('pages::admin.duplicates.index')->instance()->candidates->pluck('id')->all())->toBe([$new->id, $old->id])
        ->and(Livewire::withQueryParams(['sort' => 'resolved_by'])->test('pages::admin.duplicates.index')->assertSet('sort', '')->instance()->candidates->pluck('id')->all())->toBe([$old->id, $new->id]);
});
