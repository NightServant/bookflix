<?php

use Illuminate\Support\Facades\Route;

/*
 * The analytics queue in a real browser (P6-R24): a view goes to Vercel without its query string and with a private path masked, and a same-site
 * referrer is cut down the same way before Vercel's script can read it. The script itself is Vercel's, so a stand-in is served in its place.
 */

beforeEach(function () {
    config(['bookflix.analytics.vercel' => true]);
    Route::get('/_vercel/insights/script.js', fn () => response('window.__vaLoaded = true;', 200, ['Content-Type' => 'text/javascript']));
    $this->send = "window.vaq.find(function (call) { return call[0] === 'beforeSend'; })[1]";
});

test('a view is sent without its query string, with a private path masked and a public one kept', function () {
    visit(route('legal.privacy'))
        ->wait(1)
        ->assertNoJavaScriptErrors()
        ->assertScript('window.__vaLoaded === true', true)
        ->assertScript("{$this->send}({ type: 'pageview', url: location.origin + '/assistant/01HZX5W8Q6?mode=talk#end' }).url === location.origin + '/assistant/[hidden]'", true)
        ->assertScript("{$this->send}({ type: 'pageview', url: location.origin + '/stories/dune?ref=share' }).url === location.origin + '/stories/dune'", true)
        ->assertScript("{$this->send}({ type: 'pageview', url: location.origin + '/collections' }).url === location.origin + '/collections'", true)
        ->assertScript("{$this->send}({ type: 'pageview', url: location.origin + '/reset-password/abc?email=a%40b.test' }).url === location.origin + '/reset-password/[hidden]'", true);
});

test('arriving from a reset link, the script sees the referrer without its token or email', function () {
    $page = visit(route('password.reset', ['token' => 'secret-token', 'email' => 'reader@example.test']))->wait(1);

    $page->script("window.location.href = '/privacy'");

    $page->wait(1)
        ->assertPathIs('/privacy')
        ->assertScript("document.referrer === location.origin + '/reset-password/[hidden]'", true)
        ->assertScript("document.referrer.indexOf('secret-token') === -1 && document.referrer.indexOf('example.test') === -1", true);
});
