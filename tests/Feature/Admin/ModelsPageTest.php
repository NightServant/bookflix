<?php

use App\Jobs\RunMlJob;
use App\Models\MlJobRun;
use App\Models\ModelVersion;
use App\Models\User;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function () {
    config(['services.ml.url' => 'http://ml.test', 'services.ml.token' => str_repeat('s', 32)]);
    Http::fake(['*/health' => fn () => Http::response(['status' => 'ok'])]);
});

test('the models page lists versions, runs and the service health, and shows a failure', function () {
    ModelVersion::factory()->active()->create(['name' => 'lsa-test', 'version' => 'v7', 'metrics' => ['ndcg@10' => 0.1234, 'coverage' => 0.5]]);
    MlJobRun::factory()->create(['name' => 'train-lsa', 'status' => 'failed', 'error' => 'boom']);

    $this->actingAs(User::factory()->admin()->create())->get(route('admin.models'))
        ->assertOk()->assertSee('lsa-test')->assertSee('v7')->assertSee('0.123')->assertSee('boom')->assertSee('train-lsa')->assertSee('ML service: healthy');
});

test('the newest version comes first', function () {
    ModelVersion::factory()->create(['name' => 'older', 'created_at' => now()->subDay()]);
    ModelVersion::factory()->create(['name' => 'newer', 'created_at' => now()]);
    $this->actingAs(User::factory()->admin()->create());

    // The weight sets the migrations seed are in the table too.
    expect(Livewire::test('pages::admin.models.index')->instance()->versions->pluck('name')->intersect(['newer', 'older'])->values()->all())->toBe(['newer', 'older']);
});

test('the page copes with an unreachable ml service', function () {
    Http::swap(new Factory);
    Http::fake(['*' => Http::response(null, 503)]);

    $this->actingAs(User::factory()->admin()->create())->get(route('admin.models'))->assertOk()->assertSee('ML service: unavailable');
});

test('the models page is forbidden for non admins', function () {
    $this->actingAs(User::factory()->create())->get(route('admin.models'))->assertForbidden();
});

test('run now queues the pipeline from its first step, for an admin only', function () {
    Bus::fake([RunMlJob::class]);
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::admin.models.index')->call('runNow', 'item-cf');
    Bus::assertDispatched(RunMlJob::class, fn (RunMlJob $job) => $job->name === 'train-item-cf' && count($job->then) === 2);

    Livewire::test('pages::admin.models.index')->call('runNow', 'nonsense');
    Bus::assertDispatchedTimes(RunMlJob::class, 1);
});

test('every pipeline on the page exists, and every pipeline is on the page', function () {
    $this->actingAs(User::factory()->admin()->create());

    expect(array_keys(Livewire::test('pages::admin.models.index')->instance()->pipelines))->toEqualCanonicalizing(array_keys(RunMlJob::PIPELINES));
});

test('run now queues the embedding pipeline', function () {
    Bus::fake([RunMlJob::class]);
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::admin.models.index')->assertSee('Run Embeddings and summaries')->call('runNow', 'embed');

    Bus::assertDispatched(RunMlJob::class, fn (RunMlJob $job) => $job->name === 'summarize-media' && $job->then === [['embed-media', []]] && $job->pipeline === 'embed');
});

test('run now queues the embedding similarities pipeline', function () {
    Bus::fake([RunMlJob::class]);
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::admin.models.index')->assertSee('Run Semantic similarity')->call('runNow', 'embedding-similarities');

    Bus::assertDispatched(RunMlJob::class, fn (RunMlJob $job) => $job->name === 'build-similarities' && $job->params === ['methods' => ['embedding']] && $job->pipeline === 'embedding-similarities');
});

test('run now is refused with a message while that pipeline is running, and its button shows it', function () {
    Bus::fake([RunMlJob::class]);
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::admin.models.index')->call('runNow', 'lsa');
    Bus::assertDispatchedTimes(RunMlJob::class, 1);

    Livewire::test('pages::admin.models.index')
        ->assertSeeHtml('data-test="run-now-lsa"')->assertSee('Text similarity: running')
        ->call('runNow', 'lsa')->assertDispatched('toast-show', fn (string $event, array $params) => str_contains(json_encode($params), 'already running'));
    Bus::assertDispatchedTimes(RunMlJob::class, 1);

    expect(Livewire::test('pages::admin.models.index')->instance()->running)->toBe(['item-cf' => false, 'als' => false, 'lsa' => true, 'popularity' => false, 'embed' => false, 'embedding-similarities' => false, 'dewey-classifier' => false, 'ltr' => false, 'ltr-scores' => false]);
});

test('run now is refused once the reader is no longer an admin', function () {
    Bus::fake([RunMlJob::class]);
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);
    $page = Livewire::test('pages::admin.models.index');

    $admin->forceFill(['is_admin' => false])->save();
    $page->call('runNow', 'lsa')->assertForbidden();

    Bus::assertNotDispatched(RunMlJob::class);
});

test('the Operations section links to the models page', function () {
    $html = $this->actingAs(User::factory()->admin()->create())->get(route('admin.providers'))->getContent();

    expect(collect(adminTabs($html))->firstWhere('label', 'Models')['href'] ?? null)->toBe(route('admin.models'));
});

test('run now queues the dewey classifier pipeline', function () {
    Bus::fake([RunMlJob::class]);
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::admin.models.index')->assertSee('Run Dewey classifier')->call('runNow', 'dewey-classifier');

    Bus::assertDispatched(RunMlJob::class, fn (RunMlJob $job) => $job->name === 'train-dewey-classifier' && $job->pipeline === 'dewey-classifier');
});

test('a run that skipped for too little data shows why', function () {
    $this->actingAs(User::factory()->admin()->create());
    MlJobRun::factory()->create(['name' => 'train-dewey-classifier', 'status' => 'succeeded', 'metrics' => ['skipped' => ['reason' => 'too few accepted primaries', 'have' => 40, 'need' => 100]], 'finished_at' => now()]);
    MlJobRun::factory()->create(['name' => 'build-similarities', 'status' => 'succeeded', 'metrics' => ['written' => [], 'skipped' => ['embedding']], 'finished_at' => now()]);

    Livewire::test('pages::admin.models.index')
        ->assertSee('Skipped: too few accepted primaries (40 of 100)')
        ->assertDontSee('Skipped: embedding');
});

test('run now queues the als pipeline with its data gate', function () {
    Bus::fake([RunMlJob::class]);
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::admin.models.index')->assertSee('Run Similar readers')->call('runNow', 'als');

    Bus::assertDispatched(RunMlJob::class, fn (RunMlJob $job) => $job->name === 'train-als' && $job->params === ['min_interactions' => 5000, 'min_users' => 200] && $job->pipeline === 'als');
});

test('run now queues the learned ranking pipelines', function () {
    Bus::fake([RunMlJob::class]);
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::admin.models.index')->assertSee('Run Learned ranking')->call('runNow', 'ltr')->call('runNow', 'ltr-scores');

    Bus::assertDispatched(RunMlJob::class, fn (RunMlJob $job) => $job->name === 'train-ltr' && $job->params === ['min_labeled' => 50000] && $job->pipeline === 'ltr');
    Bus::assertDispatched(RunMlJob::class, fn (RunMlJob $job) => $job->name === 'score-ltr' && $job->pipeline === 'ltr-scores');
});

test('the models figures count active and candidate versions, the last training and failed jobs this week', function () {
    ModelVersion::query()->delete();
    ModelVersion::factory()->active()->count(2)->create(['trained_at' => now()->subDays(3)]);
    ModelVersion::factory()->create(['status' => 'candidate', 'trained_at' => now()->subDay()]);
    MlJobRun::factory()->create(['status' => 'failed', 'started_at' => now()->subDays(2)]);
    MlJobRun::factory()->create(['status' => 'failed', 'started_at' => now()->subDays(9)]);
    MlJobRun::factory()->create(['status' => 'succeeded', 'started_at' => now()->subHour()]);
    $this->actingAs(User::factory()->admin()->create());

    $page = Livewire::test('pages::admin.models.index');
    $html = $page->html();
    $chart = $page->instance()->chart;
    $card = fn (string $title) => '//*[@data-test="stat-card"][p[1][normalize-space()="'.$title.'"]]';

    expect(htmlQuery($html, $card('Active versions').'/p[2][normalize-space()="2"]')->length)->toBe(1)
        ->and(htmlQuery($html, $card('Candidates').'/p[2][normalize-space()="1"]')->length)->toBe(1)
        ->and(htmlQuery($html, $card('Last trained').'/p[2][normalize-space()="1 day ago"]')->length)->toBe(1)
        ->and(htmlQuery($html, $card('Failed jobs').'/p[2][contains(@class, "text-red-400")][normalize-space()="1"]')->length)->toBe(1)
        ->and(array_column($chart['datasets'], 'label'))->toBe(['Succeeded', 'Failed'])
        ->and(array_sum($chart['datasets'][0]['data']))->toBe(1)
        ->and(array_sum($chart['datasets'][1]['data']))->toBe(2);
});

test('versions show ten a page by status and name, and job runs only the latest ten', function () {
    ModelVersion::query()->delete();
    ModelVersion::factory()->active()->count(11)->sequence(fn ($sequence) => ['name' => 'lsa-'.$sequence->index])->create();
    ModelVersion::factory()->create(['name' => 'lsa-candidate', 'status' => 'candidate']);
    ModelVersion::factory()->active()->create(['name' => 'item-cf']);
    MlJobRun::factory()->count(12)->create();
    $this->actingAs(User::factory()->admin()->create());

    $page = Livewire::withQueryParams(['status' => 'active', 'q' => 'lsa', 'page' => 2])->test('pages::admin.models.index');

    expect($page->instance()->versions->total())->toBe(11)
        ->and($page->instance()->versions)->toHaveCount(1)
        ->and($page->instance()->runs)->toHaveCount(10);
    $page->assertSee('Showing 11–11 of 11 versions');
});

test('run now buttons are the quiet secondary kind, and a running one stays disabled', function () {
    Bus::fake([RunMlJob::class]);
    $this->actingAs(User::factory()->admin()->create());
    Livewire::test('pages::admin.models.index')->call('runNow', 'lsa');

    $html = Livewire::test('pages::admin.models.index')->html();

    expect(htmlQuery($html, '//button[starts-with(@data-test, "run-now-")]')->length)->toBe(9)
        ->and(htmlQuery($html, '//button[@data-test="run-now-lsa"][@disabled]')->length)->toBe(1)
        ->and(htmlQuery($html, '//button[starts-with(@data-test, "run-now-")][contains(@class, "shadow-glow-brand")]')->length)->toBe(0)
        ->and(htmlQuery($html, '//a[@data-test="compare-versions"][contains(@class, "border-hairline!")]')->length)->toBe(1)
        ->and(htmlQuery($html, '//*[@data-test="ml-health"]')->length)->toBe(1);
});
