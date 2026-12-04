<?php

use App\Admin\AdminCounts;
use App\Admin\Contracts\WorkQueueSource;
use App\Admin\Metrics\OverviewMetrics;
use App\Admin\WorkQueue;
use App\Admin\WorkQueue\DuplicateWorkQueueSource;
use App\Enums\IngestionStatus;
use App\Models\ContentSource;
use App\Models\DuplicateCandidate;
use App\Models\ExternalSource;
use App\Models\IngestionRun;
use App\Models\Media;
use App\Models\User;
use Database\Seeders\DeweySeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

/*
 * The Overview (A5, Task 5.7): four figures (P5-R37), four charts and one work queue fed by the configured sources, what needs action first.
 */

beforeEach(function () {
    Cache::forget(AdminCounts::CACHE_KEY);
    Cache::forget(OverviewMetrics::CACHE_KEY);
    Http::fake(['*' => Http::response(['status' => 'ok'])]);
});

function queueData(): void
{
    $source = ExternalSource::factory()->create(['key' => 'openlibrary', 'enabled' => true]);
    IngestionRun::factory()->create(['external_source_id' => $source->id, 'status' => IngestionStatus::Succeeded, 'started_at' => now()->subDays(2)]);
    IngestionRun::factory()->create(['external_source_id' => $source->id, 'status' => IngestionStatus::Failed, 'started_at' => now()->subDay()]);
    DuplicateCandidate::factory()->count(3)->create(['created_at' => now()->subDays(3)]);
    test()->seed(DeweySeeder::class);
    classified(Media::factory()->count(2)->create(), '813', status: 'pending');
}

test('the queue lists actionable items first: errors, then warnings oldest first, then all-clear rows', function () {
    queueData();

    $items = app(WorkQueue::class)->items();

    expect($items->pluck('label')->all())->toBe(['Sync', 'Duplicates', 'Classification', 'Reading files', 'Reports'])
        ->and($items->first()->severity)->toBe('error')
        ->and($items->first()->count)->toBe(1)
        ->and($items->first()->status)->toBe('1 source failing')
        ->and($items->pluck('severity')->all())->toBe(['error', 'warning', 'warning', 'info', 'info'])
        ->and($items->firstWhere('label', 'Duplicates')->count)->toBe(3)
        ->and($items->firstWhere('label', 'Duplicates')->oldestAt->isSameDay(now()->subDays(3)))->toBeTrue()
        ->and($items->firstWhere('label', 'Reports')->status)->toBe('All clear');
});

test('a provider whose latest run succeeded is not failing, even after an older failure', function () {
    $source = ExternalSource::factory()->create(['key' => 'openlibrary', 'enabled' => true]);
    IngestionRun::factory()->create(['external_source_id' => $source->id, 'status' => IngestionStatus::Failed, 'started_at' => now()->subDays(2)]);
    IngestionRun::factory()->create(['external_source_id' => $source->id, 'status' => IngestionStatus::Succeeded, 'started_at' => now()->subDay()]);
    $off = ExternalSource::factory()->create(['key' => 'anilist', 'enabled' => false]);
    IngestionRun::factory()->create(['external_source_id' => $off->id, 'status' => IngestionStatus::Failed, 'started_at' => now()]);

    $sync = app(WorkQueue::class)->items()->firstWhere('label', 'Sync');

    expect($sync->severity)->toBe('info')->and($sync->status)->toStartWith('Healthy, last sync');
});

test('a partial last sync is not failing, and the sync row says it was partial rather than healthy', function () {
    $source = ExternalSource::factory()->create(['key' => 'openlibrary', 'enabled' => true]);
    IngestionRun::factory()->create(['external_source_id' => $source->id, 'status' => IngestionStatus::Partial, 'started_at' => now()->subHour()]);

    $sync = app(WorkQueue::class)->items()->firstWhere('label', 'Sync');

    expect($sync->severity)->toBe('info')->and($sync->count)->toBe(0)->and($sync->status)->toBe('Last sync partial, 1 hour ago');
});

test('the queue filters by area and by severity', function () {
    queueData();

    expect(app(WorkQueue::class)->filtered('review', null)->pluck('label')->all())->toBe(['Duplicates', 'Classification'])
        ->and(app(WorkQueue::class)->filtered(null, 'error')->pluck('label')->all())->toBe(['Sync'])
        ->and(app(WorkQueue::class)->filtered('nonsense', 'nonsense')->count())->toBe(5);
});

test('reading files waiting are counted, but never a failed file or a reader\'s own upload', function () {
    ContentSource::factory()->create(['created_at' => now()->subDays(5)]);
    ContentSource::factory()->create(['status' => 'failed']);
    ContentSource::factory()->userOwned(User::factory()->create())->create();

    $files = app(WorkQueue::class)->items()->firstWhere('label', 'Reading files');

    expect($files->count)->toBe(1)->and($files->severity)->toBe('warning')->and($files->ctaUrl)->toBe(route('admin.content', ['show' => 'unverified']));
});

test('a source that throws is skipped and the overview still renders', function () {
    app()->bind('throwing-source', fn () => new class implements WorkQueueSource
    {
        public function items(): iterable
        {
            throw new RuntimeException('harvest db down');
        }
    });
    config(['bookflix.admin_work_queue_sources' => ['throwing-source', DuplicateWorkQueueSource::class]]);

    $this->actingAs(User::factory()->admin()->create())->get(route('admin.index'))->assertOk()->assertSee('Duplicates');
});

test('the overview shows four stat cards from real queries, four chart cards and a one-click CTA per queue row', function () {
    queueData();
    Media::factory()->create(['created_at' => now()->subDays(40)]);
    User::factory()->create();

    $html = $this->actingAs(User::factory()->admin()->create())->get(route('admin.index'))->assertOk()->getContent();

    expect(htmlQuery($html, '//*[@data-test="stat-card"]')->length)->toBe(4)
        ->and(htmlQuery($html, '//*[@data-test="stat-card"]//p[normalize-space()="Sources enabled"]')->length)->toBe(0)
        ->and(htmlQuery($html, '//*[@data-test="admin-stats"][contains(@class,"xl:grid-cols-4")][contains(@class,"auto-rows-fr")]')->length)->toBe(1)
        ->and(htmlQuery($html, '//*[@data-test="admin-chart"]')->length)->toBe(4)
        ->and(htmlQuery($html, '//*[@data-test="work-queue-row"]')->length)->toBe(5)
        ->and(htmlQuery($html, '//*[@data-test="work-queue-row"]//a[@href]')->length)->toBe(5)
        ->and(htmlQuery($html, '//*[@data-test="stat-card"][.//p[normalize-space()="Stories"]]//p[contains(@class,"text-3xl")][normalize-space()="'.Media::query()->count().'"]')->length)->toBe(1)
        ->and(htmlQuery($html, '//*[@data-test="stat-card"][.//p[normalize-space()="Awaiting review"]]//p[contains(@class,"text-3xl")][normalize-space()="5"]')->length)->toBe(1)
        ->and(htmlQuery($html, '//*[@data-test="stat-card"][.//p[normalize-space()="Last sync"]]//p[contains(@class,"text-red-400")][normalize-space()="Failed"]')->length)->toBe(1)
        ->and(htmlQuery($html, '//*[@data-test="stat-card"][.//p[normalize-space()="Readers"]]//p[contains(@class,"text-3xl")][normalize-space()="'.User::query()->where('is_admin', false)->count().'"]')->length)->toBe(1)
        ->and($html)->not->toContain('Needs attention')->not->toContain('At a glance');
});

test('the review backlog ends on the number waiting now', function () {
    queueData();

    $backlog = collect(OverviewMetrics::get()['charts'])->firstWhere('title', 'Review backlog');

    expect(last($backlog['datasets'][0]['data']))->toBe(5)
        ->and($backlog['datasets'][0]['data'])->toHaveCount(30);
});

test('the overview filters are in the query string and keep the page usable', function () {
    queueData();
    $this->actingAs(User::factory()->admin()->create());

    Livewire::withQueryParams(['area' => 'review', 'severity' => 'warning'])->test('pages::admin.index')
        ->assertSee('Duplicates')->assertDontSee('Reading files')
        ->set('area', '')->assertSee('Classification')->assertDontSee('1 source failing')->assertDontSee('Reading files')
        ->set('severity', 'bogus')->assertSee('1 source failing')->assertSee('Reading files');
});
