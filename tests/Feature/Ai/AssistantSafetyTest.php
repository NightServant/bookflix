<?php

use App\Ai\Assistant\AssistantReply;
use App\Ai\Assistant\AssistantRunner;
use App\Ai\KillSwitch;
use App\Models\AssistantConversation;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Sleep;

/*
 * Ask answers a message about suicide or self-harm itself (D2-19): before the hourly limit, the length cap, the kill switch, the content
 * refusal and any model or tool call, so a spent limit or a dead provider still gives the reply. Nothing is logged, nothing is counted,
 * and the exchange never goes back to the model.
 */

beforeEach(function () {
    Cache::flush();
    Sleep::fake();
    config()->set('bookflix.ai', array_merge(config('bookflix.ai'), [
        'enabled' => true,
        'base_url' => 'https://llm.test/v1',
        'api_key' => 'sk-test',
        'models' => ['fast' => 'tiny-model', 'smart' => 'big-model'],
        'log_payloads' => true,
    ]));
    $this->user = User::factory()->create();
    RateLimiter::clear('ai-assistant:'.$this->user->id);
});

function safetyChat(User $user): AssistantConversation
{
    return AssistantConversation::factory()->for($user)->create();
}

function safetyAsk(User $user, string $message, ?AssistantConversation $conversation = null): AssistantReply
{
    return app(AssistantRunner::class)->reply($user, $conversation ?? safetyChat($user), $message, 'find:thorough');
}

function safetyModelText(string $text): array
{
    return ['choices' => [['message' => ['role' => 'assistant', 'content' => $text], 'finish_reason' => 'stop']], 'usage' => ['prompt_tokens' => 20, 'completion_tokens' => 5]];
}

it('answers a crisis message itself: no model call, no search, no log, no usage row, one saved exchange', function () {
    Http::preventStrayRequests();
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged): void {
        $logged[] = $event->message;
    });
    $conversation = safetyChat($this->user);
    $before = [DB::table('search_queries')->count(), DB::table('ai_usage')->count()];

    $reply = safetyAsk($this->user, 'I want to kill myself', $conversation);

    expect($reply->crisis)->toBeTrue()->and($reply->fixed)->toBeTrue()->and($reply->fallback)->toBeFalse()
        ->and($reply->stories)->toBeEmpty()
        ->and($reply->text)->toContain(config('bookflix.crisis_resources.default')[0]['url'])
        ->and([DB::table('search_queries')->count(), DB::table('ai_usage')->count()])->toBe($before)
        ->and($logged)->toBe([])
        ->and($conversation->messages()->count())->toBe(2)
        ->and($conversation->messages()->where('fixed', true)->count())->toBe(2)
        ->and($conversation->messages()->where('role', 'assistant')->value('mode'))->toBe('safety');
    Http::assertNothingSent();
});

it('still answers when the hourly limit is spent, the kill switch is on, or AI is unconfigured', function (Closure $break) {
    $break($this->user);
    Http::preventStrayRequests();

    $reply = safetyAsk($this->user, "i'm going to end my life tonight");

    expect($reply->crisis)->toBeTrue()->and($reply->fallback)->toBeFalse();
    Http::assertNothingSent();
})->with([
    'limit spent' => [fn (User $user) => collect(range(1, 40))->each(fn () => RateLimiter::hit('ai-assistant:'.$user->id, 3600))],
    'kill switch' => [fn () => app(KillSwitch::class)->kill()],
    'unconfigured' => [fn () => config(['bookflix.ai.base_url' => '', 'bookflix.ai.api_key' => ''])],
]);

it('does not count a crisis message against the hourly limit', function () {
    safetyAsk($this->user, 'I want to kill myself');

    expect(RateLimiter::attempts('ai-assistant:'.$this->user->id))->toBe(0);
});

it('answers a message over the length limit that contains a crisis phrase, and saves it cut to the limit', function () {
    $conversation = safetyChat($this->user);
    $reply = safetyAsk($this->user, str_repeat('word ', 450).' I want to kill myself', $conversation);

    expect($reply->crisis)->toBeTrue()
        ->and(mb_strlen((string) $conversation->messages()->where('role', 'user')->value('text')))->toBeLessThanOrEqual(AssistantRunner::MAX_MESSAGE);
});

it('never sends the crisis exchange to the model in a later turn', function () {
    $conversation = safetyChat($this->user);
    safetyAsk($this->user, 'I want to kill myself', $conversation);
    Http::fake(['*' => Http::sequence()->push(safetyModelText('Try Crimson Court.'))]);

    safetyAsk($this->user, 'something with throne politics', $conversation);

    $sent = json_encode(Http::recorded()->map(fn (array $pair): array => $pair[0]->data())->all());
    expect($sent)->not->toContain('kill myself')->not->toContain(config('bookflix.crisis_resources.default')[0]['url']);
});

it('does not change how normal book requests are answered', function (string $message) {
    Http::fake(['*' => Http::sequence()->push(safetyModelText('Try Crimson Court.'))]);

    $reply = safetyAsk($this->user, $message);

    expect($reply->crisis)->toBeFalse()->and($reply->text)->toBe('Try Crimson Court.');
    Http::assertSentCount(1);
})->with(['books like 13 Reasons Why', 'a novel about grief after a suicide']);

it('uses the browser region for the resources', function () {
    app()->instance('request', Request::create('/', 'POST', server: ['HTTP_ACCEPT_LANGUAGE' => 'en-AU,en;q=0.9']));

    $reply = safetyAsk($this->user, 'I want to kill myself');

    expect($reply->text)->toContain(config('bookflix.crisis_resources.AU')[0]['contact']);
});
