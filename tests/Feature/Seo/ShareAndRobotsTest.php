<?php

/*
 * Share card, web manifest and robots (Task 6.2): every page shares as the site card, the manifest's icons exist at their sizes, and robots
 * keeps crawlers out of private and sign-in paths while leaving public pages (the landing, legal and story pages) open.
 */

test('the head carries Open Graph and Twitter card tags with the site image', function () {
    $html = $this->get(route('login'))->getContent();

    expect($html)->toContain('<meta property="og:image" content="'.asset('og-image.png').'">')
        ->toContain('<meta property="og:image:width" content="1200">')->toContain('<meta property="og:image:height" content="630">')
        ->toContain('<meta property="og:url" content="'.route('login').'">')
        ->toContain('<meta name="twitter:card" content="summary_large_image">')
        ->toContain('<meta name="twitter:title" content="Log in | Bookflix">')
        ->toContain('<meta name="twitter:image" content="'.asset('og-image.png').'">')
        ->toContain('<meta property="og:site_name" content="Bookflix">')
        ->toContain('<link rel="manifest" href="/site.webmanifest">')
        ->toContain('<meta name="theme-color" content="#000000">');
});

test('og-image.png is 1200 by 630 and its source uses only token colours', function () {
    [$width, $height] = getimagesize(public_path('og-image.png'));

    expect("{$width}x{$height}")->toBe('1200x630')
        ->and(filesize(public_path('og-image.png')))->toBeLessThan(300_000);

    preg_match_all('/#[0-9a-fA-F]{6}\b/', file_get_contents(resource_path('images/og-image.svg')), $found);
    expect(array_values(array_diff(array_map('strtolower', array_unique($found[0])), ['#000000', '#e50914', '#ffffff', '#b3b3b3', '#414141'])))->toBe([]);
});

test('the manifest names the app and every icon it lists exists at its size', function () {
    $manifest = json_decode(file_get_contents(public_path('site.webmanifest')), true, flags: JSON_THROW_ON_ERROR);

    expect($manifest)->toMatchArray(['name' => 'Bookflix', 'short_name' => 'Bookflix', 'start_url' => '/', 'display' => 'standalone', 'background_color' => '#000000', 'theme_color' => '#000000'])
        ->and($manifest['icons'])->not->toBeEmpty();

    foreach ($manifest['icons'] as $icon) {
        $path = public_path(ltrim($icon['src'], '/'));
        expect($path)->toBeFile();

        if ($icon['type'] === 'image/png') {
            expect(implode('x', array_slice(getimagesize($path), 0, 2)))->toBe($icon['sizes']);
        }
    }
});

test('robots.txt blocks private and auth paths the reader (guests may read, P7-R13; the story page is the one to index) and the internal harvest API (Task 8.7), names no sitemap, and leaves public pages open', function () {
    $lines = array_map('trim', file(public_path('robots.txt'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));

    expect($lines)->toBe(['User-agent: *', 'Disallow: /admin', 'Disallow: /settings', 'Disallow: /library', 'Disallow: /login', 'Disallow: /register', 'Disallow: /forgot-password', 'Disallow: /reset-password', 'Disallow: /two-factor-challenge', 'Disallow: /user/', 'Disallow: /email/', 'Disallow: /passkeys/', 'Disallow: /livewire', 'Disallow: /read/', 'Disallow: /reader/', 'Disallow: /internal/']);

    foreach (['/', '/privacy', '/terms', '/help/reading-apps', '/stories/dune'] as $public) {
        expect(collect($lines)->contains(fn (string $line) => str_starts_with($line, 'Disallow: ') && str_starts_with($public, substr($line, 10)) && substr($line, 10) !== ''))->toBeFalse("{$public} is blocked");
    }
});
