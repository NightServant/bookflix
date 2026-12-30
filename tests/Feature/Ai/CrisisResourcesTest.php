<?php

use App\Ai\Safety\CrisisResources;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

test('the list is complete, from https pages, and reviewed', function () {
    $resources = config('bookflix.crisis_resources');

    expect($resources)->toHaveKey('default')->and($resources['default'])->not->toBeEmpty()
        ->and(Carbon::parse(config('bookflix.crisis_resources_reviewed_at'))->lte(now()))->toBeTrue();

    foreach ($resources as $region => $entries) {
        expect($region)->toMatch('/^(?:[A-Z]{2}|default)$/')->and($entries)->not->toBeEmpty();

        foreach ($entries as $entry) {
            expect($entry)->toHaveKeys(['name', 'contact', 'url'])
                ->and(trim($entry['name']))->not->toBe('')
                ->and(trim($entry['contact']))->not->toBe('')
                ->and($entry['url'])->toStartWith('https://');
        }
    }
});

test('the region comes from the browser language, else default', function (?string $header, string $expected) {
    config(['bookflix.crisis_resources' => [
        'US' => [['name' => 'a', 'contact' => 'b', 'url' => 'https://a.test']],
        'AU' => [['name' => 'c', 'contact' => 'd', 'url' => 'https://c.test']],
        'default' => [['name' => 'e', 'contact' => 'f', 'url' => 'https://e.test']],
    ]]);
    // Request::create sends "en-us,en;q=0.5" unless told otherwise, so "no header" removes it.
    $request = Request::create('/', 'POST', server: $header === null ? [] : ['HTTP_ACCEPT_LANGUAGE' => $header]);
    if ($header === null) {
        $request->headers->remove('Accept-Language');
    }

    expect(CrisisResources::regionFor($request))->toBe($expected);
})->with([
    'australian' => ['en-AU,en;q=0.9', 'AU'],
    'lower-case region' => ['en-us', 'US'],
    'region on a later tag' => ['fr,en-AU;q=0.8', 'AU'],
    'script and region' => ['zh-Hant-AU', 'AU'],
    'no region in the tag' => ['fr,en;q=0.5', 'default'],
    'a region with no entry' => ['pt-BR', 'default'],
    'garbage' => ['<script>', 'default'],
    'no header' => [null, 'default'],
]);

test('a region lists its own entries first, then the directory, without duplicates', function () {
    config(['bookflix.crisis_resources' => [
        'GB' => [['name' => 'a', 'contact' => 'b', 'url' => 'https://a.test'], ['name' => 'e', 'contact' => 'f', 'url' => 'https://e.test']],
        'default' => [['name' => 'e', 'contact' => 'f', 'url' => 'https://e.test']],
    ]]);

    expect(array_column(CrisisResources::for('GB'), 'name'))->toBe(['a', 'e'])
        ->and(array_column(CrisisResources::for('default'), 'name'))->toBe(['e'])
        ->and(array_column(CrisisResources::for('ZZ'), 'name'))->toBe(['e']);
});

test('the reply names the region first, the directory last, and is short', function () {
    $reply = CrisisResources::reply('US');
    $us = config('bookflix.crisis_resources.US')[0];
    $directory = config('bookflix.crisis_resources.default')[0];

    expect($reply)->toContain($us['name'])->toContain($us['contact'])->toContain($us['url'])->toContain($directory['url'])
        ->and(strpos($reply, $us['name']))->toBeLessThan(strpos($reply, $directory['name']))
        ->and($reply)->toContain('emergency number')->toContain('book assistant')
        ->and(mb_strlen($reply))->toBeLessThan(900);
});

test('the saved country comes before the browser\'s languages, and one with no entry of its own gets the directory, not another country\'s numbers', function (?string $country, string $expected) {
    $user = User::factory()->create();
    $user->profile()->updateOrCreate([], ['country' => $country]);
    $request = Request::create('/', server: ['HTTP_ACCEPT_LANGUAGE' => 'en-US,en;q=0.9']);
    $request->setUserResolver(fn () => $user->fresh());

    expect(CrisisResources::regionFor($request))->toBe($expected);
})->with([
    'an entry of its own' => ['GB', 'GB'],
    'no entry' => ['FR', 'default'],
    'not set' => [null, 'US'],
]);
