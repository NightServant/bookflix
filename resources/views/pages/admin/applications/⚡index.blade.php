<?php

use App\Admin\Metrics\DailySeries;
use App\Livewire\AdminTablePage;
use App\Models\CreatorApplication;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;

/*
 * Applications sent through "Publish on Bookflix" (Task 9.9): what waits first, oldest at the top. An admin reads one in full, answers it from their own
 * mail, and keeps its status and a note here. Everything in it was typed by a stranger, so it is shown as plain text: no link in it can be clicked.
 */
new #[Title('Applications')] class extends AdminTablePage {
    #[Url]
    public string $status = 'pending';

    #[Locked]
    public ?int $openId = null;

    public string $reviewStatus = 'pending';

    public string $reviewNote = '';

    public function boot(): void
    {
        Gate::authorize('access-admin');
    }

    protected function sortable(): array
    {
        return ['created_at', 'name'];
    }

    protected function defaultSort(): string
    {
        return 'created_at';
    }

    protected function filterProperties(): array
    {
        return ['status'];
    }

    /**
     * @return LengthAwarePaginator<int, CreatorApplication>
     */
    #[Computed]
    public function applications(): LengthAwarePaginator
    {
        $status = $this->choice($this->status, [...CreatorApplication::STATUSES, 'all'], 'pending');

        $query = CreatorApplication::query()
            ->when($status !== 'all', fn (Builder $query) => $query->where('status', $status))
            ->when($this->like(), fn (Builder $query, string $like) => $query->where(fn (Builder $query) => $query->where('name', 'ilike', $like)->orWhere('email', 'ilike', $like)))
            ->select(['id', 'name', 'email', 'works', 'status', 'reviewed_by', 'reviewed_at', 'created_at'])
            ->with('reviewer:id,name');

        return $this->paginated($this->ordered($query));
    }

    /**
     * @return array{pending: int, oldest: ?string, contacted: int, settled: int}
     */
    #[Computed]
    public function stats(): array
    {
        $row = CreatorApplication::query()->toBase()->selectRaw(
            "count(*) filter (where status = 'pending') as pending, min(created_at) filter (where status = 'pending') as oldest,
             count(*) filter (where status = 'contacted') as contacted, count(*) filter (where status in ('accepted', 'declined')) as settled",
        )->first();

        return ['pending' => (int) $row->pending, 'oldest' => $row->oldest, 'contacted' => (int) $row->contacted, 'settled' => (int) $row->settled];
    }

    /**
     * @return array{labels: list<string>, datasets: list<array{label: string, data: list<int>}>}
     */
    #[Computed]
    public function chart(): array
    {
        $received = DailySeries::count(CreatorApplication::query(), 'created_at');

        return ['labels' => array_keys($received), 'datasets' => [['label' => __('Received'), 'data' => array_values($received)]]];
    }

    /**
     * The application being read; null while none is open.
     */
    #[Computed]
    public function opened(): ?CreatorApplication
    {
        return $this->openId === null ? null : CreatorApplication::query()->with('reviewer:id,name')->find($this->openId);
    }

    public function open(int $id): void
    {
        $application = CreatorApplication::query()->findOrFail($id);

        $this->resetValidation();
        $this->openId = $application->id;
        $this->reviewStatus = $application->status;
        $this->reviewNote = (string) $application->admin_note;

        Flux::modal('application')->show();
    }

    public function save(): void
    {
        $this->review((int) $this->openId, $this->reviewStatus, $this->reviewNote);
        $this->close();
    }

    /**
     * Keep the status and note of one application, with who set them and when. An admin's answer to the applicant goes from their own mail.
     */
    public function review(int $id, string $status, string $note): void
    {
        Gate::authorize('access-admin');

        validator(
            ['reviewStatus' => $status, 'reviewNote' => $note],
            ['reviewStatus' => ['required', Rule::in(CreatorApplication::STATUSES)], 'reviewNote' => ['nullable', 'string', 'max:5000']],
            [],
            ['reviewStatus' => __('status'), 'reviewNote' => __('note')],
        )->validate();

        $application = CreatorApplication::query()->findOrFail($id);
        $application->forceFill([
            'status' => $status,
            'admin_note' => trim($note) ?: null,
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
        ])->save();

        unset($this->applications, $this->stats, $this->opened);
        Flux::toast(variant: 'success', text: __('The application from :name is updated.', ['name' => $application->name]));
    }

    public function close(): void
    {
        $this->reset('openId', 'reviewStatus', 'reviewNote');
        $this->resetValidation();
        Flux::modal('application')->close();
    }
}; ?>

@php
    $stats = $this->stats;
    $applications = $this->applications;
    $labels = CreatorApplication::statusLabels();
    $statusFilter = $this->choice($status, [...CreatorApplication::STATUSES, 'all'], 'pending');
    $colors = ['pending' => 'amber', 'contacted' => 'blue', 'accepted' => 'green', 'declined' => 'zinc'];
@endphp

<section class="py-8">
    <x-admin-header :title="__('Applications')" :description="__('What creators sent through Publish on Bookflix. Read one, answer it by email, and keep its status here. Record a signed agreement under Licences.')" />

    <x-admin.figures>
        <x-slot:stats>
            <x-admin.stat-card :title="__('Pending')" :value="$stats['pending']" :subtext="$stats['oldest'] ? __('oldest waiting :age', ['age' => Carbon::parse($stats['oldest'])->diffForHumans(syntax: Carbon::DIFF_ABSOLUTE)]) : __('nothing waiting')" />
            <x-admin.stat-card :title="__('Contacted')" :value="$stats['contacted']" :subtext="__('answered, not settled')" />
            <x-admin.stat-card :title="__('Settled')" :value="$stats['settled']" :subtext="__('accepted or declined')" />
        </x-slot:stats>
        <x-slot:chart>
            <x-admin.chart-card :title="__('Received each day')" type="bar" :description="__('Applications sent each day, the last 30 days.')" :labels="$this->chart['labels']" :datasets="$this->chart['datasets']" />
        </x-slot:chart>
    </x-admin.figures>

    <x-admin-toolbar search="search" :placeholder="__('Search by name or email')" class="mt-6">
        <nav aria-label="{{ __('Show') }}" class="flex flex-wrap gap-2">
            @foreach ([...$labels, 'all' => __('All')] as $value => $label)
                <x-chip wire:key="status-{{ $value }}" :href="route('admin.applications', ['status' => $value])" wire:click.prevent="$set('status', '{{ $value }}')" :active="$statusFilter === $value" class="min-h-11 px-4">{{ $label }}</x-chip>
            @endforeach
        </nav>
    </x-admin-toolbar>

    <x-admin-table :label="__('Applications')" :paginator="$applications" :noun="__('application|applications')" class="mt-4">
        <flux:table>
            <flux:table.columns>
                <flux:table.column sortable :sorted="$this->sortedBy('name')" :direction="$this->sortDirection()" wire:click="sortBy('name')">{{ __('From') }}</flux:table.column>
                <flux:table.column>{{ __('Work') }}</flux:table.column>
                <flux:table.column sortable :sorted="$this->sortedBy('created_at')" :direction="$this->sortDirection()" wire:click="sortBy('created_at')">{{ __('Received') }}</flux:table.column>
                <flux:table.column>{{ __('Status') }}</flux:table.column>
                <flux:table.column>{{ __('Reviewed') }}</flux:table.column>
                <flux:table.column align="end"><span class="sr-only">{{ __('Actions') }}</span></flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @forelse ($applications as $application)
                    <flux:table.row wire:key="application-{{ $application->id }}" data-test="application-{{ $application->id }}">
                        <flux:table.cell data-label="{{ __('From') }}" class="md:max-w-64">
                            <div class="min-w-0">
                                <span class="admin-truncate text-body text-ink" title="{{ $application->name }}">{{ $application->name }}</span>
                                <span class="admin-truncate text-meta text-ink-subtle" title="{{ $application->email }}">{{ $application->email }}</span>
                            </div>
                        </flux:table.cell>
                        <flux:table.cell data-label="{{ __('Work') }}" class="md:max-w-80"><span class="admin-truncate">{{ Str::limit(Str::squish($application->works), 140) }}</span></flux:table.cell>
                        <flux:table.cell data-label="{{ __('Received') }}" class="whitespace-nowrap">{{ $application->created_at?->diffForHumans() }}</flux:table.cell>
                        <flux:table.cell data-label="{{ __('Status') }}"><flux:badge size="sm" :color="$colors[$application->status]">{{ $labels[$application->status] }}</flux:badge></flux:table.cell>
                        <flux:table.cell data-label="{{ __('Reviewed') }}">{{ $application->reviewed_at ? trim(($application->reviewer->name ?? '').' '.$application->reviewed_at->diffForHumans()) : '—' }}</flux:table.cell>
                        <flux:table.cell data-label="{{ __('Actions') }}" class="admin-actions">
                            <div class="flex md:justify-end">
                                <x-cta variant="secondary" wire:click="open({{ $application->id }})" :aria-label="__('Review the application from :name', ['name' => $application->name])">{{ __('Review') }}</x-cta>
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="6">
                            @if ($search === '' && $statusFilter === 'pending')
                                <x-admin-empty icon="inbox" :title="__('Nothing waiting')" :description="__('New applications from the Publish on Bookflix page appear here.')" />
                            @else
                                <x-admin-empty icon="inbox" :title="__('No applications match')" :description="__('Try another name or email, or show every status.')" />
                            @endif
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </x-admin-table>

    {{-- One application in full: a flyout (a native modal <dialog>: focus moves in, Escape closes, focus goes back to what opened it). --}}
    <flux:modal name="application" variant="flyout" :closable="false" class="w-full max-w-lg text-ink shadow-overlay!" x-on:close="$wire.openId && $wire.close()">
        @if ($opened = $this->opened)
            <form wire:submit="save" class="flex min-h-full flex-col gap-5">
                <div class="flex items-start justify-between gap-4">
                    <flux:heading size="xl" level="2" tabindex="-1" autofocus class="min-w-0 wrap-anywhere outline-none">{{ $opened->name }}</flux:heading>
                    <flux:modal.close>
                        <x-cta variant="secondary" type="button" icon="x-mark" :aria-label="__('Close')" class="-me-2 -mt-2 bg-transparent! hover:bg-surface-card!" />
                    </flux:modal.close>
                </div>

                <dl class="space-y-4 text-body">
                    @foreach (array_filter([
                        __('Email') => $opened->email,
                        __('Received') => $opened->created_at?->format('j F Y, H:i').' UTC',
                        __('Work') => $opened->works,
                        __('Links') => $opened->links,
                        __('Rights they hold') => $opened->rights_held,
                    ]) as $term => $detail)
                        <div>
                            <dt class="text-meta text-ink-subtle">{{ $term }}</dt>
                            <dd class="mt-1 wrap-anywhere whitespace-pre-line text-ink">{{ $detail }}</dd>
                        </div>
                    @endforeach
                </dl>
                <p class="text-meta text-ink-subtle">{{ __('Links are shown as text on purpose: check an address before you open it.') }}</p>

                <flux:select wire:model="reviewStatus" :label="__('Status')">
                    @foreach ($labels as $value => $label)
                        <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>

                <flux:textarea wire:model="reviewNote" :label="__('Note')" :description="__('Only admins see this.')" rows="4" maxlength="5000" />

                <div class="mt-auto flex flex-wrap items-center justify-end gap-3 border-t border-hairline pt-5">
                    <x-cta variant="outline" type="button" wire:click="close">{{ __('Cancel') }}</x-cta>
                    <x-cta variant="primary" type="submit">{{ __('Save') }}</x-cta>
                </div>
            </form>
        @endif
    </flux:modal>
</section>
