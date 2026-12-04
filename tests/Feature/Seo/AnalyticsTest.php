<?php

use App\Models\User;
use Illuminate\Support\Facades\Http;

/*
 * Vercel Web Analytics (P6-R24): loaded from this site's own domain on reader and guest pages while it is on (by itself on Vercel), never on
 * admin pages, with the inline queue under this request's CSP nonce and the paths that carry a code masked before a view is sent.
 */

beforeEach(function () {
    Http::fake(['*' => Http::response(['status' => 'ok'])]);
});

/** @return array{inline: ?string, nonce: ?string, src: list<string>} */
function analyticsTags(string $html): array
{
    preg_match('#<script nonce="([^"]*)" data-navigate-once data-analytics>(.*?)</script>#s', $html, $inline);
    preg_match_all('#<script defer src="([^"]*)" data-navigate-once></script>#', $html, $sources);

    return ['inline' => $inline[2] ?? null, 'nonce' => $inline[1] ?? null, 'src' => $sources[1]];
}

test('analytics is off unless Vercel or VERCEL_ANALYTICS turns it on', function () {
    expect(config('bookflix.analytics.vercel'))->toBeFalse();

    $html = $this->get(route('landing'))->assertOk()->getContent();

    expect(analyticsTags($html)['inline'])->toBeNull()
        ->and($html)->not->toContain('/_vercel/insights/script.js');
});

test('while it is on, guest and reader pages load the script from our own domain with the queue under this request\'s nonce', function () {
    config(['bookflix.analytics.vercel' => true]);

    foreach ([[null, 'landing'], [null, 'legal.privacy'], [User::factory()->create(), 'settings.edit']] as [$viewer, $route]) {
        $viewer && $this->actingAs($viewer);
        $response = $this->get(route($route))->assertOk();
        preg_match("/script-src [^;]*'nonce-([^']+)'/", (string) $response->headers->get('Content-Security-Policy'), $csp);
        $tags = analyticsTags($response->getContent());

        expect($tags['nonce'])->toBe($csp[1])
            ->and($tags['src'])->toBe(['/_vercel/insights/script.js'])
            ->and($tags['inline'])->toContain("window.va('beforeSend'")
            ->and($tags['inline'])->toContain(json_encode(config('bookflix.analytics.masked_paths')))
            ->and($tags['inline'])->toContain("Object.defineProperty(document, 'referrer'");
    }
});

test('the script path follows VERCEL_ANALYTICS_SCRIPT for a project with its own path', function () {
    config(['bookflix.analytics.vercel' => true, 'bookflix.analytics.script' => '/a1b2c3/script.js']);

    expect(analyticsTags($this->get(route('landing'))->getContent())['src'])->toBe(['/a1b2c3/script.js']);
});

test('admin pages never load it', function () {
    config(['bookflix.analytics.vercel' => true]);

    $html = $this->actingAs(User::factory()->admin()->create())->get(route('admin.index'))->assertOk()->getContent();

    expect(analyticsTags($html)['inline'])->toBeNull()
        ->and($html)->not->toContain('/_vercel/insights/script.js');
});

test('every path that carries a private code is masked', function () {
    $masked = config('bookflix.analytics.masked_paths');

    foreach ([route('assistant.show', '01HZX5W8Q6V3T2K9M4N7P1R0SB'), route('password.reset', ['token' => 'secret']), route('exports.download', ['user' => 1, 'file' => 'x.zip'])] as $url) {
        $path = (string) parse_url($url, PHP_URL_PATH);

        expect(collect($masked)->contains(fn (string $prefix): bool => str_starts_with($path, $prefix)))->toBeTrue();
    }

    expect($masked)->toContain('/collections/', '/email/verify/');
});
