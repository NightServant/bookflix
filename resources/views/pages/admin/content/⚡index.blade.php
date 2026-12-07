<?php

use App\Actions\Reader\UnverifyContentSource;
use App\Actions\Reader\VerifyContentSource;
use App\Admin\Metrics\DailySeries;
use App\Enums\AccessType;
use App\Enums\ContentFormat;
use App\Enums\ContentStatus;
use App\Harvest\HarvestApi;
use App\Harvest\HarvestRequestRefused;
use App\Harvest\HarvestUnreachable;
use App\Harvest\ReadyItem;
use App\Livewire\AdminTablePage;
use App\Models\ContentSource;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;

/*
 * Reading files: the sources an admin may vouch for. Nothing is streamed to readers until a source is verified here, with the license text and the
 * rights holder on record. A reader's own upload (user_owned) is private: it is never listed or counted and its id answers 404 on every action.
 * The list (A4) is newest first, ten a page, by state and format, with a search over the story's title.
 *
 * Above it, while the harvester is on, what the harvester has waiting (Task 8.8): ready files that Verify adds to the catalogue as verified
 * reading files, and items whose licence the gate left to an admin. Everything goes through HarvestApi, by record id passed to the action
 * (never kept in a public property), and a harvest database that cannot be reached is said in a line, never a broken page.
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
     * What the harvester has waiting, or null when it cannot be reached (the rest of the page still works). Read only while the harvester is on.
     *
     * @return array{ready: list<ReadyItem>, review: list<ReadyItem>}|null
     */
    #[Computed]
    public function harvest(): ?array
    {
        try {
            return app(HarvestApi::class)->ready();
        } catch (PDOException|HttpClientException|HarvestUnreachable $exception) {
            Log::warning('The Reading files screen could not reach the harvester.', ['error' => $exception->getMessage()]);

            return null;
        }
    }

    /**
     * Verify a ready harvested file: the promotion job copies it into the catalogue as a reading file verified by this admin.
     */
    public function verifyHarvested(int $recordId): void
    {
        Gate::authorize('access-admin');

        $this->harvestStep(fn (HarvestApi $api) => $api->promote($recordId, (int) auth()->id()), __('The file is being added to the catalogue. It appears below as a verified reading file once it is copied.'));
    }

    /**
     * Allow a reviewed item: its file is downloaded and checked like any other before it is listed as ready.
     */
    public function allowDownload(int $recordId): void
    {
        Gate::authorize('access-admin');

        $this->harvestStep(fn (HarvestApi $api) => $api->decide($recordId, 'approved', (int) auth()->id()), __('The download is queued. The file is checked before it is listed as ready.'));
    }

    /**
     * Reject a reviewed item: it is never downloaded.
     */
    public function rejectHarvested(int $recordId): void
    {
        Gate::authorize('access-admin');

        $this->harvestStep(fn (HarvestApi $api) => $api->decide($recordId, 'rejected', (int) auth()->id()), __('Rejected. It will not be downloaded.'));
    }

    /**
     * @param  Closure(HarvestApi): void  $step
     */
    private function harvestStep(Closure $step, string $done): void
    {
        // The section is shown only while the harvester is on; a crafted call while it is off changes nothing.
        abort_unless(config()->boolean('bookflix.harvest.enabled'), 404);

        try {
            $step(app(HarvestApi::class));
        } catch (HarvestRequestRefused $refusal) {
            unset($this->harvest);
            Flux::toast(variant: 'danger', text: $refusal->getMessage());

            return;
        } catch (PDOException|HttpClientException|HarvestUnreachable) {
            Flux::toast(variant: 'danger', text: __('The harvest database could not be reached.'));

            return;
        }

        unset($this->harvest);
        Flux::toast(variant: 'success', text: $done);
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

    @if (config('bookflix.harvest.enabled'))
        @php
            $harvest = $this->harvest;
            $waiting = $harvest === null ? [] : [...array_map(fn ($item) => [$item, 'ready'], $harvest['ready']), ...array_map(fn ($item) => [$item, 'review'], $harvest['review'])];
        @endphp
        <section data-section="harvest-ready" aria-labelledby="harvest-heading" class="mt-8">
            <flux:heading level="2" size="lg" id="harvest-heading">{{ __('Harvested files') }}</flux:heading>
            <flux:text class="mt-1 max-w-3xl">{{ __('Files the harvester fetched from approved sources. Verify adds a ready file to the catalogue as a verified reading file. An item under licence review is downloaded only if you allow it.') }}</flux:text>

            @if ($harvest === null)
                <x-admin-empty icon="exclamation-triangle" :title="__('The harvest database could not be reached.')" :description="__('The reading files below are not affected. Try again in a few minutes.')" />
            @else
                <x-admin-table :label="__('Harvested files')" class="mt-4">
                    <flux:table>
                        <flux:table.columns>
                            <flux:table.column>{{ __('Story') }}</flux:table.column>
                            <flux:table.column>{{ __('Source') }}</flux:table.column>
                            <flux:table.column>{{ __('File') }}</flux:table.column>
                            <flux:table.column>{{ __('Licence') }}</flux:table.column>
                            <flux:table.column>{{ __('Jurisdiction') }}</flux:table.column>
                            <flux:table.column><span class="sr-only">{{ __('Actions') }}</span></flux:table.column>
                        </flux:table.columns>

                        <flux:table.rows>
                            @forelse ($waiting as [$item, $stage])
                                @php($label = $item->title !== '' ? $item->title : __('Untitled'))
                                <flux:table.row wire:key="harvest-{{ $item->recordId }}" data-test="harvest-{{ $item->recordId }}">
                                    <flux:table.cell data-label="{{ __('Story') }}" class="md:max-w-72">
                                        <span class="admin-truncate text-body text-ink" title="{{ $label }}">{{ $label }}</span>
                                        @if ($item->creators !== [])
                                            <span class="block text-meta text-ink-subtle">{{ implode(', ', $item->creators) }}</span>
                                        @endif
                                    </flux:table.cell>
                                    <flux:table.cell data-label="{{ __('Source') }}">{{ $item->source }}</flux:table.cell>
                                    <flux:table.cell data-label="{{ __('File') }}">
                                        @if ($stage === 'ready')
                                            <div class="flex flex-wrap items-center gap-2">
                                                <span>{{ ContentFormat::tryFrom((string) $item->format)?->label() ?? __('Unknown') }}</span>
                                                @if ($item->bytes !== null)
                                                    <span class="text-meta text-ink-subtle tabular-nums">{{ \Illuminate\Support\Number::fileSize($item->bytes, precision: 1) }}</span>
                                                @endif
                                                @if ($item->scanStatus === 'clean')
                                                    <flux:badge size="sm" color="green">{{ __('Scanned clean') }}</flux:badge>
                                                @else
                                                    <flux:badge size="sm" color="zinc" title="{{ __('No malware scanner has looked at this file.') }}">{{ __('Not scanned') }}</flux:badge>
                                                @endif
                                            </div>
                                        @else
                                            <flux:badge size="sm" color="amber">{{ __('Licence to review') }}</flux:badge>
                                        @endif
                                    </flux:table.cell>
                                    <flux:table.cell data-label="{{ __('Licence') }}" class="md:max-w-80">
                                        <span class="line-clamp-3 text-meta text-ink-subtle wrap-anywhere">{{ $item->rightsStatement ?? $item->license ?? __('No statement') }}</span>
                                        @if ($item->evidenceUrl !== null && str_starts_with(strtolower($item->evidenceUrl), 'https://'))
                                            <a href="{{ $item->evidenceUrl }}" target="_blank" rel="noopener noreferrer" class="focus-ring rounded-control text-meta text-ink underline underline-offset-4">{{ __('Evidence') }}<span class="sr-only"> {{ __('for :title (opens in a new tab)', ['title' => $label]) }}</span></a>
                                        @endif
                                    </flux:table.cell>
                                    <flux:table.cell data-label="{{ __('Jurisdiction') }}">{{ $item->jurisdiction ?? __('Unknown') }}</flux:table.cell>
                                    <flux:table.cell data-label="{{ __('Actions') }}" class="admin-actions">
                                        <div class="flex flex-wrap items-center gap-2 md:justify-end">
                                            @if ($stage === 'ready')
                                                <x-cta variant="secondary" icon="shield-check" wire:click="verifyHarvested({{ $item->recordId }})" wire:loading.attr="disabled" aria-label="{{ __('Verify :title', ['title' => $label]) }}" data-test="verify-harvest-{{ $item->recordId }}">{{ __('Verify') }}</x-cta>
                                            @else
                                                <x-cta variant="secondary" icon="arrow-down-tray" wire:click="allowDownload({{ $item->recordId }})" wire:loading.attr="disabled" aria-label="{{ __('Allow the download of :title', ['title' => $label]) }}" data-test="allow-harvest-{{ $item->recordId }}">{{ __('Allow download') }}</x-cta>
                                                <x-cta variant="outline" icon="x-circle" wire:click="rejectHarvested({{ $item->recordId }})" wire:loading.attr="disabled" aria-label="{{ __('Reject :title', ['title' => $label]) }}" data-test="reject-harvest-{{ $item->recordId }}">{{ __('Reject') }}</x-cta>
                                            @endif
                                        </div>
                                    </flux:table.cell>
                                </flux:table.row>
                            @empty
                                <flux:table.row>
                                    <flux:table.cell colspan="6">
                                        <x-admin-empty icon="inbox" :title="__('Nothing harvested is waiting')" :description="__('Files from approved sources appear here once they pass the licence and file checks.')" />
                                    </flux:table.cell>
                                </flux:table.row>
                            @endforelse
                        </flux:table.rows>
                    </flux:table>
                </x-admin-table>
            @endif
        </section>
    @endif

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
