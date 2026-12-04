{{--
    Other services (ledger inventory 5). The list is App\Legal\ThirdParties::all(), read from this deployment's config at render time
    (P3-R3), so a service that is switched off is not listed. Fonts are self-hosted (P3-R1); there is no error-tracking or CDN service in
    the code, and analytics is Vercel Web Analytics while it is on (P6-R24; re-check the ledger before each release).
--}}
<x-legal.section id="third-parties" :title="__('Other services')">
    <p>{{ __('Bookflix uses these services, each only as far as it needs to. The list comes from this Bookflix\'s own settings.') }}</p>

    <div class="space-y-4">
        @foreach (\App\Legal\ThirdParties::all() as $party)
            <div class="rounded-card bg-surface-deep p-5" data-party="{{ $party['key'] }}">
                <h3 class="text-body font-medium text-ink">{{ $party['name'] }}</h3>
                <dl class="mt-3 grid gap-x-6 gap-y-2 text-meta sm:grid-cols-[8rem_minmax(0,1fr)]">
                    @if ($party['hosts'] !== [])
                        <dt class="text-ink">{{ __('Address') }}</dt>
                        <dd class="break-words">{{ implode(', ', $party['hosts']) }}</dd>
                    @endif
                    <dt class="text-ink">{{ __('What it does') }}</dt>
                    <dd>{{ $party['role'] }}</dd>
                    <dt class="text-ink">{{ __('What it gets') }}</dt>
                    <dd>{{ $party['data'] }}</dd>
                </dl>
            </div>
        @endforeach
    </div>

    @if (config('bookflix.analytics.vercel'))
        <p>{{ __('Bookflix serves its own fonts, so your browser contacts no font service. Bookflix uses no advertising or error-tracking service, and its analytics sets no cookies.') }}</p>
    @else
        <p>{{ __('Bookflix serves its own fonts, so your browser contacts no font service. Bookflix uses no analytics, advertising or error-tracking service.') }}</p>
    @endif
    <p>{{ __('Some of these services keep or handle data on servers outside the Philippines. Bookflix stays responsible for your data when one of them handles it, as the Data Privacy Act requires.') }}</p>

    @if (filled(config('bookflix.legal.hosting_provider')))
        <p>{{ __('Bookflix and its database are hosted by :provider.', ['provider' => config('bookflix.legal.hosting_provider')]) }}</p>
    @else
        {{-- TODO(owner): hosting and database provider (BOOKFLIX_LEGAL_HOSTING). --}}
    @endif
</x-legal.section>
