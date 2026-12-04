<?php

use App\Enums\IngestionStatus;
use App\Jobs\SyncProvider;
use App\Models\ExternalSource;
use App\Models\IngestionRun;
use App\Models\MediaExternalId;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

test('non admins get 403 on every admin catalog page', function (string $route) {
    $this->actingAs(User::factory()->create())->get(route($route))->assertForbidden();
})->with(['admin.providers', 'admin.media.index', 'admin.duplicates']);

test('the admin index links to the catalog pages', function () {
    $this->actingAs(User::factory()->admin()->create())->get(route('admin.index'))
        ->assertSee(route('admin.providers'), false)
        ->assertSee(route('admin.media.index'), false)
        ->assertSee(route('admin.duplicates'), false);
});

test('admins see providers and recent runs', function () {
    IngestionRun::factory()->create(['status' => IngestionStatus::Partial]);

    $this->actingAs(User::factory()->admin()->create())->get(route('admin.providers'))->assertOk()->assertSee('partial');
});

test('runs show ten a page, newest first, with the count of all of them', function () {
    IngestionRun::factory()->count(12)->sequence(fn ($sequence) => ['started_at' => now()->subMinutes(100 - $sequence->index)])->create();
    $newest = IngestionRun::query()->latest('started_at')->first();

    $this->actingAs(User::factory()->admin()->create());
    $page = Livewire::test('pages::admin.providers.index');

    expect($page->instance()->runs)->toHaveCount(10)->and($page->instance()->runs->first()->id)->toBe($newest->id);
    $page->assertSee('Showing 1–10 of 12 runs');
});

test('the status tabs, the source and the search narrow the runs together', function () {
    $openLibrary = ExternalSource::factory()->create(['key' => 'openlibrary', 'name' => 'Open Library', 'enabled' => true]);
    $aniList = ExternalSource::factory()->create(['key' => 'anilist', 'name' => 'AniList', 'enabled' => true]);
    IngestionRun::factory()->count(11)->create(['external_source_id' => $openLibrary->id, 'status' => IngestionStatus::Failed, 'error' => 'Timed out']);
    IngestionRun::factory()->create(['external_source_id' => $openLibrary->id, 'status' => IngestionStatus::Failed, 'error' => 'Rate limited']);
    IngestionRun::factory()->create(['external_source_id' => $openLibrary->id]);
    IngestionRun::factory()->create(['external_source_id' => $aniList->id, 'status' => IngestionStatus::Failed, 'error' => 'Timed out']);
    $this->actingAs(User::factory()->admin()->create());

    $runs = fn (array $query) => Livewire::withQueryParams($query)->test('pages::admin.providers.index')->instance()->runs;

    expect($runs(['status' => 'failed', 'source' => 'openlibrary', 'page' => 2])->total())->toBe(12)
        ->and($runs(['status' => 'failed', 'source' => 'openlibrary', 'page' => 2]))->toHaveCount(2)
        ->and($runs(['status' => 'failed', 'q' => 'timed'])->total())->toBe(12)
        ->and($runs(['q' => 'anilist'])->total())->toBe(1)
        ->and($runs(['source' => 'not-a-source', 'status' => 'bogus'])->total())->toBe(14);
});

test('the sync figures count enabled sources, records, the last run and failures this week', function () {
    $openLibrary = ExternalSource::factory()->create(['key' => 'openlibrary', 'name' => 'Open Library', 'enabled' => true]);
    ExternalSource::factory()->create(['key' => 'anilist', 'name' => 'AniList', 'enabled' => false]);
    MediaExternalId::factory()->count(3)->create(['external_source_id' => $openLibrary->id]);
    IngestionRun::factory()->create(['external_source_id' => $openLibrary->id, 'status' => IngestionStatus::Failed, 'started_at' => now()->subDays(10)]);
    IngestionRun::factory()->create(['external_source_id' => $openLibrary->id, 'status' => IngestionStatus::Partial, 'started_at' => now()->subDays(2)]);
    IngestionRun::factory()->create(['external_source_id' => $openLibrary->id, 'status' => IngestionStatus::Failed, 'started_at' => now()->subHour()]);
    $this->actingAs(User::factory()->admin()->create());

    $page = Livewire::test('pages::admin.providers.index');
    $html = $page->html();
    $chart = $page->instance()->chart;
    $card = fn (string $title) => '//*[@data-test="stat-card"][p[1][normalize-space()="'.$title.'"]]';

    expect(htmlQuery($html, $card('Sources enabled').'/p[2][normalize-space()="1"]')->length)->toBe(1)
        // Project Gutenberg and Standard Ebooks are seeded by a migration, switched off.
        ->and(htmlQuery($html, $card('Sources enabled').'/p[3][normalize-space()="of 4 providers"]')->length)->toBe(1)
        ->and(htmlQuery($html, $card('Records').'/p[2][normalize-space()="3"]')->length)->toBe(1)
        ->and(htmlQuery($html, $card('Last sync').'/p[2][contains(@class, "text-red-400")][normalize-space()="Failed"]')->length)->toBe(1)
        ->and(htmlQuery($html, $card('Last sync').'/p[3][normalize-space()="1 hour ago"]')->length)->toBe(1)
        ->and(htmlQuery($html, $card('Failed runs').'/p[2][normalize-space()="1"]')->length)->toBe(1)
        ->and(array_column($chart['datasets'], 'label'))->toBe(['Succeeded', 'Partial', 'Failed'])
        ->and(array_column($chart['datasets'], 'stack'))->toBe(['runs', 'runs', 'runs'])
        ->and(array_sum($chart['datasets'][2]['data']))->toBe(2);
});

test('every source is listed on one page with quiet Enable or Disable and Sync now buttons', function () {
    foreach (['openlibrary' => 'Open Library', 'anilist' => 'AniList', 'mangadex' => 'MangaDex'] as $key => $name) {
        ExternalSource::factory()->create(['key' => $key, 'name' => $name, 'enabled' => true]);
    }
    $this->actingAs(User::factory()->admin()->create());

    $html = Livewire::test('pages::admin.providers.index')->html();
    $sources = '//*[@role="region"][@aria-label="Sources"]';

    // The three above and the two public-domain sources a migration seeds.
    expect(htmlQuery($html, $sources.'//tbody/tr')->length)->toBe(5)
        ->and(htmlQuery($html, $sources.'//button[contains(@class, "shadow-glow-brand")]')->length)->toBe(0)
        ->and(htmlQuery($html, $sources.'//button[@aria-label="Disable Open Library"]')->length)->toBe(1)
        ->and(htmlQuery($html, $sources.'//button[@data-test="sync-now-openlibrary"]')->length)->toBe(1);
});

test('sync now dispatches the provider job once for an enabled source', function () {
    Queue::fake();
    ExternalSource::factory()->create(['key' => 'openlibrary', 'enabled' => true]);
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::admin.providers.index')->call('syncNow', 'openlibrary')->call('syncNow', 'openlibrary');

    Queue::assertPushed(SyncProvider::class, fn (SyncProvider $job) => $job->providerKey === 'openlibrary');
    Queue::assertPushed(SyncProvider::class, 1);
});

test('sync now refuses a disabled or unknown source', function () {
    Queue::fake();
    ExternalSource::factory()->create(['key' => 'anilist', 'enabled' => false]);
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::admin.providers.index')->call('syncNow', 'anilist')->call('syncNow', 'nope');

    Queue::assertNothingPushed();
});

test('an enabled source can be turned off and on', function () {
    $source = ExternalSource::factory()->create(['enabled' => true]);
    $this->actingAs(User::factory()->admin()->create());

    $page = Livewire::test('pages::admin.providers.index')->call('toggleEnabled', $source->id);
    expect($source->fresh()->enabled)->toBeFalse();

    $page->call('toggleEnabled', $source->id);
    expect($source->fresh()->enabled)->toBeTrue();
});

test('provider actions re-authorize on every call', function () {
    Queue::fake();
    $source = ExternalSource::factory()->create(['key' => 'openlibrary', 'enabled' => true]);
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);
    $page = Livewire::test('pages::admin.providers.index');

    $admin->forceFill(['is_admin' => false])->save();

    $page->call('syncNow', 'openlibrary')->assertForbidden();
    Livewire::test('pages::admin.providers.index')->assertForbidden();

    Queue::assertNothingPushed();
    expect($source->fresh()->enabled)->toBeTrue();
});

test('the synthetic isbn source is hidden and cannot be enabled', function () {
    $isbn = ExternalSource::factory()->create(['key' => 'isbn', 'name' => 'ISBN', 'enabled' => false]);
    ExternalSource::factory()->create(['key' => 'openlibrary', 'name' => 'Open Library']);
    $this->actingAs(User::factory()->admin()->create());

    $page = Livewire::test('pages::admin.providers.index')->assertSee('Open Library')->assertDontSee('data-test="sync-now-isbn"', false);
    expect($page->instance()->sources->pluck('key')->all())->toEqualCanonicalizing(['gutenberg', 'openlibrary', 'standardebooks']);

    $page->call('toggleEnabled', $isbn->id)->assertNotFound();

    expect($isbn->fresh()->enabled)->toBeFalse();
});

test('the synthetic bookflix readers source is hidden and cannot be enabled either', function () {
    $readers = ExternalSource::factory()->create(['key' => 'bookflix', 'name' => 'Bookflix readers', 'enabled' => false]);
    ExternalSource::factory()->create(['key' => 'openlibrary', 'name' => 'Open Library']);
    $this->actingAs(User::factory()->admin()->create());

    $page = Livewire::test('pages::admin.providers.index')->assertDontSee('Bookflix readers');
    expect($page->instance()->sources->pluck('key')->all())->toEqualCanonicalizing(['gutenberg', 'openlibrary', 'standardebooks']);

    $page->call('toggleEnabled', $readers->id)->assertNotFound();

    expect($readers->fresh()->enabled)->toBeFalse();
});

test('a run lists the failed ids and why', function () {
    IngestionRun::factory()->create([
        'status' => IngestionStatus::Partial,
        'counts' => ['fetched' => 2, 'created' => 1, 'updated' => 0, 'merged' => 0, 'skipped' => 0, 'failed' => 1, 'failed_ids' => [['id' => 'OL42W', 'error' => 'SQLSTATE value too long']]],
    ]);
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::admin.providers.index')->assertSee('Failed ids (1)')->assertSee('OL42W: SQLSTATE value too long');
});
