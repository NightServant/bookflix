<?php

use App\Enums\CoverPolicy;
use App\Models\ExternalSource;
use App\Models\Media;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/*
 * Cover images (Task 6.6, D2-10): a cover that stands alone says whose cover it is; one whose title sits in the same link stays silent; every
 * image in the views has an alt; and a cover we serve ourselves comes with a srcset of WebP widths.
 */

test('a cover standing alone reads "Cover of {title} by {author}"; without creators loaded it reads "Cover of {title}"', function () {
    $media = fullMedia()->load('creators');
    $bare = Media::query()->find($media->id);

    DB::enableQueryLog();
    $alt = $bare->coverAlt();

    expect($media->coverAlt())->toBe('Cover of Dune by Frank Herbert')
        ->and($alt)->toBe('Cover of Dune')
        ->and(DB::getQueryLog())->toBe([]);
});

test('the story page book carries that alt text', function () {
    $media = fullMedia();
    $media->update(['cover_url' => '/favicon.svg']);

    $html = $this->actingAs(User::factory()->create())->get(route('stories.show', $media->slug))->getContent();

    expect(htmlQuery($html, '//img[@x-ref="cover"][@alt="Cover of Dune by Frank Herbert"]')->length)->toBe(1);
});

test('a cover tile keeps alt empty because its title is in the same link', function () {
    $html = renderedComponent('<x-cover-tile :media="$m" />', ['m' => Media::factory()->create(['cover_url' => '/favicon.svg', 'title' => 'Dune'])]);

    expect(htmlQuery($html, '//a[contains(., "Dune")]//img[@alt=""]')->length)->toBe(1);
});

test('no image anywhere in the views lacks an alt attribute', function () {
    // Blade echoes and PHP arrows hold ">" ("$media->title", "=>"), which would end a tag early, so they are blanked out first.
    $markup = fn (string $view): string => str_replace(['->', '=>', '>='], '__', (string) preg_replace('/\{\{.*?\}\}|\{!!.*?!!\}/s', 'x', $view));

    $missing = collect(File::allFiles(resource_path('views')))
        ->filter(fn ($file) => preg_match('/<img\b(?![^>]*\balt=)[^>]*>/s', $markup($file->getContents())) === 1)
        ->map->getRelativePathname()
        ->values()
        ->all();

    expect($missing)->toBe([]);
});

test('the cover tile gives a proxied cover srcset and sizes, and keeps width, height and lazy loading', function () {
    ExternalSource::factory()->create(['key' => 'mangadex', 'cover_policy' => CoverPolicy::Cache]);
    $media = Media::factory()->create(['cover_url' => 'https://uploads.mangadex.org/covers/a/b.jpg.512.jpg', 'title' => 'Proxied']);

    $html = renderedComponent('<x-cover-tile :media="$m" />', ['m' => $media->fresh()]);

    expect(htmlQuery($html, '//img[contains(@srcset, "160w")][contains(@srcset, "320w")][contains(@srcset, "480w")][@sizes="(min-width: 640px) 160px, 144px"][@width="160"][@height="240"][@loading="lazy"]')->length)->toBe(1);
});

test('a hotlinked cover tile has no srcset', function () {
    $html = renderedComponent('<x-cover-tile :media="$m" />', ['m' => Media::factory()->create(['cover_url' => 'https://s4.anilist.co/file/cover.png'])]);

    expect(htmlQuery($html, '//img[@srcset]')->length)->toBe(0)
        ->and(htmlQuery($html, '//img[@src="https://s4.anilist.co/file/cover.png"]')->length)->toBe(1);
});
