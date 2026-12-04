<?php

use App\Admin\Metrics\DailySeries;
use App\Catalog\Ingestion\Deduplicator;
use App\Enums\DuplicateStatus;
use App\Livewire\AdminTablePage;
use App\Models\DuplicateCandidate;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;

/*
 * Duplicate review (A4): pairs the sync found similar but not certain. Waiting pairs by default; merged and dismissed ones under their tabs, a
 * band filter for the near-certain (95% and up), and a search over either record's title. Keeping one record merges the other into it, behind
 * a dialog of its own per pair and side.
 */
new #[Title('Duplicates')] class extends AdminTablePage {
    private const STATUSES = ['pending', 'merged', 'dismissed'];

    private const RELATIONS = ['mediaType', 'creators', 'externalIds.externalSource'];

    #[Url]
    public string $status = 'pending';

    #[Url]
    public string $band = '';

    /** The pair open in the Compare dialog. */
    #[Locked]
    public ?int $comparing = null;

    public function boot(): void
    {
        Gate::authorize('access-admin');
    }

    protected function sortable(): array
    {
        return ['score', 'created_at'];
    }

    protected function defaultSort(): string
    {
        return '-score';
    }

    protected function filterProperties(): array
    {
        return ['status', 'band'];
    }

    /**
     * The pairs in the chosen status and band whose either title matches the search, ten a page. A merged pair's loser is removed, so both
     * sides are read with removed records included.
     *
     * @return LengthAwarePaginator<int, DuplicateCandidate>
     */
    #[Computed]
    public function candidates(): LengthAwarePaginator
    {
        $status = $this->choice($this->status, self::STATUSES, 'pending');
        $withTrashed = fn ($query) => $query->withTrashed()->with(self::RELATIONS);

        $query = ($status === 'pending' ? $this->pending() : DuplicateCandidate::query()->where('status', $status))
            ->when($this->choice($this->band, ['high', 'low'], '') === 'high', fn (Builder $query) => $query->where('score', '>=', 0.95))
            ->when($this->choice($this->band, ['high', 'low'], '') === 'low', fn (Builder $query) => $query->where('score', '<', 0.95))
            ->when($this->like(), fn (Builder $query, string $like) => $query->where(fn (Builder $either) => $either
                ->whereHas('media', fn (Builder $media) => $media->withTrashed()->where('title', 'ilike', $like))
                ->orWhereHas('duplicateMedia', fn (Builder $media) => $media->withTrashed()->where('title', 'ilike', $like))))
            ->with(['media' => $withTrashed, 'duplicateMedia' => $withTrashed]);

        return $this->paginated($this->ordered($query));
    }

    /**
     * The page's figures: what waits (and since when), and what was merged and dismissed, each with its last 30 days.
     *
     * @return array{waiting: int, oldest: ?string, merged: int, mergedRecent: int, dismissed: int, dismissedRecent: int}
     */
    #[Computed]
    public function stats(): array
    {
        $month = now()->subDays(30);
        $row = DuplicateCandidate::query()->toBase()
            ->selectRaw("count(*) filter (where status = 'merged') as merged, count(*) filter (where status = 'merged' and updated_at >= ?) as merged_recent", [$month])
            ->selectRaw("count(*) filter (where status = 'dismissed') as dismissed, count(*) filter (where status = 'dismissed' and updated_at >= ?) as dismissed_recent", [$month])
            ->first();

        return [
            'waiting' => $this->pending()->count(),
            'oldest' => $this->pending()->min('created_at'),
            'merged' => (int) $row->merged,
            'mergedRecent' => (int) $row->merged_recent,
            'dismissed' => (int) $row->dismissed,
            'dismissedRecent' => (int) $row->dismissed_recent,
        ];
    }

    /**
     * Pairs found and pairs settled each day (P5-R8): a pair is only changed when it is settled, so `updated_at` is when.
     *
     * @return array{labels: list<string>, datasets: list<array{label: string, data: list<int>}>}
     */
    #[Computed]
    public function chart(): array
    {
        return [
            'labels' => array_keys(DailySeries::days()),
            'datasets' => [
                ['label' => __('Found'), 'data' => array_values(DailySeries::count(DuplicateCandidate::query(), 'created_at'))],
                ['label' => __('Resolved'), 'data' => array_values(DailySeries::count(DuplicateCandidate::query()->where('status', '!=', DuplicateStatus::Pending), 'updated_at'))],
            ],
        ];
    }

    /**
     * The pair in the Compare dialog, with what its two cards show.
     */
    #[Computed]
    public function compared(): ?DuplicateCandidate
    {
        return $this->comparing === null ? null : $this->pending()
            ->with(['media' => fn ($query) => $query->with(self::RELATIONS), 'duplicateMedia' => fn ($query) => $query->with(self::RELATIONS)])
            ->find($this->comparing);
    }

    /**
     * Open the full details of a pair side by side.
     */
    public function compare(int $candidateId): void
    {
        Gate::authorize('access-admin');

        $this->comparing = $this->pending()->findOrFail($candidateId)->id;

        Flux::modal('compare')->show();
    }

    /**
     * Fold one side of a pair into the other. The winner defaults to the pair's first media.
     */
    public function merge(int $candidateId, ?int $winnerId = null): void
    {
        Gate::authorize('access-admin');

        $candidate = $this->pending()->with(['media', 'duplicateMedia'])->findOrFail($candidateId);
        $winnerId ??= $candidate->media_id;

        abort_unless(in_array($winnerId, [$candidate->media_id, $candidate->duplicate_media_id], true), 422);

        [$winner, $loser] = $winnerId === $candidate->media_id
            ? [$candidate->media, $candidate->duplicateMedia]
            : [$candidate->duplicateMedia, $candidate->media];

        app(Deduplicator::class)->merge($winner, $loser, auth()->id());

        $this->closeCompare($candidate->id);
        unset($this->stats);

        Flux::toast(variant: 'success', text: __('Merged “:loser” into “:winner”.', ['loser' => $loser->title, 'winner' => $winner->title]));
    }

    /**
     * Keep both records; the pair is not proposed again.
     */
    public function dismiss(int $candidateId): void
    {
        Gate::authorize('access-admin');

        $this->pending()->findOrFail($candidateId)->update(['status' => DuplicateStatus::Dismissed, 'resolved_by' => auth()->id()]);

        $this->closeCompare($candidateId);
        unset($this->stats);
    }

    /**
     * Close the Compare dialog once the pair it shows has been settled.
     */
    private function closeCompare(int $candidateId): void
    {
        if ($this->comparing === $candidateId) {
            $this->comparing = null;
            unset($this->compared);

            Flux::modal('compare')->close();
        }
    }

    /**
     * Pending pairs whose two records are both still in the catalogue.
     *
     * @return Builder<DuplicateCandidate>
     */
    private function pending(): Builder
    {
        return DuplicateCandidate::query()
            ->where('status', DuplicateStatus::Pending)
            ->whereHas('media')
            ->whereHas('duplicateMedia');
    }
}; ?>

@php
    $stats = $this->stats;
    $shown = $this->choice($status, ['pending', 'merged', 'dismissed'], 'pending');
    $candidates = $this->candidates;
    $recent = fn (int $count): string => __(':count in the last 30 days', ['count' => Number::format($count)]);
@endphp

<section class="py-8">
    <x-admin-header :title="__('Duplicate review')" :description="__('Pairs the sync found similar but not certain. Keep one record to merge the other into it, or mark the pair as not a duplicate.')" />

    <x-admin.figures>
        <x-slot:stats>
            <x-admin.stat-card :title="__('Pairs waiting')" :value="$stats['waiting']" :subtext="$stats['oldest'] ? __('oldest waiting :age', ['age' => Carbon::parse($stats['oldest'])->diffForHumans(syntax: Carbon::DIFF_ABSOLUTE)]) : __('nothing waiting')" />
            <x-admin.stat-card :title="__('Merged')" :value="$stats['merged']" :subtext="$recent($stats['mergedRecent'])" />
            <x-admin.stat-card :title="__('Not duplicates')" :value="$stats['dismissed']" :subtext="$recent($stats['dismissedRecent'])" />
        </x-slot:stats>
        <x-slot:chart>
            <x-admin.chart-card :title="__('Found and resolved')" type="bar" :description="__('Pairs the sync found and pairs settled each day, the last 30 days.')" :labels="$this->chart['labels']" :datasets="$this->chart['datasets']" />
        </x-slot:chart>
    </x-admin.figures>

    <x-admin-toolbar search="search" :placeholder="__('Search either title')" class="mt-6">
        <nav aria-label="{{ __('Status') }}" class="flex flex-wrap gap-2">
            @foreach (['pending' => __('Waiting'), 'merged' => __('Merged'), 'dismissed' => __('Not duplicates')] as $value => $label)
                <x-chip wire:key="status-{{ $value }}" :href="route('admin.duplicates', ['status' => $value])" wire:click.prevent="$set('status', '{{ $value }}')" :active="$shown === $value" class="min-h-11 px-4">{{ $label }}</x-chip>
            @endforeach
        </nav>

        <x-slot:filters>
            <div class="w-full sm:w-52">
                <flux:select wire:model.live="band" :aria-label="__('Similarity')" data-test="band-filter">
                    <flux:select.option value="">{{ __('Any similarity') }}</flux:select.option>
                    <flux:select.option value="high">{{ __('95% and up') }}</flux:select.option>
                    <flux:select.option value="low">{{ __('Below 95%') }}</flux:select.option>
                </flux:select>
            </div>
        </x-slot:filters>
    </x-admin-toolbar>

    <x-admin-table :label="__('Duplicate pairs')" :paginator="$candidates" :noun="__('pair|pairs')" class="mt-4">
        <flux:table>
            <flux:table.columns>
                <flux:table.column sortable :sorted="$this->sortedBy('score')" :direction="$this->sortDirection()" wire:click="sortBy('score')">{{ __('Similarity') }}</flux:table.column>
                <flux:table.column>{{ __('First record') }}</flux:table.column>
                <flux:table.column>{{ __('Second record') }}</flux:table.column>
                <flux:table.column sortable :sorted="$this->sortedBy('created_at')" :direction="$this->sortDirection()" wire:click="sortBy('created_at')">{{ __('Found') }}</flux:table.column>
                <flux:table.column><span class="sr-only">{{ __('Actions') }}</span></flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @forelse ($candidates as $candidate)
                    <flux:table.row wire:key="candidate-{{ $candidate->id }}">
                        <flux:table.cell data-label="{{ __('Similarity') }}">
                            <flux:badge size="sm" :color="$candidate->score >= 0.95 ? 'amber' : 'zinc'">{{ __(':score% similar', ['score' => round($candidate->score * 100)]) }}</flux:badge>
                        </flux:table.cell>

                        @foreach ([$candidate->media, $candidate->duplicateMedia] as $side)
                            <flux:table.cell wire:key="candidate-{{ $candidate->id }}-{{ $side?->id }}" data-label="{{ $loop->first ? __('First record') : __('Second record') }}" class="md:max-w-64">
                                <span class="block min-w-0">
                                    <span class="admin-truncate text-body text-ink" title="{{ $side?->title }}">{{ $side?->title ?? __('Removed record') }}</span>
                                    @if ($side)
                                        <span class="admin-truncate text-meta text-ink-subtle">
                                            {{ $side->mediaType->name }}@if ($side->publication_year) · {{ $side->publication_year }}@endif
                                            @if ($side->creators->isNotEmpty()) · {{ $side->creators->pluck('name')->join(', ') }}@endif
                                            @if ($side->externalIds->isNotEmpty()) · {{ $side->externalIds->map(fn ($id) => $id->externalSource->name)->unique()->join(', ') }}@endif
                                        </span>
                                        @if ($side->alternative_titles)
                                            <span class="admin-truncate text-meta text-ink-subtle">{{ __('Also known as :titles', ['titles' => collect($side->alternative_titles)->take(4)->join(' · ')]) }}</span>
                                        @endif
                                    @endif
                                </span>
                            </flux:table.cell>
                        @endforeach

                        <flux:table.cell data-label="{{ __('Found') }}">{{ $candidate->created_at?->diffForHumans() }}</flux:table.cell>

                        <flux:table.cell data-label="{{ __('Actions') }}" class="admin-actions">
                            @if ($candidate->status === DuplicateStatus::Pending && $candidate->media && $candidate->duplicateMedia)
                                <div class="flex flex-wrap gap-2 md:justify-end">
                                    @foreach (['first' => $candidate->media, 'second' => $candidate->duplicateMedia] as $which => $keep)
                                        <x-confirm-dialog
                                            wire:key="merge-{{ $which }}-{{ $candidate->id }}"
                                            :name="'merge-'.$which.'-'.$candidate->id"
                                            :title="__('Keep “:title”?', ['title' => $keep->title])"
                                            :body="__('The other record is merged into it: its ids, shelves and reviews move over, and its page sends readers here. The merged record is not shown again.')"
                                            :confirm="$which === 'first' ? __('Keep first') : __('Keep second')"
                                            :action="'merge('.$candidate->id.', '.$keep->id.')'"
                                            :danger="false"
                                        >
                                            <x-slot:trigger>
                                                <x-cta variant="secondary" :aria-label="$which === 'first' ? __('Keep the first record, :title', ['title' => $keep->title]) : __('Keep the second record, :title', ['title' => $keep->title])">{{ $which === 'first' ? __('Keep first') : __('Keep second') }}</x-cta>
                                            </x-slot:trigger>
                                        </x-confirm-dialog>
                                    @endforeach
                                    <x-cta variant="secondary" icon="x-mark" wire:click="dismiss({{ $candidate->id }})" :aria-label="__(':first and :second are not duplicates', ['first' => $candidate->media->title, 'second' => $candidate->duplicateMedia->title])">{{ __('Not a duplicate') }}</x-cta>
                                    <x-cta variant="outline" icon="arrows-right-left" wire:click="compare({{ $candidate->id }})" :aria-label="__('Compare :first with :second', ['first' => $candidate->media->title, 'second' => $candidate->duplicateMedia->title])">{{ __('Compare') }}</x-cta>
                                </div>
                            @else
                                <span class="text-meta text-ink-subtle">{{ $candidate->status === DuplicateStatus::Merged ? __('Merged :when', ['when' => $candidate->updated_at?->diffForHumans()]) : __('Kept both :when', ['when' => $candidate->updated_at?->diffForHumans()]) }}</span>
                            @endif
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="5">
                            @if ($shown === 'pending' && trim($search) === '' && $band === '')
                                <x-admin-empty icon="square-2-stack" :title="__('No pending duplicates')" :description="__('Every similar pair has been reviewed. New ones appear here after the next sync.')" />
                            @else
                                <x-admin-empty icon="square-2-stack" :title="__('No pairs match')" :description="__('Try another title, status or similarity.')" />
                            @endif
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </x-admin-table>

    <flux:modal name="compare" variant="flyout" class="w-full max-w-4xl">
        @if ($candidate = $this->compared)
            <div class="space-y-6" role="group" aria-labelledby="compare-title">
                <div class="flex flex-wrap items-center gap-3">
                    <flux:heading size="lg" id="compare-title">{{ __('Compare records') }}</flux:heading>
                    <flux:badge size="sm" color="amber">{{ __(':score% similar', ['score' => round($candidate->score * 100)]) }}</flux:badge>
                </div>

                <div class="grid gap-6 md:grid-cols-2">
                    @foreach ([$candidate->media, $candidate->duplicateMedia] as $side)
                        <div wire:key="compare-{{ $candidate->id }}-{{ $side->id }}" class="flex flex-col rounded-card bg-surface-deep p-5">
                            <h2 class="text-lead text-ink">{{ $side->title }}</h2>
                            <p class="mt-1 text-meta text-ink-subtle">
                                {{ $side->mediaType->name }}@if ($side->publication_year) · {{ $side->publication_year }}@endif
                                @if ($side->creators->isNotEmpty()) · {{ $side->creators->pluck('name')->join(', ') }}@endif
                            </p>
                            @if ($side->externalIds->isNotEmpty())
                                <p class="mt-1 text-meta text-ink-subtle">{{ __('Source: :sources', ['sources' => $side->externalIds->map(fn ($id) => $id->externalSource->name)->unique()->join(', ')]) }}</p>
                            @endif
                            @if ($side->alternative_titles)
                                <p class="mt-1 line-clamp-2 text-meta text-ink-subtle">{{ __('Also known as :titles', ['titles' => collect($side->alternative_titles)->take(4)->join(' · ')]) }}</p>
                            @endif
                            <p class="mt-2 line-clamp-6 text-body text-ink-subtle">{{ $side->description }}</p>
                            <x-cta variant="secondary" icon="arrows-pointing-in" class="mt-4 self-start" x-on:click="$flux.modal('merge-{{ $loop->first ? 'first' : 'second' }}-{{ $candidate->id }}').show()" data-test="keep-this-{{ $side->id }}">
                                {{ __('Keep this one') }}
                            </x-cta>
                        </div>
                    @endforeach
                </div>

                <x-cta variant="secondary" icon="x-mark" wire:click="dismiss({{ $candidate->id }})">{{ __('Not a duplicate') }}</x-cta>
            </div>
        @endif
    </flux:modal>
</section>
