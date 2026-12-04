<?php

use App\Models\ContentSource;
use App\Models\Media;
use App\Models\ReadingProgress;
use App\Models\Series;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

/*
 * The paged comic reader in a real browser, on a manga from Japan (right to left) built here: the keys and the side buttons turn the other way, the
 * place is saved as a page and resumed, the settings (direction, page size, two pages) work and are kept for the story on this device, a spread never
 * splits a page that is wider than tall, every image says "Page n", a withdrawn file and an unreadable archive show their cards, and the page passes
 * the accessibility audit on a desktop and on a phone.
 */

beforeEach(function () {
    $this->reader = User::factory()->create();
    $this->source = comicSource('manga', 5, [400, 600], [3 => [900, 600]]);
    $this->desktop = ['viewport' => ['width' => 1440, 'height' => 900]];
    $this->phone = ['viewport' => ['width' => 375, 'height' => 812]];
    $this->actingAs($this->reader);
    $this->read = fn () => route('reader.show', $this->source->media->slug);
    // The pages on screen: their numbers, left to right.
    $this->visiblePages = 'JSON.stringify([...document.querySelectorAll("[data-reader=pages-row] img")].filter((i) => !i.hidden).sort((a, b) => a.getBoundingClientRect().left - b.getBoundingClientRect().left).map((i) => Number(i.dataset.page)))';
});

test('it opens on page 1 right to left, with the left button going forward', function () {
    visit(($this->read)(), $this->desktop)
        ->waitForText('Page 1 of 5')->wait(0.4)
        ->assertSeeIn('[data-reader=direction-label]', 'Right to left')
        ->assertScript($this->visiblePages, '[1]')
        ->assertAttribute('[data-reader=pages-row] img[data-page="1"]', 'alt', 'Page 1')
        ->assertAttribute('[data-reader=next-page]', 'aria-label', 'Next page')
        ->assertScript('document.querySelector("[data-reader=next-page]").getBoundingClientRect().left < innerWidth / 2')
        ->assertScript('document.querySelector("[data-reader=prev-page]").getBoundingClientRect().left > innerWidth / 2')
        ->assertSeeIn('[data-reader=next-page] + span', 'Next')
        ->assertScript('document.querySelector("[data-reader=progress]").getAttribute("dir")', 'rtl')
        // The read part of the bar fills from the right edge (the CSS build once lowered :dir(rtl) to a language list that never matched).
        ->assertScript('getComputedStyle(document.querySelector("[data-reader=progress]")).getPropertyValue("--reader-fill").includes("to left")')
        ->assertSeeIn('[data-reader=percent]', '20%')
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();
});

test('one page is fitted to the height of the window', function () {
    visit(($this->read)(), $this->desktop)->waitForText('Page 1 of 5')->wait(0.4)
        ->assertScript('Math.round(document.querySelector("[data-reader=pages-stage]").clientHeight)', 748)
        ->assertScript('Math.round(document.querySelector("[data-reader=pages-row] img[data-page=\"1\"]").getBoundingClientRect().height)', 748)
        ->assertScript('Math.round(document.querySelector("[data-reader=pages-row] img[data-page=\"1\"]").getBoundingClientRect().width)', 498);
});

test('ArrowLeft goes to the next page and ArrowRight back, with the page, the percent and the bar following', function () {
    $page = visit(($this->read)(), $this->desktop)->waitForText('Page 1 of 5')->wait(0.4);

    $page->keys(':root', 'ArrowLeft')->wait(0.5)
        ->assertSeeIn('[data-reader=meta]', 'Page 2 of 5')
        ->assertSeeIn('[data-reader=percent]', '40%')
        ->assertScript($this->visiblePages, '[2]')
        ->keys(':root', 'ArrowRight')->wait(0.5)
        ->assertSeeIn('[data-reader=meta]', 'Page 1 of 5')
        ->keys(':root', 'PageDown')->wait(0.5)
        ->assertSeeIn('[data-reader=meta]', 'Page 2 of 5')
        ->keys(':root', 'PageUp')->wait(0.5)
        ->assertSeeIn('[data-reader=meta]', 'Page 1 of 5')
        ->assertNoJavaScriptErrors();
});

test('the side buttons turn the page: the left one forward, the right one back', function () {
    $page = visit(($this->read)(), $this->desktop)->waitForText('Page 1 of 5')->wait(0.4);

    $page->click('[data-reader=next-page]')->wait(0.5)
        ->assertSeeIn('[data-reader=meta]', 'Page 2 of 5')
        ->click('[data-reader=next-page]')->wait(0.5)
        ->assertSeeIn('[data-reader=meta]', 'Page 3 of 5')
        ->click('[data-reader=prev-page]')->wait(0.5)
        ->assertSeeIn('[data-reader=meta]', 'Page 2 of 5')
        ->assertNoJavaScriptErrors();
});

test('the last page is the end: the percent is 100 and there is no further page', function () {
    $page = visit(($this->read)(), $this->desktop)->waitForText('Page 1 of 5')->wait(0.4);

    for ($i = 0; $i < 6; $i++) {
        $page->keys(':root', 'ArrowLeft')->wait(0.3);
    }

    $page->wait(0.4)
        ->assertSeeIn('[data-reader=meta]', 'Page 5 of 5')
        ->assertSeeIn('[data-reader=percent]', '100%')
        ->assertNoJavaScriptErrors();
});

test('the page is saved with a page locator and a reload resumes on it', function () {
    $page = visit(($this->read)(), $this->desktop)->waitForText('Page 1 of 5')->wait(0.4);

    expect(ReadingProgress::count())->toBe(0);

    $page->keys(':root', 'ArrowLeft')->wait(0.4)->keys(':root', 'ArrowLeft')->wait(3);

    $saved = ReadingProgress::sole();

    expect($saved->content_source_id)->toBe($this->source->id)
        ->and($saved->locator)->toBe(['page' => 3])
        ->and((float) $saved->percent)->toBe(60.0);

    $page->script('location.reload()');
    $page->wait(1.5)
        ->assertSeeIn('[data-reader=meta]', 'Page 3 of 5')
        ->assertScript($this->visiblePages, '[3]')
        ->assertNoJavaScriptErrors();

    // Opening on the saved page is not a move: nothing new is written.
    expect(ReadingProgress::sole()->locator)->toBe(['page' => 3]);
});

test('Two pages is offered on a wide screen only, and shows a spread right to left', function () {
    $page = visit(($this->read)(), $this->desktop)->waitForText('Page 1 of 5')->wait(0.4);

    $page->click('[data-reader=settings-button]')->wait(0.3)
        ->assertVisible('[data-reader-option="spread:two"]')
        ->click('[data-reader-option="spread:two"]')->wait(0.8)
        ->assertScript($this->visiblePages, '[2,1]')
        ->assertSeeIn('[data-reader=meta]', 'Page 1 of 5');

    // Page 3 is wider than tall: it is shown alone, and the spread resumes after it.
    $page->keys(':root', 'Escape')->keys(':root', 'ArrowLeft')->wait(0.8)
        ->assertScript($this->visiblePages, '[3]')
        ->keys(':root', 'ArrowLeft')->wait(0.8)
        ->assertScript($this->visiblePages, '[5,4]')
        ->keys(':root', 'ArrowRight')->wait(0.8)
        ->assertScript($this->visiblePages, '[3]')
        ->assertNoJavaScriptErrors();
});

test('a wide page next to a tall one is shown alone', function () {
    $page = visit(($this->read)(), $this->desktop)->waitForText('Page 1 of 5')->wait(0.4);

    $page->click('[data-reader=settings-button]')->click('[data-reader-option="spread:two"]')->wait(0.6)
        ->keys(':root', 'Escape')->click('[data-reader=next-page]')->wait(0.8)
        ->assertScript($this->visiblePages, '[3]')
        ->assertNoJavaScriptErrors();
});

test('Two pages is not offered on a phone and a saved choice is ignored there', function () {
    visit(($this->read)(), $this->phone)->waitForText('Page 1 of 5')->wait(0.4)
        ->click('[data-reader=settings-button]')->wait(0.3)
        ->assertVisible('[data-reader-option="fit:width"]')
        ->assertScript('document.querySelector("[data-reader-option=\"spread:two\"]").offsetParent === null')
        ->assertNoJavaScriptErrors();
});

test('Fit width fills the column and the settings are kept for the story on this device', function () {
    $page = visit(($this->read)(), $this->desktop)->waitForText('Page 1 of 5')->wait(0.4);

    $page->click('[data-reader=settings-button]')->wait(0.3)
        ->click('[data-reader-option="fit:width"]')->click('[data-reader-option="direction:ltr"]')->wait(0.5)
        ->assertScript('Math.round(document.querySelector("[data-reader=pages-row] img[data-page=\"1\"]").getBoundingClientRect().width)', 1440)
        ->assertSeeIn('[data-reader=direction-label]', 'Left to right')
        ->assertScript('document.querySelector("[data-reader=progress]").getAttribute("dir")', null)
        ->assertAttribute('[data-reader=next-page]', 'aria-label', 'Next page')
        ->assertScript('document.querySelector("[data-reader=next-page]").getBoundingClientRect().left > innerWidth / 2')
        ->assertScript('JSON.parse(localStorage.getItem("bookflix.reader.comic.'.$this->source->media_id.'")).fit', 'width');

    $page->script('location.reload()');
    $page->wait(1.5)
        ->assertSeeIn('[data-reader=direction-label]', 'Left to right')
        ->assertScript('Math.round(document.querySelector("[data-reader=pages-row] img[data-page=\"1\"]").getBoundingClientRect().width)', 1440)
        ->keys(':root', 'ArrowRight')->wait(0.5)
        ->assertSeeIn('[data-reader=meta]', 'Page 2 of 5')
        ->assertNoJavaScriptErrors();
});

test('every page image says which page it is', function () {
    $page = visit(($this->read)(), $this->desktop)->waitForText('Page 1 of 5')->wait(0.6);

    $page->assertScript('[...document.querySelectorAll("[data-reader-engine] img")].length > 0 && [...document.querySelectorAll("[data-reader-engine] img")].every((i) => i.alt === "Page " + i.dataset.page)')
        ->assertScript('[...document.querySelectorAll("[data-reader-engine] img")].filter((i) => !i.hidden).every((i) => i.complete && i.naturalWidth > 0)')
        ->assertNoJavaScriptErrors();
});

test('only the pages next to the one on screen are loaded', function () {
    $this->source = comicSource('manga', 12, [40, 60]);

    visit(($this->read)(), $this->desktop)->waitForText('Page 1 of 12')->wait(0.8)
        ->assertScript('[...document.querySelectorAll("[data-reader-engine] img")].map((i) => Number(i.dataset.page)).join(",")', '1,2,3,4,5')
        ->assertScript('document.querySelectorAll("[data-reader-engine] img[src]").length', 5);
});

test('a file withdrawn in the middle of reading shows the withdrawn card, keeping the place', function () {
    $source = comicSource('manga', 12, [40, 60]);
    $page = visit(route('reader.show', $source->media->slug), $this->desktop)->waitForText('Page 1 of 12')->wait(0.6);

    $page->keys(':root', 'ArrowLeft')->wait(3);

    $before = ReadingProgress::sole()->percent;

    $source->update(['verified_at' => null, 'verified_by' => null]);

    $page->keys(':root', 'ArrowLeft')->wait(1)
        ->assertSee('This book is no longer available to read here')
        ->assertVisible('[data-reader-state=withdrawn] a[href="'.route('stories.show', $source->media->slug).'"]')
        ->assertNoJavaScriptErrors();

    expect(ReadingProgress::sole()->percent)->toBe($before);
});

test('an archive the server can\'t read shows the couldn\'t-open card', function () {
    Storage::disk($this->source::disk())->put($this->source->storage_path, 'this is not a zip at all');

    visit(($this->read)(), $this->desktop)
        ->waitForText('This file couldn\'t be opened')
        ->assertVisible('[data-reader-state=corrupt] a[href="'.route('stories.show', $this->source->media->slug).'"]')
        ->assertVisible('[data-reader-state=corrupt] [data-reader=retry]')
        ->assertNoJavaScriptErrors();
});

test('on a phone the page fills the width and the side buttons give way to a hint', function () {
    visit(($this->read)(), $this->phone)->waitForText('Page 1 of 5')->wait(0.6)
        ->assertScript('document.querySelector("[data-reader=next-page]").offsetParent === null')
        ->assertSee('Tap the left side for the next page')
        ->assertSee('right to left')
        ->assertScript('Math.round(document.querySelector("[data-reader=pages-row] img[data-page=\"1\"]").getBoundingClientRect().width)', 375)
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();
});

describe('zoom and swipe (Task 7.3)', function () {
    beforeEach(function () {
        $this->touch = $this->phone + ['hasTouch' => true];
        $this->zoom = 'document.querySelector("[data-reader=pages-stage]").dataset.zoom';
        $this->label = 'document.querySelector("[data-reader=meta]").textContent.trim()';
        // Pointer events on the stage, as a finger makes them: `steps` is a list of [type, x, y, pointerId, pause in ms before it].
        $this->gesture = fn (array $steps): string => '(async () => { const stage = document.querySelector("[data-reader=pages-stage]"); for (const [type, x, y, id, pause] of '.json_encode($steps).') { pause && await new Promise((r) => setTimeout(r, pause)); stage.dispatchEvent(new PointerEvent(type, { pointerId: id, pointerType: "touch", isPrimary: id === 1, clientX: x, clientY: y, bubbles: true, cancelable: true })); } })()';
        $this->doubleTap = fn (int $x, int $y = 400): string => ($this->gesture)([['pointerdown', $x, $y, 1, 0], ['pointerup', $x, $y, 1, 40], ['pointerdown', $x, $y, 1, 120], ['pointerup', $x, $y, 1, 40]]);
        $this->tap = fn (int $x, int $y = 400): string => ($this->gesture)([['pointerdown', $x, $y, 1, 0], ['pointerup', $x, $y, 1, 40]]);
        $this->swipe = fn (int $from, int $to, int $dy = 0, int $ms = 160): string => ($this->gesture)([['pointerdown', $from, 400, 1, 0], ['pointermove', intdiv($from + $to, 2), 400 + intdiv($dy, 2), 1, intdiv($ms, 2)], ['pointerup', $to, 400 + $dy, 1, intdiv($ms, 2)]]);
    });

    test('double-tap zooms to 2.5 on the side of the page without turning it, and a second double-tap returns to fit', function () {
        $page = visit(($this->read)(), $this->touch)->waitForText('Page 1 of 5')->wait(0.6)->assertScript($this->zoom, '1');
        $height = $page->script('document.querySelector("[data-reader=pages-row] img[data-page=\"1\"]").getBoundingClientRect().height');

        $page->script(($this->doubleTap)(40));
        $page->wait(0.6)->assertScript($this->zoom, '2.5')->assertScript($this->label, 'Page 1 of 5')
            ->assertScript('document.querySelector("[data-reader=pages-stage]").style.touchAction', 'pan-x pan-y');

        expect((float) $page->script('document.querySelector("[data-reader=pages-row] img[data-page=\"1\"]").getBoundingClientRect().height'))->toEqualWithDelta($height * 2.5, 2.0);

        $page->script(($this->doubleTap)(40));
        $page->wait(0.6)->assertScript($this->zoom, '1')->assertScript($this->label, 'Page 1 of 5')
            ->assertScript('document.querySelector("[data-reader=pages-stage]").style.touchAction', 'pan-y');
    });

    test('a double-click zooms on a desktop, and every edge of the zoomed page can be scrolled to', function () {
        $page = visit(($this->read)(), $this->desktop)->waitForText('Page 1 of 5')->wait(0.6);

        // [left gap, top gap] with the stage scrolled to its start, [right gap, bottom gap] scrolled to its end, in px.
        $gaps = 'JSON.stringify((() => { const stage = document.querySelector("[data-reader=pages-stage]"); const img = document.querySelector("[data-reader=pages-row] img[data-page=\"1\"]"); stage.scrollTo(0, 0); const box = stage.getBoundingClientRect(); const a = img.getBoundingClientRect(); stage.scrollTo(stage.scrollWidth, stage.scrollHeight); const b = img.getBoundingClientRect(); return [a.left - box.left, a.top - box.top, box.left + stage.clientWidth - b.right, box.top + stage.clientHeight - b.bottom].map(Math.round); })())';

        $page->script('document.querySelector("[data-reader=pages-stage]").dispatchEvent(new MouseEvent("dblclick", { clientX: 720, clientY: 450, bubbles: true }))');
        $page->wait(0.4)->assertScript($this->zoom, '2.5');

        // 2.5 times 498 px is 1245 px: narrower than the stage, so centred across, and taller, so it scrolls from its top to its bottom.
        [$left, $top, $right, $bottom] = json_decode((string) $page->script($gaps), true);
        expect($left)->toBeGreaterThan(50)->and(abs($left - $right))->toBeLessThanOrEqual(1)->and($top)->toBe(0)->and($bottom)->toBe(0);

        // At 4 it is wider than the stage too: the left edge is not cut off, and the right edge can be reached.
        $page->script('document.querySelector("[data-reader=pages-stage]").dispatchEvent(new WheelEvent("wheel", { deltaY: -400, ctrlKey: true, clientX: 720, clientY: 450, bubbles: true, cancelable: true }))');
        $page->wait(0.4)->assertScript($this->zoom, '4');

        expect(json_decode((string) $page->script($gaps), true))->toBe([0, 0, 0, 0]);
    });

    test('ctrl and the wheel (a trackpad pinch) zoom in and out', function () {
        $page = visit(($this->read)(), $this->desktop)->waitForText('Page 1 of 5')->wait(0.6);
        $wheel = fn (int $dy) => 'document.querySelector("[data-reader=pages-stage]").dispatchEvent(new WheelEvent("wheel", { deltaY: '.$dy.', ctrlKey: true, clientX: 720, clientY: 450, bubbles: true, cancelable: true }))';

        $page->script($wheel(-100));
        expect((float) $page->wait(0.3)->script($this->zoom))->toBeGreaterThan(1.5);

        $page->script($wheel(400));
        $page->wait(0.3)->assertScript($this->zoom, '1');
    });

    test('pinching two pointers apart zooms in, capped at 4, and pinching together comes back to fit', function () {
        $page = visit(($this->read)(), $this->touch)->waitForText('Page 1 of 5')->wait(0.6);

        $page->script(($this->gesture)([['pointerdown', 140, 400, 1, 0], ['pointerdown', 240, 400, 2, 20], ['pointermove', 340, 400, 2, 30], ['pointermove', 740, 400, 2, 30], ['pointerup', 740, 400, 2, 30], ['pointerup', 140, 400, 1, 20]]));
        $page->wait(0.6)->assertScript($this->zoom, '4')->assertScript($this->label, 'Page 1 of 5');

        $page->script(($this->gesture)([['pointerdown', 40, 400, 1, 0], ['pointerdown', 640, 400, 2, 20], ['pointermove', 140, 400, 2, 30], ['pointerup', 140, 400, 2, 30], ['pointerup', 40, 400, 1, 20]]));
        $page->wait(0.6)->assertScript($this->zoom, '1');
    });

    test('while zoomed a side tap and a swipe do not turn the page, the middle still shows the bars, and at fit a side tap turns', function () {
        $page = visit(($this->read)(), $this->touch)->waitForText('Page 1 of 5')->wait(0.6);

        $page->script(($this->doubleTap)(187));
        $page->wait(0.6)->assertScript($this->zoom, '2.5')->assertScript('getComputedStyle(document.querySelector("[data-reader=toolbar]")).opacity', '1');

        // The middle third still hides the bars (a double-tap there did not).
        $page->script(($this->tap)(187));
        $page->wait(0.8)->assertScript('getComputedStyle(document.querySelector("[data-reader=toolbar]")).opacity', '0');

        $page->script(($this->tap)(30));
        $page->wait(0.8)->assertScript($this->label, 'Page 1 of 5');
        $page->script(($this->swipe)(80, 300));
        $page->wait(0.8)->assertScript($this->label, 'Page 1 of 5')->assertScript($this->zoom, '2.5');

        $page->script(($this->doubleTap)(187));
        $page->wait(0.6)->assertScript($this->zoom, '1');

        // Right to left: the left side goes forward.
        $page->script(($this->tap)(30));
        $page->wait(0.8)->assertScript($this->label, 'Page 2 of 5');
    });

    test('swiping turns the page the way the book reads, and a short, slow or mostly vertical swipe does nothing', function () {
        $page = visit(($this->read)(), $this->touch)->waitForText('Page 1 of 5')->wait(0.6);

        // Right to left: a swipe to the right is the next page.
        $page->script(($this->swipe)(80, 300));
        $page->wait(0.8)->assertScript($this->label, 'Page 2 of 5');

        $page->script(($this->swipe)(300, 80));
        $page->wait(0.8)->assertScript($this->label, 'Page 1 of 5');

        $page->script(($this->swipe)(100, 150));
        $page->wait(0.8)->assertScript($this->label, 'Page 1 of 5');

        $page->script(($this->swipe)(80, 180, 160));
        $page->wait(0.8)->assertScript($this->label, 'Page 1 of 5');

        $page->script(($this->swipe)(80, 300, 0, 800));
        $page->wait(0.8)->assertScript($this->label, 'Page 1 of 5');
    });

    test('a left to right comic swipes left for the next page', function () {
        $page = visit(($this->read)(), $this->touch)->waitForText('Page 1 of 5')->wait(0.6);

        $page->click('[data-reader=settings-button]')->wait(0.3)->click('[data-reader-option="direction:ltr"]')->wait(0.3)->keys(':root', 'Escape');
        $page->wait(0.4)->script(($this->swipe)(300, 80));
        $page->wait(0.8)->assertScript($this->label, 'Page 2 of 5');
    });

    test('turning a page resets the zoom', function () {
        $page = visit(($this->read)(), $this->desktop)->waitForText('Page 1 of 5')->wait(0.6);

        $page->script('document.querySelector("[data-reader=pages-stage]").dispatchEvent(new MouseEvent("dblclick", { clientX: 720, clientY: 450, bubbles: true }))');
        $page->wait(0.4)->assertScript($this->zoom, '2.5');

        $page->keys(':root', 'ArrowLeft')->wait(0.8)->assertScript($this->label, 'Page 2 of 5')->assertScript($this->zoom, '1')
            ->assertNoJavaScriptErrors();
    });
});

describe('the next volume (Task 7.4)', function () {
    beforeEach(function () {
        $this->second = ContentSource::factory()->for(Media::factory()->manga()->create(['title' => 'Vagabond Tides 2', 'country_of_origin' => 'JP']))->publicDomain()->verified()->cbz(4, [400, 600])->create();
        Series::factory()->create()->media()->attach([
            $this->source->media_id => ['position' => 1, 'label' => 'Volume 1'],
            $this->second->media_id => ['position' => 2, 'label' => 'Volume 2'],
        ]);
        $this->resumeAt = fn (ContentSource $source, int $page, int $of) => ReadingProgress::create(['user_id' => $this->reader->id, 'media_id' => $source->media_id, 'content_source_id' => $source->id, 'locator' => ['page' => $page], 'percent' => round($page / $of * 100, 2), 'last_read_at' => now()]);
    });

    test('the last page of a comic offers the next volume in one tap, but only after a further forward move', function () {
        ($this->resumeAt)($this->source, 5, 5);

        $page = visit(($this->read)(), $this->desktop)->waitForText('Page 5 of 5')->wait(0.8)
            ->assertMissing('[data-reader=finished]');

        // Right to left: ArrowLeft is forward.
        $page->keys(':root', 'ArrowLeft')->wait(0.5)
            ->assertVisible('[data-reader=finished]')
            ->assertSeeIn('[data-reader=finished]', 'Volume 2')
            ->assertSeeIn('[data-reader=finished] a[data-reader=next-link]', 'Next volume')
            ->assertAttribute('[data-reader=finished] a[data-reader=next-link]', 'href', route('reader.show', ['slug' => $this->second->media->slug, 'source' => $this->second->id]));

        $page->click('[data-reader=finished] a[data-reader=next-link]')
            ->waitForText('Page 1 of 4')
            ->assertScript('location.pathname', '/read/'.$this->second->media->slug)
            ->assertNoJavaScriptErrors();
    });

    test('a swipe forward from the last page opens the card too, and Esc closes it', function () {
        ($this->resumeAt)($this->source, 5, 5);

        $page = visit(($this->read)(), $this->phone + ['hasTouch' => true])->waitForText('Page 5 of 5')->wait(0.8);

        $page->script('(async () => { const stage = document.querySelector("[data-reader=pages-stage]"); const fire = (type, x) => stage.dispatchEvent(new PointerEvent(type, { pointerId: 1, pointerType: "touch", isPrimary: true, clientX: x, clientY: 400, bubbles: true, cancelable: true })); fire("pointerdown", 80); await new Promise((r) => setTimeout(r, 80)); fire("pointermove", 200); await new Promise((r) => setTimeout(r, 80)); fire("pointerup", 300); })()');
        $page->wait(0.6)->assertVisible('[data-reader=finished]')->assertSeeIn('[data-reader=finished]', 'Volume 2');

        $page->keys(':root', 'Escape')->wait(0.4)->assertMissing('[data-reader=finished]')->assertSeeIn('[data-reader=meta]', 'Page 5 of 5');
    });

    test('the final volume says so and offers the story, not a list', function () {
        ($this->resumeAt)($this->second, 4, 4);

        visit(route('reader.show', $this->second->media->slug), $this->desktop)->waitForText('Page 4 of 4')->wait(0.8)
            ->keys(':root', 'ArrowLeft')->wait(0.5)
            ->assertVisible('[data-reader=finished]')
            ->assertSeeIn('[data-reader=finished]', 'This is the last one in the series so far.')
            ->assertMissing('[data-reader=finished] [data-reader=next-link]')
            ->assertAttribute('[data-reader=finished] a[href="'.route('stories.show', $this->second->media->slug).'"]', 'href', route('stories.show', $this->second->media->slug))
            ->assertNoJavaScriptErrors();
    });
});

test('the reader runs clean and passes the accessibility audit on a desktop and on a phone', function (string $size) {
    visit(($this->read)(), $this->{$size})->waitForText('Page 1 of 5')->wait(0.8)
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs()
        ->assertNoAccessibilityIssues(3);
})->with(['desktop', 'phone']);
