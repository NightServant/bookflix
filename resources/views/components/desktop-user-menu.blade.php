<flux:dropdown position="bottom" align="start" class="min-w-0">
    <flux:sidebar.profile
        :name="auth()->user()->name"
        :initials="auth()->user()->initials()"
        :avatar="auth()->user()->avatarUrl()"
        icon:trailing="chevrons-up-down"
        data-test="sidebar-menu-button"
        class="min-h-11 max-w-56 max-sm:[&>span]:hidden"
        :aria-label="__('Account menu for :name', ['name' => auth()->user()->name])"
    />

    <flux:menu class="shadow-overlay!">
        <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
            <flux:avatar
                :name="auth()->user()->name"
                :initials="auth()->user()->initials()"
                :src="auth()->user()->avatarUrl()"
            />
            <div class="grid flex-1 text-start text-sm leading-tight">
                <flux:heading class="truncate">{{ auth()->user()->name }}</flux:heading>
                <flux:text class="truncate">{{ auth()->user()->email }}</flux:text>
            </div>
        </div>
        <flux:menu.separator />
        <flux:menu.radio.group>
            <flux:menu.item :href="route('settings.edit')" icon="cog" wire:navigate class="min-h-11!">
                {{ __('Settings') }}
            </flux:menu.item>
            @can('access-admin')
                <flux:menu.item :href="route('admin.index')" icon="shield-check" wire:navigate class="min-h-11!">
                    {{ __('Admin') }}
                </flux:menu.item>
            @endcan
            <form method="POST" action="{{ route('logout') }}" class="w-full">
                @csrf
                <flux:menu.item
                    as="button"
                    type="submit"
                    icon="arrow-right-start-on-rectangle"
                    class="min-h-11! w-full cursor-pointer"
                    data-test="logout-button"
                >
                    {{ __('Log out') }}
                </flux:menu.item>
            </form>
        </flux:menu.radio.group>
    </flux:menu>
</flux:dropdown>
