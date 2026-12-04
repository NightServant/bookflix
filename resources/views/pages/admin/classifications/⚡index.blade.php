<?php

use App\Classification\ClassificationCandidate;
use App\Classification\ClassificationService;
use App\Classification\PrimaryClassificationExists;
use App\Classification\SecondaryClassificationLimit;
use App\Enums\ClassificationMethod;
use App\Enums\ClassificationType;
use App\Admin\Metrics\DailySeries;
use App\Enums\ReviewStatus;
use App\Livewire\AdminTablePage;
use App\Models\DeweyClass;
use App\Models\Media;
use App\Models\MediaDeweyClass;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;

/*
 * Classification review (A4): the classes the sync suggested for each story, least confident first. Pending by default, the other statuses under
 * their tabs, a filter by class (`class` in the query string) and a search over the story's title. Accept and Reject act at once; Remove, which
 * takes a class off a story, asks first in a dialog of its own per row.
 */
new #[Title('Classification review')] class extends AdminTablePage {
    private const STATUSES = ['pending', 'accepted', 'rejected', 'all'];

    #[Url]
    public string $status = 'pending';

    #[Url(as: 'class')]
    public string $classCode = '';

    /** Which action the class dialog is for: `change` swaps a row's class, `add` gives a story another class. */
    public string $mode = 'change';

    #[Locked]
    public ?int $rowId = null;

    #[Locked]
    public ?int $mediaId = null;

    public string $code = '';

    public string $type = 'secondary';

    public function boot(): void
    {
        Gate::authorize('access-admin');
    }

    protected function sortable(): array
    {
        return ['confidence', 'created_at'];
    }

    protected function defaultSort(): string
    {
        return 'confidence';
    }

    protected function filterProperties(): array
    {
        return ['status', 'classCode'];
    }

    /**
     * The rows in the chosen status and class whose story's title matches the search, least confident first, ten a page.
     *
     * @return LengthAwarePaginator<int, MediaDeweyClass>
     */
    #[Computed]
    public function rows(): LengthAwarePaginator
    {
        $status = $this->choice($this->status, self::STATUSES, 'pending');
        $code = $this->choice($this->classCode, $this->classes->pluck('code')->all(), '');

        $query = MediaDeweyClass::query()
            ->when($status !== 'all', fn (Builder $query) => $query->where('review_status', ReviewStatus::from($status)))
            ->when($code !== '', fn (Builder $query) => $query->whereHas('deweyClass', fn (Builder $class) => $class->where('code', $code)))
            ->whereHas('media', fn (Builder $media) => $media->when($this->like(), fn (Builder $media, string $like) => $media->where('title', 'ilike', $like)))
            ->with(['media.mediaType', 'media.creators', 'deweyClass', 'modelVersion']);

        return $this->paginated($this->ordered($query));
    }

    /**
     * The page's figures: what waits (and since when), and what was accepted and rejected, each with what an admin decided in the last 30 days.
     *
     * @return array{pending: int, oldest: ?string, accepted: int, acceptedRecent: int, rejected: int, rejectedRecent: int}
     */
    #[Computed]
    public function stats(): array
    {
        $month = now()->subDays(30);
        $row = MediaDeweyClass::query()->whereHas('media')->toBase()
            ->selectRaw("count(*) filter (where review_status = 'pending') as pending, min(created_at) filter (where review_status = 'pending') as oldest")
            ->selectRaw("count(*) filter (where review_status = 'accepted') as accepted, count(*) filter (where review_status = 'accepted' and reviewed_at >= ?) as accepted_recent", [$month])
            ->selectRaw("count(*) filter (where review_status = 'rejected') as rejected, count(*) filter (where review_status = 'rejected' and reviewed_at >= ?) as rejected_recent", [$month])
            ->first();

        return [
            'pending' => (int) $row->pending,
            'oldest' => $row->oldest,
            'accepted' => (int) $row->accepted,
            'acceptedRecent' => (int) $row->accepted_recent,
            'rejected' => (int) $row->rejected,
            'rejectedRecent' => (int) $row->rejected_recent,
        ];
    }

    /**
     * Classes accepted and rejected by an admin each day (P5-R8): `reviewed_at` is set only by a decision.
     *
     * @return array{labels: list<string>, datasets: list<array{label: string, data: list<int>}>}
     */
    #[Computed]
    public function chart(): array
    {
        $decided = fn (ReviewStatus $status) => array_values(DailySeries::count(MediaDeweyClass::query()->where('review_status', $status), 'reviewed_at'));

        return [
            'labels' => array_keys(DailySeries::days()),
            'datasets' => [
                ['label' => __('Accepted'), 'data' => $decided(ReviewStatus::Accepted)],
                ['label' => __('Rejected'), 'data' => $decided(ReviewStatus::Rejected)],
            ],
        ];
    }

    /**
     * @return Collection<int, DeweyClass>
     */
    #[Computed]
    public function classes(): Collection
    {
        return DeweyClass::query()->orderBy('code')->get(['id', 'code', 'name']);
    }

    /**
     * The status filters, in the order of the chips.
     *
     * @return array<string, string>
     */
    public function statuses(): array
    {
        return ['pending' => __('Pending'), 'accepted' => __('Accepted'), 'rejected' => __('Rejected'), 'all' => __('All')];
    }

    public function accept(int $rowId): void
    {
        Gate::authorize('access-admin');

        $row = $this->row($rowId);

        $this->perform(
            fn () => app(ClassificationService::class)->accept($row, auth()->user()),
            __('Accepted :class for “:title”.', ['class' => $row->deweyClass->code, 'title' => $row->media->title]),
        );
    }

    public function reject(int $rowId): void
    {
        Gate::authorize('access-admin');

        $row = $this->row($rowId);

        $this->perform(
            fn () => app(ClassificationService::class)->reject($row, auth()->user()),
            __('Rejected :class for “:title”.', ['class' => $row->deweyClass->code, 'title' => $row->media->title]),
        );
    }

    /**
     * Swap the row's class for the one with this code; the row's type is kept.
     */
    public function change(int $rowId, string $code): void
    {
        Gate::authorize('access-admin');

        $row = $this->row($rowId);

        if (($class = $this->classWithCode($code)) === null) {
            return;
        }

        $this->perform(
            fn () => app(ClassificationService::class)->replace($row, $class, auth()->user()),
            __('Changed “:title” from :old to :new.', ['title' => $row->media->title, 'old' => $row->deweyClass->code, 'new' => $class->code]),
        );
    }

    public function add(int $mediaId, string $code, string $type): void
    {
        Gate::authorize('access-admin');

        $media = Media::findOrFail($mediaId);
        $kind = ClassificationType::tryFrom($type) ?? abort(422);

        if (($class = $this->classWithCode($code)) === null) {
            return;
        }

        $this->perform(
            fn () => app(ClassificationService::class)->assign($media, $class, $kind, new ClassificationCandidate($class->code, 1.0, ClassificationMethod::Manual, 'admin'), auth()->user()),
            __('Added :class as a :type class of “:title”.', ['class' => $class->code, 'type' => $kind->value, 'title' => $media->title]),
        );
    }

    public function remove(int $rowId): void
    {
        Gate::authorize('access-admin');

        $row = $this->row($rowId);

        $this->perform(
            fn () => app(ClassificationService::class)->remove($row, auth()->user()),
            __('Removed :class from “:title”.', ['class' => $row->deweyClass->code, 'title' => $row->media->title]),
        );
    }

    public function openChange(int $rowId): void
    {
        Gate::authorize('access-admin');

        $this->reset('code', 'type', 'mediaId');
        $this->resetErrorBag();
        $this->mode = 'change';
        $this->rowId = $this->row($rowId)->id;

        Flux::modal('class-editor')->show();
    }

    public function openAdd(int $mediaId): void
    {
        Gate::authorize('access-admin');

        $this->reset('code', 'type', 'rowId');
        $this->resetErrorBag();
        $this->mode = 'add';
        $this->mediaId = Media::findOrFail($mediaId)->id;

        Flux::modal('class-editor')->show();
    }

    /**
     * Submit the class dialog; it closes unless the pick was refused.
     */
    public function save(): void
    {
        Gate::authorize('access-admin');

        $this->resetErrorBag();

        $this->mode === 'add'
            ? $this->add((int) $this->mediaId, $this->code, $this->type)
            : $this->change((int) $this->rowId, $this->code);

        if ($this->getErrorBag()->isEmpty()) {
            Flux::modal('class-editor')->close();
        }
    }

    private function row(int $rowId): MediaDeweyClass
    {
        return MediaDeweyClass::with(['media', 'deweyClass'])->findOrFail($rowId);
    }

    private function classWithCode(string $code): ?DeweyClass
    {
        $class = DeweyClass::where('code', $code)->first();

        if ($class === null) {
            $this->addError('code', __('Choose a class from the list.'));
        }

        return $class;
    }

    private function perform(Closure $action, string $success): void
    {
        try {
            $action();
        } catch (PrimaryClassificationExists) {
            Flux::toast(variant: 'danger', text: __('That story already has a primary class. Change or remove it first.'));

            return;
        } catch (SecondaryClassificationLimit) {
            Flux::toast(variant: 'danger', text: __('That story already has :max secondary classes. Remove one first.', ['max' => config('bookflix.classification.max_secondary')]));

            return;
        }

        unset($this->stats);

        Flux::toast(variant: 'success', text: $success);
    }
}; ?>

@php
    $stats = $this->stats;
    $shown = $this->choice($status, array_keys($this->statuses()), 'pending');
    $rows = $this->rows;
    $recent = fn (int $count): string => __(':count in the last 30 days', ['count' => Number::format($count)]);
@endphp

<section class="py-8">
    <x-admin-header :title="__('Classification review')" :description="__('Classes the sync suggested for each story, least confident first. Accept or reject each one: accepted classes show on the shelves, rejected ones never do.')" />

    <x-admin.figures>
        <x-slot:stats>
            <x-admin.stat-card :title="__('Pending')" :value="$stats['pending']" :subtext="$stats['oldest'] ? __('oldest waiting :age', ['age' => Carbon::parse($stats['oldest'])->diffForHumans(syntax: Carbon::DIFF_ABSOLUTE)]) : __('nothing waiting')" />
            <x-admin.stat-card :title="__('Accepted')" :value="$stats['accepted']" :subtext="$recent($stats['acceptedRecent'])" />
            <x-admin.stat-card :title="__('Rejected')" :value="$stats['rejected']" :subtext="$recent($stats['rejectedRecent'])" />
        </x-slot:stats>
        <x-slot:chart>
            <x-admin.chart-card :title="__('Reviewed')" type="bar" :description="__('Classes an admin accepted and rejected each day, the last 30 days.')" :labels="$this->chart['labels']" :datasets="$this->chart['datasets']" />
        </x-slot:chart>
    </x-admin.figures>

    <x-admin-toolbar search="search" :placeholder="__('Search story titles')" class="mt-6">
        <nav aria-label="{{ __('Status') }}" class="flex flex-wrap gap-2">
            @foreach ($this->statuses() as $value => $label)
                <x-chip wire:key="status-{{ $value }}" :href="route('admin.classifications', ['status' => $value])" wire:click.prevent="$set('status', '{{ $value }}')" :active="$shown === $value" class="min-h-11 px-4">{{ $label }}</x-chip>
            @endforeach
        </nav>

        <x-slot:filters>
            <div class="w-full sm:w-64">
                <flux:select wire:model.live="classCode" :aria-label="__('Class')" data-test="class-filter">
                    <flux:select.option value="">{{ __('Any class') }}</flux:select.option>
                    @foreach ($this->classes as $class)
                        <flux:select.option value="{{ $class->code }}" wire:key="filter-{{ $class->id }}">{{ $class->code }} · {{ $class->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
        </x-slot:filters>
    </x-admin-toolbar>

    <x-admin-table :label="__('Classifications')" :paginator="$rows" :noun="__('class|classes')" class="mt-4">
        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('Story') }}</flux:table.column>
                <flux:table.column>{{ __('Class') }}</flux:table.column>
                <flux:table.column sortable :sorted="$this->sortedBy('confidence')" :direction="$this->sortDirection()" wire:click="sortBy('confidence')">{{ __('Confidence') }}</flux:table.column>
                <flux:table.column>{{ __('Method') }}</flux:table.column>
                <flux:table.column sortable :sorted="$this->sortedBy('created_at')" :direction="$this->sortDirection()" wire:click="sortBy('created_at')">{{ __('Suggested') }}</flux:table.column>
                <flux:table.column>{{ __('Status') }}</flux:table.column>
                <flux:table.column><span class="sr-only">{{ __('Actions') }}</span></flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @forelse ($rows as $row)
                    @php($subject = $row->deweyClass->code.' '.$row->deweyClass->name)
                    <flux:table.row wire:key="row-{{ $row->id }}">
                        <flux:table.cell data-label="{{ __('Story') }}" class="md:max-w-60">
                            <span class="block min-w-0">
                                <a href="{{ route('admin.media.edit', $row->media) }}" wire:navigate class="focus-ring admin-truncate rounded-control text-body text-ink hover:underline" title="{{ $row->media->title }}">{{ $row->media->title }}</a>
                                <span class="admin-truncate text-meta text-ink-subtle">
                                    {{ $row->media->mediaType->name }}@if ($row->media->publication_year) · {{ $row->media->publication_year }}@endif
                                    @if ($row->media->creators->isNotEmpty()) · {{ $row->media->creators->pluck('name')->join(', ') }}@endif
                                </span>
                            </span>
                        </flux:table.cell>
                        <flux:table.cell data-label="{{ __('Class') }}" class="md:max-w-52">
                            <span class="block min-w-0">
                                <span class="text-ink">{{ $row->deweyClass->code }}</span>
                                <span class="admin-truncate text-meta text-ink-subtle" title="{{ $row->deweyClass->name }}">{{ $row->deweyClass->name }}</span>
                            </span>
                        </flux:table.cell>
                        <flux:table.cell data-label="{{ __('Confidence') }}" class="tabular-nums"><span title="{{ __(':percent% confidence', ['percent' => round($row->confidence * 100)]) }}">{{ round($row->confidence * 100) }}%</span></flux:table.cell>
                        <flux:table.cell data-label="{{ __('Method') }}">{{ __(ucfirst($row->classification_method->value)) }} · {{ __(ucfirst($row->classification_type->value)) }}</flux:table.cell>
                        <flux:table.cell data-label="{{ __('Suggested') }}">
                            <span class="block min-w-0">
                                <span class="block text-ink">{{ $row->created_at?->diffForHumans() }}</span>
                                <span class="admin-truncate text-meta text-ink-subtle">{{ $row->modelVersion ? __('Model :version', ['version' => $row->modelVersion->version]) : $row->source }}</span>
                            </span>
                        </flux:table.cell>
                        <flux:table.cell data-label="{{ __('Status') }}">
                            <span>
                                <flux:badge size="sm" :color="match ($row->review_status) { ReviewStatus::Accepted => 'green', ReviewStatus::Pending => 'amber', default => 'zinc' }" :icon="match ($row->review_status) { ReviewStatus::Accepted => 'check-circle', ReviewStatus::Pending => 'clock', default => 'x-circle' }">{{ __(ucfirst($row->review_status->value)) }}</flux:badge>
                                @if ($row->reviewed_at)
                                    <span class="mt-1 block text-legal text-ink-subtle">{{ __('Reviewed :date', ['date' => $row->reviewed_at->toFormattedDateString()]) }}</span>
                                @endif
                            </span>
                        </flux:table.cell>
                        <flux:table.cell data-label="{{ __('Actions') }}" class="admin-actions">
                            <div class="flex flex-wrap items-center gap-2 md:flex-nowrap md:justify-end">
                                @if ($row->review_status !== ReviewStatus::Accepted)
                                    <x-cta variant="secondary" wire:click="accept({{ $row->id }})" :aria-label="__('Accept :class for :title', ['class' => $subject, 'title' => $row->media->title])">{{ __('Accept') }}</x-cta>
                                @endif
                                @if ($row->review_status !== ReviewStatus::Rejected)
                                    <x-cta variant="secondary" wire:click="reject({{ $row->id }})" :aria-label="__('Reject :class for :title', ['class' => $subject, 'title' => $row->media->title])">{{ __('Reject') }}</x-cta>
                                @endif
                                <flux:dropdown position="bottom" align="end">
                                    <x-cta variant="outline" icon:trailing="chevron-down" :aria-label="__('More actions for :class on :title', ['class' => $subject, 'title' => $row->media->title])">{{ __('More') }}</x-cta>

                                    <flux:menu>
                                        <flux:menu.item icon="arrows-right-left" icon:variant="outline" class="focus-ring min-h-11" wire:click="openChange({{ $row->id }})">{{ __('Change class') }}</flux:menu.item>
                                        <flux:menu.item icon="plus" icon:variant="outline" class="focus-ring min-h-11" wire:click="openAdd({{ $row->media_id }})">{{ __('Add class') }}</flux:menu.item>
                                        @if ($row->review_status !== ReviewStatus::Rejected)
                                            <flux:menu.item icon="trash" icon:variant="outline" variant="danger" class="focus-ring min-h-11" x-on:click="$flux.modal('remove-class-{{ $row->id }}').show()" data-test="remove-class-{{ $row->id }}">{{ __('Remove class') }}</flux:menu.item>
                                        @endif
                                    </flux:menu>
                                </flux:dropdown>
                            </div>

                            @if ($row->review_status !== ReviewStatus::Rejected)
                                <x-confirm-dialog
                                    wire:key="remove-class-{{ $row->id }}"
                                    :name="'remove-class-'.$row->id"
                                    :title="__('Remove :class from “:title”?', ['class' => $row->deweyClass->code, 'title' => $row->media->title])"
                                    :body="__('The class stops showing on the story and its shelves. It stays on record as rejected, so the next sync does not add it again.')"
                                    :confirm="__('Remove class')"
                                    :action="'remove('.$row->id.')'"
                                />
                            @endif
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="7">
                            @if ($shown === 'pending' && trim($search) === '' && $classCode === '')
                                <x-admin-empty icon="check-circle" :title="__('Nothing to review here')" :description="__('Classes the sync suggests will queue up under Pending.')" />
                            @else
                                <x-admin-empty icon="check-circle" :title="__('No classes match')" :description="__('Try another title, status or class.')" />
                            @endif
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </x-admin-table>

    <flux:modal name="class-editor" class="w-full max-w-lg">
        <form wire:submit="save" class="space-y-6" role="group" aria-labelledby="class-editor-title">
            <div>
                <flux:heading size="lg" id="class-editor-title">{{ $mode === 'add' ? __('Add a class') : __('Change class') }}</flux:heading>
                <flux:subheading>
                    {{ $mode === 'add' ? __('Give the story another class. It is accepted at once.') : __('Swap this class for another. The new class is accepted at once and the old one is rejected.') }}
                </flux:subheading>
            </div>

            <flux:select wire:model="code" :label="__('Class')">
                <flux:select.option value="">{{ __('Choose a class') }}</flux:select.option>
                @foreach ($this->classes as $class)
                    <flux:select.option value="{{ $class->code }}" wire:key="class-{{ $class->id }}">{{ $class->code }} · {{ $class->name }}</flux:select.option>
                @endforeach
            </flux:select>

            @if ($mode === 'add')
                <flux:select wire:model="type" :label="__('Type')">
                    <flux:select.option value="secondary">{{ __('Secondary') }}</flux:select.option>
                    <flux:select.option value="primary">{{ __('Primary') }}</flux:select.option>
                </flux:select>
            @endif

            <div class="flex flex-wrap justify-end gap-3">
                <flux:modal.close>
                    <x-cta variant="outline" type="button">{{ __('Cancel') }}</x-cta>
                </flux:modal.close>

                <x-cta variant="primary" type="submit" :icon="$mode === 'add' ? 'plus' : 'check'">{{ $mode === 'add' ? __('Add class') : __('Change class') }}</x-cta>
            </div>
        </form>
    </flux:modal>
</section>
