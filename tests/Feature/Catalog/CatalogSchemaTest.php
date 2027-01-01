<?php

use App\Enums\CreatorRole;
use App\Enums\MediaFamily;
use App\Enums\ReadingMode;
use App\Models\Creator;
use App\Models\ExternalSource;
use App\Models\Media;
use App\Models\MediaExternalId;
use App\Models\MediaType;
use App\Models\Series;
use Database\Seeders\MediaTypeSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

test('media types are seeded with family and reading mode', function () {
    $this->seed(MediaTypeSeeder::class);

    expect(MediaType::count())->toBe(11)
        ->and(MediaType::firstWhere('slug', 'nonfiction')->family)->toBe(MediaFamily::Prose)
        ->and(MediaType::firstWhere('slug', 'manga')->family)->toBe(MediaFamily::SequentialArt)
        ->and(MediaType::firstWhere('slug', 'manga')->reading_mode)->toBe(ReadingMode::Paged)
        ->and(MediaType::firstWhere('slug', 'manhwa')->reading_mode)->toBe(ReadingMode::VerticalScroll)
        ->and(MediaType::firstWhere('slug', 'manhua')->reading_mode)->toBe(ReadingMode::VerticalScroll)
        ->and(MediaType::firstWhere('slug', 'webcomic')->reading_mode)->toBe(ReadingMode::VerticalScroll)
        ->and(MediaType::firstWhere('slug', 'visual-novel')->family)->toBe(MediaFamily::Interactive)
        ->and(MediaType::firstWhere('slug', 'novel')->reading_mode)->toBe(ReadingMode::Reflowable);
});

test('media relations and casts work', function () {
    $media = Media::factory()->manga()->hasAttached(Creator::factory(), ['role' => 'author', 'position' => 0])->create(['alternative_titles' => ['進撃の巨人']]);

    expect($media->alternative_titles)->toBe(['進撃の巨人'])
        ->and($media->creators->first()->pivot->role)->toBe(CreatorRole::Author)
        ->and($media->mediaType->slug)->toBe('manga');
});

test('media slugs are unique', function () {
    $a = Media::factory()->create(['title' => 'Berserk', 'slug' => null]);
    $b = Media::factory()->create(['title' => 'Berserk', 'slug' => null]);

    expect($a->slug)->not->toBe($b->slug);
});

test('a taken slug gets the year, then the first free number, in one query each', function () {
    Media::factory()->create(['title' => 'Berserk', 'slug' => 'berserk']);
    Media::factory()->create(['title' => 'Berserk', 'slug' => 'berserk-1989']);
    Media::factory()->create(['title' => 'Berserk', 'slug' => 'berserk-1989-2'])->delete();
    Media::factory()->create(['title' => 'Berserk Deluxe', 'slug' => 'berserk-deluxe']);
    Media::factory()->create(['title' => '源氏物語', 'slug' => 'untitled']);
    Media::factory()->create(['title' => '紅樓夢', 'slug' => 'untitled-2']);

    DB::flushQueryLog();
    DB::enableQueryLog();

    expect(Media::uniqueSlug('Berserk', 1989))->toBe('berserk-1989-3')
        ->and(Media::uniqueSlug('Berserk'))->toBe('berserk-2')
        ->and(Media::uniqueSlug('三國演義'))->toBe('untitled-3')
        ->and(Media::uniqueSlug('Vagabond', 1998))->toBe('vagabond')
        ->and(DB::getQueryLog())->toHaveCount(4);
});

test('a series position can be fractional', function () {
    $series = Series::factory()->create();
    $m = Media::factory()->create();
    $series->media()->attach($m, ['position' => 1.5]);

    expect((float) $series->media()->first()->pivot->position)->toBe(1.5);
});

test('external id pair is unique per source', function () {
    $source = ExternalSource::factory()->create();
    MediaExternalId::factory()->create(['external_source_id' => $source->id, 'external_id' => 'X1']);

    expect(fn () => MediaExternalId::factory()->create(['external_source_id' => $source->id, 'external_id' => 'X1']))
        ->toThrow(QueryException::class);
});
