<?php

use App\Models\CreatorApplication;
use App\Models\User;

/*
 * "Publish on Bookflix" (Task 9.9): a public form that keeps what a creator typed for an admin to read. Post, redirect, get, so a refresh never sends
 * it twice; five an hour from one address.
 */

beforeEach(function () {
    $this->valid = ['name' => 'Alex Example', 'email' => 'alex@example.com', 'works' => 'A webcomic', 'links' => 'https://example.com', 'rights_held' => 'I own all rights', 'confirm' => '1'];
});

test('the page is public, shows the form and is never kept by the browser', function () {
    $response = $this->get(route('publish'))->assertOk()->assertSee('Publish on Bookflix');
    $html = $response->getContent();

    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and(htmlQuery($html, '//form[@method="POST"][@action="'.route('publish').'"]//button[@type="submit"]')->length)->toBe(1);

    foreach (['name', 'email', 'works', 'links', 'rights_held', 'confirm'] as $field) {
        $input = htmlQuery($html, '//form//*[@name="'.$field.'"]')->item(0);
        expect($input)->not->toBeNull($field)
            ->and(htmlQuery($html, '//label[@for="'.$input->getAttribute('id').'"]')->length)->toBe(1, $field);
    }
});

test('the landing footer leads to it', function () {
    expect(htmlQuery($this->get(route('landing'))->getContent(), '//footer//a[@href="'.route('publish').'"]')->length)->toBe(1);
});

test('a valid application is stored, then redirected to the thank-you page, which cannot be opened again', function () {
    $response = $this->post(route('publish'), [...$this->valid, 'status' => 'accepted', 'admin_note' => 'x', 'reviewed_by' => User::factory()->admin()->create()->id])
        ->assertRedirect(route('publish.thanks'));

    expect(CreatorApplication::sole())->name->toBe('Alex Example')->email->toBe('alex@example.com')->works->toBe('A webcomic')
        ->links->toBe('https://example.com')->rights_held->toBe('I own all rights')
        // Nothing the form does not ask for is taken from the request.
        ->status->toBe('pending')->admin_note->toBeNull()->reviewed_by->toBeNull();

    $this->followRedirects($response)->assertOk()->assertSee('Thanks');
    $this->get(route('publish.thanks'))->assertRedirect(route('publish'));
    expect(CreatorApplication::count())->toBe(1);
});

test('invalid input comes back with its message by the field, focused, and keeps what was typed', function (array $bad, string $field) {
    $response = $this->from(route('publish'))->post(route('publish'), [...$this->valid, ...$bad])->assertRedirect(route('publish'));
    $message = data_get(session()->get('errors'), "default.messages.{$field}.0");
    expect($message)->toBeString()->not->toBe('')->and(CreatorApplication::count())->toBe(0);

    $html = $this->followRedirects($response)->assertOk()->assertSee('Alex Example')->getContent();
    $input = htmlQuery($html, '//form//*[@name="'.$field.'"]')->item(0);

    expect($input->getAttribute('aria-invalid'))->toBe('true')->and($input->hasAttribute('autofocus'))->toBeTrue()
        ->and(htmlQuery($html, '//main//*[@autofocus]')->length)->toBe(1)
        ->and(trim(htmlQuery($html, '//*[@id="publish-'.$field.'-error"]')->item(0)->textContent))->toBe($message)
        ->and($input->getAttribute('aria-describedby'))->toContain("publish-{$field}-error");
})->with([
    'no email' => [['email' => ''], 'email'],
    'bad email' => [['email' => 'nope'], 'email'],
    'no works' => [['works' => ''], 'works'],
    'no rights' => [['rights_held' => ''], 'rights_held'],
    'too long' => [['works' => str_repeat('a', 5001)], 'works'],
    'not confirmed' => [['confirm' => ''], 'confirm'],
    'a list where text belongs' => [['works' => ['a']], 'works'],
]);

test('what was typed is shown back as text, never as markup', function () {
    $response = $this->from(route('publish'))->post(route('publish'), [...$this->valid, 'works' => '</textarea><script>alert(1)</script>', 'email' => '']);

    $this->followRedirects($response)->assertDontSee('<script>alert(1)</script>', false)->assertSee('</textarea><script>alert(1)</script>');
});

test('the sixth post in an hour from one address is throttled, and the page itself never is', function () {
    foreach (range(1, 5) as $ignored) {
        $this->post(route('publish'), [])->assertRedirect();
    }

    $this->post(route('publish'), $this->valid)->assertStatus(429);
    $this->get(route('publish'))->assertOk();
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->post(route('publish'), $this->valid)->assertRedirect(route('publish.thanks'));
});

test('an oversized body is refused', function () {
    $this->call('POST', route('publish'), [], [], [], ['CONTENT_TYPE' => 'application/x-www-form-urlencoded'], str_repeat('a', 300 * 1024))->assertStatus(413);
});
