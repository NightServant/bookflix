<?php

use App\Admin\Metrics\DailySeries;
use App\Enums\ModelStatus;
use App\Jobs\RunMlJob;
use App\Livewire\AdminTablePage;
use App\Ml\MlClient;
use App\Models\MlJobRun;
use App\Models\ModelVersion;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;

/*
 * Models (A4): the ML service's health, the pipelines an admin can start, the model versions (the page's table: by status, a search over the
 * name, ten a page) and the latest ten job runs.
 */
new #[Title('Models')] class extends AdminTablePage {
    /** The pipelines an admin can start: name and icon. */
    private const PIPELINES = [
        'item-cf' => ['Readers also read', 'arrow-path'],
        'als' => ['Similar readers', 'users'],
        'lsa' => ['Text similarity', 'document-text'],
        'popularity' => ['Popularity', 'fire'],
        'embed' => ['Embeddings and summaries', 'sparkles'],
        'embedding-similarities' => ['Semantic similarity', 'light-bulb'],
        'dewey-classifier' => ['Dewey classifier', 'book-open'],
        'ltr' => ['Learned ranking', 'chart-bar'],
        'ltr-scores' => ['Score learned ranking', 'calculator'],
    ];

    #[Url]
    public string $status = '';

    public function boot(): void
    {
        Gate::authorize('access-admin');
    }

    protected function sortable(): array
    {
        return ['name', 'trained_at', 'created_at'];
    }

    protected function defaultSort(): string
    {
        return '-created_at';
    }

    protected function filterProperties(): array
    {
        return ['status'];
    }

    /**
     * @return LengthAwarePaginator<int, ModelVersion>
     */
    #[Computed]
    public function versions(): LengthAwarePaginator
    {
        $status = ModelStatus::tryFrom($this->status);

        $query = ModelVersion::query()
            ->when($status, fn (Builder $query, ModelStatus $status) => $query->where('status', $status))
            ->when($this->like(), fn (Builder $query, string $like) => $query->where('name', 'ilike', $like));

        return $this->paginated($this->ordered($query));
    }

    /**
     * The latest ten steps; older ones are in the chart's counts.
     *
     * @return Collection<int, MlJobRun>
     */
    #[Computed]
    public function runs(): Collection
    {
        return MlJobRun::query()->orderByDesc('started_at')->orderByDesc('id')->limit(10)->get();
    }

    /**
     * @return array{active: int, candidates: int, trained: ?string, failed: int}
     */
    #[Computed]
    public function stats(): array
    {
        $row = ModelVersion::query()->toBase()
            ->selectRaw("count(*) filter (where status = 'active') as active, count(*) filter (where status = 'candidate') as candidates, max(trained_at) as trained")
            ->first();

        return [
            'active' => (int) $row->active,
            'candidates' => (int) $row->candidates,
            'trained' => $row->trained,
            'failed' => MlJobRun::query()->where('status', 'failed')->where('started_at', '>=', now()->subDays(7))->count(),
        ];
    }

    /**
     * Job steps each day, by how they ended (P5-R8).
     *
     * @return array{labels: list<string>, datasets: list<array<string, mixed>>}
     */
    #[Computed]
    public function chart(): array
    {
        $runs = fn (string $status): array => array_values(DailySeries::count(MlJobRun::query()->where('status', $status), 'started_at'));

        return [
            'labels' => array_keys(DailySeries::days()),
            'datasets' => [
                ['label' => __('Succeeded'), 'data' => $runs('succeeded'), 'stack' => 'runs', 'tone' => 'success'],
                ['label' => __('Failed'), 'data' => $runs('failed'), 'stack' => 'runs', 'tone' => 'muted'],
            ],
        ];
    }

    /**
     * @return array<string, array{string, string}> pipeline key => name, icon
     */
    #[Computed]
    public function pipelines(): array
    {
        return self::PIPELINES;
    }

    /**
     * @return array<string, bool> pipeline key => whether a run of it is in progress
     */
    #[Computed]
    public function running(): array
    {
        return collect(self::PIPELINES)->map(fn (array $pipeline, string $key): bool => RunMlJob::isRunning($key))->all();
    }

    /**
     * Whether the ML service answers. This is an HTTP call made while the page renders, kept as simple as the client makes it.
     */
    #[Computed]
    public function healthy(): bool
    {
        return app(MlClient::class)->health();
    }

    /**
     * Jobs waiting on the default queue, where the pipelines run.
     */
    #[Computed]
    public function backlog(): int
    {
        return Queue::size('default');
    }

    /**
     * Queue a pipeline from its first step; the later steps follow as each one succeeds.
     */
    public function runNow(string $pipeline): void
    {
        Gate::authorize('access-admin');

        if (! array_key_exists($pipeline, RunMlJob::PIPELINES)) {
            Flux::toast(variant: 'danger', text: __('That pipeline does not exist.'));

            return;
        }

        if (! RunMlJob::dispatchPipeline($pipeline)) {
            Flux::toast(variant: 'warning', text: __(':name is already running. Wait for it to finish before starting it again.', ['name' => __(self::PIPELINES[$pipeline][0])]));

            return;
        }

        Flux::toast(variant: 'success', text: __('Queued :name.', ['name' => __(self::PIPELINES[$pipeline][0])]));
    }

    /**
     * One evaluation figure of a version (NDCG@10, coverage) to three places, or a dash when the version has none.
     *
     * @param  array<string, mixed>  $metrics
     */
    public function metric(array $metrics, string $key): string
    {
        return isset($metrics[$key]) && is_numeric($metrics[$key]) ? number_format((float) $metrics[$key], 3) : '—';
    }
}; ?>

@php
    $stats = $this->stats;
    $versions = $this->versions;
    $shownStatus = ModelStatus::tryFrom($status)?->value ?? '';
@endphp

<section class="py-8">
    <x-admin-header :title="__('Models')" :description="__('The versions the recommendations are built from, and the jobs that train them. A new version only becomes active after it passes the evaluation.')">
        <x-slot:actions>
            <x-cta variant="outline" icon="chart-bar" :href="route('admin.models.compare')" wire:navigate data-test="compare-versions">{{ __('Compare versions') }}</x-cta>
        </x-slot:actions>
    </x-admin-header>

    <div class="mt-6 flex flex-wrap items-center gap-x-6 gap-y-2 text-body text-ink">
        <flux:badge size="sm" :color="$this->healthy ? 'green' : 'amber'" :icon="$this->healthy ? 'check-circle' : 'exclamation-triangle'" data-test="ml-health">{{ $this->healthy ? __('ML service: healthy') : __('ML service: unavailable') }}</flux:badge>
        <span class="text-meta text-ink-subtle">{{ trans_choice(':count job waiting in the queue|:count jobs waiting in the queue', $this->backlog, ['count' => $this->backlog]) }}</span>
    </div>

    <x-admin.figures>
        <x-slot:stats>
            <x-admin.stat-card :title="__('Active versions')" :value="$stats['active']" :subtext="__('serving readers')" />
            <x-admin.stat-card :title="__('Candidates')" :value="$stats['candidates']" :subtext="__('waiting on the evaluation')" />
            <x-admin.stat-card :title="__('Last trained')" :value="$stats['trained'] ? Carbon::parse($stats['trained'])->diffForHumans() : __('Never')" />
            <x-admin.stat-card :title="__('Failed jobs')" :value="$stats['failed']" :subtext="__('in the last 7 days')" :tone="$stats['failed'] > 0 ? 'error' : 'default'" />
        </x-slot:stats>
        <x-slot:chart>
            <x-admin.chart-card :title="__('Job runs by day')" type="bar" :description="__('Every pipeline step, by how it ended, the last 30 days.')" :labels="$this->chart['labels']" :datasets="$this->chart['datasets']" />
        </x-slot:chart>
    </x-admin.figures>

    <h2 class="mt-12 text-section tracking-tight text-ink">{{ __('Run now') }}</h2>
    <p class="mt-1 text-meta text-ink-subtle">{{ __('These also run on a schedule: popularity, embeddings and summaries hourly, readers also read, similar readers and semantic similarity nightly, text similarity, the Dewey classifier and the learned ranking weekly. Learned ranking is scored nightly after its candidates are exported.') }}</p>

    {{-- A long pipeline name wraps inside its button on a narrow phone rather than widening the page. --}}
    <div class="mt-4 flex flex-wrap gap-2">
        @foreach ($this->pipelines as $key => [$name, $icon])
            @if ($this->running[$key])
                <x-cta variant="secondary" icon="arrow-path" disabled class="max-w-full whitespace-normal! text-start" data-test="run-now-{{ $key }}">
                    {{ __(':name: running', ['name' => __($name)]) }}
                </x-cta>
            @else
                <x-cta variant="secondary" :icon="$icon" wire:click="runNow('{{ $key }}')" class="max-w-full whitespace-normal! text-start" data-test="run-now-{{ $key }}">
                    {{ __('Run :name', ['name' => __($name)]) }}
                </x-cta>
            @endif
        @endforeach
    </div>

    <h2 class="mt-12 text-section tracking-tight text-ink">{{ __('Model versions') }}</h2>
    <p class="mt-1 text-meta text-ink-subtle">{{ __('Newest first. Only the active version of each name serves readers.') }}</p>

    <x-admin-toolbar search="search" :placeholder="__('Search names')" class="mt-4">
        <nav aria-label="{{ __('Status') }}" class="flex flex-wrap gap-2">
            @foreach (['' => __('All'), 'active' => __('Active'), 'candidate' => __('Candidate'), 'training' => __('Training'), 'retired' => __('Retired')] as $value => $label)
                <x-chip wire:key="status-{{ $value ?: 'all' }}" :href="route('admin.models', array_filter(['status' => $value]))" wire:click.prevent="$set('status', '{{ $value }}')" :active="$shownStatus === $value" class="min-h-11 px-4">{{ $label }}</x-chip>
            @endforeach
        </nav>
    </x-admin-toolbar>

    <x-admin-table :label="__('Model versions')" :paginator="$versions" :noun="__('version|versions')" class="mt-4">
        <flux:table>
            <flux:table.columns>
                <flux:table.column sortable :sorted="$this->sortedBy('name')" :direction="$this->sortDirection()" wire:click="sortBy('name')">{{ __('Name') }}</flux:table.column>
                <flux:table.column>{{ __('Version') }}</flux:table.column>
                <flux:table.column>{{ __('Kind') }}</flux:table.column>
                <flux:table.column>{{ __('Status') }}</flux:table.column>
                <flux:table.column sortable :sorted="$this->sortedBy('trained_at')" :direction="$this->sortDirection()" wire:click="sortBy('trained_at')">{{ __('Trained') }}</flux:table.column>
                <flux:table.column>{{ __('NDCG@10') }}</flux:table.column>
                <flux:table.column>{{ __('Coverage') }}</flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @forelse ($versions as $version)
                    <flux:table.row wire:key="version-{{ $version->id }}">
                        <flux:table.cell data-label="{{ __('Name') }}" class="font-medium text-ink">{{ $version->name }}</flux:table.cell>
                        <flux:table.cell data-label="{{ __('Version') }}" class="md:max-w-48"><span class="admin-truncate" title="{{ $version->version }}">{{ $version->version }}</span></flux:table.cell>
                        <flux:table.cell data-label="{{ __('Kind') }}">{{ $version->kind->value }}</flux:table.cell>
                        <flux:table.cell data-label="{{ __('Status') }}">
                            <flux:badge size="sm" class="capitalize" :color="match ($version->status->value) { 'active' => 'green', 'candidate' => 'amber', default => 'zinc' }" :icon="match ($version->status->value) { 'active' => 'check-circle', 'candidate' => 'clock', default => 'minus-circle' }">{{ $version->status->value }}</flux:badge>
                        </flux:table.cell>
                        <flux:table.cell data-label="{{ __('Trained') }}">{{ $version->trained_at?->diffForHumans() ?? __('Never') }}</flux:table.cell>
                        <flux:table.cell data-label="{{ __('NDCG@10') }}" class="tabular-nums">{{ $this->metric($version->metrics, 'ndcg@10') }}</flux:table.cell>
                        <flux:table.cell data-label="{{ __('Coverage') }}" class="tabular-nums">{{ $this->metric($version->metrics, 'coverage') }}</flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="7">
                            @if ($shownStatus === '' && trim($search) === '')
                                <x-admin-empty icon="cpu-chip" :title="__('No versions yet')" :description="__('Run a pipeline above to train the first one.')" />
                            @else
                                <x-admin-empty icon="cpu-chip" :title="__('No versions match')" :description="__('Try another name or status.')" />
                            @endif
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </x-admin-table>

    <h2 class="mt-12 text-section tracking-tight text-ink">{{ __('Recent job runs') }}</h2>
    <p class="mt-1 text-meta text-ink-subtle">{{ __('The last 10 steps, newest first. A failed step stops the rest of its pipeline.') }}</p>

    <x-admin-table :label="__('Recent job runs')" class="mt-4">
        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('Job') }}</flux:table.column>
                <flux:table.column>{{ __('Status') }}</flux:table.column>
                <flux:table.column>{{ __('Started') }}</flux:table.column>
                <flux:table.column>{{ __('Finished') }}</flux:table.column>
                <flux:table.column>{{ __('Outcome') }}</flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @forelse ($this->runs as $run)
                    @php($skipped = $run->error ? null : RunMlJob::skipped($run->metrics))
                    @php($outcome = $run->error ?: ($skipped ? __('Skipped: :reason (:have of :need)', $skipped) : '—'))
                    <flux:table.row wire:key="run-{{ $run->id }}">
                        <flux:table.cell data-label="{{ __('Job') }}" class="font-medium text-ink">{{ $run->name }}</flux:table.cell>
                        <flux:table.cell data-label="{{ __('Status') }}">
                            @if ($skipped)
                                <flux:badge size="sm" color="zinc" icon="minus-circle">{{ __('Skipped') }}</flux:badge>
                            @else
                                <flux:badge size="sm" class="capitalize" :color="match ($run->status) { 'succeeded' => 'green', 'failed' => 'red', 'running' => 'blue', default => 'zinc' }" :icon="match ($run->status) { 'succeeded' => 'check-circle', 'failed' => 'x-circle', 'running' => 'arrow-path', default => 'clock' }">{{ $run->status }}</flux:badge>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell data-label="{{ __('Started') }}">{{ $run->started_at->diffForHumans() }}</flux:table.cell>
                        <flux:table.cell data-label="{{ __('Finished') }}">{{ $run->finished_at?->diffForHumans() ?? '—' }}</flux:table.cell>
                        <flux:table.cell data-label="{{ __('Outcome') }}" class="md:max-w-sm">
                            <span class="admin-truncate" tabindex="0" title="{{ $outcome }}">{{ $outcome }}</span>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="5"><x-admin-empty icon="cpu-chip" :title="__('No runs yet')" :description="__('Choose a pipeline above, or wait for the schedule.')" /></flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </x-admin-table>
</section>
