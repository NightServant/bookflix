<?php

use App\Admin\Metrics\DailySeries;
use App\Livewire\AdminTablePage;
use App\Models\Media;
use App\Models\MediaType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;

/*
 * Media (A4): every story in the catalog, by title, ten a page. A search over the title, a filter by type, and the removed and merged records on
 * their own; each live record opens its edit page.
 */
new #[Title('Media')] class extends AdminTablePage {
    #[Url]
    public bool $trashed = false;

    #[Url]
    public string $type = '';

    public function boot(): void
    {
        Gate::authorize('access-admin');
    }

    protected function sortable(): array
    {
        return ['title', 'publication_year', 'created_at'];
    }

    protected function defaultSort(): string
    {
        return 'title';
    }

    protected function filterProperties(): array
    {
        return ['trashed', 'type'];
    }

    /**
     * @return LengthAwarePaginator<int, Media>
     */
    #[Computed]
    public function media(): LengthAwarePaginator
    {
        $type = $this->choice($this->type, $this->types->pluck('slug')->all(), '');

        $query = Media::query()
            ->when($this->trashed, fn (Builder $query) => $query->onlyTrashed())
            ->when($type !== '', fn (Builder $query) => $query->whereHas('mediaType', fn (Builder $types) => $types->where('slug', $type)))
            ->when($this->like(), fn (Builder $query, string $like) => $query->where('title', 'ilike', $like))
            ->with('mediaType');

        return $this->paginated($this->ordered($query));
    }

    /**
     * @return Collection<int, MediaType>
     */
    #[Computed]
    public function types(): Collection
    {
        return MediaType::query()->orderBy('name')->get(['id', 'slug', 'name']);
    }

    /**
     * @return array{stories: int, recent: int, removed: int}
     */
    #[Computed]
    public function stats(): array
    {
        $row = Media::withTrashed()->toBase()
            ->selectRaw('count(*) filter (where deleted_at is null) as stories, count(*) filter (where deleted_at is null and created_at >= ?) as recent', [now()->subDays(30)])
            ->selectRaw('count(*) filter (where deleted_at is not null) as removed')
            ->first();

        return ['stories' => (int) $row->stories, 'recent' => (int) $row->recent, 'removed' => (int) $row->removed];
    }

    /**
     * Stories added to the catalog each day (P5-R8).
     *
     * @return array{labels: list<string>, datasets: list<array{label: string, data: list<int>}>}
     */
    #[Computed]
    public function chart(): array
    {
        return [
            'labels' => array_keys(DailySeries::days()),
            'datasets' => [['label' => __('Stories added'), 'data' => array_values(DailySeries::count(Media::withTrashed(), 'created_at'))]],
        ];
    }
}; ?>

@php($media = $this->media)

<section class="py-8">
    <x-admin-header :title="__('Media')" :description="__('Every story in the catalog. Search for a title, then open it to correct its details or remove an invalid record.')" />

    <x-admin.figures>
        <x-slot:stats>
            <x-admin.stat-card :title="__('Stories')" :value="$this->stats['stories']" :subtext="__(':count added in the last 30 days', ['count' => Number::format($this->stats['recent'])])" />
            <x-admin.stat-card :title="__('Removed or merged')" :value="$this->stats['removed']" :subtext="__('kept on record, hidden from readers')" />
        </x-slot:stats>
        <x-slot:chart>
            <x-admin.chart-card :title="__('Stories added')" type="bar" :description="__('Stories the sync and admins added each day, the last 30 days.')" :labels="$this->chart['labels']" :datasets="$this->chart['datasets']" />
        </x-slot:chart>
    </x-admin.figures>

    <x-admin-toolbar search="search" :placeholder="__('Search titles')" class="mt-6">
        <x-slot:filters>
            <div class="w-full sm:w-52">
                <flux:select wire:model.live="type" :aria-label="__('Type')" data-test="type-filter">
                    <flux:select.option value="">{{ __('Every type') }}</flux:select.option>
                    @foreach ($this->types as $mediaType)
                        <flux:select.option value="{{ $mediaType->slug }}" wire:key="type-{{ $mediaType->id }}">{{ $mediaType->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
            <flux:checkbox wire:model.live="trashed" :label="__('Show removed and merged')" />
        </x-slot:filters>
    </x-admin-toolbar>

    <x-admin-table :label="__('Media')" :paginator="$media" :noun="__('story|stories')" class="mt-4">
        <flux:table>
            <flux:table.columns>
                <flux:table.column sortable :sorted="$this->sortedBy('title')" :direction="$this->sortDirection()" wire:click="sortBy('title')">{{ __('Title') }}</flux:table.column>
                <flux:table.column>{{ __('Type') }}</flux:table.column>
                <flux:table.column sortable :sorted="$this->sortedBy('publication_year')" :direction="$this->sortDirection()" wire:click="sortBy('publication_year')">{{ __('Year') }}</flux:table.column>
                <flux:table.column>{{ __('Locked fields') }}</flux:table.column>
                <flux:table.column sortable :sorted="$this->sortedBy('created_at')" :direction="$this->sortDirection()" wire:click="sortBy('created_at')">{{ __('Added') }}</flux:table.column>
                <flux:table.column><span class="sr-only">{{ __('Actions') }}</span></flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @forelse ($media as $item)
                    <flux:table.row wire:key="media-{{ $item->id }}">
                        <flux:table.cell data-label="{{ __('Title') }}" class="md:max-w-72">
                            <span class="admin-truncate font-medium text-ink" title="{{ $item->title }}">{{ $item->title }}</span>
                        </flux:table.cell>
                        <flux:table.cell data-label="{{ __('Type') }}">{{ $item->mediaType->name }}</flux:table.cell>
                        <flux:table.cell data-label="{{ __('Year') }}" class="tabular-nums">{{ $item->publication_year ?? '—' }}</flux:table.cell>
                        <flux:table.cell data-label="{{ __('Locked fields') }}">{{ implode(', ', $item->locked_fields) ?: '—' }}</flux:table.cell>
                        <flux:table.cell data-label="{{ __('Added') }}">{{ $item->created_at?->toFormattedDateString() }}</flux:table.cell>
                        <flux:table.cell data-label="{{ __('Actions') }}" class="admin-actions md:text-end">
                            @if ($item->trashed())
                                <flux:badge size="sm" color="zinc">{{ $item->merged_into_id ? __('Merged') : __('Removed') }}</flux:badge>
                            @else
                                <x-cta variant="outline" icon="pencil-square" :href="route('admin.media.edit', $item)" wire:navigate :aria-label="__('Edit :title', ['title' => $item->title])">{{ __('Edit') }}</x-cta>
                            @endif
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="6"><x-admin-empty icon="book-open" :title="__('No media found')" :description="__('Try another title or type, or switch the removed and merged filter.')" /></flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </x-admin-table>
</section>
