<?php

use App\Models\Genre;
use App\Models\Media;
use App\Models\Series;
use App\Models\User;
use Database\Seeders\DeweySeeder;

/*
 * Links between the library's pages (Task 6.5): a story links to its series, its shelf and similar stories, and a series links to the
 * shelf of its first volume.
 */

test('a story page links to its series, its shelf and a similar story', function () {
    $media = fullMedia();
    $neighbour = Media::factory()->create(['title' => 'Desert Neighbour']);
    $neighbour->genres()->attach(Genre::query()->where('slug', 'science-fiction')->value('id'));

    $html = $this->actingAs(User::factory()->create())->get(route('stories.show', $media->slug))->assertOk()->getContent();

    foreach ([route('series.show', $media->series->first()->slug), route('explore.show', '813'), route('stories.show', $neighbour->slug)] as $href) {
        expect(htmlQuery($html, '//a[@href="'.$href.'"]')->length)->toBeGreaterThan(0, "no link to {$href}");
    }
});

test('a series page links to the shelf of its first volume', function () {
    $media = fullMedia();

    $html = $this->actingAs(User::factory()->create())->get(route('series.show', $media->series->first()->slug))->getContent();

    expect(htmlQuery($html, '//*[@data-test="series-shelf"]//a[@href="'.route('explore.show', '813').'"][normalize-space()="813 American Fiction"]')->length)->toBe(1);
});

test('a series whose first volume has no public class shows no shelf link', function () {
    $this->seed(DeweySeeder::class);
    $series = Series::factory()->create();
    $volume = classified(Media::factory()->create(), '813', status: 'rejected');
    $volume->series()->attach($series, ['position' => 1]);

    expect($this->actingAs(User::factory()->create())->get(route('series.show', $series->slug))->getContent())->not->toContain('Shelved in');
});

test('an empty series shows no shelf link', function () {
    $series = Series::factory()->create();

    expect($this->actingAs(User::factory()->create())->get(route('series.show', $series->slug))->assertOk()->getContent())->not->toContain('Shelved in');
});
