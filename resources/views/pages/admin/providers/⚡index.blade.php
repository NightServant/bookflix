<?php

use App\Admin\Metrics\DailySeries;
use App\Enums\IngestionStatus;
use App\Jobs\SyncProvider;
use App\Livewire\AdminTablePage;
use App\Models\ExternalSource;
use App\Models\IngestionRun;
use App\Models\MediaExternalId;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;

/*
 * Sync (A4): the metadata sources that fill the catalog, each with its switch and Sync now, then every run, newest first, ten a page: by how
 * it ended (`status`), by source (`source`, a provider key), and a search over the source's name and the run's error.
 */
new #[Title('Sync')] class extends AdminTablePage {
    private const STATUSES = ['succeeded', 'partial', 'failed', 'running'];

    #[Url]
    public string $status = '';

    #[Url]
    public string $source = '';

    public function boot(): void
    {
        Gate::authorize('access-admin');
    }

    protected function sortable(): array
    {
        return ['started_at', 'status'];
    }

    protected function defaultSort(): string
    {
        return '-started_at';
    }

    protected function filterProperties(): array
    {
        return ['status', 'source'];
    }

    /**
     * @return Collection<int, ExternalSource>
     */
    #[Computed]
    public function sources(): Collection
    {
        return ExternalSource::providers()->whereIn('key', array_keys(array_filter(config('bookflix.providers'), fn (array $provider): bool => $provider['class'] !== null)))->orderBy('name')->get();
    }

    /**
     * @return LengthAwarePaginator<int, IngestionRun>
     */
    #[Computed]
    public function runs(): LengthAwarePaginator
    {
        $status = $this->choice($this->status, self::STATUSES, '');
        $source = $this->choice($this->source, $this->sources->pluck('key')->all(), '');

        $query = IngestionRun::query()
            ->when($status !== '', fn (Builder $query) => $query->where('status', $status))
            ->when($source !== '', fn (Builder $query) => $query->whereHas('externalSource', fn (Builder $sources) => $sources->where('key', $source)))
            ->when($this->like(), fn (Builder $query, string $like) => $query->where(fn (Builder $either) => $either
                ->where('error', 'ilike', $like)
                ->orWhereHas('externalSource', fn (Builder $sources) => $sources->where('name', 'ilike', $like))))
            ->with('externalSource');

        return $this->paginated($this->ordered($query));
    }

    /**
     * @return array{enabled: int, providers: int, records: int, last: ?IngestionRun, failed: int}
     */
    #[Computed]
    public function stats(): array
    {
        return [
            'enabled' => $this->sources->where('enabled', true)->count(),
            'providers' => $this->sources->count(),
            'records' => array_sum($this->records),
            'last' => IngestionRun::query()->latest('started_at')->latest('id')->first(['id', 'status', 'started_at']),
            'failed' => IngestionRun::query()->where('status', IngestionStatus::Failed)->where('started_at', '>=', now()->subDays(7))->count(),
        ];
    }

    /**
     * Every run each day, by how it ended (P5-R8), stacked as on the Overview.
     *
     * @return array{labels: list<string>, datasets: list<array<string, mixed>>}
     */
    #[Computed]
    public function chart(): array
    {
        $runs = fn (IngestionStatus $status): array => array_values(DailySeries::count(IngestionRun::query()->where('status', $status), 'started_at'));

        return [
            'labels' => array_keys(DailySeries::days()),
            'datasets' => [
                ['label' => __('Succeeded'), 'data' => $runs(IngestionStatus::Succeeded), 'stack' => 'runs', 'tone' => 'success'],
                ['label' => __('Partial'), 'data' => $runs(IngestionStatus::Partial), 'stack' => 'runs', 'tone' => 'subtle'],
                ['label' => __('Failed'), 'data' => $runs(IngestionStatus::Failed), 'stack' => 'runs', 'tone' => 'muted'],
            ],
        ];
    }

    /**
     * How many catalog records each source has supplied, by source id: one grouped count over the (source, external id) index.
     *
     * @return array<int, int>
     */
    #[Computed]
    public function records(): array
    {
        return MediaExternalId::query()->toBase()->selectRaw('external_source_id, count(*) as total')->groupBy('external_source_id')->pluck('total', 'external_source_id')->map(fn (mixed $total): int => (int) $total)->all();
    }

    /**
     * The sources a sync is running for right now.
     *
     * @return array<int, true>
     */
    #[Computed]
    public function running(): array
    {
        return IngestionRun::query()->where('status', IngestionStatus::Running)->pluck('external_source_id')->mapWithKeys(fn (int $id): array => [$id => true])->all();
    }

    /**
     * Turn a source on or off; the scheduler only syncs enabled sources.
     */
    public function toggleEnabled(int $sourceId): void
    {
        Gate::authorize('access-admin');

        $source = ExternalSource::providers()->findOrFail($sourceId);
        $source->update(['enabled' => ! $source->enabled]);

        unset($this->sources, $this->stats);
    }

    /**
     * Queue an incremental sync for an enabled source. A sync already queued or running for it is not doubled up.
     */
    public function syncNow(string $providerKey): void
    {
        Gate::authorize('access-admin');

        $source = ExternalSource::providers()->where('key', $providerKey)->where('enabled', true)->first();

        if ($source === null || config("bookflix.providers.{$providerKey}.class") === null) {
            Flux::toast(variant: 'danger', text: __('That provider is not enabled.'));

            return;
        }

        SyncProvider::dispatch($source->key);

        Flux::toast(variant: 'success', text: __('Sync queued for :name.', ['name' => $source->name]));
    }
}; ?>

@php
    $stats = $this->stats;
    $runs = $this->runs;
    $shownStatus = $this->choice($status, ['succeeded', 'partial', 'failed', 'running'], '');
@endphp

<section class="py-8">
    <x-admin-header :title="__('Sync')" :description="__('Metadata sources that fill the catalog. Enable a source, then sync it now to pull its latest records.')" />

    <x-admin.figures>
        <x-slot:stats>
            <x-admin.stat-card :title="__('Sources enabled')" :value="$stats['enabled']" :subtext="trans_choice('of :count provider|of :count providers', $stats['providers'], ['count' => Number::format($stats['providers'])])" />
            <x-admin.stat-card :title="__('Records')" :value="$stats['records']" :subtext="__('supplied by every source')" />
            <x-admin.stat-card
                :title="__('Last sync')"
                :value="$stats['last'] ? __(ucfirst($stats['last']->status->value)) : __('Never')"
                :subtext="$stats['last']?->started_at->diffForHumans() ?? __('no run yet')"
                :tone="$stats['last']?->status === IngestionStatus::Failed ? 'error' : 'default'"
            />
            <x-admin.stat-card :title="__('Failed runs')" :value="$stats['failed']" :subtext="__('in the last 7 days')" :tone="$stats['failed'] > 0 ? 'error' : 'default'" />
        </x-slot:stats>
        <x-slot:chart>
            <x-admin.chart-card :title="__('Sync runs by day')" type="bar" :description="__('Every sync run, by how it ended, the last 30 days.')" :labels="$this->chart['labels']" :datasets="$this->chart['datasets']" />
        </x-slot:chart>
    </x-admin.figures>

    <h2 class="mt-12 text-section tracking-tight text-ink">{{ __('Sources') }}</h2>

    <x-admin-table :label="__('Sources')" class="mt-4">
        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('Source') }}</flux:table.column>
                <flux:table.column>{{ __('Status') }}</flux:table.column>
                <flux:table.column>{{ __('Last synced') }}</flux:table.column>
                <flux:table.column>{{ __('Records') }}</flux:table.column>
                <flux:table.column><span class="sr-only">{{ __('Actions') }}</span></flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @foreach ($this->sources as $provider)
                    @php($running = isset($this->running[$provider->id]))
                    <flux:table.row wire:key="source-{{ $provider->id }}">
                        <flux:table.cell data-label="{{ __('Source') }}" class="font-medium text-ink">{{ $provider->name }}</flux:table.cell>
                        <flux:table.cell data-label="{{ __('Status') }}">
                            @if ($running)
                                <flux:badge size="sm" color="blue" icon="arrow-path">{{ __('Running') }}</flux:badge>
                            @else
                                <flux:badge size="sm" :color="$provider->enabled ? 'green' : 'zinc'" :icon="$provider->enabled ? 'check-circle' : 'pause-circle'">{{ $provider->enabled ? __('Enabled') : __('Disabled') }}</flux:badge>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell data-label="{{ __('Last synced') }}">{{ $running ? __('Running now') : ($provider->last_synced_at?->diffForHumans() ?? __('Never')) }}</flux:table.cell>
                        <flux:table.cell data-label="{{ __('Records') }}" class="tabular-nums">{{ Number::format($this->records[$provider->id] ?? 0) }}</flux:table.cell>
                        <flux:table.cell data-label="{{ __('Actions') }}" class="admin-actions">
                            <div class="flex flex-wrap gap-2 md:justify-end">
                                <x-cta variant="secondary" :icon="$provider->enabled ? 'pause' : 'play'" wire:click="toggleEnabled({{ $provider->id }})" :aria-label="$provider->enabled ? __('Disable :name', ['name' => $provider->name]) : __('Enable :name', ['name' => $provider->name])">
                                    {{ $provider->enabled ? __('Disable') : __('Enable') }}
                                </x-cta>
                                <x-cta variant="secondary" icon="arrow-path" wire:click="syncNow('{{ $provider->key }}')" :disabled="! $provider->enabled" :aria-label="__('Sync :name now', ['name' => $provider->name])" data-test="sync-now-{{ $provider->key }}">
                                    {{ __('Sync now') }}
                                </x-cta>
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    </x-admin-table>

    <h2 class="mt-12 text-section tracking-tight text-ink">{{ __('Runs') }}</h2>
    <p class="mt-1 text-meta text-ink-subtle">{{ __('Every sync, newest first.') }}</p>

    <x-admin-toolbar search="search" :placeholder="__('Search sources and errors')" class="mt-4">
        <nav aria-label="{{ __('Status') }}" class="flex flex-wrap gap-2">
            @foreach (['' => __('All'), 'succeeded' => __('Succeeded'), 'partial' => __('Partial'), 'failed' => __('Failed'), 'running' => __('Running')] as $value => $label)
                <x-chip wire:key="status-{{ $value ?: 'all' }}" :href="route('admin.providers', array_filter(['status' => $value, 'source' => $source]))" wire:click.prevent="$set('status', '{{ $value }}')" :active="$shownStatus === $value" class="min-h-11 px-4">{{ $label }}</x-chip>
            @endforeach
        </nav>

        <x-slot:filters>
            <div class="w-full sm:w-52">
                <flux:select wire:model.live="source" :aria-label="__('Source')" data-test="source-filter">
                    <flux:select.option value="">{{ __('Every source') }}</flux:select.option>
                    @foreach ($this->sources as $provider)
                        <flux:select.option value="{{ $provider->key }}" wire:key="filter-{{ $provider->id }}">{{ $provider->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
        </x-slot:filters>
    </x-admin-toolbar>

    <x-admin-table :label="__('Runs')" :paginator="$runs" :noun="__('run|runs')" class="mt-4">
        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('Source') }}</flux:table.column>
                <flux:table.column>{{ __('Mode') }}</flux:table.column>
                <flux:table.column sortable :sorted="$this->sortedBy('status')" :direction="$this->sortDirection()" wire:click="sortBy('status')">{{ __('Status') }}</flux:table.column>
                <flux:table.column sortable :sorted="$this->sortedBy('started_at')" :direction="$this->sortDirection()" wire:click="sortBy('started_at')">{{ __('Started') }}</flux:table.column>
                <flux:table.column>{{ __('Records') }}</flux:table.column>
                <flux:table.column>{{ __('Detail') }}</flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @forelse ($runs as $run)
                    @php($detail = $run->error ?: __(':updated updated, :created new, :failed failed', ['updated' => $run->counts['updated'] ?? 0, 'created' => $run->counts['created'] ?? 0, 'failed' => $run->counts['failed'] ?? 0]))
                    <flux:table.row wire:key="run-{{ $run->id }}">
                        <flux:table.cell data-label="{{ __('Source') }}" class="font-medium text-ink">{{ $run->externalSource->name }}</flux:table.cell>
                        <flux:table.cell data-label="{{ __('Mode') }}" class="capitalize">{{ $run->mode->value }}</flux:table.cell>
                        <flux:table.cell data-label="{{ __('Status') }}">
                            <flux:badge size="sm" class="capitalize" :color="match ($run->status->value) { 'succeeded' => 'green', 'partial' => 'amber', 'failed' => 'red', 'running' => 'blue', default => 'zinc' }" :icon="match ($run->status->value) { 'succeeded' => 'check-circle', 'partial' => 'exclamation-triangle', 'failed' => 'x-circle', default => 'arrow-path' }">{{ $run->status->value }}</flux:badge>
                        </flux:table.cell>
                        <flux:table.cell data-label="{{ __('Started') }}">{{ $run->started_at->diffForHumans() }}</flux:table.cell>
                        <flux:table.cell data-label="{{ __('Records') }}" class="tabular-nums">{{ Number::format($run->counts['fetched'] ?? 0) }}</flux:table.cell>
                        <flux:table.cell data-label="{{ __('Detail') }}" class="md:max-w-sm">
                            <span class="block min-w-0">
                                <span class="admin-truncate" tabindex="0" title="{{ $detail }}">{{ $detail }}</span>
                                @if (! empty($run->counts['failed_ids']))
                                    <details class="mt-1 text-meta text-ink-subtle wrap-anywhere" data-test="failed-ids-{{ $run->id }}">
                                        <summary class="focus-ring inline-flex min-h-11 cursor-pointer items-center">{{ __('Failed ids (:count)', ['count' => count($run->counts['failed_ids'])]) }}</summary>
                                        <ul class="mt-1 space-y-0.5">
                                            @foreach ($run->counts['failed_ids'] as $failed)
                                                <li>{{ $failed['id'] }}: {{ $failed['error'] }}</li>
                                            @endforeach
                                        </ul>
                                    </details>
                                @endif
                            </span>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="6">
                            @if ($stats['last'] === null)
                                <x-admin-empty icon="arrow-path" :title="__('No runs yet')" :description="__('Enable a source and choose Sync now to start the first one.')" />
                            @else
                                <x-admin-empty icon="arrow-path" :title="__('No runs match')" :description="__('Try another source, status or search.')" />
                            @endif
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </x-admin-table>
</section>
