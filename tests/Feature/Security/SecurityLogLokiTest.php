<?php

use App\Models\User;
use App\Support\Logging\LokiHandler;
use App\Support\Logging\SecurityChannel;
use App\Support\SecurityLog;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Monolog\Handler\BufferHandler;
use Monolog\Handler\StreamHandler;

/*
 * The security log leaves the host: events are batched per request and pushed once to a Loki endpoint (Grafana Cloud's free plan, or a self-hosted Loki).
 * The push never breaks or noticeably slows a response, and what it carries is exactly what the file carried: no email, password, token, body or header.
 */

beforeEach(function () {
    $this->stderrCopy = tempnam(sys_get_temp_dir(), 'seclog');
    $this->errorLog = tempnam(sys_get_temp_dir(), 'errlog');
    $this->previousErrorLog = ini_set('error_log', $this->errorLog);

    $this->shipTo = function (?string $url = 'https://logs.example.test', ?string $user = '12345', ?string $token = 'glc_secret_token') {
        config(['logging.channels.security' => [
            'driver' => 'custom', 'via' => SecurityChannel::class, 'level' => 'info',
            'url' => $url, 'user' => $user, 'token' => $token, 'stream' => $this->stderrCopy,
        ]]);
        Log::forgetChannel('security');
    };

    ($this->shipTo)();

    // Loki answers 204 unless a test says otherwise (Http::fake stubs stack, and the first match wins, so each test fakes for itself).
    $this->lokiAnswers = fn () => Http::fake(['*' => Http::response('', 204)]);
});

afterEach(function () {
    ini_set('error_log', $this->previousErrorLog === false ? '' : $this->previousErrorLog);
    @unlink($this->stderrCopy);
    @unlink($this->errorLog);
});

/** @return array<string, mixed> the decoded body of the one push that was sent */
function lokiPush(): array
{
    $pushes = Http::recorded()->filter(fn (array $pair) => str_ends_with($pair[0]->url(), '/loki/api/v1/push'));

    expect($pushes)->toHaveCount(1);

    return $pushes->first()[0]->data();
}

test('a 403 is pushed once, with basic auth, low-cardinality labels, a nanosecond timestamp and the structured line', function () {
    ($this->lokiAnswers)();
    $reader = User::factory()->create();

    $this->actingAs($reader)->get(route('admin.index'))->assertForbidden();

    $request = Http::recorded()->first()[0];
    $push = lokiPush();
    $stream = $push['streams'][0];
    $line = json_decode($stream['values'][0][1], true);

    expect($request->url())->toBe('https://logs.example.test/loki/api/v1/push')
        ->and($request->header('Authorization'))->toBe(['Basic '.base64_encode('12345:glc_secret_token')])
        ->and($push['streams'])->toHaveCount(1)->and($stream['values'])->toHaveCount(1)
        ->and($stream['stream'])->toEqual(['app' => 'bookflix', 'env' => 'testing', 'channel' => 'security', 'level' => 'warning', 'event' => 'forbidden'])
        ->and($stream['values'][0][0])->toMatch('/^\d{19}$/')
        ->and($line)->toMatchArray(['event' => 'forbidden', 'route' => 'admin.index', 'method' => 'GET', 'status' => 403, 'user_id' => $reader->id]);
});

test('a failed sign-in pushes a hash of the email and never the email or the password', function () {
    ($this->lokiAnswers)();
    $this->post(route('login.store'), ['email' => 'Someone@Example.com', 'password' => 'the-wrong-secret'])->assertSessionHasErrors();

    $body = json_encode(lokiPush());

    expect($body)->toContain(substr(hash('sha256', 'someone@example.com'), 0, 12))
        ->and($body)->not->toContain('Someone')->not->toContain('someone@')->not->toContain('the-wrong-secret')->not->toContain('glc_secret_token')
        ->and(json_decode($body, true)['streams'][0]['stream'])->not->toHaveKeys(['ip', 'user_id', 'route', 'email_hash']);
});

test('events of one request go out in one push', function () {
    ($this->lokiAnswers)();
    $request = Request::create('/somewhere', 'POST');

    SecurityLog::forbidden($request);
    SecurityLog::forbidden($request);
    SecurityLog::tooManyRequests($request);
    SecurityLog::flush();

    $push = lokiPush();
    $values = collect($push['streams'])->sum(fn (array $stream) => count($stream['values']));

    expect($values)->toBe(3)->and($push['streams'])->toHaveCount(2);
});

test('nothing is sent when nothing was logged', function () {
    ($this->lokiAnswers)();
    $this->get(route('landing'))->assertOk();

    Http::assertNothingSent();
});

test('a Loki server error leaves the response exactly as it was, and is reported without the token', function () {
    Http::fake(['*' => Http::response('boom', 500)]);

    $this->post(route('login.store'), ['email' => 'x@example.com', 'password' => 'wrong-guess'])->assertSessionHasErrors('email');
    $this->actingAs(User::factory()->create())->get(route('admin.index'))->assertForbidden();

    $reported = (string) file_get_contents($this->errorLog);

    expect($reported)->toContain('Loki')->and($reported)->toContain('500')->and($reported)->not->toContain('glc_secret_token')->not->toContain('boom');
});

test('an unreachable Loki leaves the response exactly as it was', function () {
    Http::fake(fn (ClientRequest $request) => throw new ConnectionException('cURL error 6: could not resolve host'));

    $this->post(route('login.store'), ['email' => 'x@example.com', 'password' => 'wrong-guess'])->assertSessionHasErrors('email');
    $this->actingAs(User::factory()->create())->get(route('admin.index'))->assertForbidden();

    expect((string) file_get_contents($this->errorLog))->toContain('Loki')->not->toContain('glc_secret_token');
});

test('with a user id the push uses basic auth; with only a token a bearer one; with neither none', function (?string $user, ?string $token, ?string $expected) {
    ($this->lokiAnswers)();
    ($this->shipTo)('https://logs.example.test', $user, $token);

    SecurityLog::forbidden(Request::create('/somewhere'));
    SecurityLog::flush();

    $header = Http::recorded()->first()[0]->header('Authorization');

    expect($header === [] ? null : $header[0])->toBe($expected);
})->with([
    'user and token' => ['12345', 'tok', 'Basic '.base64_encode('12345:tok')],
    'token only' => [null, 'tok', 'Bearer tok'],
    'empty user and a token' => ['', 'tok', 'Bearer tok'],
    'neither' => [null, null, null],
]);

test('without a Loki URL nothing is sent and the stderr copy still gets the line', function () {
    ($this->lokiAnswers)();
    ($this->shipTo)(null, '12345', 'glc_secret_token');

    $this->actingAs(User::factory()->create())->get(route('admin.index'))->assertForbidden();

    $handlers = Log::channel('security')->getLogger()->getHandlers();
    $copy = (string) file_get_contents($this->stderrCopy);

    Http::assertNothingSent();
    expect($handlers)->toHaveCount(1)->and($handlers[0])->toBeInstanceOf(StreamHandler::class)
        ->and($copy)->toContain('"event":"forbidden"')->and($copy)->not->toContain('glc_secret_token');
});

test('with a Loki URL the channel is the stderr copy plus one buffered Loki handler', function () {
    $handlers = Log::channel('security')->getLogger()->getHandlers();
    $classes = array_map(fn ($handler) => $handler::class, $handlers);

    expect($classes)->toContain(BufferHandler::class)->toContain(StreamHandler::class)->and(count($handlers))->toBe(2);
    expect(LokiHandler::class)->toBeString();
});
