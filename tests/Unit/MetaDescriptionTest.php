<?php

use App\Support\MetaDescription;

test('blank input has no description', function (?string $text) {
    expect(MetaDescription::make($text))->toBeNull();
})->with([null, '', '   ', '<p></p>', '&nbsp;']);

test('a short synopsis is returned as is, tags stripped, entities decoded, whitespace squished', function () {
    expect(MetaDescription::make('A short synopsis.'))->toBe('A short synopsis.')
        ->and(MetaDescription::make("<p>Line one.</p>\n\n  Line   two."))->toBe('Line one. Line two.')
        ->and(MetaDescription::make('<p>One.</p><p>Two.</p>'))->toBe('One. Two.')
        ->and(MetaDescription::make('Fish &amp; Chips'))->toBe('Fish & Chips')
        ->and(MetaDescription::make('It&#39;s <em>here</em>.'))->toBe("It's here.");
});

test('exactly 155 characters is kept; one more is cut with an ellipsis', function () {
    expect(MetaDescription::make(str_repeat('a', 155)))->toBe(str_repeat('a', 155))
        ->and(MetaDescription::make(str_repeat('a', 156)))->toBe(str_repeat('a', 155).'…');
});

test('a long text is cut on a word boundary, never mid-word', function () {
    // 60 words of "word": the cut keeps 31 whole words (154 characters) plus the ellipsis.
    expect(MetaDescription::make(str_repeat('word ', 60)))->toBe(rtrim(str_repeat('word ', 31)).'…');
    // A word that straddles character 155 is dropped whole.
    expect(MetaDescription::make(str_repeat('a', 150).' bbbbbbbb ccc'))->toBe(str_repeat('a', 150).'…');
});

test('the limit counts characters, not bytes', function () {
    expect(MetaDescription::make(str_repeat('é', 155)))->toBe(str_repeat('é', 155));
});
