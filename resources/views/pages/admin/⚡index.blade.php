<?php

use App\Admin\Metrics\OverviewMetrics;
use App\Admin\WorkQueue;
use App\Admin\WorkQueueItem;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/*
 * The admin Overview (A5): four figures, four charts of what the system records, and one work queue of everything that needs a decision or
 * is broken, filtered by area and severity (both in the query string). Each queue row is one click from its page. The figures and charts are
 * kept for a minute (OverviewMetrics); the queue's sources read the sidebar's counts (AdminCounts).
 */
new #[Title('Overview')] class extends Component {
    #[Url]
    public string $area = '';

    #[Url]
    public string $severity = '';

    public function boot(): void
    {
        Gate::authorize('access-admin');
    }

    /**
     * @return array{stats: list<array{title: string, value: int|string, subtext: ?string, tone: string}>, charts: list<array{title: string, type: string, description: string, labels: list<string>, datasets: list<array<string, mixed>>}>}
     */
    #[Computed]
    public function metrics(): array
    {
        return OverviewMetrics::get();
    }

    /**
     * @return Collection<int, WorkQueueItem>
     */
    #[Computed]
    public function queue(): Collection
    {
        return app(WorkQueue::class)->filtered($this->area ?: null, $this->severity ?: null);
    }

    /**
     * @return array<string, string>
     */
    public function areas(): array
    {
        return ['' => __('All'), 'catalog' => __('Catalog'), 'review' => __('Review'), 'operations' => __('Operations'), 'people' => __('People')];
    }
}; ?>

@php
    $metrics = $this->metrics;
    $areas = $this->areas();
    $shownArea = array_key_exists($area, $areas) ? $area : '';
@endphp

<section class="py-8">
    <x-admin-header :title="__('Overview')" :description="__('What is broken, what is waiting for a decision, and how the catalog and its readers are growing.')" />

    <div data-test="admin-stats" class="mt-6 grid auto-rows-fr grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ($metrics['stats'] as $stat)
            <x-admin.stat-card wire:key="stat-{{ $loop->index }}" :title="$stat['title']" :value="$stat['value']" :subtext="$stat['subtext']" :tone="$stat['tone']" />
        @endforeach
    </div>

    <div class="mt-4 grid gap-4 lg:grid-cols-2">
        @foreach ($metrics['charts'] as $chart)
            <x-admin.chart-card wire:key="chart-{{ $loop->index }}" :title="$chart['title']" :type="$chart['type']" :description="$chart['description']" :labels="$chart['labels']" :datasets="$chart['datasets']" />
        @endforeach
    </div>

    <h2 class="mt-12 text-section tracking-tight text-ink">{{ __('Work queue') }}</h2>
    <p class="mt-1 text-meta text-ink-subtle">{{ __('What needs a decision first, then how each part of the system is doing.') }}</p>

    <x-admin-toolbar class="mt-4">
        <nav aria-label="{{ __('Area') }}" class="flex flex-wrap gap-2">
            @foreach ($areas as $value => $label)
                <x-chip wire:key="area-{{ $value ?: 'all' }}" :href="route('admin.index', array_filter(['area' => $value, 'severity' => $severity]))" wire:click.prevent="$set('area', '{{ $value }}')" :active="$shownArea === $value" class="min-h-11 px-4">{{ $label }}</x-chip>
            @endforeach
        </nav>

        <x-slot:filters>
            <div class="w-full sm:w-48">
                <flux:select wire:model.live="severity" :aria-label="__('Severity')" data-test="severity-filter">
                    <flux:select.option value="">{{ __('Every severity') }}</flux:select.option>
                    <flux:select.option value="error">{{ __('Errors') }}</flux:select.option>
                    <flux:select.option value="warning">{{ __('Waiting') }}</flux:select.option>
                    <flux:select.option value="info">{{ __('All clear') }}</flux:select.option>
                </flux:select>
            </div>
        </x-slot:filters>
    </x-admin-toolbar>

    <x-admin-table :label="__('Work queue')" class="mt-4">
        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('Item') }}</flux:table.column>
                <flux:table.column>{{ __('Area') }}</flux:table.column>
                <flux:table.column>{{ __('Waiting') }}</flux:table.column>
                <flux:table.column>{{ __('Oldest') }}</flux:table.column>
                <flux:table.column><span class="sr-only">{{ __('Action') }}</span></flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @forelse ($this->queue as $item)
                    <flux:table.row wire:key="queue-{{ $loop->index }}-{{ $item->area }}" data-test="work-queue-row" data-severity="{{ $item->severity }}">
                        <flux:table.cell data-label="{{ __('Item') }}">
                            <span class="flex flex-wrap items-center gap-2">
                                <span class="font-medium text-ink">{{ $item->label }}</span>
                                <flux:badge size="sm" :color="match ($item->severity) { 'error' => 'red', 'warning' => 'amber', default => 'zinc' }" :icon="match ($item->severity) { 'error' => 'x-circle', 'warning' => 'clock', default => 'check-circle' }">{{ $item->status }}</flux:badge>
                            </span>
                        </flux:table.cell>
                        <flux:table.cell data-label="{{ __('Area') }}">{{ $areas[$item->area] ?? $item->area }}</flux:table.cell>
                        <flux:table.cell data-label="{{ __('Waiting') }}" class="tabular-nums">{{ Number::format($item->count) }}</flux:table.cell>
                        <flux:table.cell data-label="{{ __('Oldest') }}">{{ $item->oldestAt?->diffForHumans() ?? '—' }}</flux:table.cell>
                        <flux:table.cell data-label="{{ __('Action') }}" class="admin-actions md:text-end">
                            <x-cta variant="secondary" :href="$item->ctaUrl" wire:navigate>{{ $item->ctaLabel }}</x-cta>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="5"><x-admin-empty icon="check-circle" :title="__('Nothing here')" :description="__('No part of the system matches this area and severity.')" /></flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </x-admin-table>
</section>
