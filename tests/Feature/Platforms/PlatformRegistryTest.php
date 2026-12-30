<?php

use App\Platforms\PlatformRegistry;

test('the registry lists exactly the thirteen platforms, none confirmed, each with url patterns', function () {
    $all = app(PlatformRegistry::class)->all();

    expect(array_keys($all))->toBe(['webtoon', 'tapas', 'tappytoon', 'lezhin', 'manta', 'manga-plus', 'shonen-jump', 'k-manga', 'comikey', 'globalcomix', 'marvel-unlimited', 'dc-universe-infinite', 'kindle-comixology']);

    foreach ($all as $platform) {
        expect($platform['confirmed'])->toBeFalse()
            ->and($platform['url_patterns'])->not->toBeEmpty()
            ->and($platform['name'])->not->toBe('')
            ->and($platform['feed_url_template'])->toBeNull();
    }

    expect(app(PlatformRegistry::class)->confirmed())->toBe([]);
});

test('matches() accepts an https url on a listed host and nothing else', function (string $key, string $url, bool $matches) {
    config(['bookflix.platforms.webtoon.url_patterns' => ['webtoons.com']]);

    expect(app(PlatformRegistry::class)->matches($key, $url))->toBe($matches);
})->with([
    'a subdomain of a listed host' => ['webtoon', 'https://www.webtoons.com/en/x/y/list?title_no=1', true],
    'the listed host itself, in capitals' => ['webtoon', 'https://WEBTOONS.com/x', true],
    'plain http' => ['webtoon', 'http://www.webtoons.com/en/x', false],
    'a listed host as the start of another' => ['webtoon', 'https://webtoons.com.evil.example/x', false],
    'a listed host as the end of a longer name' => ['webtoon', 'https://notwebtoons.com/x', false],
    'a listed host in the user part' => ['webtoon', 'https://webtoons.com@evil.example/x', false],
    'a script' => ['webtoon', 'javascript:alert(1)', false],
    'no host' => ['webtoon', 'https:///x', false],
    'an unknown platform' => ['nope', 'https://webtoons.com/x', false],
]);

test('find, name and isConfirmed read one platform, and an unknown key is nothing', function () {
    $registry = app(PlatformRegistry::class);

    expect($registry->find('tapas')['name'])->toBe('Tapas')
        ->and($registry->name('kindle-comixology'))->toBe('Kindle / comiXology')
        ->and($registry->isConfirmed('tapas'))->toBeFalse()
        ->and($registry->find('nope'))->toBeNull()
        ->and($registry->name('nope'))->toBeNull()
        ->and($registry->isConfirmed('nope'))->toBeFalse();

    config(['bookflix.platforms.tapas.confirmed' => true]);

    expect($registry->isConfirmed('tapas'))->toBeTrue()
        ->and(array_keys($registry->confirmed()))->toBe(['tapas']);
});
