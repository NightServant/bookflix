{{--
    The admin shell: a sidebar with the admin's account at the top (avatar, name, Settings, Sign out) and the five places an admin works in
    (config `bookflix.admin_navigation`, A6), and a top bar with a menu button that opens it as a drawer on small screens. A place with several
    pages shows them as link tabs above the page. It carries what an admin needs from the reader shell (skip link, head, toasts, the islands
    stack) and none of the reader pieces (top navbar, bottom nav, command palette, library listener). Chosen by layouts/app for any admin account.
--}}
@php
    $counts = \App\Admin\AdminCounts::get();
    $admin = auth()->user();
    $badge = fn (array $item): int => collect((array) ($item['count'] ?? []))->sum(fn (string $key): int => (int) ($counts[$key] ?? 0));
    $section = collect(config('bookflix.admin_navigation'))->first(fn (array $item): bool => request()->routeIs(...$item['active']));
    $tabs = collect($section['tabs'] ?? [])->map(fn (array $tab): array => [...$tab, 'badge' => $badge($tab)])->all();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head', ['analytics' => false])
    </head>
    <body class="min-h-screen bg-canvas text-ink antialiased">
        <a
            href="#main"
            data-skip-link
            class="focus-ring fixed start-gutter top-2 z-50 flex -translate-y-20 opacity-0 focus:translate-y-0 focus:opacity-100 min-h-11 items-center rounded-control border border-hairline bg-surface-card px-4 text-meta text-ink shadow-lg"
        >{{ __('Skip to content') }}</a>

        {{-- While the drawer is open on a phone, Tab and Shift+Tab go round its links and buttons and the page behind it is inert. Escape closes the drawer (Flux closes it only from its buttons) and gives focus back to the menu button that opened it; opening moves focus to the first link and locks the page behind it (both focus moves wait for the next frame, not Alpine's $nextTick, and re-check the drawer's state first: in CI a held $nextTick from opening fired after Escape had closed the drawer and took focus back into it. After Escape, focus is pulled out of the closed drawer for up to 10 frames, because something can still move it back to the link it left; a closed drawer never keeps focus, and focus the person moved elsewhere is left alone) (the lock keeps the page from jumping when the scrollbar disappears, and is lifted whenever the drawer closes, the window grows past the drawer breakpoint, or a link in the drawer navigates to a new page: the new layout clears it when it starts). --}}
        <flux:sidebar sticky collapsible="mobile" x-init="document.documentElement.style.overflow = ''; document.documentElement.style.paddingRight = ''; new MutationObserver(() => { if (! $el.isConnected) { return } const open = $el.hasAttribute('data-flux-sidebar-on-mobile') && ! $el.hasAttribute('data-flux-sidebar-collapsed-mobile'); const root = document.documentElement; const gap = open ? window.innerWidth - root.clientWidth : 0; root.style.paddingRight = gap > 0 ? gap + 'px' : ''; root.style.overflow = open ? 'hidden' : ''; for (const behind of document.querySelectorAll('[data-skip-link], [data-flux-header], [data-flux-main]')) { behind.inert = open } if (open) { requestAnimationFrame(() => { if ($el.hasAttribute('data-flux-sidebar-on-mobile') && ! $el.hasAttribute('data-flux-sidebar-collapsed-mobile')) { $el.querySelector('nav a').focus() } }) } }).observe($el, { attributes: true, attributeFilter: ['data-flux-sidebar-collapsed-mobile', 'data-flux-sidebar-on-mobile'] })" class="border-e border-hairline bg-surface-deep lg:bg-canvas" :aria-label="__('Admin')" x-on:keydown.window="if ($event.key !== 'Tab' || ! $el.hasAttribute('data-flux-sidebar-on-mobile') || $el.hasAttribute('data-flux-sidebar-collapsed-mobile')) { return } const stops = [...$el.querySelectorAll('a[href], button:not([disabled])')].filter((stop) => stop.getClientRects().length > 0); const first = stops[0]; const last = stops[stops.length - 1]; const active = document.activeElement; if (! $el.contains(active) || ($event.shiftKey && active === first) || (! $event.shiftKey && active === last)) { $event.preventDefault(); ($event.shiftKey ? last : first).focus() }" x-on:keydown.escape.window="if ($el.hasAttribute('data-flux-sidebar-on-mobile') && ! $el.hasAttribute('data-flux-sidebar-collapsed-mobile')) { $el.querySelector('[data-flux-sidebar-collapse] button').click(); const toggle = document.querySelector('[data-flux-sidebar-toggle]'); let frames = 0; const settle = () => { const active = document.activeElement; if ($el.hasAttribute('data-flux-sidebar-collapsed-mobile') && active !== toggle && (! active || active === document.body || $el.contains(active))) { toggle.focus() } if (++frames < 10) { requestAnimationFrame(settle) } }; requestAnimationFrame(settle) }">
            <flux:sidebar.header>
                <span class="flex items-center gap-2">
                    <x-app-logo :href="route('admin.index')" wire:navigate data-test="logo" />
                    <flux:badge size="sm" color="zinc">{{ __('Admin') }}</flux:badge>
                </span>
                <flux:sidebar.collapse class="focus-ring min-h-11 min-w-11 lg:hidden" :aria-label="__('Close menu')" />
            </flux:sidebar.header>

            {{-- The account, first (A6): a large avatar, the name, and Settings and Sign out under it, all centred in the sidebar (P5-R36). --}}
            <div class="flex flex-col items-center gap-3 border-b border-hairline px-2 pt-2 pb-4 text-center" data-test="admin-account">
                <flux:avatar size="xl" class="shrink-0" :name="$admin->name" :initials="$admin->initials()" :src="$admin->avatarUrl()" />
                <div class="w-full min-w-0">
                    <p class="truncate text-body font-medium text-ink" title="{{ $admin->name }}">{{ $admin->name }}</p>
                    <div class="flex flex-wrap items-center justify-center gap-x-1 text-meta text-ink-subtle">
                        <a href="{{ route('admin.settings') }}" wire:navigate @if (request()->routeIs('admin.settings')) aria-current="page" @endif class="focus-ring inline-flex min-h-11 items-center rounded-control px-1 hover:text-ink aria-[current=page]:text-ink" data-test="admin-settings-link">{{ __('Settings') }}</a>
                        <span aria-hidden="true">·</span>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="focus-ring inline-flex min-h-11 cursor-pointer items-center rounded-control px-1 hover:text-ink" data-test="logout-button">{{ __('Sign out') }}</button>
                        </form>
                    </div>
                </div>
            </div>

            <flux:sidebar.nav :aria-label="__('Admin sections')">
                @foreach (config('bookflix.admin_navigation') as $item)
                    @include('layouts.admin-item', ['count' => $badge($item)])
                @endforeach
            </flux:sidebar.nav>
        </flux:sidebar>

        <flux:header wire:transition.navigate="site-header" class="border-b border-hairline bg-canvas px-4! lg:hidden">
            <flux:sidebar.toggle class="focus-ring min-h-11 min-w-11 lg:hidden" icon="bars-2" inset="left" :aria-label="__('Open menu')" />
            <x-app-logo :href="route('admin.index')" wire:navigate class="ms-2" data-test="logo" />
            <flux:spacer />
            <a href="{{ route('admin.settings') }}" wire:navigate class="focus-ring inline-flex min-h-11 min-w-11 items-center justify-center rounded-control" aria-label="{{ __('Settings') }}">
                <flux:avatar size="sm" :name="$admin->name" :initials="$admin->initials()" :src="$admin->avatarUrl()" />
            </a>
        </flux:header>

        <main id="main" tabindex="-1" wire:transition.navigate data-flux-main class="min-w-0 px-4 pb-12 outline-none [grid-area:main] sm:px-6 lg:px-10">
            {{-- The pages of the current place, as link tabs (each keeps its URL); a place with one page has none. --}}
            @if ($tabs !== [])
                <x-admin.tabs :items="$tabs" class="mt-6" />
            @endif

            {{-- A page under a tab (a record's edit page) gets the way up as a trail: the tab, then this page (P6-R17). --}}
            <x-breadcrumbs :items="\App\Admin\AdminTrail::for(request()->route()?->getName(), $title ?? null)" class="mt-4" />

            {{ $slot }}
        </main>

        {{-- Data a page ships once with its first load (see <x-filter-islands>); a Livewire update never re-sends it. --}}
        @stack('islands')

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @livewireScriptConfig
        @php(app('livewire')->forceAssetInjection())
    </body>
</html>
