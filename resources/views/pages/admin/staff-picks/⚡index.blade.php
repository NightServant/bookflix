<?php

use App\Actions\Library\SaveStaffPick;
use App\Livewire\Concerns\AdminTable;
use App\Models\Collection;
use App\Models\Media;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/*
 * Staff picks (P10-R3): the collections admins make. Switched on, each shows to every reader as a themed row on Discover and Home (see
 * EditorialCollections); switched off, it stays here as a draft. Readers' collections are private and never listed. The editor (a flyout) sets the
 * name, description, the switch and the stories in order; only stories every reader may see can be added (see SaveStaffPick). The list (A4) is the
 * shared admin table: a search over the name (`q`), the switch's state, ten a page; the editor's own story search is `storySearch`, apart from it.
 */
new #[Title('Staff picks')] class extends Component {
    use AdminTable;

    private const RESULTS = 6;

    #[Url]
    public string $show = '';

    public bool $editing = false;

    #[Locked]
    public ?int $editingId = null;

    public string $name = '';

    public string $description = '';

    public bool $shown = false;

    /** @var list<int> */
    #[Locked]
    public array $storyIds = [];

    /** The editor's search for stories to add. */
    public string $storySearch = '';

    public function boot(): void
    {
        Gate::authorize('access-admin');
    }

    protected function sortable(): array
    {
        return ['name', 'updated_at'];
    }

    protected function defaultSort(): string
    {
        return '-updated_at';
    }

    protected function filterProperties(): array
    {
        return ['show'];
    }

    /**
     * The most recently changed first. Only the columns the table shows are read; the maker is named, never their email.
     *
     * @return LengthAwarePaginator<int, Collection>
     */
    #[Computed]
    public function collections(): LengthAwarePaginator
    {
        $show = $this->choice($this->show, ['shown', 'off'], '');

        $query = $this->picks()
            ->when($show === 'shown', fn (Builder $query) => $query->where('is_editorial', true))
            ->when($show === 'off', fn (Builder $query) => $query->where('is_editorial', false))
            ->when($this->like(), fn (Builder $query, string $like) => $query->where('name', 'ilike', $like))
            ->select(['id', 'user_id', 'name', 'description', 'is_editorial', 'updated_at'])
            ->with('user:id,name')
            ->withCount('items');

        return $this->paginated($this->ordered($query));
    }

    /**
     * The ten picks with the most stories, for the chart.
     *
     * @return array{labels: list<string>, datasets: list<array{label: string, data: list<int>}>}
     */
    #[Computed]
    public function chart(): array
    {
        $picks = $this->picks()->select(['id', 'name'])->withCount('items')->orderByDesc('items_count')->orderBy('name')->limit(10)->get();

        return [
            'labels' => $picks->pluck('name')->all(),
            'datasets' => [['label' => __('Stories'), 'data' => $picks->pluck('items_count')->map(fn ($count): int => (int) $count)->all()]],
        ];
    }

    /**
     * @return array{all: int, shown: int}
     */
    #[Computed]
    public function counts(): array
    {
        $row = $this->picks()->toBase()->selectRaw('count(*) as total, count(*) filter (where is_editorial) as shown')->first();

        return ['all' => (int) $row->total, 'shown' => (int) $row->shown];
    }

    /**
     * The editor's stories, in order, as every reader would see them.
     *
     * @return list<Media>
     */
    #[Computed]
    public function stories(): array
    {
        $found = Media::query()->unmerged()->visibleTo(null)->whereIn('id', $this->storyIds)->get()->keyBy('id');

        return array_values(array_filter(array_map(fn (int $id): ?Media => $found->get($id), $this->storyIds)));
    }

    /**
     * Stories to add: by title or by a creator's name, only those every reader may see, never one already on the list.
     *
     * @return EloquentCollection<int, Media>
     */
    #[Computed]
    public function results(): EloquentCollection
    {
        $term = trim($this->storySearch);

        if (mb_strlen($term) < 2) {
            return new EloquentCollection;
        }

        $like = '%'.addcslashes($term, '%_\\').'%';

        return Media::query()->unmerged()->visibleTo(null)
            ->where(fn (Builder $query) => $query->where('title', 'ilike', $like)->orWhereHas('creators', fn (Builder $creator) => $creator->where('name', 'ilike', $like)))
            ->whereNotIn('id', $this->storyIds)
            ->with('creators:id,name')
            ->orderBy('title')->orderBy('id')
            ->limit(self::RESULTS)
            ->get();
    }

    public function toggle(int $collectionId): void
    {
        Gate::authorize('access-admin');

        $pick = $this->picks()->findOrFail($collectionId);
        $shown = ! $pick->is_editorial;

        // The "Updated" date stays the list's: showing a pick is not an edit of it.
        $pick->timestamps = false;
        $pick->forceFill(['is_editorial' => $shown])->save();

        unset($this->collections, $this->counts);

        Flux::toast(variant: 'success', text: $shown
            ? __(':name now shows to readers.', ['name' => $pick->name])
            : __(':name no longer shows to readers.', ['name' => $pick->name]));
    }

    public function create(): void
    {
        $this->resetEditor();
        $this->editing = true;
        Flux::modal('staff-pick-editor')->show();
    }

    public function edit(int $collectionId): void
    {
        $pick = $this->picks()->findOrFail($collectionId);

        $this->resetEditor();
        $this->editing = true;
        $this->editingId = $pick->id;
        $this->name = $pick->name;
        $this->description = (string) $pick->description;
        $this->shown = $pick->is_editorial;
        $this->storyIds = $pick->items()
            ->whereHas('media', fn (Builder $media) => $media->unmerged()->visibleTo(null))
            ->orderBy('position')->orderBy('id')
            ->pluck('media_id')->map(fn ($id): int => (int) $id)->all();

        Flux::modal('staff-pick-editor')->show();
    }

    public function addStory(int $mediaId): void
    {
        $media = Media::query()->unmerged()->visibleTo(null)->findOrFail($mediaId);

        $limit = (int) config('bookflix.collections.max_items');

        if (count($this->storyIds) >= $limit) {
            $this->addError('stories', trans_choice('A collection holds at most :count story.|A collection holds at most :count stories.', $limit));

            return;
        }

        if (! in_array($media->id, $this->storyIds, true)) {
            $this->storyIds[] = $media->id;
        }

        $this->storySearch = '';
    }

    public function removeStory(int $mediaId): void
    {
        $this->storyIds = array_values(array_filter($this->storyIds, fn (int $id): bool => $id !== $mediaId));
    }

    /**
     * Move the story at `index` one place up (-1) or down (+1).
     */
    public function moveStory(int $index, int $delta): void
    {
        $target = $index + ($delta < 0 ? -1 : 1);

        if (! isset($this->storyIds[$index], $this->storyIds[$target])) {
            return;
        }

        [$this->storyIds[$index], $this->storyIds[$target]] = [$this->storyIds[$target], $this->storyIds[$index]];
    }

    public function save(): void
    {
        $pick = $this->editingId === null ? null : $this->picks()->findOrFail($this->editingId);
        $created = $pick === null;

        $pick = app(SaveStaffPick::class)->handle(auth()->user(), $pick, $this->name, $this->description, $this->shown, $this->storyIds);

        $this->closeEditor();
        Flux::toast(variant: 'success', text: $created ? __(':name is saved.', ['name' => $pick->name]) : __(':name is updated.', ['name' => $pick->name]));
    }

    public function delete(): void
    {
        Gate::authorize('access-admin');

        $pick = $this->picks()->findOrFail((int) $this->editingId);
        $pick->delete();

        $this->closeEditor();
        Flux::toast(text: __(':name is deleted. Its stories are not.', ['name' => $pick->name]));
    }

    public function cancel(): void
    {
        $this->closeEditor();
    }

    private function closeEditor(): void
    {
        $this->resetEditor();
        Flux::modal('staff-pick-editor')->close();
        unset($this->collections, $this->counts, $this->chart);
    }

    private function resetEditor(): void
    {
        $this->reset('editing', 'editingId', 'name', 'description', 'shown', 'storyIds', 'storySearch');
        $this->resetValidation();
    }

    /**
     * Every staff pick, shown or not: the collections admins own (an admin has no reader side, so no collection of theirs is private).
     *
     * @return Builder<Collection>
     */
    private function picks(): Builder
    {
        // Also any collection still shown to readers, so a pick whose maker is no longer an admin can still be switched off or edited.
        return Collection::query()->where(fn (Builder $query) => $query
            ->where('is_editorial', true)
            ->orWhereHas('user', fn (Builder $user) => $user->where('is_admin', true)));
    }
}; ?>

@php
    $counts = $this->counts;
    $collections = $this->collections;
    $shownFilter = $this->choice($show, ['shown', 'off'], '');
@endphp

<section class="py-8">
    <x-admin-header :title="__('Staff picks')" :description="__('Collections the Bookflix editors make. Switched on, each one shows to every reader as a themed row on Discover and Home. Readers’ own collections are private and never listed here.')">
        <x-slot:actions>
            <x-cta variant="primary" icon="plus" wire:click="create">{{ __('New staff pick') }}</x-cta>
        </x-slot:actions>
    </x-admin-header>

    <x-admin.figures>
        <x-slot:stats>
            <x-admin.stat-card :title="__('Staff picks')" :value="$counts['all']" />
            <x-admin.stat-card :title="__('Shown to readers')" :value="$counts['shown']" :subtext="__('rows on Discover and Home')" />
            <x-admin.stat-card :title="__('Off')" :value="$counts['all'] - $counts['shown']" :subtext="__('drafts only admins see')" />
        </x-slot:stats>
        <x-slot:chart>
            <x-admin.chart-card :title="__('Stories per pick')" type="bar" :description="__('The ten staff picks with the most stories.')" :labels="$this->chart['labels']" :datasets="$this->chart['datasets']" />
        </x-slot:chart>
    </x-admin.figures>

    <x-admin-toolbar search="search" :placeholder="__('Search staff picks')" class="mt-6">
        <nav aria-label="{{ __('Show') }}" class="flex flex-wrap gap-2">
            @foreach (['' => __('All'), 'shown' => __('Shown to readers'), 'off' => __('Off')] as $value => $label)
                <x-chip wire:key="show-{{ $value ?: 'all' }}" :href="route('admin.staff-picks', array_filter(['show' => $value]))" wire:click.prevent="$set('show', '{{ $value }}')" :active="$shownFilter === $value" class="min-h-11 px-4">{{ $label }}</x-chip>
            @endforeach
        </nav>
    </x-admin-toolbar>

    <x-admin-table :label="__('Staff picks')" :paginator="$collections" :noun="__('staff pick|staff picks')" class="mt-4">
        <flux:table>
            <flux:table.columns>
                <flux:table.column sortable :sorted="$this->sortedBy('name')" :direction="$this->sortDirection()" wire:click="sortBy('name')">{{ __('Collection') }}</flux:table.column>
                <flux:table.column>{{ __('Made by') }}</flux:table.column>
                <flux:table.column>{{ __('Stories') }}</flux:table.column>
                <flux:table.column sortable :sorted="$this->sortedBy('updated_at')" :direction="$this->sortDirection()" wire:click="sortBy('updated_at')">{{ __('Updated') }}</flux:table.column>
                <flux:table.column align="end">{{ __('Shown to readers') }}</flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @forelse ($collections as $collection)
                    <flux:table.row wire:key="collection-{{ $collection->id }}">
                        <flux:table.cell data-label="{{ __('Collection') }}" class="md:max-w-96">
                            <button type="button" wire:click="edit({{ $collection->id }})" class="focus-ring block min-h-11 w-full min-w-0 cursor-pointer rounded-control text-start">
                                <span class="admin-truncate text-body text-ink hover:underline" title="{{ $collection->name }}">{{ $collection->name }}</span>
                                @if ($collection->description)
                                    <span class="admin-truncate text-meta text-ink-subtle">{{ $collection->description }}</span>
                                @endif
                                <span class="sr-only">{{ __('Edit') }}</span>
                            </button>
                        </flux:table.cell>
                        <flux:table.cell data-label="{{ __('Made by') }}">{{ $collection->user?->name }}</flux:table.cell>
                        <flux:table.cell data-label="{{ __('Stories') }}" class="tabular-nums">{{ Number::format($collection->items_count) }}</flux:table.cell>
                        <flux:table.cell data-label="{{ __('Updated') }}">{{ $collection->updated_at?->diffForHumans() }}</flux:table.cell>
                        <flux:table.cell data-label="{{ __('Shown to readers') }}" class="admin-actions">
                            <div class="flex items-center gap-3 md:justify-end">
                                <button
                                    type="button"
                                    role="switch"
                                    aria-checked="{{ $collection->is_editorial ? 'true' : 'false' }}"
                                    aria-label="{{ __('Shown to readers: :name', ['name' => $collection->name]) }}"
                                    wire:click="toggle({{ $collection->id }})"
                                    wire:loading.attr="disabled"
                                    wire:target="toggle({{ $collection->id }})"
                                    data-test="staff-pick-{{ $collection->id }}"
                                    class="focus-ring inline-flex min-h-11 min-w-11 cursor-pointer items-center justify-center rounded-control disabled:opacity-50"
                                >
                                    <span @class(['flex h-6 w-11 items-center rounded-full p-0.75 transition-colors', 'justify-end bg-accent-electric' => $collection->is_editorial, 'justify-start bg-surface-input' => ! $collection->is_editorial])>
                                        <span @class(['size-4.5 rounded-full', 'bg-ink' => $collection->is_editorial, 'bg-ink-subtle' => ! $collection->is_editorial])></span>
                                    </span>
                                </button>
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="5">
                            @if ($counts['all'] === 0)
                                <x-admin-empty icon="star" :title="__('No staff picks yet')" :description="__('Make one with New staff pick: name it, add stories, and switch it on when it is ready.')" />
                            @else
                                <x-admin-empty icon="star" :title="__('No staff picks match')" :description="__('Try another name, or show every pick.')" />
                            @endif
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </x-admin-table>

    {{-- The editor: a flyout (a native modal <dialog>: focus moves in, Escape closes, focus goes back to what opened it). --}}
    <flux:modal name="staff-pick-editor" variant="flyout" :closable="false" class="w-full max-w-lg text-ink shadow-overlay!" x-on:close="$wire.editing && $wire.cancel()">
        <form wire:submit="save" class="flex min-h-full flex-col gap-5">
            <div class="flex items-start justify-between gap-4">
                <flux:heading size="xl" level="2" tabindex="-1" autofocus class="outline-none">{{ $editingId ? __('Edit staff pick') : __('New staff pick') }}</flux:heading>
                <flux:modal.close>
                    <x-cta variant="secondary" type="button" icon="x-mark" :aria-label="__('Close')" class="-me-2 -mt-2 bg-transparent! hover:bg-surface-card!" />
                </flux:modal.close>
            </div>

            <flux:input wire:model="name" :label="__('Name')" maxlength="100" required />
            <flux:textarea wire:model="description" :label="__('Description')" rows="3" maxlength="500" />

            <label class="flex min-h-11 cursor-pointer items-center gap-3">
                <button type="button" role="switch" aria-checked="{{ $shown ? 'true' : 'false' }}" wire:click="$toggle('shown')" aria-labelledby="pick-shown-label" aria-describedby="pick-shown-help" class="focus-ring inline-flex min-h-11 min-w-11 cursor-pointer items-center justify-center rounded-control">
                    <span @class(['flex h-6 w-11 items-center rounded-full p-0.75 transition-colors', 'justify-end bg-accent-electric' => $shown, 'justify-start bg-surface-input' => ! $shown])>
                        <span @class(['size-4.5 rounded-full', 'bg-ink' => $shown, 'bg-ink-subtle' => ! $shown])></span>
                    </span>
                </button>
                <span>
                    <span id="pick-shown-label" class="block text-body text-ink">{{ __('Show to readers') }}</span>
                    <span id="pick-shown-help" class="block text-legal text-ink-subtle">{{ __('As a row on Discover and Home') }}</span>
                </span>
            </label>

            <div>
                <h3 class="text-meta font-medium text-ink">{{ __('Stories') }} · <span class="tabular-nums">{{ count($storyIds) }}</span></h3>

                <div class="relative mt-2">
                    {{-- Escape in a filled search clears it (and its results) instead of closing the editor and losing the draft; empty, it closes as usual. --}}
                    <flux:input type="search" icon="magnifying-glass" wire:model.live.debounce.300ms="storySearch" :placeholder="__('Add a story by title or author')" :aria-label="__('Add a story by title or author')" autocomplete="off"
                        x-on:keydown.escape="if ($el.value !== '') { $event.preventDefault(); $event.stopPropagation(); $el.value = ''; $wire.set('storySearch', '') }" />

                    @if ($this->results->isNotEmpty())
                        <ul class="mt-1 rounded-card border border-hairline bg-surface-deep p-1" aria-label="{{ __('Stories found') }}">
                            @foreach ($this->results as $result)
                                <li wire:key="result-{{ $result->id }}">
                                    <button type="button" wire:click="addStory({{ $result->id }})" class="focus-ring flex min-h-11 w-full cursor-pointer items-center gap-3 rounded-control px-2 py-1.5 text-start hover:bg-surface-card">
                                        <flux:icon name="plus" variant="micro" class="size-4 shrink-0 text-ink-subtle" />
                                        <span class="min-w-0">
                                            <span class="block truncate text-meta text-ink">{{ $result->title }}</span>
                                            @if ($result->creators->isNotEmpty())
                                                <span class="block truncate text-legal text-ink-subtle">{{ $result->creators->pluck('name')->unique()->take(2)->implode(', ') }}</span>
                                            @endif
                                        </span>
                                    </button>
                                </li>
                            @endforeach
                        </ul>
                    @elseif (mb_strlen(trim($storySearch)) >= 2)
                        <p class="mt-2 text-meta text-ink-subtle" role="status">{{ __('No story every reader may see matches that.') }}</p>
                    @endif
                </div>

                @error('stories')<p class="mt-2 text-meta text-red-400">{{ $message }}</p>@enderror

                @if ($this->stories !== [])
                    <ol class="mt-3 divide-y divide-hairline">
                        @foreach ($this->stories as $index => $story)
                            <li wire:key="story-{{ $story->id }}" class="flex items-center gap-3 py-2">
                                <span class="w-5 text-end text-legal tabular-nums text-ink-subtle">{{ $index + 1 }}</span>
                                <span class="block aspect-[2/3] w-8 shrink-0 overflow-hidden rounded-control bg-surface-card">
                                    @if ($story->cover_url)
                                        <img src="{{ $story->cover_url }}" alt="" width="32" height="48" loading="lazy" class="size-full object-cover">
                                    @else
                                        <x-cover-fallback :title="$story->title" compact />
                                    @endif
                                </span>
                                <span class="min-w-0 flex-1 truncate text-meta text-ink">{{ $story->title }}</span>
                                <span class="flex shrink-0">
                                    <x-cta variant="secondary" icon="arrow-up" wire:click="moveStory({{ $index }}, -1)" :disabled="$index === 0" :aria-label="__('Move :title up', ['title' => $story->title])" class="bg-transparent! hover:bg-surface-card!" />
                                    <x-cta variant="secondary" icon="arrow-down" wire:click="moveStory({{ $index }}, 1)" :disabled="$loop->last" :aria-label="__('Move :title down', ['title' => $story->title])" class="bg-transparent! hover:bg-surface-card!" />
                                    <x-cta variant="secondary" icon="trash" wire:click="removeStory({{ $story->id }})" :aria-label="__('Remove :title', ['title' => $story->title])" class="bg-transparent! hover:bg-surface-card!" />
                                </span>
                            </li>
                        @endforeach
                    </ol>
                    <p class="mt-2 text-legal text-ink-subtle">{{ __('Use the arrows to change the order.') }}</p>
                @else
                    <p class="mt-3 text-meta text-ink-subtle">{{ __('No stories yet. Find one above to add it.') }}</p>
                @endif
            </div>

            <div class="mt-auto flex flex-wrap items-center justify-between gap-3 border-t border-hairline pt-5">
                @if ($editingId)
                    <x-cta variant="danger" icon="trash" type="button" x-on:click="$flux.modal('delete-staff-pick').show()" data-test="delete-staff-pick-button">{{ __('Delete') }}</x-cta>
                @else
                    <span></span>
                @endif
                <div class="flex gap-3">
                    <x-cta variant="outline" type="button" wire:click="cancel">{{ __('Cancel') }}</x-cta>
                    <x-cta variant="primary" type="submit">{{ __('Save') }}</x-cta>
                </div>
            </div>
        </form>
    </flux:modal>

    {{-- Beside the flyout, not in it, so the question opens over the editor and closing it leaves the editor as it was. --}}
    @if ($editingId)
        <x-confirm-dialog
            name="delete-staff-pick"
            :title="__('Delete :name?', ['name' => $name])"
            :body="__('The staff pick and its list are deleted, and readers stop seeing its row. Its stories are not deleted.')"
            :confirm="__('Delete staff pick')"
            action="delete"
        />
    @endif
</section>
