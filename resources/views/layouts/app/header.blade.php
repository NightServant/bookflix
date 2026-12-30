<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-canvas text-ink antialiased">
        {{-- Parked above the viewport until focused, then it sits over the header at the logo's gutter. --}}
        <a
            href="#main"
            class="focus-ring fixed start-gutter top-2 z-50 flex -translate-y-20 opacity-0 focus:translate-y-0 focus:opacity-100 min-h-11 items-center rounded-control border border-hairline bg-surface-card px-4 text-meta text-ink shadow-lg"
        >{{ __('Skip to content') }}</a>

        {{-- Without scripts there is no toast: a plain form that comes back (the no-JS Add to Library, Task 6.8) says how it went here instead. --}}
        @if ($errors->any() || session('toast'))
            <noscript>
                <p role="{{ $errors->any() ? 'alert' : 'status' }}" data-test="no-script-message" class="border-b border-hairline bg-surface-card px-gutter py-3 text-meta text-ink">{{ $errors->first() ?: session('toast') }}</p>
            </noscript>
        @endif

        {{-- Over a band the header is translucent (the band runs under it); otherwise it is the solid canvas. --}}
        <flux:header wire:transition.navigate="site-header" @class(['border-b border-hairline px-gutter!', 'relative z-20 -mb-14 bg-canvas/70 backdrop-blur-md' => $band ?? false, 'bg-canvas' => ! ($band ?? false)])>
            @auth
                <x-app-logo href="{{ route('home') }}" wire:navigate data-test="logo" />

                <flux:navbar class="-mb-px ms-6 max-lg:hidden">
                    @foreach (App\Support\PrimaryNavigation::items()->where('desktop', '!==', false) as $item)
                        <flux:navbar.item :icon="$item['icon']" :href="route($item['route'])" :current="request()->routeIs(...$item['active'])" wire:navigate>
                            {{ __($item['label']) }}
                        </flux:navbar.item>
                    @endforeach
                </flux:navbar>

                <flux:spacer />

                <x-command-palette class="me-2 max-sm:hidden" />

                <x-desktop-user-menu />
            @else
                {{-- A guest reaches only the public story pages through this shell (P6-R5, P6-R15): the logo goes to the landing page, and the
                     reader's destinations, search and account menu give way to the two ways in. --}}
                <x-app-logo href="{{ route('landing') }}" data-test="logo" />

                <flux:spacer />

                <div data-test="guest-header-actions" class="flex items-center gap-3 max-sm:gap-2">
                    <x-cta variant="secondary" :href="route('login')" class="max-sm:hidden">{{ __('Sign in') }}</x-cta>
                    <x-cta :href="route('register')">{{ __('Get started') }}</x-cta>
                </div>
            @endauth
        </flux:header>

        {{ $slot }}

        {{-- Data a page ships once with its first load (see <x-filter-islands>); a Livewire update never re-sends it. --}}
        @stack('islands')

        @auth
            <x-bottom-nav />
        @endauth

        {{-- Hears the `library-add` event of the Add to Library buttons (<x-library-add>) and adds the story. --}}
        <livewire:library-listener />

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        {{-- A redirect that carries a `toast` (e.g. the reader sending someone back to the story) shows it once the page is up. --}}
        @if (session('toast'))
            <div x-data x-init="$nextTick(() => $flux.toast({ text: @js(session('toast')) }))" hidden></div>
        @endif

        @livewireScriptConfig
        {{-- Flux's script is bundled into app.js (static, compressed, no parser-blocking tag); this keeps the rest of @fluxScripts. --}}
        @php(app('livewire')->forceAssetInjection())
    </body>
</html>
