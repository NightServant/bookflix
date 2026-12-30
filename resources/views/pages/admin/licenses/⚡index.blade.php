<?php

use App\Enums\LicenseRights;
use App\Licensing\Countries;
use App\Licensing\UploadLicensedFile;
use App\Licensing\WithdrawUncoveredFiles;
use App\Livewire\AdminTablePage;
use App\Models\ContentLicense;
use App\Models\Media;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/*
 * Licences: what creators and publishers agreed to, which stories it covers, where and until when. Only an admin records one, and recording it is
 * approving it. The agreement (a PDF) goes to a private disk and opens through a signed address made for the admin who asks; the revenue terms are
 * shown in the editor alone. A covered story gets its file here too, open to readers at once within the licence (UploadLicensedFile).
 */
new #[Title('Licences')] class extends AdminTablePage {
    use WithFileUploads;

    private const RESULTS = 6;

    private const AGREEMENT_KB = 10240;

    #[Url]
    public string $status = '';

    public bool $editing = false;

    #[Locked]
    public ?int $editingId = null;

    public string $licensor = '';

    public string $rights = 'stream';

    public bool $worldwide = false;

    /** Country codes with commas between them, as typed. */
    public string $territories = '';

    public string $startsOn = '';

    public string $endsOn = '';

    public string $revenueTerms = '';

    /** @var array<int, int> */
    public array $mediaIds = [];

    /** @var TemporaryUploadedFile|null */
    public $agreement = null;

    /** The editor's search for stories to cover. */
    public string $storySearch = '';

    /** The licence whose file is being added. */
    #[Locked]
    public ?int $uploadingId = null;

    public ?int $uploadStory = null;

    /** @var TemporaryUploadedFile|null */
    public $file = null;

    public function boot(): void
    {
        Gate::authorize('access-admin');
    }

    protected function sortable(): array
    {
        return ['licensor', 'starts_on', 'ends_on'];
    }

    protected function defaultSort(): string
    {
        return 'ends_on';
    }

    protected function filterProperties(): array
    {
        return ['status'];
    }

    /**
     * @return array<string, string>
     */
    public function statuses(): array
    {
        return ['' => __('All'), 'active' => __('Active'), 'expiring' => __('Ending soon'), 'expired' => __('Ended')];
    }

    /**
     * The one that ends first at the top. The revenue terms are not read for the list.
     *
     * @return LengthAwarePaginator<int, ContentLicense>
     */
    #[Computed]
    public function licenses(): LengthAwarePaginator
    {
        $query = ContentLicense::query()
            ->when($this->status === 'active', fn (Builder $query) => $query->active())
            ->when($this->status === 'expiring', fn (Builder $query) => $query->expiring())
            ->when($this->status === 'expired', fn (Builder $query) => $query->ended())
            ->when($this->like(), fn (Builder $query, string $like) => $query->where('licensor', 'ilike', $like))
            ->select(['id', 'licensor', 'rights', 'worldwide', 'territories', 'starts_on', 'ends_on', 'agreement_path'])
            ->withCount('media');

        return $this->paginated($this->ordered($query));
    }

    /**
     * @return array{active: int, expiring: int, ended: int}
     */
    #[Computed]
    public function stats(): array
    {
        return [
            'active' => ContentLicense::query()->active()->count(),
            'expiring' => ContentLicense::query()->expiring()->count(),
            'ended' => ContentLicense::query()->ended()->count(),
        ];
    }

    /**
     * How many licences end in each of the next twelve months, this one included.
     *
     * @return array{labels: list<string>, datasets: list<array{label: string, data: list<int>}>}
     */
    #[Computed]
    public function chart(): array
    {
        $first = today()->startOfMonth();
        $ending = ContentLicense::query()
            ->whereDate('ends_on', '>=', today())->whereDate('ends_on', '<', $first->copy()->addMonths(12))
            ->pluck('ends_on')
            ->countBy(fn ($day): string => $day->format('Y-m'));

        $months = collect(range(0, 11))->map(fn (int $ahead) => $first->copy()->addMonths($ahead));

        return [
            'labels' => $months->map(fn ($month): string => $month->format('M Y'))->all(),
            'datasets' => [['label' => __('Licences ending'), 'data' => $months->map(fn ($month): int => (int) $ending->get($month->format('Y-m'), 0))->all()]],
        ];
    }

    /**
     * The stories in the editor, by title.
     *
     * @return EloquentCollection<int, Media>
     */
    #[Computed]
    public function stories(): EloquentCollection
    {
        return Media::query()->unmerged()->whereIn('id', $this->mediaIds)->orderBy('title')->orderBy('id')->get(['id', 'title']);
    }

    /**
     * Stories to cover, by title or by a creator's name. A licence may cover any story, mature ones too.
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

        return Media::query()->unmerged()
            ->where(fn (Builder $query) => $query->where('title', 'ilike', $like)->orWhereHas('creators', fn (Builder $creator) => $creator->where('name', 'ilike', $like)))
            ->whereNotIn('id', $this->mediaIds)
            ->with('creators:id,name')
            ->orderBy('title')->orderBy('id')
            ->limit(self::RESULTS)
            ->get();
    }

    /**
     * The licence whose file is being added, with its stories; null while the dialog is closed.
     */
    #[Computed]
    public function uploading(): ?ContentLicense
    {
        return $this->uploadingId === null ? null : ContentLicense::query()
            ->with(['media' => fn ($query) => $query->select(['media.id', 'title'])->orderBy('title')])
            ->find($this->uploadingId);
    }

    public function create(): void
    {
        $this->resetEditor();
        $this->editing = true;
        Flux::modal('licence-editor')->show();
    }

    public function edit(int $licenseId): void
    {
        $license = ContentLicense::query()->findOrFail($licenseId);

        $this->resetEditor();
        $this->editing = true;
        $this->editingId = $license->id;
        $this->licensor = $license->licensor;
        $this->rights = $license->rights->value;
        $this->worldwide = $license->worldwide;
        $this->territories = implode(', ', $license->territories);
        $this->startsOn = $license->starts_on->toDateString();
        $this->endsOn = $license->ends_on->toDateString();
        $this->revenueTerms = (string) $license->revenue_terms;
        $this->mediaIds = $license->media()->orderBy('title')->pluck('media.id')->map(fn ($id): int => (int) $id)->all();

        Flux::modal('licence-editor')->show();
    }

    public function addStory(int $mediaId): void
    {
        $media = Media::query()->unmerged()->findOrFail($mediaId);

        if (! in_array($media->id, $this->mediaIds, true)) {
            $this->mediaIds[] = $media->id;
        }

        $this->storySearch = '';
        $this->resetValidation('mediaIds');
    }

    public function removeStory(int $mediaId): void
    {
        $this->mediaIds = array_values(array_filter($this->mediaIds, fn (int $id): bool => $id !== $mediaId));
    }

    public function save(): void
    {
        Gate::authorize('access-admin');

        $license = $this->editingId === null ? new ContentLicense : ContentLicense::query()->findOrFail($this->editingId);
        $values = $this->validated();
        $path = $this->agreement === null ? $license->agreement_path : $this->agreement->store('agreements', (string) config('bookflix.licensing.disk'));

        if ($path === false) {
            $this->addError('agreement', __('The agreement could not be stored. Please try again.'));

            return;
        }

        $created = ! $license->exists;
        $reopened = $license->expired_handled_at !== null && $values['endsOn'] >= today()->toDateString();

        // A new end date starts over: the admins are warned about it, and its files taken down, as for a new licence.
        if (! $created && $license->ends_on->toDateString() !== $values['endsOn']) {
            $license->fill(['expiry_warned_at' => null, 'expired_handled_at' => null]);
        }

        $license->fill([
            'licensor' => trim($values['licensor']),
            'rights' => $values['rights'],
            'worldwide' => $values['worldwide'],
            'territories' => $values['worldwide'] ? [] : $values['territories'],
            'starts_on' => $values['startsOn'],
            'ends_on' => $values['endsOn'],
            'revenue_terms' => trim($values['revenueTerms']) ?: null,
            'agreement_path' => $path,
            'approved_by' => auth()->id(),
            'approved_at' => now(),
        ]);

        $withdrawn = DB::transaction(function () use ($license, $values): int {
            $license->save();
            $removed = $license->media()->sync($values['mediaIds'])['detached'];

            return app(WithdrawUncoveredFiles::class)->handle($removed);
        });

        $this->closeEditor();

        Flux::toast(variant: 'success', text: match (true) {
            $created => __('The licence from :licensor is saved.', ['licensor' => $license->licensor]),
            $withdrawn > 0 => trans_choice('The licence is updated. :count file no longer covered was closed to readers.|The licence is updated. :count files no longer covered were closed to readers.', $withdrawn),
            $reopened => __('The licence is updated. Files closed when it ended open again once you verify them under Reading files.'),
            default => __('The licence from :licensor is updated.', ['licensor' => $license->licensor]),
        });
    }

    public function cancel(): void
    {
        $this->closeEditor();
    }

    public function openUpload(int $licenseId): void
    {
        $license = ContentLicense::query()->withCount('media')->findOrFail($licenseId);

        $this->reset('uploadStory', 'file');
        $this->resetValidation();
        $this->uploadingId = $license->id;

        // Nothing to choose from when it covers one story.
        if ($license->media_count === 1) {
            $this->uploadStory = (int) $license->media()->value('media.id');
        }

        Flux::modal('licence-upload')->show();
    }

    public function uploadFile(): void
    {
        Gate::authorize('access-admin');

        $license = ContentLicense::query()->findOrFail((int) $this->uploadingId);

        $this->validate(
            ['uploadStory' => ['required', 'integer'], 'file' => ['required', 'file']],
            ['uploadStory.required' => __('Choose a story this licence covers.'), 'file.required' => __('Choose a file.')],
        );

        $source = app(UploadLicensedFile::class)->handle(auth()->user(), $license, Media::query()->findOrFail($this->uploadStory), $this->file);

        $this->closeUpload();
        Flux::toast(variant: 'success', text: __('The :format file of :title is added.', ['format' => $source->format->label(), 'title' => $source->media->title]));
    }

    public function closeUpload(): void
    {
        $this->reset('uploadingId', 'uploadStory', 'file');
        $this->resetValidation();
        Flux::modal('licence-upload')->close();
    }

    /**
     * The form, checked. The codes are read as typed: spaces, small letters and a trailing comma are fine.
     *
     * @return array{licensor: string, rights: string, worldwide: bool, territories: list<string>, startsOn: string, endsOn: string, revenueTerms: string, mediaIds: list<int>}
     */
    private function validated(): array
    {
        $typed = $this->territories;
        $codes = array_values(array_unique(array_filter(array_map(fn (string $code): string => mb_strtoupper(trim($code)), explode(',', $typed)), fn (string $code): bool => $code !== '')));

        validator(
            [
                'licensor' => trim($this->licensor),
                'rights' => $this->rights,
                'territories' => $this->worldwide ? [] : $codes,
                'startsOn' => $this->startsOn,
                'endsOn' => $this->endsOn,
                'revenueTerms' => $this->revenueTerms,
                'mediaIds' => $this->mediaIds,
                'agreement' => $this->agreement,
            ],
            [
                'licensor' => ['required', 'string', 'max:255'],
                'rights' => ['required', Rule::enum(LicenseRights::class)],
                'territories' => [Rule::requiredIf(! $this->worldwide), 'array', function (string $attribute, array $codes, Closure $fail): void {
                    $unknown = array_diff($codes, Countries::codes());

                    if ($unknown !== []) {
                        $fail(__('Not a country code: :codes. Use two-letter codes such as JP or KR.', ['codes' => implode(', ', $unknown)]));
                    }
                }],
                'startsOn' => ['required', 'date_format:Y-m-d'],
                'endsOn' => ['required', 'date_format:Y-m-d', 'after_or_equal:startsOn'],
                'revenueTerms' => ['nullable', 'string', 'max:5000'],
                'mediaIds' => ['required', 'array', function (string $attribute, array $ids, Closure $fail): void {
                    if (Media::query()->unmerged()->whereIn('id', $ids)->count() !== count(array_unique($ids))) {
                        $fail(__('One of these stories is no longer in the catalog. Remove it and try again.'));
                    }
                }],
                // The name and type the browser gives prove nothing: a PDF starts with its own mark.
                'agreement' => ['nullable', 'file', 'mimes:pdf', 'max:'.self::AGREEMENT_KB, function (string $attribute, TemporaryUploadedFile $file, Closure $fail): void {
                    $stream = $file->readStream();

                    if (! str_contains((string) fread($stream, 1024), '%PDF-')) {
                        $fail(__('The agreement must be a PDF.'));
                    }

                    fclose($stream);
                }],
            ],
            [
                'territories.required' => __('Choose Worldwide, or list at least one country code.'),
                'endsOn.after_or_equal' => __('The licence cannot end before it starts.'),
                'mediaIds.required' => __('Add at least one story.'),
                'agreement.mimes' => __('The agreement must be a PDF.'),
                'agreement.max' => __('The agreement can be at most 10 MB.'),
            ],
            ['licensor' => __('licensor'), 'startsOn' => __('start date'), 'endsOn' => __('end date'), 'revenueTerms' => __('revenue terms')],
        )->validate();

        return [
            'licensor' => $this->licensor,
            'rights' => $this->rights,
            'worldwide' => $this->worldwide,
            'territories' => $codes,
            'startsOn' => $this->startsOn,
            'endsOn' => $this->endsOn,
            'revenueTerms' => $this->revenueTerms,
            'mediaIds' => array_values(array_unique($this->mediaIds)),
        ];
    }

    private function closeEditor(): void
    {
        $this->resetEditor();
        Flux::modal('licence-editor')->close();
        unset($this->licenses, $this->stats, $this->chart);
    }

    private function resetEditor(): void
    {
        $this->reset('editing', 'editingId', 'licensor', 'rights', 'worldwide', 'territories', 'startsOn', 'endsOn', 'revenueTerms', 'mediaIds', 'agreement', 'storySearch');
        $this->resetValidation();
    }
}; ?>

@php
    $stats = $this->stats;
    $licenses = $this->licenses;
    $statusFilter = $this->choice($status, ['active', 'expiring', 'expired'], '');
    $states = ['active' => [__('Active'), 'green'], 'expiring' => [__('Ending soon'), 'amber'], 'later' => [__('Not started'), 'zinc'], 'ended' => [__('Ended'), 'zinc']];
@endphp

<section class="py-8">
    <x-admin-header :title="__('Licences')" :description="__('What creators and publishers agreed to: the stories, the countries and the dates. Readers can open a licensed file only where and while its licence covers it.')">
        <x-slot:actions>
            <x-cta variant="primary" icon="plus" wire:click="create">{{ __('New licence') }}</x-cta>
        </x-slot:actions>
    </x-admin-header>

    <x-admin.figures>
        <x-slot:stats>
            <x-admin.stat-card :title="__('Active')" :value="$stats['active']" :subtext="__('licences in force today')" />
            <x-admin.stat-card :title="__('Ending soon')" :value="$stats['expiring']" :subtext="trans_choice('within :count day|within :count days', (int) config('bookflix.licensing.warn_days'))" />
            <x-admin.stat-card :title="__('Ended')" :value="$stats['ended']" :subtext="__('kept on record')" />
        </x-slot:stats>
        <x-slot:chart>
            <x-admin.chart-card :title="__('Licences ending')" type="bar" :axis="__('Month')" :description="__('Licences that end in each of the next twelve months.')" :labels="$this->chart['labels']" :datasets="$this->chart['datasets']" />
        </x-slot:chart>
    </x-admin.figures>

    <x-admin-toolbar search="search" :placeholder="__('Search licensors')" class="mt-6">
        <nav aria-label="{{ __('Show') }}" class="flex flex-wrap gap-2">
            @foreach ($this->statuses() as $value => $label)
                <x-chip wire:key="status-{{ $value ?: 'all' }}" :href="route('admin.licenses', array_filter(['status' => $value]))" wire:click.prevent="$set('status', '{{ $value }}')" :active="$statusFilter === $value" class="min-h-11 px-4">{{ $label }}</x-chip>
            @endforeach
        </nav>
    </x-admin-toolbar>

    <x-admin-table :label="__('Licences')" :paginator="$licenses" :noun="__('licence|licences')" class="mt-4">
        <flux:table>
            <flux:table.columns>
                <flux:table.column sortable :sorted="$this->sortedBy('licensor')" :direction="$this->sortDirection()" wire:click="sortBy('licensor')">{{ __('Licensor') }}</flux:table.column>
                <flux:table.column>{{ __('Where') }}</flux:table.column>
                <flux:table.column>{{ __('Stories') }}</flux:table.column>
                <flux:table.column sortable :sorted="$this->sortedBy('starts_on')" :direction="$this->sortDirection()" wire:click="sortBy('starts_on')">{{ __('Starts') }}</flux:table.column>
                <flux:table.column sortable :sorted="$this->sortedBy('ends_on')" :direction="$this->sortDirection()" wire:click="sortBy('ends_on')">{{ __('Ends') }}</flux:table.column>
                <flux:table.column>{{ __('Status') }}</flux:table.column>
                <flux:table.column align="end"><span class="sr-only">{{ __('Actions') }}</span></flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @forelse ($licenses as $license)
                    @php([$stateLabel, $stateColor] = $states[$license->state()])
                    <flux:table.row wire:key="licence-{{ $license->id }}" data-test="licence-{{ $license->id }}">
                        <flux:table.cell data-label="{{ __('Licensor') }}" class="md:max-w-72">
                            <button type="button" wire:click="edit({{ $license->id }})" class="focus-ring block min-h-11 w-full min-w-0 cursor-pointer rounded-control text-start">
                                <span class="admin-truncate text-body text-ink hover:underline" title="{{ $license->licensor }}">{{ $license->licensor }}</span>
                                <span class="admin-truncate text-meta text-ink-subtle">{{ $license->rights->label() }}</span>
                                <span class="sr-only">{{ __('Edit') }}</span>
                            </button>
                        </flux:table.cell>
                        <flux:table.cell data-label="{{ __('Where') }}" class="md:max-w-56">
                            <span class="admin-truncate" title="{{ $license->territoryNames() }}">{{ $license->territoryNames() }}</span>
                        </flux:table.cell>
                        <flux:table.cell data-label="{{ __('Stories') }}" class="tabular-nums">{{ Number::format($license->media_count) }}</flux:table.cell>
                        <flux:table.cell data-label="{{ __('Starts') }}" class="whitespace-nowrap tabular-nums">{{ $license->starts_on->format('j M Y') }}</flux:table.cell>
                        <flux:table.cell data-label="{{ __('Ends') }}" class="whitespace-nowrap tabular-nums">{{ $license->ends_on->format('j M Y') }}</flux:table.cell>
                        <flux:table.cell data-label="{{ __('Status') }}"><flux:badge size="sm" :color="$stateColor">{{ $stateLabel }}</flux:badge></flux:table.cell>
                        <flux:table.cell data-label="{{ __('Actions') }}" class="admin-actions">
                            <div class="flex flex-wrap items-center gap-2 md:justify-end">
                                @if ($agreementUrl = $license->agreementUrl(auth()->user()))
                                    <x-cta variant="outline" :href="$agreementUrl" download :aria-label="__('Download the agreement with :licensor', ['licensor' => $license->licensor])">{{ __('Agreement') }}</x-cta>
                                @endif
                                @if ($license->state() !== 'ended')
                                    <x-cta variant="secondary" icon="arrow-up-tray" wire:click="openUpload({{ $license->id }})" :aria-label="__('Upload a file under the licence from :licensor', ['licensor' => $license->licensor])">{{ __('Upload file') }}</x-cta>
                                @endif
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="7">
                            @if ($search === '' && $statusFilter === '')
                                <x-admin-empty icon="document-check" :title="__('No licences yet')" :description="__('Record one with New licence once an agreement is signed.')" />
                            @else
                                <x-admin-empty icon="document-check" :title="__('No licences match')" :description="__('Try another name, or show every licence.')" />
                            @endif
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </x-admin-table>

    {{-- The editor: a flyout (a native modal <dialog>: focus moves in, Escape closes, focus goes back to what opened it). --}}
    <flux:modal name="licence-editor" variant="flyout" :closable="false" class="w-full max-w-lg text-ink shadow-overlay!" x-on:close="$wire.editing && $wire.cancel()">
        <form wire:submit="save" class="flex min-h-full flex-col gap-5" novalidate>
            <div class="flex items-start justify-between gap-4">
                <flux:heading size="xl" level="2" tabindex="-1" autofocus class="outline-none">{{ $editingId ? __('Edit licence') : __('New licence') }}</flux:heading>
                <flux:modal.close>
                    <x-cta variant="secondary" type="button" icon="x-mark" :aria-label="__('Close')" class="-me-2 -mt-2 bg-transparent! hover:bg-surface-card!" />
                </flux:modal.close>
            </div>

            <flux:input wire:model="licensor" :label="__('Licensor')" maxlength="255" required />

            <flux:select wire:model="rights" :label="__('Rights')">
                @foreach (LicenseRights::cases() as $case)
                    <flux:select.option value="{{ $case->value }}">{{ $case->label() }}</flux:select.option>
                @endforeach
            </flux:select>

            <div class="flex flex-col gap-4">
                <flux:checkbox wire:model.live="worldwide" :label="__('Worldwide')" />
                @unless ($worldwide)
                    <flux:input wire:model="territories" :label="__('Countries')" :description="__('Two-letter codes with commas between them, for example JP, KR.')" autocomplete="off" />
                @endunless
            </div>

            <div class="grid items-start gap-5 sm:grid-cols-2">
                <flux:input type="date" wire:model="startsOn" :label="__('Starts')" required />
                <flux:input type="date" wire:model="endsOn" :label="__('Ends')" :description:trailing="__('Readers can open its files through this day.')" required />
            </div>

            <flux:textarea wire:model="revenueTerms" :label="__('Revenue terms')" :description="__('Only admins see this.')" rows="3" maxlength="5000" />

            <flux:input type="file" wire:model="agreement" :label="__('Agreement')" :description="$editingId ? __('A PDF, up to 10 MB. A new file takes the place of the one on record.') : __('A PDF, up to 10 MB. It is kept private.')" accept="application/pdf" />

            <div>
                <h3 class="text-meta font-medium text-ink">{{ __('Stories') }} · <span class="tabular-nums">{{ count($mediaIds) }}</span></h3>

                <div class="mt-2">
                    {{-- Escape in a filled search clears it (and its results) instead of closing the editor and losing the draft; empty, it closes as usual. --}}
                    <flux:input type="search" icon="magnifying-glass" wire:model.live.debounce.300ms="storySearch" :placeholder="__('Add a story by title or author')" :aria-label="__('Add a story by title or author')" autocomplete="off"
                        x-on:keydown.enter.prevent=""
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
                        <p class="mt-2 text-meta text-ink-subtle" role="status">{{ __('No other story matches that.') }}</p>
                    @endif
                </div>

                @error('mediaIds')<p role="alert" class="mt-2 text-meta text-red-400">{{ $message }}</p>@enderror

                @if ($this->stories->isNotEmpty())
                    <ul class="mt-3 divide-y divide-hairline">
                        @foreach ($this->stories as $story)
                            <li wire:key="story-{{ $story->id }}" class="flex items-center gap-3 py-1">
                                <span class="min-w-0 flex-1 truncate text-meta text-ink">{{ $story->title }}</span>
                                <x-cta variant="secondary" icon="trash" wire:click="removeStory({{ $story->id }})" :aria-label="__('Remove :title', ['title' => $story->title])" class="shrink-0 bg-transparent! hover:bg-surface-card!" />
                            </li>
                        @endforeach
                    </ul>
                @else
                    <p class="mt-3 text-meta text-ink-subtle">{{ __('No stories yet. Find one above to add it.') }}</p>
                @endif
            </div>

            <div class="mt-auto flex flex-wrap items-center justify-end gap-3 border-t border-hairline pt-5">
                <x-cta variant="outline" type="button" wire:click="cancel">{{ __('Cancel') }}</x-cta>
                <x-cta variant="primary" type="submit" wire:loading.attr="disabled" wire:target="agreement, save">{{ __('Save') }}</x-cta>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="licence-upload" :closable="false" class="w-full max-w-lg text-ink shadow-overlay!" x-on:close="$wire.uploadingId && $wire.closeUpload()">
        @if ($this->uploading)
            <form wire:submit="uploadFile" class="flex flex-col gap-5" novalidate>
                <div>
                    <flux:heading size="xl" level="2" tabindex="-1" autofocus class="outline-none">{{ __('Upload File') }}</flux:heading>
                    <flux:text class="mt-1">{{ __('Licensed by :licensor. Readers can open the file as soon as it is added, within the licence.', ['licensor' => $this->uploading->licensor]) }}</flux:text>
                </div>

                <flux:select wire:model="uploadStory" :label="__('Story')">
                    <flux:select.option value="">{{ __('Choose a story') }}</flux:select.option>
                    @foreach ($this->uploading->media as $story)
                        <flux:select.option value="{{ $story->id }}" wire:key="upload-story-{{ $story->id }}">{{ $story->title }}</flux:select.option>
                    @endforeach
                </flux:select>

                <flux:input type="file" wire:model="file" :label="__('File')" :description="__('A book or comic file without copy protection, as on the upload page.')" />

                <div class="flex flex-wrap justify-end gap-3">
                    <x-cta variant="outline" type="button" wire:click="closeUpload">{{ __('Cancel') }}</x-cta>
                    <x-cta variant="primary" type="submit" wire:loading.attr="disabled" wire:target="file, uploadFile">{{ __('Upload file') }}</x-cta>
                </div>
            </form>
        @endif
    </flux:modal>
</section>
