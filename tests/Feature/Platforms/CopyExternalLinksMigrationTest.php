<?php

use App\Models\ContentSource;
use App\Models\Media;
use App\Models\PlatformLink;
use App\Platforms\CopyExternalLinks;

test('verified external_link rows on a platform host are copied, never moved or deleted', function () {
    config(['bookflix.platforms.tapas.url_patterns' => ['tapas.io']]);
    $media = Media::factory()->create();
    ContentSource::factory()->for($media)->licensed()->externalLink()->verified()->create(['url' => 'https://tapas.io/series/example']);
    ContentSource::factory()->for($media)->licensed()->externalLink()->verified()->create(['url' => 'https://publisher.example.com/book']);

    expect(app(CopyExternalLinks::class)->run())->toBe(1);

    $this->assertDatabaseHas('platform_links', ['media_id' => $media->id, 'platform' => 'tapas', 'series_url' => 'https://tapas.io/series/example']);
    expect(ContentSource::count())->toBe(2)
        ->and(PlatformLink::count())->toBe(1)
        ->and(app(CopyExternalLinks::class)->run())->toBe(0);
});

test('an unverified row, an http one and a stored file are left alone, and the first of two rows on one platform wins', function () {
    config(['bookflix.platforms.tapas.url_patterns' => ['tapas.io']]);
    $media = Media::factory()->create();
    ContentSource::factory()->for($media)->licensed()->externalLink()->create(['url' => 'https://tapas.io/series/unverified']);
    ContentSource::factory()->for($media)->licensed()->externalLink()->verified()->create(['url' => 'http://tapas.io/series/plain']);
    ContentSource::factory()->for($media)->publicDomain()->verified()->create(['url' => 'https://tapas.io/series/file']);

    expect(app(CopyExternalLinks::class)->run())->toBe(0);

    ContentSource::factory()->for($media)->licensed()->externalLink()->verified()->create(['url' => 'https://tapas.io/series/first']);
    ContentSource::factory()->for($media)->licensed()->externalLink()->verified()->create(['url' => 'https://tapas.io/series/second']);

    expect(app(CopyExternalLinks::class)->run())->toBe(1)
        ->and(PlatformLink::sole()->series_url)->toBe('https://tapas.io/series/first');
});
