<?php

use App\Actions\Reader\UnverifyContentSource;
use App\Actions\Reader\VerifyContentSource;
use App\Admin\Metrics\DailySeries;
use App\Enums\AccessType;
use App\Enums\ContentFormat;
use App\Enums\ContentStatus;
use App\Livewire\AdminTablePage;
use App\Models\ContentSource;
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
 * Reading files: the sources an admin may vouch for. Nothing is streamed to readers until a source is verified here, with the license text and the
 * rights holder on record. A reader's own upload (user_owned) is private: it is never listed or counted and its id answers 404 on every action.
 * The list (A4) is newest first, ten a page, by state and format, with a search over the story's title.
 */
new #[Title('Reading files')] class extends AdminTablePage {
    #[Url(as: 'show')]
    public string $show = 'all';

    #[Url]
    public string $format = '';

    #[Locked]
    public ?int $verifying = null;

    public string $license = '';

    public string $rightsHolder = '';

    public string $jurisdiction = '';

    public function boot(): void
    {
        Gate::authorize('access-admin');
    }

    protected function sortable(): array
    {
        return ['created_at', 'verified_at'];
    }

    protected function defaultSort(): string
    {
        return '-created_at';
    }

    protected function filterProperties(): array
    {
        return ['show', 'format'];
    }

    /**
     * @return array<string, string>
     */
    #[Computed]
    public function filters(): array
    {
        return ['all' => __('All'), 'unverified' => __('Unverified'), 'verified' => __('Verified'), 'failed' => __('Failed')];
    }

    /**
     * @return array<string, string>
     */
    public function formats(): array
    {
        return collect(ContentFormat::cases())->mapWithKeys(fn (ContentFormat $format) => [$format->value => $format->label()])->all();
    }

    /**
     * Newest first. The story is named (its title is all that is read), the file path and checksum never leave the database (a list only learns whether a file is stored).
     *
     * @return LengthAwarePaginator<int, ContentSource>
     */
    #[Computed]
    public function sources(): LengthAwarePaginator
    {
        $show = $this->choice($this->show, array_keys($this->filters), 'all');
        $format = $this->choice($this->format, array_keys($this->formats()), '');

        $query = $this->listed()
            ->when($show === 'unverified', fn (Builder $query) => $query->awaitingVerification())
            ->when($show === 'verified', fn (Builder $query) => $query->whereNotNull('verified_at')->whereNotNull('verified_by'))
            ->when($show === 'failed', fn (Builder $query) => $query->where('status', ContentStatus::Failed->value))
            ->when($format !== '', fn (Builder $query) => $query->where('format', $format))
            ->when($this->like(), fn (Builder $query, string $like) => $query->whereHas('media', fn (Builder $media) => $media->withTrashed()->where('title', 'ilike', $like)))
            ->select(['id', 'media_id', 'access_type', 'format', 'license', 'verified_by', 'verified_at', 'status', 'failure_reason', 'created_at'])
            ->selectRaw('(storage_path is not null) as has_file')
            ->with(['media' => fn ($query) => $query->withTrashed()->select(['id', 'title', 'deleted_at'])]);

        return $this->paginated($this->ordered($query));
    }

    /**
     * The page's figures. Awaiting counts what an admin can act on, as the Overview's work queue does: a failed import has no file to vouch
     * for, so it is counted under Failed instead.
     *
     * @return array{awaiting: int, oldest: ?string, verified: int, failed: int}
     */
    #[Computed]
    public function stats(): array
    {
        $awaiting = ContentSource::query()->awaitingVerification()->where('status', '!=', ContentStatus::Failed->value);

        return [
            'awaiting' => $awaiting->count(),
            'oldest' => $awaiting->min('created_at'),
            'verified' => $this->listed()->whereNotNull('verified_at')->whereNotNull('verified_by')->count(),
            'failed' => $this->listed()->where('status', ContentStatus::Failed->value)->count(),
        ];
    }

    /**
     * Sources an admin verified each day (P5-R8). A source verified again later counts on its latest day.
     *
     * @return array{labels: list<string>, datasets: list<array{label: string, data: list<int>}>}
     */
    #[Computed]
    public function chart(): array
    {
        return [
            'labels' => array_keys(DailySeries::days()),
            'datasets' => [['label' => __('Verified'), 'data' => array_values(DailySeries::count($this->listed()->whereNotNull('verified_by'), 'verified_at'))]],
        ];
    }

    /**
     * Opens the verify dialog with what is on record, so a license can be corrected rather than retyped.
     */
    public function edit(int $sourceId): void
    {
        Gate::authorize('access-admin');

        $source = $this->listed()->findOrFail($sourceId);

        $this->verifying = $source->id;
        $this->license = $source->license;
        $this->rightsHolder = (string) $source->rights_holder;
        $this->jurisdiction = (string) $source->jurisdiction;
        $this->resetErrorBag();

        Flux::modal('verify-content')->show();
    }

    public function save(VerifyContentSource $verify): void
    {
        Gate::authorize('access-admin');

        $source = $this->listed()->with('media:id,title')->findOrFail($this->verifying);

        $verify->handle($source, auth()->user(), $this->license, $this->rightsHolder === '' ? null : $this->rightsHolder, $this->jurisdiction);

        $this->reset('verifying', 'license', 'rightsHolder', 'jurisdiction');
        unset($this->sources, $this->stats);

        Flux::modal('verify-content')->close();
        Flux::toast(variant: 'success', text: __(':title is verified.', ['title' => $source->media?->title]));
    }

    public function unverify(int $sourceId, UnverifyContentSource $unverify): void
    {
        Gate::authorize('access-admin');

        $source = $this->listed()->with('media:id,title')->findOrFail($sourceId);

        $unverify->handle($source);

        unset($this->sources, $this->stats);

        Flux::toast(variant: 'success', text: __(':title is no longer offered to readers.', ['title' => $source->media?->title]));
    }

    /**
     * What this page may list and change: every source except a reader's own upload.
     *
     * @return Builder<ContentSource>
     */
    private function listed(): Builder
    {
        return ContentSource::query()->where('access_type', '!=', AccessType::UserOwned->value);
    }
}; ?>

@php
    $stats = $this->stats;
    $shown = $this->choice($show, array_keys($this->filters), 'all');
    $sources = $this->sources;
@endphp

<section class="py-8">
    <x-admin-header :title="__('Reading files')" :description="__('Books Bookflix may let readers open. A source is shown to readers only after you verify it, with its license and rights holder on record. Readers\' own uploads are private and not listed.')" />

    <x-admin.figures>
        <x-slot:stats>
            <x-admin.stat-card :title="__('Awaiting verification')" :value="$stats['awaiting']" :subtext="$stats['oldest'] ? __('oldest waiting :age', ['age' => Carbon::parse($stats['oldest'])->diffForHumans(syntax: Carbon::DIFF_ABSOLUTE)]) : __('nothing waiting')" />
            <x-admin.stat-card :title="__('Verified')" :value="$stats['verified']" :subtext="__('open to readers')" />
            <x-admin.stat-card :title="__('Failed')" :value="$stats['failed']" :subtext="__('imports that did not finish')" :tone="$stats['failed'] > 0 ? 'error' : 'default'" />
        </x-slot:stats>
        <x-slot:chart>
            <x-admin.chart-card :title="__('Verified each day')" type="bar" :description="__('Reading files an admin verified each day, the last 30 days.')" :labels="$this->chart['labels']" :datasets="$this->chart['datasets']" />
        </x-slot:chart>
    </x-admin.figures>

    <x-admin-toolbar search="search" :placeholder="__('Search story titles')" class="mt-6">
        <nav aria-label="{{ __('Show') }}" class="flex flex-wrap gap-2">
            @foreach ($this->filters as $value => $label)
                <x-chip wire:key="show-{{ $value }}" :href="route('admin.content', ['show' => $value])" wire:click.prevent="$set('show', '{{ $value }}')" :active="$shown === $value" class="min-h-11 px-4">{{ $label }}</x-chip>
            @endforeach
        </nav>

        <x-slot:filters>
            <div class="w-full sm:w-48">
                <flux:select wire:model.live="format" :aria-label="__('Format')" data-test="format-filter">
                    <flux:select.option value="">{{ __('Every format') }}</flux:select.option>
                    @foreach ($this->formats() as $value => $label)
                        <flux:select.option value="{{ $value }}" wire:key="format-{{ $value }}">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
        </x-slot:filters>
    </x-admin-toolbar>

    <x-admin-table :label="__('Reading files')" :paginator="$sources" :noun="__('reading file|reading files')" class="mt-4">
        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('Story') }}</flux:table.column>
                <flux:table.column>{{ __('Access') }}</flux:table.column>
                <flux:table.column>{{ __('Format') }}</flux:table.column>
                <flux:table.column sortable :sorted="$this->sortedBy('verified_at')" :direction="$this->sortDirection()" wire:click="sortBy('verified_at')">{{ __('Status') }}</flux:table.column>
                <flux:table.column>{{ __('License') }}</flux:table.column>
                <flux:table.column sortable :sorted="$this->sortedBy('created_at')" :direction="$this->sortDirection()" wire:click="sortBy('created_at')">{{ __('Added') }}</flux:table.column>
                <flux:table.column><span class="sr-only">{{ __('Actions') }}</span></flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @forelse ($sources as $source)
                    @php($title = $source->media?->title ?? __('Removed story'))
                    <flux:table.row wire:key="source-{{ $source->id }}">
                        <flux:table.cell data-label="{{ __('Story') }}" class="md:max-w-72">
                            @if ($source->media && ! $source->media->trashed())
                                <a href="{{ route('admin.media.edit', $source->media) }}" wire:navigate class="focus-ring admin-truncate rounded-control text-body text-ink underline-offset-4 hover:underline" title="{{ $title }}">{{ $title }}</a>
                            @else
                                <span class="admin-truncate text-body text-ink-subtle" title="{{ $title }}">{{ $title }}</span>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell data-label="{{ __('Access') }}">{{ $source->access_type->label() }}</flux:table.cell>
                        <flux:table.cell data-label="{{ __('Format') }}">{{ $source->format->label() }}</flux:table.cell>
                        <flux:table.cell data-label="{{ __('Status') }}">
                            <div>
                                @if ($source->isVerified())
                                    <span class="inline-flex items-center gap-1.5 text-body text-ink"><flux:icon name="check-circle" variant="outline" class="size-5" />{{ __('Verified') }}</span>
                                @else
                                    <span class="inline-flex items-center gap-1.5 text-body text-ink-subtle"><flux:icon name="clock" variant="outline" class="size-5" />{{ __('Unverified') }}</span>
                                @endif
                                @if ($source->status === ContentStatus::Failed)
                                    <span class="block text-meta text-ink-subtle">{{ $source->failure_reason ? __('Failed: :reason', ['reason' => $source->failure_reason]) : __('Failed') }}</span>
                                @elseif ($source->status === ContentStatus::Pending && $source->access_type !== AccessType::ExternalLink)
                                    <span class="block text-meta text-ink-subtle">{{ __('File pending') }}</span>
                                @endif
                            </div>
                        </flux:table.cell>
                        <flux:table.cell data-label="{{ __('License') }}" class="md:max-w-64">
                            <span class="line-clamp-2 text-meta text-ink-subtle wrap-anywhere">{{ $source->license }}</span>
                        </flux:table.cell>
                        <flux:table.cell data-label="{{ __('Added') }}">{{ $source->created_at?->toFormattedDateString() }}</flux:table.cell>
                        <flux:table.cell data-label="{{ __('Actions') }}" class="admin-actions">
                            <div class="flex items-center gap-2 md:justify-end">
                                <x-cta variant="secondary" icon="shield-check" wire:click="edit({{ $source->id }})" aria-label="{{ __('Verify :title', ['title' => $title]) }}" data-test="verify-{{ $source->id }}">{{ $source->isVerified() ? __('Edit') : __('Verify') }}</x-cta>
                                @if ($source->isVerified() || $source->has_file)
                                    <flux:dropdown position="bottom" align="end">
                                        <x-cta variant="outline" icon="ellipsis-horizontal" aria-label="{{ __('More actions for :title', ['title' => $title]) }}" />
                                        <flux:menu class="shadow-overlay!">
                                            @if ($source->has_file)
                                                <flux:menu.item :href="\App\Reader\ContentUrl::preview(auth()->user(), $source)" target="_blank" icon="arrow-top-right-on-square" class="min-h-11! pe-4!" data-test="preview-{{ $source->id }}">{{ __('Preview file') }}</flux:menu.item>
                                            @endif
                                            @if ($source->isVerified())
                                                <flux:menu.item wire:click="unverify({{ $source->id }})" icon="x-circle" class="min-h-11! pe-4!" data-test="unverify-{{ $source->id }}">{{ __('Unverify') }}</flux:menu.item>
                                            @endif
                                        </flux:menu>
                                    </flux:dropdown>
                                @endif
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="7">
                            @if ($shown === 'all' && trim($search) === '' && $format === '')
                                <x-admin-empty icon="document-check" :title="__('No reading files yet')" :description="__('Public-domain imports and licensed files appear here, ready to be verified.')" />
                            @else
                                <x-admin-empty icon="document-check" :title="__('Nothing here')" :description="__('No reading file matches this filter.')" />
                            @endif
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </x-admin-table>

    <flux:modal name="verify-content" class="w-full max-w-lg text-ink shadow-overlay!">
        <form wire:submit="save" class="space-y-6">
            <div>
                <flux:heading size="lg">{{ __('Verify this source') }}</flux:heading>
                <flux:text class="mt-2">{{ __('Readers can open it once you save. Record why Bookflix may offer it, and who holds the rights.') }}</flux:text>
            </div>

            <flux:textarea wire:model="license" :label="__('License')" rows="4" maxlength="2000" required />
            <flux:input wire:model="rightsHolder" :label="__('Rights holder (optional)')" maxlength="255" autocomplete="off" />
            {{-- TODO(owner): fill jurisdiction on existing Standard Ebooks and Gutenberg rows --}}
            <flux:input wire:model="jurisdiction" :label="__('Jurisdiction')" :description:trailing="__('Where this file is in the public domain or licensed, for example the United States. Leave blank if unknown.')" maxlength="120" autocomplete="off" />

            <div class="flex flex-wrap justify-end gap-3">
                <flux:modal.close>
                    <x-cta variant="outline" type="button">{{ __('Cancel') }}</x-cta>
                </flux:modal.close>
                <x-cta variant="primary" type="submit" icon="check" wire:loading.attr="disabled" wire:target="save">{{ __('Save') }}</x-cta>
            </div>
        </form>
    </flux:modal>
</section>
