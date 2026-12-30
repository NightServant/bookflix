<?php

use App\Models\ContentSource;
use App\Models\DuplicateCandidate;
use App\Models\ExternalReview;
use App\Models\Media;
use App\Models\MediaType;
use App\Models\Report;
use App\Models\Review;
use App\Models\Series;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Pest\Browser\Playwright\Playwright;

/*
 * No page scrolls sideways at any common width. Each page is visited once and the live window is resized through every width, so the page also
 * survives being resized. The data carries the strings that break layouts: a 64-character unbroken title, a 90-character URL as an alternate title,
 * a 50-character unbroken series name and a 60-character email (reader, reviewer, and a row of the admin Users list).
 * A failing page names every width it overflows at and the widest element sticking out. Collects every failure of a page, not just the first.
 */

const NHS_WIDTHS = [[320, 640], [375, 667], [414, 896], [768, 1024], [1024, 768], [1280, 800], [1440, 900]];

const NHS_LONG_TITLE = 'Supercalifragilisticexpialidocious_Unbreakable_Title_0123456789ab';

const NHS_LONG_SERIES = 'Unbroken_Series_Name_Without_Any_Spaces_At_All_12345';

// A select is as wide as its longest option, so the library's format filter needs a long type name every run, not only when a random one is.
const NHS_LONG_FORMAT = 'Collected edition omnibus with an unusually long format name';

/** In the page: how far the document is wider than the window, and the unclipped element that reaches furthest right (or left). */
const NHS_PROBE = '(() => {
    const width = document.documentElement.clientWidth;
    // Something is clipped when an ancestor clips it AND the clip reaches it: an absolutely positioned box is clipped only by an ancestor that holds its containing block.
    const contained = (el) => {
        const absolute = getComputedStyle(el).position === "absolute";

        for (let parent = el.parentElement; parent && parent !== document.body; parent = parent.parentElement) {
            const style = getComputedStyle(parent);

            if (style.position === "fixed") {
                return true;
            }

            if (/auto|scroll|hidden|clip/.test(style.overflowX) && (! absolute || (el.offsetParent !== null && parent.contains(el.offsetParent)))) {
                return true;
            }
        }

        return false;
    };
    const sticking = Array.from(document.querySelectorAll("body *"))
        .filter((el) => { const box = el.getBoundingClientRect(); const style = getComputedStyle(el); return box.width > 1 && style.position !== "fixed" && style.visibility !== "hidden" && (box.right > width + 0.5 || box.left < -0.5); })
        .sort((a, b) => b.getBoundingClientRect().right - a.getBoundingClientRect().right);
    // Prefer one nothing clips; when every one is inside a clipping box yet the page is still wider, name the clipped one that reaches furthest.
    const describe = (el) => el.tagName.toLowerCase() + "." + String(el.className).slice(0, 80) + " [" + (el.textContent || "").trim().replace(/\s+/g, " ").slice(0, 40) + "] right=" + Math.round(el.getBoundingClientRect().right) + (contained(el) ? " (clipped)" : "");
    const out = sticking.find((el) => ! contained(el)) || sticking[0];
    const others = sticking.filter((el) => el !== out).slice(0, 3).map(describe);

    // Text that runs past the box it sits in without widening the page (an overlap, not a scroll): the right edge of each visible text node against the content
    // edge of its nearest block-level ancestor (3px of slack for sub-pixel rounding and letter spacing). Skipped: text in a horizontally scrollable or clipping box, an ellipsis box, and screen-reader-only text.
    const spill = [];
    const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);

    for (let node = walker.nextNode(); node && spill.length < 4; node = walker.nextNode()) {
        if (! node.textContent.trim()) continue;

        let block = node.parentElement;

        // An inline box (a link, an inline-flex button) sizes itself to its text, so the box that limits the text is the nearest block-level ancestor.
        while (block && getComputedStyle(block).display.startsWith("inline")) {
            block = block.parentElement;
        }

        if (! block || node.parentElement.closest("svg")) continue;

        const style = getComputedStyle(block);
        const range = document.createRange();
        range.selectNodeContents(node);
        const text = range.getBoundingClientRect();

        if (text.width < 1 || style.visibility === "hidden" || style.position === "fixed") continue;

        let skip = false;

        // Only what sits between the text and its own box counts: a box that clips or scrolls its text, an ellipsis, a screen-reader-only span. A scrolling
        // region further out does not excuse text that runs past its own cell and over its neighbours.
        for (let el = node.parentElement; el; el = el.parentElement) {
            const s = getComputedStyle(el);

            if (/auto|scroll|hidden|clip/.test(s.overflowX) || s.textOverflow === "ellipsis" || s.position === "fixed" || (s.position === "absolute" && el.getBoundingClientRect().width <= 1)) {
                skip = true;
                break;
            }

            if (el === block) {
                break;
            }
        }

        const box = block.getBoundingClientRect();
        const edge = box.right - parseFloat(style.paddingRight) - parseFloat(style.borderRightWidth);

        if (! skip && text.right > edge + 3) {
            spill.push(block.tagName.toLowerCase() + "." + String(block.className).slice(0, 70) + " [" + node.textContent.trim().slice(0, 30) + "] text right=" + Math.round(text.right) + " box right=" + Math.round(edge));
        }
    }

    // A fixed or sticky bar never widens the document (it is out of the flow), so a control pushed off the screen there is invisible to scrollWidth: check the
    // visible boxes in a fixed or sticky context against the window edges. Hidden boxes (a closed drawer) and anything an inner scroller clips are ignored.
    const offscreen = [];
    const fixedRoot = (el) => {
        for (let node = el; node && node !== document.body; node = node.parentElement) {
            const position = getComputedStyle(node).position;

            if (position === "fixed" || position === "sticky") return node;

            if (node !== el && /auto|scroll|hidden|clip/.test(getComputedStyle(node).overflowX)) return null;
        }

        return null;
    };

    for (const el of document.querySelectorAll("body *")) {
        const box = el.getBoundingClientRect();
        const style = getComputedStyle(el);

        // (A box parked wholly off the left edge is a closed side drawer, e.g. the admin sidebar. The Flux toast region is an empty fixed box until a toast is shown, and Flux positions it itself.)
        if (offscreen.length >= 4 || el.closest("ui-toast-group, ui-toast") || box.width < 1 || style.display === "none" || style.visibility === "hidden" || (box.right <= window.innerWidth + 0.5 && box.left >= -0.5) || box.right <= 0.5 || ! fixedRoot(el)) continue;

        // A box a clipping ancestor inside the fixed root hides is not visible.
        let clipped = false;

        for (let node = el.parentElement; node && node !== fixedRoot(el).parentElement && node !== document.body; node = node.parentElement) {
            if (/auto|scroll|hidden|clip/.test(getComputedStyle(node).overflowX)) clipped = true;
        }

        if (! clipped) offscreen.push(el.tagName.toLowerCase() + "." + String(el.className).slice(0, 60) + " [" + (el.getAttribute("data-test") || (el.textContent || "").trim().replace(/\s+/g, " ").slice(0, 25)) + "] left=" + Math.round(box.left) + " right=" + Math.round(box.right));
    }

    return JSON.stringify({
        offscreen,
        spill,
        over: document.documentElement.scrollWidth - window.innerWidth,
        free: sticking.some((el) => ! contained(el)),
        el: out ? describe(out) + (others.length ? " | next: " + others.join(" | ") : "") : null,
    });
})()';

/**
 * The long strings, and the rows every page and admin list needs to show them.
 *
 * @return array{reader: User, story: Media, series: Series}
 */
function nhsSeed(): array
{
    $catalog = homeCatalog();
    $reader = User::factory()->create(['name' => 'Long Email Reader', 'email' => str_repeat('a', 48).'@example.com']);

    $story = Media::factory()->novel()->create([
        'title' => NHS_LONG_TITLE,
        'slug' => 'long-title-story',
        'alternative_titles' => ['https://example.com/'.str_repeat('a', 70)],
        'cover_url' => '/favicon.svg',
        'description' => 'A story with a long title.',
    ]);
    $story->refreshSearchText();

    $series = Series::factory()->create(['title' => NHS_LONG_SERIES, 'slug' => 'long-series-name']);
    $series->media()->attach($story, ['position' => 1]);
    $series->media()->attach($catalog->first(), ['position' => 2]);

    $review = Review::factory()->create(['media_id' => $story->id, 'user_id' => $reader->id]);
    Report::factory()->of($review)->create();
    Report::factory()->of(ExternalReview::factory()->create(['media_id' => $story->id]))->create();

    libraryEntry($reader, $story, 'reading', favorite: true);

    foreach ($catalog->take(5) as $item) {
        libraryEntry($reader, $item, 'reading');
    }

    libraryEntry($reader, Media::factory()->create(['media_type_id' => MediaType::factory()->create(['name' => NHS_LONG_FORMAT])->id]), 'reading');

    collectionOf($reader, [$story, $catalog->first()], ['name' => NHS_LONG_TITLE, 'slug' => 'long-collection']);
    collectionOf(User::factory()->admin()->create(), [$story], ['name' => 'Staff pick with the unbroken title', 'is_editorial' => true]);
    DuplicateCandidate::factory()->create(['media_id' => $story->id]);
    ContentSource::factory()->for($story)->publicDomain()->ready()->create();
    classified($story, '813', status: 'pending');
    User::factory()->count(3)->create();

    return ['reader' => $reader, 'story' => $story, 'series' => $series];
}

// The layout is what is measured here, not how fast a page loads: a page that is slow to open on a busy machine must not fail the run (the suite default is 10s).
beforeEach(fn () => Playwright::setTimeout(30_000));
afterEach(fn () => Playwright::setTimeout(10_000));

dataset('nhs pages', [
    'guest landing' => ['guest', '/'],
    'guest login' => ['guest', '/login'],
    'guest register' => ['guest', '/register'],
    'guest forgot password' => ['guest', '/forgot-password'],
    'guest privacy policy' => ['guest', '/privacy'],
    'guest terms' => ['guest', '/terms'],
    'guest reading apps' => ['guest', '/help/reading-apps'],
    'guest publish' => ['guest', '/publish'],

    'reader home' => ['reader', '/home'],
    'reader discover' => ['reader', '/discover'],
    'reader search' => ['reader', '/search?q=Supercalifragilisticexpialidocious'],
    'reader library' => ['reader', '/library'],
    'reader upload' => ['reader', '/library/upload'],
    'reader story' => ['reader', '/stories/long-title-story'],
    'reader series' => ['reader', '/series/long-series-name'],
    'reader explore' => ['reader', '/explore'],
    'reader explore shelf' => ['reader', '/explore/813'],
    'reader profile' => ['reader', '/profile'],
    'reader collections' => ['reader', '/collections'],
    'reader collection' => ['reader', '/collections/long-collection'],
    'reader history' => ['reader', '/history'],
    'reader assistant' => ['reader', '/assistant'],
    'reader settings' => ['reader', '/settings'],
    'reader settings, old privacy URL' => ['reader', '/settings/privacy'],

    'admin dashboard' => ['admin', '/admin'],
    'admin providers' => ['admin', '/admin/providers'],
    'admin media' => ['admin', '/admin/media'],
    'admin media edit' => ['admin', '/admin/media/long-title-story'],
    'admin duplicates' => ['admin', '/admin/duplicates'],
    'admin classifications' => ['admin', '/admin/classifications'],
    'admin staff picks' => ['admin', '/admin/staff-picks'],
    'admin content' => ['admin', '/admin/content'],
    'admin applications' => ['admin', '/admin/applications'],
    'admin licences' => ['admin', '/admin/licenses'],
    'admin models' => ['admin', '/admin/models'],
    'admin models compare' => ['admin', '/admin/models/compare'],
    'admin users' => ['admin', '/admin/users'],
    'admin reports' => ['admin', '/admin/reports'],
    'admin settings' => ['admin', '/admin/settings'],
]);

test('no page scrolls sideways', function (string $role, string $path) {
    Http::fake(['*/health' => Http::response(['status' => 'ok'])]);
    $seed = nhsSeed();

    if ($role === 'admin') {
        $this->actingAs(User::factory()->admin()->create());
        $path = str_replace('/admin/media/long-title-story', '/admin/media/'.$seed['story']->getRouteKey(), $path);
    } elseif ($role === 'reader') {
        $this->actingAs($seed['reader']);
    }

    [$width, $height] = NHS_WIDTHS[0];

    $page = visit($path, ['viewport' => ['width' => $width, 'height' => $height], 'reducedMotion' => 'reduce']);

    // Second piece of stall evidence (it recurred in CI at e7f5e1b and f9147f9): if the first load is still not done after 20 s (a normal one takes under
    // 10 s even on a slow runner), print where PHP is at that moment. The app is served in this same process, so a request stuck in a blocking call
    // (network, DNS, database) shows up in this trace; an idle event loop instead points at the browser. Printed at once (stderr), nothing else changes.
    $watchdog = function_exists('pcntl_alarm') && function_exists('pcntl_signal');

    if ($watchdog) {
        pcntl_async_signals(true);
        pcntl_signal(SIGALRM, function () use ($path, $width): void {
            fwrite(STDERR, PHP_EOL."[stall-trace {$path} at {$width}px, 20 s into the first load]".PHP_EOL.(new Exception)->getTraceAsString().PHP_EOL);
        });
        pcntl_alarm(20);
    }

    try {
        $page->wait(1.5);
    } catch (Throwable $stall) {
        // Evidence for a stalled first load. The one seen in CI was server-side after all (the search page's subject query took 17 s with stale table
        // statistics; fixed in SubjectLeg, see the Phase 2 ledger); this stays as a safety net.
        // It only adds to the failure message: nothing is retried, the timeout is untouched and the test still fails exactly as before.
        try {
            $evidence = (string) $page->script('JSON.stringify({ readyState: document.readyState, url: location.href, pending: performance.getEntriesByType("resource").filter((entry) => entry.responseEnd === 0).map((entry) => entry.name), slowest: performance.getEntriesByType("resource").sort((a, b) => b.duration - a.duration).slice(0, 5).map((entry) => entry.name.slice(-80) + " " + Math.round(entry.duration) + "ms") })');
        } catch (Throwable $unreachable) {
            $evidence = 'the page could not be read: '.$unreachable->getMessage();
        }

        throw new RuntimeException($stall->getMessage()." | stall evidence for {$path}: {$evidence}", 0, $stall);
    } finally {
        if ($watchdog) {
            pcntl_alarm(0);
            pcntl_signal(SIGALRM, SIG_DFL);
        }
    }

    $failures = [];

    foreach (NHS_WIDTHS as [$width, $height]) {
        $page->resize($width, $height)->wait(0.4);
        $probe = json_decode((string) $page->script(NHS_PROBE), true);

        if (($probe['over'] ?? 0) > 0 || ($probe['free'] ?? false) || ($probe['spill'] ?? []) !== [] || ($probe['offscreen'] ?? []) !== []) {
            $failures[] = "{$role} {$path} at {$width}: page is {$probe['over']}px too wide; widest element {$probe['el']}; text past its box: ".implode(' | ', $probe['spill'] ?? []).'; fixed or sticky past the window edge: '.implode(' | ', $probe['offscreen'] ?? []);
        }
    }

    expect($failures)->toBe([]);
})->with('nhs pages');
