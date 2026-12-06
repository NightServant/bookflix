<?php

use App\Enums\ContentFormat;
use App\Models\User;

/*
 * The two book formats added in Task 7.1, in a real browser: foliate opens a FictionBook file and a Kindle (MOBI) file built here, in the same
 * reader as an EPUB, with their chapters and page turns.
 */

beforeEach(function () {
    $this->actingAs(User::factory()->create());
    $this->desktop = ['viewport' => ['width' => 1440, 'height' => 900]];
});

test('an FB2 book opens, shows its chapters and turns pages', function () {
    $source = bookSource(ContentFormat::Fb2, tinyFb2());

    visit(route('reader.show', $source->media->slug), $this->desktop)
        ->waitForText('Chapter 1 of 2')->wait(0.4)
        ->assertSeeIn('[data-reader=toolbar]', 'The Open Book')
        ->assertSeeIn('[data-reader=subtitle]', 'I. Down the Rabbit-Hole')
        ->keys(':root', 'ArrowRight')->wait(0.6)
        ->assertScript("document.querySelector('[data-reader=percent]').textContent.trim() !== '0%'", true)
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();
});

test('a MOBI book opens and turns pages', function () {
    $source = bookSource(ContentFormat::Mobi, tinyMobi(paragraphs: 40));

    visit(route('reader.show', $source->media->slug), $this->desktop)
        ->waitForText('0%')->wait(0.6)
        ->assertSeeIn('[data-reader=toolbar]', 'The Open Book')
        ->assertScript('document.querySelector("foliate-view")?.book?.sections?.length', 2)
        ->assertScript('document.querySelector("foliate-view").renderer.getContents()[0].doc.body.textContent.includes("I. Down the Rabbit-Hole")', true)
        ->keys(':root', 'ArrowRight')->wait(0.6)
        ->assertScript("document.querySelector('[data-reader=percent]').textContent.trim() !== '0%'", true)
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();
});
