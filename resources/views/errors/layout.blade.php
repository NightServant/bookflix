{{--
    The shell of every error page (Task 6.3, P6-R1). It touches no session, sign-in or database state: an unmatched address runs no `web`
    middleware, and a 500 or 503 may be the database itself failing. The header is only the logo, to the landing page (which sends a
    signed-in reader home). Sections: `title` (the tab), `code`, `heading`, `body` (the sentence under it), `actions` (beside Go home) and
    `extra` (below, the 404's search and shelves).
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head', ['title' => trim($__env->yieldContent('title')), 'description' => trim($__env->yieldContent('heading'))])
        <meta name="robots" content="noindex">
    </head>
    <body class="min-h-screen bg-canvas text-ink antialiased">
        <a
            href="#main"
            class="focus-ring fixed start-gutter top-2 z-50 flex -translate-y-20 opacity-0 focus:translate-y-0 focus:opacity-100 min-h-11 items-center rounded-control border border-hairline bg-surface-card px-4 text-meta text-ink"
        >{{ __('Skip to content') }}</a>

        <header class="flex min-h-16 items-center border-b border-hairline px-gutter">
            <x-app-logo :href="route('landing')" data-test="logo" />
        </header>

        <main id="main" tabindex="-1" class="px-gutter py-12 outline-hidden md:py-20">
            <div class="max-w-2xl">
                <p class="text-legal tabular-nums text-ink-subtle" data-test="error-code">{{ __('Error :code', ['code' => trim($__env->yieldContent('code'))]) }}</p>
                <h1 class="mt-3 text-section tracking-tight text-balance text-ink md:text-title">@yield('heading')</h1>
                <p class="mt-4 max-w-prose text-body text-ink-subtle text-pretty">@yield('body')</p>

                <div class="mt-8 flex flex-wrap gap-3">
                    <x-cta icon="home" :href="route('landing')" data-test="error-home">{{ __('Go home') }}</x-cta>
                    @yield('actions')
                </div>
            </div>

            @yield('extra')
        </main>

        @livewireScriptConfig
    </body>
</html>
