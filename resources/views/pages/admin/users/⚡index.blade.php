<?php

use App\Admin\Metrics\DailySeries;
use App\Livewire\AdminTablePage;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;

/*
 * Users (A4): everyone with an account, newest first, ten a page; a search over the name and email, active or deactivated (`status`), and
 * readers or admins (`role`). Read-only: an account is deactivated by its owner or the system, never deleted here.
 */
new #[Title('Users')] class extends AdminTablePage {
    #[Url]
    public string $status = '';

    #[Url]
    public string $role = '';

    public function boot(): void
    {
        Gate::authorize('access-admin');
    }

    protected function sortable(): array
    {
        return ['name', 'created_at'];
    }

    protected function defaultSort(): string
    {
        return '-created_at';
    }

    protected function filterProperties(): array
    {
        return ['status', 'role'];
    }

    /**
     * Only the columns the table shows are selected, so credentials and two-factor data never leave the database.
     *
     * @return LengthAwarePaginator<int, User>
     */
    #[Computed]
    public function users(): LengthAwarePaginator
    {
        $status = $this->choice($this->status, ['active', 'deactivated'], '');
        $role = $this->choice($this->role, ['reader', 'admin'], '');

        $query = User::query()
            ->select(['id', 'name', 'email', 'email_verified_at', 'is_admin', 'deactivated_at', 'created_at'])
            ->when($status === 'active', fn (Builder $query) => $query->whereNull('deactivated_at'))
            ->when($status === 'deactivated', fn (Builder $query) => $query->whereNotNull('deactivated_at'))
            ->when($role !== '', fn (Builder $query) => $query->where('is_admin', $role === 'admin'))
            ->when($this->like(), fn (Builder $query, string $like) => $query->where(fn (Builder $either) => $either->where('name', 'ilike', $like)->orWhere('email', 'ilike', $like)));

        return $this->paginated($this->ordered($query));
    }

    /**
     * @return array{accounts: int, recent: int, readers: int, admins: int, deactivated: int}
     */
    #[Computed]
    public function stats(): array
    {
        $row = User::query()->toBase()
            ->selectRaw('count(*) as accounts, count(*) filter (where created_at >= ?) as recent', [now()->subDays(30)])
            ->selectRaw('count(*) filter (where not is_admin) as readers, count(*) filter (where is_admin) as admins, count(*) filter (where deactivated_at is not null) as deactivated')
            ->first();

        return [
            'accounts' => (int) $row->accounts,
            'recent' => (int) $row->recent,
            'readers' => (int) $row->readers,
            'admins' => (int) $row->admins,
            'deactivated' => (int) $row->deactivated,
        ];
    }

    /**
     * New reader accounts each day (P5-R8), as on the Overview.
     *
     * @return array{labels: list<string>, datasets: list<array{label: string, data: list<int>}>}
     */
    #[Computed]
    public function chart(): array
    {
        return [
            'labels' => array_keys(DailySeries::days()),
            'datasets' => [['label' => __('Sign-ups'), 'data' => array_values(DailySeries::count(User::query()->where('is_admin', false), 'created_at'))]],
        ];
    }
}; ?>

@php
    $stats = $this->stats;
    $users = $this->users;
    $shownStatus = $this->choice($status, ['active', 'deactivated'], '');
@endphp

<section class="py-8">
    <x-admin-header :title="__('Users')" :description="__('Everyone with an account. Search by name or email to find a person.')" />

    <x-admin.figures>
        <x-slot:stats>
            <x-admin.stat-card :title="__('Accounts')" :value="$stats['accounts']" :subtext="__(':count in the last 30 days', ['count' => Number::format($stats['recent'])])" />
            <x-admin.stat-card :title="__('Readers')" :value="$stats['readers']" />
            <x-admin.stat-card :title="__('Admins')" :value="$stats['admins']" />
            <x-admin.stat-card :title="__('Deactivated')" :value="$stats['deactivated']" :subtext="__('kept, signed out for good')" />
        </x-slot:stats>
        <x-slot:chart>
            <x-admin.chart-card :title="__('Sign-ups')" type="bar" :description="__('New reader accounts each day, the last 30 days.')" :labels="$this->chart['labels']" :datasets="$this->chart['datasets']" />
        </x-slot:chart>
    </x-admin.figures>

    <x-admin-toolbar search="search" :placeholder="__('Search name or email')" class="mt-6">
        <nav aria-label="{{ __('Status') }}" class="flex flex-wrap gap-2">
            @foreach (['' => __('All'), 'active' => __('Active'), 'deactivated' => __('Deactivated')] as $value => $label)
                <x-chip wire:key="status-{{ $value ?: 'all' }}" :href="route('admin.users', array_filter(['status' => $value, 'role' => $role]))" wire:click.prevent="$set('status', '{{ $value }}')" :active="$shownStatus === $value" class="min-h-11 px-4">{{ $label }}</x-chip>
            @endforeach
        </nav>

        <x-slot:filters>
            <div class="w-full sm:w-44">
                <flux:select wire:model.live="role" :aria-label="__('Role')" data-test="role-filter">
                    <flux:select.option value="">{{ __('Every role') }}</flux:select.option>
                    <flux:select.option value="reader">{{ __('Readers') }}</flux:select.option>
                    <flux:select.option value="admin">{{ __('Admins') }}</flux:select.option>
                </flux:select>
            </div>
        </x-slot:filters>
    </x-admin-toolbar>

    <x-admin-table :label="__('Users')" :paginator="$users" :noun="__('account|accounts')" class="mt-4">
        <flux:table>
            <flux:table.columns>
                <flux:table.column sortable :sorted="$this->sortedBy('name')" :direction="$this->sortDirection()" wire:click="sortBy('name')">{{ __('Name') }}</flux:table.column>
                <flux:table.column>{{ __('Email') }}</flux:table.column>
                <flux:table.column sortable :sorted="$this->sortedBy('created_at')" :direction="$this->sortDirection()" wire:click="sortBy('created_at')">{{ __('Joined') }}</flux:table.column>
                <flux:table.column>{{ __('Verified') }}</flux:table.column>
                <flux:table.column>{{ __('Role') }}</flux:table.column>
                <flux:table.column>{{ __('Status') }}</flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @forelse ($users as $user)
                    <flux:table.row wire:key="user-{{ $user->id }}">
                        <flux:table.cell data-label="{{ __('Name') }}" class="md:max-w-56"><span class="admin-truncate font-medium text-ink" title="{{ $user->name }}">{{ $user->name }}</span></flux:table.cell>
                        <flux:table.cell data-label="{{ __('Email') }}" class="md:max-w-64"><span class="admin-truncate" title="{{ $user->email }}">{{ $user->email }}</span></flux:table.cell>
                        <flux:table.cell data-label="{{ __('Joined') }}">{{ $user->created_at->toFormattedDateString() }}</flux:table.cell>
                        <flux:table.cell data-label="{{ __('Verified') }}">{{ $user->email_verified_at ? __('Yes') : __('No') }}</flux:table.cell>
                        <flux:table.cell data-label="{{ __('Role') }}">
                            @if ($user->is_admin)
                                <flux:badge size="sm" color="blue">{{ __('Admin') }}</flux:badge>
                            @else
                                <span class="text-ink-subtle">{{ __('Reader') }}</span>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell data-label="{{ __('Status') }}">
                            @if ($user->deactivated_at)
                                <span>
                                    <flux:badge size="sm" color="zinc">{{ __('Deactivated') }}</flux:badge>
                                    <span class="ms-2 text-meta text-ink-subtle">{{ $user->deactivated_at->toFormattedDateString() }}</span>
                                </span>
                            @else
                                <flux:badge size="sm" color="green">{{ __('Active') }}</flux:badge>
                            @endif
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="6"><x-admin-empty icon="users" :title="__('No users found')" :description="__('Try a different name or email, status or role.')" /></flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </x-admin-table>
</section>
