<?php

use App\Actions\Social\DismissReport;
use App\Actions\Social\HideReportedContent;
use App\Actions\Social\RestoreContent;
use App\Admin\AdminCounts;
use App\Admin\Metrics\DailySeries;
use App\Enums\ReportReason;
use App\Enums\ReportStatus;
use App\Enums\ReviewState;
use App\Livewire\AdminTablePage;
use App\Models\ExternalReview;
use App\Models\ExternalSource;
use App\Models\Report;
use App\Models\Review;
use App\Models\User;
use Flux\Flux;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;

/*
 * Admin, Reports (P10-R10): what readers reported, one card per reported thing (a reader's review or an outside review). Hide takes it off every
 * page and closes every open report about it, behind a dialog of its own per card; Dismiss closes them and keeps it; Restore puts a hidden one
 * back. Nothing is deleted. The cards are one grouped query, their targets three more, so the page costs the same however many it shows. The
 * list is the shared admin table (A4): ten cards a page, by status, type and reason, and a search over what readers wrote.
 */
new #[Title('Reports')] class extends AdminTablePage {
    private const TYPES = ['review', 'external_review'];

    private const STATUSES = ['open', 'actioned', 'dismissed', 'all'];

    #[Url]
    public string $status = 'open';

    #[Url]
    public string $type = '';

    #[Url]
    public string $reason = '';

    public function boot(): void
    {
        Gate::authorize('access-admin');
    }

    /**
     * The grouped columns a card can be sorted by: when it was first reported, how often, and when it was last handled.
     */
    protected function sortable(): array
    {
        return ['oldest', 'total', 'handled_at'];
    }

    /**
     * Open cards oldest first; handled ones latest first.
     */
    protected function defaultSort(): string
    {
        return in_array($this->status, ['actioned', 'dismissed'], true) ? '-handled_at' : 'oldest';
    }

    protected function filterProperties(): array
    {
        return ['status', 'type', 'reason'];
    }

    /**
     * One row per reported thing: how many reports, the oldest, the commonest reason, the first note a reader wrote, and who handled it last.
     *
     * @return LengthAwarePaginator<int, stdClass>
     */
    #[Computed]
    public function cards(): LengthAwarePaginator
    {
        $status = $this->choice($this->status, self::STATUSES, 'open');

        $query = Report::query()->toBase()
            ->select('reportable_type', 'reportable_id')
            ->selectRaw('count(*) as total')
            ->selectRaw("count(*) filter (where status = 'open') as open_total")
            ->selectRaw('min(created_at) as oldest')
            ->selectRaw('max(handled_at) as handled_at')
            ->selectRaw('max(id) as latest_id')
            ->selectRaw("max(id) filter (where status = 'open') as open_id")
            ->selectRaw('mode() within group (order by reason) as reason')
            ->selectRaw('(array_agg(details order by created_at) filter (where details is not null))[1] as details')
            ->selectRaw('(array_agg(handled_by order by handled_at desc nulls last))[1] as handled_by')
            ->selectRaw('(array_agg(status order by handled_at desc nulls last))[1] as last_status')
            ->when($status !== 'all', fn (Builder $query) => $query->where('status', $status))
            ->when(in_array($this->type, self::TYPES, true), fn (Builder $query) => $query->where('reportable_type', $this->type))
            ->when(ReportReason::tryFrom($this->reason) !== null, fn (Builder $query) => $query->where('reason', $this->reason))
            ->when($this->like(), fn (Builder $query, string $like) => $query->where('details', 'ilike', $like))
            ->groupBy('reportable_type', 'reportable_id');

        return $this->paginated($this->ordered($query, 'reportable_id'));
    }

    /**
     * The page's figures: what waits and since when, and what was hidden and dismissed in the last 30 days.
     *
     * @return array{oldest: ?string, actioned: int, dismissed: int}
     */
    #[Computed]
    public function stats(): array
    {
        $month = now()->subDays(30);
        $row = Report::query()->toBase()
            ->selectRaw("min(created_at) filter (where status = 'open') as oldest")
            ->selectRaw("count(*) filter (where status = 'actioned' and handled_at >= ?) as actioned, count(*) filter (where status = 'dismissed' and handled_at >= ?) as dismissed", [$month, $month])
            ->first();

        return ['oldest' => $row->oldest, 'actioned' => (int) $row->actioned, 'dismissed' => (int) $row->dismissed];
    }

    /**
     * Reports made and reports handled each day (P5-R8).
     *
     * @return array{labels: list<string>, datasets: list<array{label: string, data: list<int>}>}
     */
    #[Computed]
    public function chart(): array
    {
        return [
            'labels' => array_keys(DailySeries::days()),
            'datasets' => [
                ['label' => __('Opened'), 'data' => array_values(DailySeries::count(Report::query(), 'created_at'))],
                ['label' => __('Handled'), 'data' => array_values(DailySeries::count(Report::query()->whereNotNull('handled_at'), 'handled_at'))],
            ],
        ];
    }

    /**
     * The things the page's cards are about, and the names they need, in three queries.
     *
     * @return array{reviews: \Illuminate\Support\Collection<int, Review>, outside: \Illuminate\Support\Collection<int, ExternalReview>, handlers: array<int, string>, sources: array<string, string>}
     */
    #[Computed]
    public function targets(): array
    {
        $cards = collect($this->cards->items());
        $ids = fn (string $type) => $cards->where('reportable_type', $type)->pluck('reportable_id')->all();

        return [
            'reviews' => Review::withTrashed()->with(['user:id,name', 'media:id,title,slug'])->whereIn('id', $ids('review'))->get()->keyBy('id'),
            'outside' => ExternalReview::query()->with('media:id,title,slug')->whereIn('id', $ids('external_review'))->get()->keyBy('id'),
            'handlers' => User::query()->whereIn('id', $cards->pluck('handled_by')->filter()->unique()->all())->pluck('name', 'id')->all(),
            'sources' => ExternalSource::query()->pluck('name', 'key')->all(),
        ];
    }

    /**
     * The open things waiting, for the Open figure (the same figure as the menu badge, without its minute of cache).
     */
    #[Computed]
    public function openCount(): int
    {
        return (int) Report::query()->where('status', ReportStatus::Open->value)->toBase()->selectRaw('count(distinct (reportable_type, reportable_id)) as total')->value('total');
    }

    public function hide(int $reportId): void
    {
        app(HideReportedContent::class)->handle(auth()->user(), Report::query()->findOrFail($reportId));
        $this->done(__('Hidden. Every open report about it is closed.'));
    }

    public function dismiss(int $reportId): void
    {
        app(DismissReport::class)->handle(auth()->user(), Report::query()->findOrFail($reportId));
        $this->done(__('Dismissed. The content stays as it is.'));
    }

    public function restore(int $reportId): void
    {
        app(RestoreContent::class)->handle(auth()->user(), Report::query()->findOrFail($reportId));
        $this->done(__('Restored. It shows on the story page again.'));
    }

    private function done(string $message): void
    {
        Cache::forget(AdminCounts::CACHE_KEY);
        unset($this->cards, $this->targets, $this->openCount, $this->stats, $this->chart);
        Flux::toast(variant: 'success', text: $message);
    }

    public function age(?string $at): string
    {
        return $at === null ? '' : Carbon::parse($at)->diffForHumans();
    }
}; ?>

@php
    $cards = $this->cards;
    $targets = $this->targets;
    $stats = $this->stats;
    $shownStatus = $this->choice($status, ['open', 'actioned', 'dismissed', 'all'], 'open');
    $recent = fn (int $count): string => __(':count in the last 30 days', ['count' => Number::format($count)]);
@endphp

<section class="py-8">
    <x-admin-header :title="__('Reports')" :description="__('What readers reported, oldest first. Hiding takes the content off every page at once and closes every report about it; nothing is deleted, and Restore puts it back.')" />

    <x-admin.figures>
        <x-slot:stats>
            <x-admin.stat-card :title="__('Open')" :value="$this->openCount" :subtext="__('reported things waiting')" />
            <x-admin.stat-card :title="__('Oldest open')" :value="$stats['oldest'] ? Carbon::parse($stats['oldest'])->diffForHumans(syntax: Carbon::DIFF_ABSOLUTE) : __('None')" :subtext="$stats['oldest'] ? __('waiting for a decision') : __('nothing waiting')" />
            <x-admin.stat-card :title="__('Hidden')" :value="$stats['actioned']" :subtext="$recent($stats['actioned'])" />
            <x-admin.stat-card :title="__('Dismissed')" :value="$stats['dismissed']" :subtext="$recent($stats['dismissed'])" />
        </x-slot:stats>
        <x-slot:chart>
            <x-admin.chart-card :title="__('Reports')" type="bar" :description="__('Reports readers made and reports an admin handled each day, the last 30 days.')" :labels="$this->chart['labels']" :datasets="$this->chart['datasets']" />
        </x-slot:chart>
    </x-admin.figures>

    <x-admin-toolbar search="search" :placeholder="__('Search what readers wrote')" class="mt-6">
        <nav aria-label="{{ __('Status') }}" class="flex flex-wrap gap-2">
            @foreach (['open' => __('Open'), 'actioned' => __('Hidden'), 'dismissed' => __('Dismissed'), 'all' => __('All')] as $value => $label)
                <x-chip wire:key="status-{{ $value }}" :href="route('admin.moderation', array_filter(['status' => $value, 'type' => $type, 'reason' => $reason]))" wire:click.prevent="$set('status', '{{ $value }}')" :active="$shownStatus === $value" class="min-h-11 px-4">{{ $label }}</x-chip>
            @endforeach
        </nav>

        <x-slot:filters>
            <div class="grid w-full grid-cols-2 gap-2 sm:flex sm:w-auto">
                <div class="sm:w-40"><flux:select wire:model.live="type" :aria-label="__('Type')" data-test="type-filter">
                    <flux:select.option value="">{{ __('All types') }}</flux:select.option>
                    <flux:select.option value="review">{{ __('Review') }}</flux:select.option>
                    <flux:select.option value="external_review">{{ __('Outside review') }}</flux:select.option>
                </flux:select></div>
                <div class="sm:w-52"><flux:select wire:model.live="reason" :aria-label="__('Reason')" data-test="reason-filter">
                    <flux:select.option value="">{{ __('All reasons') }}</flux:select.option>
                    @foreach (ReportReason::cases() as $case)
                        <flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>
                    @endforeach
                </flux:select></div>
            </div>
        </x-slot:filters>
    </x-admin-toolbar>

    @error('report')<p role="alert" class="mt-4 text-meta text-red-400">{{ $message }}</p>@enderror

    <x-admin-table :label="__('Reports')" :paginator="$cards" :noun="__('reported thing|reported things')" class="mt-4">
        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('Reported') }}</flux:table.column>
                <flux:table.column sortable :sorted="$this->sortedBy('total')" :direction="$this->sortDirection()" wire:click="sortBy('total')">{{ __('Reports') }}</flux:table.column>
                <flux:table.column><span class="sr-only">{{ __('Actions') }}</span></flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @forelse ($cards as $card)
                    @php
                        $isReview = $card->reportable_type === 'review';
                        $target = $isReview ? $targets['reviews']->get($card->reportable_id) : $targets['outside']->get($card->reportable_id);
                        $removed = $target === null || ($isReview && $target->trashed()) || $target->media === null;
                        $hidden = ! $removed && ($isReview ? $target->status === ReviewState::Hidden : $target->hidden_at !== null);
                        $source = ! $isReview && $target ? ($targets['sources'][$target->source] ?? $target->source) : null;
                        $cardReason = ReportReason::tryFrom((string) $card->reason);
                        $handler = $card->handled_by ? ($targets['handlers'][$card->handled_by] ?? __('a former admin')) : null;
                    @endphp
                    <flux:table.row wire:key="card-{{ $card->reportable_type }}-{{ $card->reportable_id }}" data-report-card>
                        <flux:table.cell data-label="{{ __('Reported') }}" class="whitespace-normal md:min-w-80">
                            <div class="min-w-0">
                                <p class="flex flex-wrap items-center gap-2">
                                    <span class="rounded-control border border-hairline px-1.5 py-0.5 text-legal text-ink-subtle">{{ $isReview ? __('Review') : __('Outside review') }}</span>
                                    @if ($removed)
                                        <span class="text-body text-ink-subtle">{{ __('Removed') }}</span>
                                    @else
                                        <a href="{{ route('admin.media.edit', $target->media) }}" class="focus-ring rounded-control text-body font-medium text-ink wrap-anywhere hover:underline">{{ $target->media->title }}@if ($source) · {{ $source }}@endif</a>
                                    @endif
                                </p>

                                @if ($removed)
                                    <p class="mt-1 text-meta text-ink-subtle">{{ $isReview ? __('The review was deleted by its author since') : __('The outside review is no longer shown on Bookflix') }}</p>
                                @else
                                    <p class="mt-1 text-meta text-ink-subtle">
                                        {{ $isReview ? __('Review by :name', ['name' => $target->user?->name ?? __('a deleted account')]) : __('From :source, by :author', ['source' => $source, 'author' => $target->author_name ?? __('a reader')]) }}
                                        @if (! $isReview)<span class="text-ink-muted"> · {{ __('excerpt shown on the story page') }}</span>@endif
                                        @if ($hidden)<span class="text-ink-muted"> · {{ __('hidden') }}</span>@endif
                                    </p>
                                    <div class="review-body mt-3 max-w-prose rounded-control bg-surface-card px-4 py-3 text-body text-ink wrap-anywhere">
                                        @if ($isReview)
                                            {{ App\Support\Markdown::safe($target->body) }}
                                        @else
                                            <p>{{ $target->excerpt }}</p>
                                        @endif
                                    </div>
                                @endif
                            </div>
                        </flux:table.cell>

                        <flux:table.cell data-label="{{ __('Reports') }}" class="whitespace-normal align-top md:w-64">
                            <div class="min-w-0 text-meta">
                                <p class="font-medium text-ink">{{ $cardReason?->label() }}</p>
                                <p class="text-ink-subtle wrap-anywhere">
                                    {{ trans_choice(':count report|:count reports', (int) $card->total, ['count' => Number::format((int) $card->total)]) }}@if ($card->details) · “{{ Str::limit($card->details, 80) }}”@endif
                                </p>
                                @if ((int) $card->open_total > 0)
                                    <p class="text-ink-muted">{{ __('Oldest :age', ['age' => $this->age($card->oldest)]) }}</p>
                                @elseif ($card->last_status === ReportStatus::Actioned->value)
                                    <p class="text-ink-muted">{{ __('Hidden by :name', ['name' => $handler]) }} · {{ $this->age($card->handled_at) }} · {{ trans_choice('closed :count report|closed :count reports', (int) $card->total, ['count' => (int) $card->total]) }}</p>
                                @elseif ($card->last_status === ReportStatus::Dismissed->value)
                                    <p class="text-ink-muted">{{ __('Dismissed by :name', ['name' => $handler]) }} · {{ $this->age($card->handled_at) }}</p>
                                @endif
                            </div>
                        </flux:table.cell>

                        <flux:table.cell data-label="{{ __('Actions') }}" class="admin-actions align-top">
                            <div class="flex flex-wrap gap-2 md:justify-end">
                                @if ((int) $card->open_total > 0)
                                    @unless ($removed)
                                        <x-confirm-dialog
                                            wire:key="hide-report-{{ $card->open_id }}"
                                            :name="'hide-report-'.$card->open_id"
                                            :title="__('Hide this :thing?', ['thing' => $isReview ? __('review') : __('outside review')])"
                                            :body="__('It leaves the story page and every list at once, and every open report about it is closed. Nothing is deleted: Restore under Hidden puts it back.')"
                                            :confirm="__('Hide it')"
                                            :action="'hide('.$card->open_id.')'"
                                            icon="exclamation-triangle"
                                        >
                                            <x-slot:trigger>
                                                <x-cta variant="danger" icon="exclamation-triangle" :aria-label="__('Hide the reported :thing on :title', ['thing' => $isReview ? __('review') : __('outside review'), 'title' => $target->media->title])">{{ __('Hide') }}</x-cta>
                                            </x-slot:trigger>
                                        </x-confirm-dialog>
                                    @endunless
                                    <x-cta variant="secondary" wire:click="dismiss({{ $card->open_id }})">{{ __('Dismiss') }}</x-cta>
                                @elseif ($hidden)
                                    <x-cta variant="secondary" wire:click="restore({{ $card->latest_id }})">{{ __('Restore') }}</x-cta>
                                @endif
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="3">
                            <x-admin-empty icon="flag" :title="__('Nothing to look at')" :description="$shownStatus === 'open' && $type === '' && $reason === '' && trim($search) === '' ? __('No open reports. When a reader reports a review, it shows up here.') : __('No reports match these filters.')" />
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </x-admin-table>
</section>
