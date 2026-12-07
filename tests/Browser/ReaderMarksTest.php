<?php

use App\Models\ReaderAnnotation;
use App\Models\User;

/*
 * Bookmarks, highlights, notes and search in a real browser, in a book built here: a page is bookmarked and unbookmarked from the top bar and the
 * bookmark is back after a reload, selected words become a highlight with a note, a search lists its matches and goes to one, and a guest has search
 * only. The sheet's tabs and the note dialog pass the accessibility audit on a desktop and on a phone.
 */

beforeEach(function () {
    $this->source = epubSource();
    $this->reader = User::factory()->create();
    $this->desktop = ['viewport' => ['width' => 1440, 'height' => 900]];
    $this->phone = ['viewport' => ['width' => 375, 'height' => 812]];
    $this->read = fn () => route('reader.show', $this->source->media->slug);
    // Selects the book's first words inside its frame, as a reader's drag would.
    $this->select = <<<'JS'
        (() => {
            const doc = document.querySelector('foliate-view').renderer.getContents()[0].doc;
            const walker = doc.createTreeWalker(doc.body, NodeFilter.SHOW_TEXT);
            let text;
            while ((text = walker.nextNode()) && !text.data.includes('Alice was beginning'));
            const start = text.data.indexOf('Alice was beginning');
            const range = doc.createRange();
            range.setStart(text, start);
            range.setEnd(text, start + 26);
            doc.getSelection().removeAllRanges();
            doc.getSelection().addRange(range);
            return range.toString();
        })()
    JS;
});

test('a page is bookmarked from the top bar, is still bookmarked after a reload, and is listed in the sheet', function () {
    $this->actingAs($this->reader);
    $page = visit(($this->read)(), $this->desktop)->waitForText('Chapter 1 of 2')->wait(0.6);

    $page->assertAttribute('[data-reader=bookmark-button]', 'aria-pressed', 'false')
        ->click('[data-reader=bookmark-button]')->wait(0.8)
        ->assertAttribute('[data-reader=bookmark-button]', 'aria-pressed', 'true');

    $bookmark = ReaderAnnotation::query()->sole();
    expect($bookmark->kind)->toBe('bookmark')->and($bookmark->user_id)->toBe($this->reader->id)->and($bookmark->excerpt)->toContain('Alice was beginning');

    $page = visit(($this->read)(), $this->desktop)->waitForText('Chapter 1 of 2')->wait(0.8)
        ->assertAttribute('[data-reader=bookmark-button]', 'aria-pressed', 'true')
        ->click('[data-reader=contents-button]')->wait(0.3)
        ->click('[data-reader-tab=bookmarks]')->wait(0.2)
        ->assertSeeIn('#reader-sheet-bookmarks', 'Alice was beginning')
        ->click('[data-reader=remove-bookmark]')->wait(0.8)
        ->assertSeeIn('#reader-sheet-bookmarks', 'No bookmarks yet');

    expect(ReaderAnnotation::query()->count())->toBe(0);
    $page->keys(':root', 'Escape')->wait(0.3)->assertAttribute('[data-reader=bookmark-button]', 'aria-pressed', 'false')->assertNoJavaScriptErrors();
});

test('selected words become a highlight, and its note is written, kept and listed', function () {
    $this->actingAs($this->reader);
    $page = visit(($this->read)(), $this->desktop)->waitForText('Chapter 1 of 2')->wait(0.6);

    expect($page->script($this->select))->toBe('Alice was beginning to get');

    $page->wait(0.6)->assertVisible('[data-reader=selection-menu]')
        ->click('[data-reader=add-note]')->wait(0.8)
        ->assertVisible('#reader-note')
        ->assertSeeIn('#reader-note', 'Alice was beginning to get')
        ->assertScript('document.activeElement.dataset.reader', 'note-text')
        ->type('[data-reader=note-text]', 'The very first line.')
        ->click('[data-reader=save-note]')->wait(0.8)
        ->assertMissing('#reader-note');

    $highlight = ReaderAnnotation::query()->sole();
    expect($highlight->kind)->toBe('highlight')->and($highlight->excerpt)->toBe('Alice was beginning to get')->and($highlight->note)->toBe('The very first line.')
        ->and($highlight->cfi)->toStartWith('epubcfi(');

    $page->click('[data-reader=contents-button]')->wait(0.3)
        ->click('[data-reader-tab=notes]')->wait(0.2)
        ->assertSeeIn('#reader-sheet-notes', 'Alice was beginning to get')
        ->assertSeeIn('#reader-sheet-notes', 'The very first line.')
        ->screenshot(filename: 'reader-notes-1440')
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();
});

test('a search lists every match by chapter and goes to the one chosen', function () {
    $this->actingAs($this->reader);
    $page = visit(($this->read)(), $this->desktop)->waitForText('Chapter 1 of 2')->wait(0.6);

    $page->click('[data-reader=search-button]')->wait(0.3)
        ->assertVisible('#reader-sheet-search')
        ->assertScript('document.activeElement.dataset.reader', 'search-input')
        ->type('[data-reader=search-input]', 'Curiouser')
        ->click('[data-reader=search-submit]')->wait(2)
        ->assertSeeIn('[data-reader=search-summary]', 'matches')
        ->assertSeeIn('#reader-sheet-search', 'II. The Pool of Tears')
        ->screenshot(filename: 'reader-search-1440');

    expect($page->script('document.querySelectorAll("[data-reader=search-result]").length'))->toBeGreaterThan(1);

    $page->click('[data-reader=search-result] >> nth=0')->wait(1)
        ->assertMissing('#reader-contents')
        ->assertSeeIn('[data-reader=meta]', 'Chapter 2 of 2')
        ->assertNoJavaScriptErrors();
});

test('a guest searches but keeps no marks', function () {
    $page = visit(($this->read)(), $this->desktop)->waitForText('Chapter 1 of 2')->wait(0.6)
        ->assertMissing('[data-reader=bookmark-button]')
        ->click('[data-reader=contents-button]')->wait(0.3);

    expect($page->script('[...document.querySelectorAll("[data-reader-tab]")].map((tab) => tab.dataset.readerTab)'))->toBe(['contents', 'search']);

    $page->script($this->select);
    $page->wait(0.6)->assertMissing('[data-reader=selection-menu]');
});

test('the sheet\'s tabs and the note dialog pass the accessibility audit, with every control at least 44 px', function (string $size) {
    $this->actingAs($this->reader);
    ReaderAnnotation::factory()->bookmark()->for($this->reader)->create(['content_source_id' => $this->source->id, 'media_id' => $this->source->media_id, 'excerpt' => 'Alice was beginning to get very tired', 'chapter' => 'I. Down the Rabbit-Hole']);
    ReaderAnnotation::factory()->for($this->reader)->create(['content_source_id' => $this->source->id, 'media_id' => $this->source->media_id, 'excerpt' => 'Curiouser and curiouser', 'note' => 'Her own word for it.', 'chapter' => 'II. The Pool of Tears', 'percent' => 60]);

    $page = visit(($this->read)(), $this->{$size})->waitForText('Chapter 1 of 2')->wait(0.9)
        ->click('[data-reader=contents-button]')->wait(0.4);

    foreach (['contents', 'search', 'bookmarks', 'notes'] as $tab) {
        $page->click("[data-reader-tab={$tab}]")->wait(0.2)->assertNoAccessibilityIssues(3);
    }

    $small = $page->script(<<<'JS'
        [...document.querySelectorAll('#reader-contents button, [data-reader=toolbar] button')]
            .filter((el) => el.checkVisibility() && el.tabIndex !== -1 || el.getAttribute('role') === 'tab')
            .filter((el) => el.checkVisibility())
            .map((el) => ({ name: el.getAttribute('aria-label') || el.textContent.trim(), box: el.getBoundingClientRect() }))
            .filter(({ box }) => box.width < 43.9 || box.height < 43.9)
            .map(({ name, box }) => `${name} ${box.width}x${box.height}`)
    JS);
    expect($small)->toBe([]);

    $page->screenshot(filename: "reader-notes-sheet-{$size}")
        ->click('[data-reader=edit-note]')->wait(0.4)
        ->assertVisible('#reader-note')
        ->assertNoAccessibilityIssues(3)
        ->screenshot(filename: "reader-note-dialog-{$size}")
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();
})->with(['desktop', 'phone']);
