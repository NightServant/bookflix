<meta charset="utf-8" />
{{-- `viewportFit` lets a layout draw under the safe areas so it can pad its own fixed bars with env(safe-area-inset-*): only the landing page does (P4-R10). --}}
<meta name="viewport" content="width=device-width, initial-scale=1.0{{ ($viewportFit ?? false) ? ', viewport-fit=cover' : '' }}" />

@php
    // One title and one description per page (Task 6.1): "{Page} | Bookflix", and the page's own description, else the one its route has in
    // `bookflix.seo.descriptions` (a route name holds dots, so the map is read as an array, not through config's dot path), else the site's.
    $siteName = config('app.name', 'Bookflix');
    $formattedTitle = filled($title ?? null) ? $title.' | '.$siteName : $siteName;
    $routeName = request()->route()?->getName();
    $metaDescription = filled($description ?? null)
        ? $description
        : ((array) config('bookflix.seo.descriptions', []))[$routeName] ?? config('bookflix.seo.default_description');
@endphp

<title>{{ $formattedTitle }}</title>
<meta name="description" content="{{ $metaDescription }}">
<link rel="canonical" href="{{ url()->current() }}">

{{-- Share tags (Task 6.2): every page shares as the site card unless it passes its own `ogImage` (1200 by 630). --}}
<meta property="og:site_name" content="{{ $siteName }}">
<meta property="og:type" content="website">
<meta property="og:url" content="{{ url()->current() }}">
<meta property="og:title" content="{{ $formattedTitle }}">
<meta property="og:description" content="{{ $metaDescription }}">
<meta property="og:image" content="{{ $ogImage ?? asset('og-image.png') }}">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta property="og:image:alt" content="{{ __('Bookflix. Your Library. Every Story.') }}">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="{{ $formattedTitle }}">
<meta name="twitter:description" content="{{ $metaDescription }}">
<meta name="twitter:image" content="{{ $ogImage ?? asset('og-image.png') }}">

<link rel="icon" href="/favicon.ico" sizes="any">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">
<link rel="manifest" href="/site.webmanifest">
<meta name="theme-color" content="#000000">

@fonts

@vite(['resources/css/app.css', 'resources/js/app.js'])
<script nonce="{{ Vite::cspNonce() }}">window.localStorage.setItem('flux.appearance', 'dark')</script>
{{-- Flux's appearance script is inline, so it is given this request's nonce explicitly. --}}
@fluxAppearance(['nonce' => Vite::cspNonce()])

{{--
    Vercel Web Analytics (P6-R24), served from this site's own domain, so the CSP needs nothing new; the inline queue carries this request's
    nonce. Before a view is sent its address loses the query string and the rest of a masked path becomes "[hidden]" (config
    `bookflix.analytics`). The script also sends `document.referrer`, which beforeSend cannot change, so a same-site referrer (a reset link
    with its token and email, a conversation) is reduced the same way first; another site's is only its origin already. It counts
    client-side page changes too, so `data-navigate-once` keeps wire:navigate from loading it twice. The admin layout passes `analytics: false`.
--}}
@if (config('bookflix.analytics.vercel') && ($analytics ?? true))
    <script nonce="{{ Vite::cspNonce() }}" data-navigate-once data-analytics>
        (function () {
            var masked = @json(array_values((array) config('bookflix.analytics.masked_paths')));

            function clean(address) {
                var url = new URL(address, window.location.origin);
                var path = url.pathname;

                for (var i = 0; i < masked.length; i++) {
                    if (path.indexOf(masked[i]) === 0 && path.length > masked[i].length) {
                        path = masked[i] + '[hidden]';
                        break;
                    }
                }

                return url.origin + path;
            }

            var referrer = document.referrer;

            if (referrer !== '' && new URL(referrer).origin === window.location.origin) {
                var cleaned = clean(referrer);

                Object.defineProperty(document, 'referrer', { configurable: true, get: function () { return cleaned; } });
            }

            window.va = window.va || function () { (window.vaq = window.vaq || []).push(arguments); };
            window.va('beforeSend', function (event) {
                event.url = clean(event.url);

                return event;
            });
        })();
    </script>
    <script defer src="{{ config('bookflix.analytics.script') }}" data-navigate-once></script>
@endif
