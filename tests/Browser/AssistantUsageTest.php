<?php

use App\Models\AiUsage;
use App\Models\AssistantConversation;
use App\Models\User;
use Database\Seeders\DeweySeeder;
use Database\Seeders\MediaTypeSeeder;
use Database\Seeders\TaxonomySeeder;

/*
 * The assistant's AI limits in a real browser: the Usage page beside the chat list (desktop and phone), and the composer locked by a spent
 * limit. No model is called: usage is stored rows.
 */

beforeEach(function () {
    $this->seed([MediaTypeSeeder::class, TaxonomySeeder::class, DeweySeeder::class]);
    config()->set('bookflix.ai', array_merge(config('bookflix.ai'), [
        'enabled' => true, 'base_url' => 'https://llm.test/v1', 'api_key' => 'sk-test',
        'models' => ['fast' => 'tiny-model', 'smart' => 'big-model'], 'log_payloads' => false,
        'daily_token_cap' => 50000, 'weekly_token_cap' => 250000,
    ]));

    $this->user = User::factory()->create();
    AssistantConversation::factory()->for($this->user)->create(['title' => 'Dark fantasy with political intrigue', 'last_message_at' => now()->subMinutes(5)]);

    $this->actingAs($this->user);
    $this->get(route('assistant'))->assertOk();

    $this->desktop = ['viewport' => ['width' => 1440, 'height' => 900], 'reducedMotion' => 'reduce'];
    $this->phone = ['viewport' => ['width' => 375, 'height' => 812], 'reducedMotion' => 'reduce'];
});

test('the usage page shows both limits as rows with meters beside the chat list, and the sidebar marks it', function () {
    AiUsage::factory()->create(['user_id' => $this->user->id, 'input_tokens' => 31000, 'output_tokens' => 0]);

    $page = visit(route('assistant.usage'), $this->desktop)->wait(1.5);

    $page->assertSee('Usage')->assertSee('Today')->assertSee('62% used')->assertSee('This week')->assertSee('12% used')
        ->assertSee('Resets at')
        ->assertScript('document.querySelector("aside [data-test=usage-link]").getAttribute("aria-current")', 'page')
        ->assertScript('document.querySelector("aside [data-test=usage-link]").textContent.includes("62% today")', true)
        ->assertScript('[...document.querySelectorAll("[role=progressbar]")].map((bar) => bar.getAttribute("aria-valuenow"))', ['62', '12'])
        ->assertScript('Math.round(document.querySelector("[data-usage=day] .usage-fill").getBoundingClientRect().width / document.querySelector("[data-usage=day] [role=progressbar]").getBoundingClientRect().width * 100)', 62)
        ->assertScript('Math.round(document.querySelector("main ul").getBoundingClientRect().width) <= 880', true)
        ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth', true)
        ->assertNoJavaScriptErrors()
        ->assertNoAccessibilityIssues()
        ->screenshot(filename: 'assistant-usage-1440');
});

test('on a phone the usage page fits and the History drawer links to it', function () {
    AiUsage::factory()->create(['user_id' => $this->user->id, 'input_tokens' => 31000, 'output_tokens' => 0]);

    $page = visit(route('assistant.usage'), $this->phone)->wait(1.5);

    $page->assertSee('62% used')
        ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth', true)
        ->assertNoJavaScriptErrors()
        ->screenshot(filename: 'assistant-usage-375')
        ->click('[data-test=history-open]')->wait(0.5)
        ->assertScript('[...document.querySelectorAll("[data-test=usage-link]")].some((link) => link.getClientRects().length > 0 && link.textContent.includes("62% today"))', true);
});

test('a spent limit locks the pickers, attach and suggestions with a notice, and leaves typing and Send', function () {
    AiUsage::factory()->create(['user_id' => $this->user->id, 'input_tokens' => 50000, 'output_tokens' => 0]);

    $page = visit(route('assistant'), $this->desktop)->wait(1.5);

    $page->assertSee("You've used today's assistant limit.")->assertSee('See usage')
        ->assertScript('document.querySelector("fieldset").disabled', true)
        ->assertScript('document.querySelector("[data-test=attach]").disabled', true)
        ->assertScript('[...document.querySelectorAll("[aria-label=Suggestions] button")].every((chip) => chip.disabled)', true)
        ->assertScript('document.getElementById("assistant-message").disabled', false)
        ->assertScript('document.querySelector("form button[type=submit]").disabled', false)
        ->assertNoJavaScriptErrors()
        ->assertNoAccessibilityIssues()
        ->screenshot(filename: 'assistant-limit-1440');

    visit(route('assistant'), $this->phone)->wait(1.5)
        ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth', true)
        ->screenshot(filename: 'assistant-limit-375');
});
