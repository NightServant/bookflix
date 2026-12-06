<?php

use App\Harvest\Enums\LicenseVerdict;
use App\Harvest\Enums\RecordState;
use App\Harvest\HarvestApi;
use App\Harvest\HarvestRequestRefused;
use App\Harvest\Jobs\DownloadHarvestFile;
use App\Harvest\Jobs\PromoteRecord;
use App\Harvest\Models\HarvestFile;
use App\Harvest\Models\LicenseEvidence;
use App\Harvest\Models\RawRecord;
use App\Harvest\ReadyItem;
use App\Models\User;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\Support\Harvest\HarvestTesting;

/*
 * The internal harvest API (Task 8.7, brief F5): the admin screen's only way into the harvest database when the harvester runs elsewhere. No
 * session and no cookie: every request needs the service token, compared in constant time, and none is served while no token is set.
 */

const HARVEST_TOKEN = 'right-token-value-0123456789';

beforeEach(function () {
    HarvestTesting::useFakeAdapter();
    config(['bookflix.harvest.service_token' => HARVEST_TOKEN]);
});

function harvestHeaders(string $token = HARVEST_TOKEN): array
{
    return ['Authorization' => "Bearer {$token}"];
}

/** A record the licence gate sent to an admin, with its evidence pending. */
function reviewRecord(string $title = 'Unclear Tales'): RawRecord
{
    $record = HarvestTesting::harvested($title, RecordState::NeedsReview);
    $record->file?->delete();
    $record->evidence?->update(['auto_assessment' => LicenseVerdict::Review, 'rights_statement' => 'Licensed to the public, see page']);

    return $record->fresh(['file', 'evidence', 'source']);
}

test('the internal api refuses a missing, wrong, short or unconfigured token', function (?string $sent, ?string $configured, int $status) {
    Bus::fake();
    config(['bookflix.harvest.service_token' => $configured]);
    $headers = $sent === null ? [] : ['Authorization' => "Bearer {$sent}"];

    $this->getJson(route('internal.harvest.ready'), $headers)->assertStatus($status);
    $this->postJson(route('internal.harvest.promote'), ['record' => 1, 'admin_id' => 1], $headers)->assertStatus($status);
    $this->postJson(route('internal.harvest.decide'), ['record' => 1, 'decision' => 'approved', 'admin_id' => 1], $headers)->assertStatus($status);
    Bus::assertNothingDispatched();
})->with([
    'no token' => [null, HARVEST_TOKEN, 401],
    'wrong token' => ['wrong-token-value-0123456789', HARVEST_TOKEN, 401],
    'a prefix of the token' => ['right-token', HARVEST_TOKEN, 401],
    'server has no token' => ['anything', null, 503],
    'server token is empty' => ['', '', 503],
    'server token is too short to be safe' => ['short', 'short', 503],
]);

test('a token sent any other way than the bearer header is refused', function () {
    $this->getJson(route('internal.harvest.ready').'?token='.HARVEST_TOKEN)->assertUnauthorized();
    $this->withCookie('token', HARVEST_TOKEN)->getJson(route('internal.harvest.ready'))->assertUnauthorized();
});

test('every internal harvest route is throttled and then needs the service token', function () {
    $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($route) => str_starts_with((string) $route->getName(), 'internal.harvest.'));

    expect($routes)->toHaveCount(3);

    foreach ($routes as $route) {
        $middleware = $route->gatherMiddleware();
        expect($middleware)->toContain('api')->toContain('throttle:60,1')->toContain('harvest.token')->not->toContain('web')
            ->and(array_search('throttle:60,1', $middleware, true))->toBeLessThan(array_search('harvest.token', $middleware, true))
            ->and($route->uri())->toStartWith('internal/harvest/');
    }
});

test('the token is compared in constant time', function () {
    expect(file_get_contents(app_path('Http/Middleware/VerifyHarvestToken.php')))->toContain('hash_equals');
});

test('the internal routes have no session, no cookies and no csrf, and answer errors as json', function () {
    $response = $this->get(route('internal.harvest.ready'));

    $response->assertUnauthorized()->assertHeader('Content-Type', 'application/json');
    expect($response->headers->getCookies())->toBe([]);

    $this->post(route('internal.harvest.promote'), ['record' => 'x', 'admin_id' => 1], harvestHeaders())->assertStatus(422)->assertJsonValidationErrors('record');
});

test('the right token lists ready and review items with licence evidence and the scan state', function () {
    $ready = HarvestTesting::harvested('Frankenstein');
    $review = reviewRecord();
    HarvestTesting::harvested('Already Gone', RecordState::Promoted);
    HarvestTesting::harvested('A Second Copy', RecordState::Duplicate);

    $this->getJson(route('internal.harvest.ready'), harvestHeaders())
        ->assertOk()
        ->assertJsonCount(1, 'ready')
        ->assertJsonCount(1, 'review')
        ->assertJsonPath('ready.0.record_id', $ready->id)
        ->assertJsonPath('ready.0.title', 'Frankenstein')
        ->assertJsonPath('ready.0.creators', ['Ada Example'])
        ->assertJsonPath('ready.0.source', $ready->source->name)
        ->assertJsonPath('ready.0.format', 'epub')
        ->assertJsonPath('ready.0.bytes', $ready->file->bytes)
        ->assertJsonPath('ready.0.sha256', $ready->file->sha256)
        ->assertJsonPath('ready.0.scan_status', 'not_scanned')
        ->assertJsonPath('ready.0.license', 'Public domain in the USA.')
        ->assertJsonPath('ready.0.rights_statement', 'Public domain in the USA.')
        ->assertJsonPath('ready.0.evidence_url', 'https://library.example/rights/'.$ready->external_id)
        ->assertJsonPath('ready.0.jurisdiction', 'US')
        ->assertJsonPath('ready.0.auto_assessment', 'allowed')
        ->assertJsonPath('review.0.record_id', $review->id)
        ->assertJsonPath('review.0.rights_statement', 'Licensed to the public, see page')
        ->assertJsonPath('review.0.auto_assessment', 'review')
        ->assertJsonPath('review.0.format', null);
});

test('a reviewed item that an admin already decided is no longer listed for review', function () {
    $review = reviewRecord();
    $review->evidence->update(['decision' => 'rejected', 'reviewer' => 1, 'decided_at' => now()]);

    $this->getJson(route('internal.harvest.ready'), harvestHeaders())->assertOk()->assertJsonCount(0, 'review');
});

test('promote queues the promotion job with the admin who asked', function () {
    Bus::fake();
    $admin = User::factory()->admin()->create();
    $record = HarvestTesting::harvested('Frankenstein');

    $this->postJson(route('internal.harvest.promote'), ['record' => $record->id, 'admin_id' => $admin->id], harvestHeaders())->assertAccepted();

    Bus::assertDispatched(PromoteRecord::class, fn (PromoteRecord $job) => $job->rawRecordId === $record->id && $job->adminId === $admin->id && $job->queue === 'harvest');
});

test('promote refuses a record that is gone or not ready, and someone who is not an active admin', function () {
    Bus::fake();
    $admin = User::factory()->admin()->create();
    $ready = HarvestTesting::harvested('Frankenstein');
    $quarantined = HarvestTesting::harvested('Bad File', RecordState::Quarantined);

    $this->postJson(route('internal.harvest.promote'), ['record' => 999999, 'admin_id' => $admin->id], harvestHeaders())->assertNotFound();
    $this->postJson(route('internal.harvest.promote'), ['record' => $quarantined->id, 'admin_id' => $admin->id], harvestHeaders())->assertStatus(409)->assertJsonPath('message', 'This harvested item is no longer ready to add.');
    $this->postJson(route('internal.harvest.promote'), ['record' => $ready->id, 'admin_id' => User::factory()->create()->id], harvestHeaders())->assertForbidden();
    $this->postJson(route('internal.harvest.promote'), ['record' => $ready->id, 'admin_id' => 999999], harvestHeaders())->assertForbidden();

    Bus::assertNothingDispatched();
});

test('promote and decide refuse a bad body', function (string $route, array $body) {
    Bus::fake();

    $this->postJson(route($route), $body, harvestHeaders())->assertUnprocessable();
    Bus::assertNothingDispatched();
})->with([
    'no record' => ['internal.harvest.promote', ['admin_id' => 1]],
    'record is not a number' => ['internal.harvest.promote', ['record' => 'x', 'admin_id' => 1]],
    'no admin' => ['internal.harvest.promote', ['record' => 1]],
    'the system is not an admin here' => ['internal.harvest.promote', ['record' => 1, 'admin_id' => 0]],
    'unknown decision' => ['internal.harvest.decide', ['record' => 1, 'decision' => 'maybe', 'admin_id' => 1]],
]);

test('approving a review item records the reviewer and queues its download', function () {
    Bus::fake();
    $admin = User::factory()->admin()->create();
    $review = reviewRecord();

    $this->postJson(route('internal.harvest.decide'), ['record' => $review->id, 'decision' => 'approved', 'admin_id' => $admin->id], harvestHeaders())->assertOk();

    $evidence = LicenseEvidence::query()->where('raw_record_id', $review->id)->sole();
    expect($evidence)->decision->toBe('approved')->reviewer->toBe($admin->id)->decided_at->not->toBeNull()
        ->and($review->fresh()->state)->toBe(RecordState::Queued)
        ->and(HarvestFile::query()->where('raw_record_id', $review->id)->sole()->source_url)->toBe('https://library.example/a.epub');
    Bus::assertDispatched(DownloadHarvestFile::class, fn (DownloadHarvestFile $job) => $job->rawRecordId === $review->id);
});

test('rejecting a review item blocks it and queues nothing', function () {
    Bus::fake();
    $admin = User::factory()->admin()->create();
    $review = reviewRecord();

    $this->postJson(route('internal.harvest.decide'), ['record' => $review->id, 'decision' => 'rejected', 'admin_id' => $admin->id], harvestHeaders())->assertOk();

    expect($review->evidence->fresh())->decision->toBe('rejected')->reviewer->toBe($admin->id)
        ->and($review->fresh()->state)->toBe(RecordState::Blocked)
        ->and(HarvestFile::query()->where('raw_record_id', $review->id)->exists())->toBeFalse();
    Bus::assertNothingDispatched();
});

test('a decision is refused for a record that is not waiting for one, or from someone who is not an active admin', function () {
    Bus::fake();
    $admin = User::factory()->admin()->create();
    $ready = HarvestTesting::harvested('Frankenstein');
    $review = reviewRecord();
    $decided = reviewRecord('Decided');
    $decided->evidence->update(['decision' => 'rejected', 'reviewer' => $admin->id, 'decided_at' => now()]);

    $this->postJson(route('internal.harvest.decide'), ['record' => $ready->id, 'decision' => 'approved', 'admin_id' => $admin->id], harvestHeaders())->assertStatus(409);
    $this->postJson(route('internal.harvest.decide'), ['record' => $decided->id, 'decision' => 'approved', 'admin_id' => $admin->id], harvestHeaders())->assertStatus(409);
    $this->postJson(route('internal.harvest.decide'), ['record' => 999999, 'decision' => 'approved', 'admin_id' => $admin->id], harvestHeaders())->assertNotFound();
    $this->postJson(route('internal.harvest.decide'), ['record' => $review->id, 'decision' => 'approved', 'admin_id' => User::factory()->create()->id], harvestHeaders())->assertForbidden();
    $this->postJson(route('internal.harvest.decide'), ['record' => $review->id, 'decision' => 'approved', 'admin_id' => User::factory()->admin()->create(['deactivated_at' => now()])->id], harvestHeaders())->assertForbidden();

    expect($review->fresh()->state)->toBe(RecordState::NeedsReview)->and($decided->evidence->fresh()->decision)->toBe('rejected');
    Bus::assertNothingDispatched();
});

test('the api is throttled', function () {
    foreach (range(1, 60) as $attempt) {
        $this->getJson(route('internal.harvest.ready'), harvestHeaders('wrong-token-value-0123456789'))->assertUnauthorized();
    }

    $this->getJson(route('internal.harvest.ready'), harvestHeaders())->assertTooManyRequests();
});

test('HarvestApi reads the harvest database in process when no api url is set', function () {
    Bus::fake();
    Http::fake();
    $ready = HarvestTesting::harvested('Frankenstein');
    $admin = User::factory()->admin()->create();

    $listed = app(HarvestApi::class)->ready();
    app(HarvestApi::class)->promote($ready->id, $admin->id);

    expect($listed['ready'])->toHaveCount(1)->and($listed['ready'][0])->toBeInstanceOf(ReadyItem::class)->and($listed['ready'][0]->recordId)->toBe($ready->id)
        ->and($listed['review'])->toBe([]);
    Bus::assertDispatched(PromoteRecord::class, fn (PromoteRecord $job) => $job->adminId === $admin->id);
    Http::assertNothingSent();
});

test('HarvestApi calls the harvest service over https with the bearer token when an api url is set', function () {
    config(['bookflix.harvest.api_url' => 'https://harvest.example.test/internal/harvest']);
    $item = ['record_id' => 5, 'title' => 'Dracula', 'creators' => ['Bram Stoker'], 'source' => 'Project Gutenberg', 'format' => 'epub', 'bytes' => 10, 'sha256' => str_repeat('a', 64),
        'scan_status' => 'not_scanned', 'license' => 'Public domain in the USA.', 'rights_statement' => 'Public domain in the USA.', 'evidence_url' => null, 'jurisdiction' => 'US', 'auto_assessment' => 'allowed'];
    Http::fake([
        'harvest.example.test/internal/harvest/ready' => Http::response(['ready' => [$item], 'review' => []]),
        'harvest.example.test/internal/harvest/promote' => Http::response(['queued' => true], 202),
        'harvest.example.test/internal/harvest/decide' => Http::response(['decision' => 'rejected']),
    ]);

    $listed = app(HarvestApi::class)->ready();
    app(HarvestApi::class)->promote(5, 3);
    app(HarvestApi::class)->decide(5, 'rejected', 3);

    expect($listed['ready'][0])->title->toBe('Dracula')->recordId->toBe(5)->scanStatus->toBe('not_scanned');
    Http::assertSentCount(3);
    Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer '.HARVEST_TOKEN) && str_starts_with($request->url(), 'https://harvest.example.test/'));
    Http::assertSent(fn ($request) => $request->url() === 'https://harvest.example.test/internal/harvest/promote' && $request['record'] === 5 && $request['admin_id'] === 3);
    Http::assertSent(fn ($request) => $request->url() === 'https://harvest.example.test/internal/harvest/decide' && $request['decision'] === 'rejected');
});

test('HarvestApi over http fails loudly on an error answer, and never sends the token to a plain http address', function () {
    config(['bookflix.harvest.api_url' => 'https://harvest.example.test/internal/harvest']);
    Http::fake(['harvest.example.test/*' => Http::response(['message' => 'down'], 500)]);

    expect(fn () => app(HarvestApi::class)->ready())->toThrow(RequestException::class);

    config(['bookflix.harvest.api_url' => 'http://harvest.example.test/internal/harvest']);
    expect(fn () => app(HarvestApi::class)->ready())->toThrow(RuntimeException::class);
    Http::assertSentCount(1);
});

test('HarvestApi over http passes a refusal on with its plain reason', function () {
    config(['bookflix.harvest.api_url' => 'https://harvest.example.test/internal/harvest']);
    Http::fake(['harvest.example.test/*' => Http::response(['message' => 'This harvested item is no longer ready to add.'], 409)]);

    expect(fn () => app(HarvestApi::class)->promote(5, 3))->toThrow(HarvestRequestRefused::class, 'This harvested item is no longer ready to add.');
});

test('HarvestApi over http keeps an evidence link only when it is https', function () {
    config(['bookflix.harvest.api_url' => 'https://harvest.example.test/internal/harvest']);
    Http::fake(['harvest.example.test/*' => Http::response(['ready' => [['record_id' => 5, 'title' => 'Dracula', 'evidence_url' => 'javascript:alert(1)'], 'not an item'], 'review' => 'nothing'])]);

    $listed = app(HarvestApi::class)->ready();

    expect($listed['ready'])->toHaveCount(1)->and($listed['ready'][0]->evidenceUrl)->toBeNull()->and($listed['review'])->toBe([]);
});
