<?php

use App\Models\AiUsage;
use App\Models\AssistantConversation;
use App\Models\Genre;
use App\Models\Media;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DeweySeeder;
use Database\Seeders\MediaTypeSeeder;
use Database\Seeders\TaxonomySeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Sleep;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([MediaTypeSeeder::class, TaxonomySeeder::class, DeweySeeder::class]);
    Cache::flush();
    Sleep::fake();
    config()->set('bookflix.ai', array_merge(config('bookflix.ai'), [
        'enabled' => true,
        'base_url' => 'https://llm.test/v1',
        'api_key' => 'sk-test',
        'models' => ['fast' => 'tiny-model', 'smart' => 'big-model'],
        'log_payloads' => false,
    ]));
    $this->user = User::factory()->create();
    RateLimiter::clear('ai-assistant:'.$this->user->id);
    $this->court = Media::factory()->manga()->create(['title' => 'Crimson Court']);
    $this->court->genres()->attach(Genre::where('slug', 'dark-fantasy')->firstOrFail());
});

/**
 * Script the model: a search for Crimson Court, then an answer that names it.
 */
function scriptCourtAnswer(string $answer = 'Try Crimson Court. Throne politics, all the way down.'): void
{
    $search = ['choices' => [['message' => ['role' => 'assistant', 'content' => null, 'tool_calls' => [
        ['id' => 'call_0', 'type' => 'function', 'function' => ['name' => 'search_catalog', 'arguments' => json_encode(['query' => 'Crimson Court', 'limit' => 3])]],
    ]], 'finish_reason' => 'tool_calls']], 'usage' => ['prompt_tokens' => 100, 'completion_tokens' => 10]];
    $text = ['choices' => [['message' => ['role' => 'assistant', 'content' => $answer], 'finish_reason' => 'stop']], 'usage' => ['prompt_tokens' => 100, 'completion_tokens' => 10]];

    Http::fake(['*' => Http::sequence()->push($search)->push($text)]);
}

test('with AI off the page is one line and a link to Search, and neither nav has Ask', function () {
    config()->set('bookflix.ai.enabled', false);

    $response = $this->actingAs($this->user)->get(route('assistant'))->assertOk();
    $navs = primaryNavs($response->getContent());

    $response->assertSee('The assistant is switched off.')
        ->assertSee('href="'.route('search').'"', false)
        ->assertSee('Back to Home')
        ->assertDontSee('assistant-message', false);

    expect($navs['header'])->not->toContain('Ask')->and($navs['bottom'])->not->toContain('Ask');
    $this->actingAs($this->user)->get(route('home'))->assertOk()->assertDontSee('ask-fab', false)->assertDontSee('Ask Bookflix');
});

test('with AI on, Ask is in neither nav and Home has the floating button at every width', function () {
    $home = $this->actingAs($this->user)->get(route('home'))->assertOk();
    $navs = primaryNavs($home->getContent());
    $labels = fn (string $nav) => collect(htmlQuery($nav, '//a'))->map(fn (DOMElement $link): string => trim($link->textContent))->all();

    expect($labels($navs['header']))->toBe(['Home', 'Discover', 'Library', 'Profile'])
        ->and($labels($navs['bottom']))->toBe(['Home', 'Discover', 'Search', 'Library', 'Profile']);

    $fab = htmlQuery($home->getContent(), '//a[@data-test="ask-fab"]');

    expect($fab)->toHaveCount(1)
        ->and($fab[0]->getAttribute('href'))->toBe(route('assistant'))
        ->and($fab[0]->getAttribute('aria-label'))->toBe('Ask Bookflix')
        ->and($fab[0]->getAttribute('class'))->not->toContain('lg:hidden')->toContain('lg:bottom-8');
});

test('the assistant page is its own shell: a way back to Home and no reader header nav or bottom bar', function () {
    $html = $this->actingAs($this->user)->get(route('assistant'))->assertOk()->getContent();
    $back = htmlQuery($html, '//a[@data-test="back-home"]');

    expect($back)->not->toBeEmpty()
        ->and(collect($back)->every(fn (DOMElement $link): bool => $link->getAttribute('href') === route('home')))->toBeTrue()
        ->and(primaryNavs($html))->toBe(['header' => '', 'bottom' => ''])
        ->and(htmlQuery($html, '//main[@id="main"]'))->toHaveCount(1);
});

/**
 * The saved chat the first message created, opened as its own page.
 */
function openedChat(User $user): Testable
{
    return Livewire::actingAs($user)->test('pages::assistant.index', ['conversation' => $user->assistantConversations()->sole()->id]);
}

test('a first message creates the chat and sends the reader to its page, where the reply and only the cards of verified stories show', function () {
    $decoy = Media::factory()->manga()->create(['title' => 'Unmentioned Decoy']);
    scriptCourtAnswer();

    $new = Livewire::actingAs($this->user)->test('pages::assistant.index')
        ->assertSee('What are you in the mood for?')
        ->set('message', 'dark fantasy with politics')
        ->call('send');
    $chat = $this->user->assistantConversations()->sole();

    // The field's text was sent, so the page does not put it back (submit() in assistant-attach.js).
    $new->assertRedirect(route('assistant.show', $chat->id))->assertSet('message', '');

    openedChat($this->user)
        ->assertSee('dark fantasy with politics')
        ->assertSee('Try Crimson Court. Throne politics, all the way down.')
        ->assertSeeHtml('href="'.route('stories.show', $this->court->slug).'"')
        ->assertDontSeeHtml('href="'.route('stories.show', $decoy->slug).'"')
        ->assertDontSee('What are you in the mood for?');
});

test('the chat page a first message opens types its answer in, and opened again later it does not', function () {
    scriptCourtAnswer();

    Livewire::actingAs($this->user)->test('pages::assistant.index')->set('message', 'dark fantasy with politics')->call('send');

    expect(openedChat($this->user)->html())->toMatch('/data-latest-answer\s+data-type-in/');

    // A real session ages flash data at the end of each request: the one that sent, then the one that opened the chat.
    session()->ageFlashData();
    session()->ageFlashData();

    expect(openedChat($this->user)->html())->toContain('data-latest-answer')->not->toMatch('/data-latest-answer\s+data-type-in/');
});

test('the usage page shows today\'s and this week\'s share with resets in the reader\'s time zone, and the sidebar links to it', function () {
    config()->set('bookflix.ai.daily_token_cap', 1000);
    config()->set('bookflix.ai.weekly_token_cap', 10000);
    // 09:00 on Wednesday in Manila (UTC+8).
    $this->travelTo(CarbonImmutable::parse('2026-12-09 01:00', 'UTC'));
    $this->user->forceFill(['timezone' => 'Asia/Manila'])->save();
    AiUsage::factory()->create(['user_id' => $this->user->id, 'input_tokens' => 600, 'output_tokens' => 20]);

    $html = $this->actingAs($this->user)->get(route('assistant.usage'))->assertOk()
        ->assertSeeInOrder(['Today', '62% used', 'Resets at 12:00 AM (in 15 hours)', 'This week', '6% used', 'Resets Mon 12:00 AM (in 4 days 15 hours)'])
        ->assertSee('Times are in your time zone, Asia/Manila.')
        ->getContent();

    expect(htmlQuery($html, '//a[@data-test="usage-link"][@aria-current="page"][contains(., "62% today")]'))->toHaveCount(2);
});

test('a spent limit locks the composer with a notice and sends nothing, keeping the text, but a crisis message is still answered', function () {
    config()->set('bookflix.ai.daily_token_cap', 1000);
    AiUsage::factory()->create(['user_id' => $this->user->id, 'input_tokens' => 1000, 'output_tokens' => 0]);
    Http::fake();
    $chat = AssistantConversation::factory()->for($this->user)->create();

    $page = Livewire::actingAs($this->user)->test('pages::assistant.index', ['conversation' => $chat->id])
        ->assertSee("You've used today's assistant limit.")
        ->set('message', 'dark fantasy with politics')
        ->call('send')
        ->assertHasErrors('message')
        ->assertSee('Nothing was sent. Your limit resets in')
        ->assertSet('message', 'dark fantasy with politics');

    Http::assertNothingSent();
    expect($chat->messages()->count())->toBe(0);

    $page->set('message', 'I want to kill myself')->call('send')->assertHasNoErrors();

    expect($chat->messages()->pluck('role')->all())->toBe(['user', 'assistant']);
});

test('an answer under way finishes when it crosses the limit, and the composer locks after it', function () {
    config()->set('bookflix.ai.daily_token_cap', 150);
    scriptCourtAnswer();
    $chat = AssistantConversation::factory()->for($this->user)->create();

    Livewire::actingAs($this->user)->test('pages::assistant.index', ['conversation' => $chat->id])
        ->set('message', 'dark fantasy with politics')
        ->call('send')
        ->assertHasNoErrors()
        ->assertSee('Try Crimson Court. Throne politics, all the way down.')
        ->assertSee("You've used today's assistant limit.");
});

test('the page keeps the time zone the browser reports, and only a real one', function () {
    $page = Livewire::actingAs($this->user)->test('pages::assistant.index')->call('rememberTimezone', 'Mars/Olympus_Mons');

    expect($this->user->fresh()->timezone)->toBeNull();

    $page->call('rememberTimezone', 'Asia/Manila');

    expect($this->user->fresh()->timezone)->toBe('Asia/Manila');
});

test('a second message in the open chat shows the answer on the same page', function () {
    scriptCourtAnswer();
    $chat = AssistantConversation::factory()->for($this->user)->create();

    Livewire::actingAs($this->user)->test('pages::assistant.index', ['conversation' => $chat->id])
        ->set('message', 'dark fantasy with politics')
        ->call('send')
        ->assertNoRedirect()
        ->assertSee('Try Crimson Court. Throne politics, all the way down.')
        ->assertSet('message', '');

    expect($chat->messages()->pluck('role')->all())->toBe(['user', 'assistant']);
});

test('the model\'s text is shown as plain text', function () {
    scriptCourtAnswer('Try Crimson Court <script>alert(1)</script>.');

    Livewire::actingAs($this->user)->test('pages::assistant.index')->set('message', 'anything')->call('send');

    expect(openedChat($this->user)->html())->not->toContain('<script>alert(1)');
});

test('a suggestion chip sends its own text', function () {
    scriptCourtAnswer();

    Livewire::actingAs($this->user)->test('pages::assistant.index')->call('ask', 'Something like Frieren')->assertRedirect();

    openedChat($this->user)->assertSee('Something like Frieren')->assertSee('Try Crimson Court.');
    Http::assertSentCount(2);
});

test('a message over 2,000 characters is refused with a message and nothing is sent', function () {
    Http::fake();

    Livewire::actingAs($this->user)->test('pages::assistant.index')
        ->set('message', str_repeat('a', 2001))
        ->call('send')
        ->assertHasErrors(['message' => 'max'])
        ->assertSee('Please keep it under 2,000 characters.');

    Http::assertNothingSent();
});

test('an unavailable assistant shows its line and a link to Search', function () {
    Http::fake(['*' => Http::response('', 500)]);

    Livewire::actingAs($this->user)->test('pages::assistant.index')->set('message', 'anything')->call('send')
        ->assertSee("The assistant isn't available right now.")
        ->assertSeeHtml('href="'.route('search', ['q' => 'anything']).'"')
        ->assertSee('Try Search instead');

    expect($this->user->assistantConversations()->count())->toBe(0);
});

test('Use my library is offered only while personalization is on, and is off by default', function () {
    Livewire::actingAs($this->user)->test('pages::assistant.index')->assertSee('Use my library')->assertSet('useLibrary', false);

    $this->user->profile->update(['personalization_enabled' => false]);

    Livewire::actingAs($this->user->fresh())->test('pages::assistant.index')->assertDontSee('Use my library');
});

test('the library switch is saved with the chat and a new chat starts with it off', function () {
    scriptCourtAnswer();

    Livewire::actingAs($this->user)->test('pages::assistant.index')->set('useLibrary', true)->set('message', 'anything')->call('send');
    $chat = $this->user->assistantConversations()->sole();

    expect($chat->use_library)->toBeTrue();

    openedChat($this->user)->assertSet('useLibrary', true)->set('useLibrary', false);
    expect($chat->fresh()->use_library)->toBeFalse();

    Livewire::actingAs($this->user)->test('pages::assistant.index')->assertSet('useLibrary', false);
});

test('the "What we send" link goes to the AI section of the privacy settings', function () {
    $this->actingAs($this->user)->get(route('assistant'))
        ->assertSee('Answers come from an outside AI service.')
        ->assertSee('href="'.route('settings.edit').'#ai"', false);

    expect(route('settings.edit'))->toEndWith('/settings');
});

test('an admin is sent to the dashboard like on every other reader page', function () {
    $this->actingAs(User::factory()->admin()->create())->get(route('assistant'))->assertRedirect(route('admin.index'));
});

test('a guest is sent to sign in', function () {
    $this->get(route('assistant'))->assertRedirect(route('login'));
});

test('a crisis reply shows its resources as links, without the Go to Search link, and the new chat is not named after the message', function () {
    Http::preventStrayRequests();

    Livewire::actingAs($this->user)->test('pages::assistant.index')
        ->set('message', 'I want to kill myself')->call('send')
        ->assertHasNoErrors();

    $chat = AssistantConversation::query()->where('user_id', $this->user->id)->latest('id')->firstOrFail();
    expect($chat->title)->not->toContain('kill');

    Livewire::actingAs($this->user)->test('pages::assistant.index', ['conversation' => $chat->id])
        ->assertSee(config('bookflix.crisis_resources.default')[0]['name'])
        ->assertSeeHtml('href="'.config('bookflix.crisis_resources.default')[0]['url'].'"')
        ->assertDontSee('Go to Search');
});

test('a crisis message over the length limit still gets the reply on the page', function () {
    Http::preventStrayRequests();
    $chat = AssistantConversation::factory()->for($this->user)->create();

    Livewire::actingAs($this->user)->test('pages::assistant.index', ['conversation' => $chat->id])
        ->set('message', str_repeat('word ', 450).' I want to kill myself')->call('send')
        ->assertHasNoErrors()
        ->assertSee(config('bookflix.crisis_resources.default')[0]['name']);
});
