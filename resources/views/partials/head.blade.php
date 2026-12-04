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
