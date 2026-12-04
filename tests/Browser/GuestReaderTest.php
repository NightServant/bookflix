<?php

use App\Models\ReadingProgress;

/*
 * A guest reading a verified public-domain book in a real browser (P7-R13): no account, the book opens through a session-bound address, the place
 * is kept in this browser only (localStorage, never a POST to the progress route) and a reload resumes it. The sign-in note shows on a desktop
 * and on a phone.
 */

beforeEach(function () {
    $this->source = epubSource();
    $this->desktop = ['viewport' => ['width' => 1440, 'height' => 900]];
    $this->phone = ['viewport' => ['width' => 375, 'height' => 812]];
    $this->read = fn () => route('reader.show', $this->source->media->slug);
    $this->key = 'bookflix.guest.progress.'.$this->source->id;
});

test('a guest opens a public-domain book, their place is kept in the browser, and a reload resumes it', function () {
    $page = visit(($this->read)(), $this->desktop)->waitForText('Chapter 1 of 2')->wait(0.4)
        ->assertSeeIn('[data-reader=bottom-bar] [data-reader=guest-note]', 'Sign in to keep your place on every device')
        ->assertScript('document.querySelector("[data-reader-engine]").dataset.guest', '1')
        ->assertScript('"progressUrl" in document.querySelector("[data-reader-engine]").dataset', false);

    $page->click('[data-reader=next-chapter]')->wait(1.5)
        ->assertSeeIn('[data-reader=meta]', 'Chapter 2 of 2')
        ->assertScript('JSON.parse(localStorage.getItem("'.$this->key.'")).percent > 0', true)
        ->assertScript('typeof JSON.parse(localStorage.getItem("'.$this->key.'")).locator.cfi', 'string');

    $percent = $page->script('document.querySelector("[data-reader=percent]").textContent.trim()');

    $page->navigate(($this->read)())->waitForText('Chapter 2 of 2')->wait(1)
        ->assertSeeIn('[data-reader=meta]', 'Chapter 2 of 2')
        ->assertSeeIn('[data-reader=percent]', $percent)
        ->assertScript('performance.getEntriesByType("resource").filter((entry) => entry.name.includes("/progress")).length', 0)
        ->assertNoJavaScriptErrors()->assertNoConsoleLogs();

    expect(ReadingProgress::count())->toBe(0);
});

test('on a phone the guest note sits in the bottom bar without crowding it', function () {
    visit(($this->read)(), $this->phone)->waitForText('Chapter 1 of 2')->wait(0.4)
        ->assertVisible('[data-reader=bottom-bar] [data-reader=guest-note]')
        ->assertScript('(() => { const bar = document.querySelector("[data-reader=bottom-bar]").getBoundingClientRect(); const note = document.querySelector("[data-reader=guest-note]").getBoundingClientRect(); return note.bottom <= bar.bottom && note.top >= bar.top; })()', true)
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
        ->assertNoJavaScriptErrors()->assertNoConsoleLogs();
});

test('a guest on the story page gets Start reading, and it opens the reader', function () {
    visit(route('stories.show', $this->source->media->slug), $this->desktop)->wait(1)
        ->assertSeeIn('[data-test=read-action]', 'Start reading')
        ->click('[data-test=read-action]')->waitForText('Chapter 1 of 2')
        ->assertScript('location.pathname', '/read/'.$this->source->media->slug)
        ->assertNoJavaScriptErrors();
});
