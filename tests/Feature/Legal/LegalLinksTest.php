<?php

use App\Models\User;
use Livewire\Livewire;

test('the landing footer links the privacy policy and the terms', function () {
    $html = $this->get(route('landing'))->getContent();

    expect(htmlQuery($html, '//footer//a[@href="'.route('legal.privacy').'"]')->length)->toBe(1)
        ->and(htmlQuery($html, '//footer//a[@href="'.route('legal.terms').'"]')->length)->toBe(1);
});

test('the legal pages carry the same footer links', function (string $route) {
    $html = $this->get(route($route))->getContent();

    expect(htmlQuery($html, '//footer//a[@href="'.route('legal.privacy').'"]')->length)->toBe(1)
        ->and(htmlQuery($html, '//footer//a[@href="'.route('legal.terms').'"]')->length)->toBe(1);
})->with(['legal.privacy', 'legal.terms']);

test('the register form links both pages, and signing up agrees to the terms but bundles no privacy consent', function () {
    $html = $this->get(route('register'))->assertOk()->getContent();
    $text = preg_replace('/\s+/', ' ', strip_tags($html));

    expect(htmlQuery($html, '//form//a[@href="'.route('legal.privacy').'"]')->length)->toBe(1)
        ->and(htmlQuery($html, '//form//a[@href="'.route('legal.terms').'"]')->length)->toBe(1)
        ->and($text)->toContain('By creating an account, you agree to the Terms of Use.')
        ->and(strtolower($text))->not->toContain('consent')->not->toContain('agree to the privacy policy');
});

test('Settings privacy links the policy', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test('pages::settings.privacy')->assertSeeHtml('href="'.route('legal.privacy').'"');
});

test('the FAQ answer about privacy links the policy and no other answer does', function () {
    $html = $this->get(route('landing'))->getContent();

    expect(htmlQuery($html, '//section[@id="faq"]//a[@href="'.route('legal.privacy').'"]')->length)->toBe(1)
        ->and(htmlQuery($html, '//section[@id="faq"]//a')->length)->toBe(1)
        ->and(htmlQuery($html, '//*[@id="faq-answer-4"]//a[@href="'.route('legal.privacy').'"]')->length)->toBe(1);
});
