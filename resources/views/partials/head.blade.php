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

<meta property="og:site_name" content="{{ $siteName }}">
<meta property="og:type" content="website">
<meta property="og:title" content="{{ $formattedTitle }}">
<meta property="og:description" content="{{ $metaDescription }}">

<link rel="icon" href="/favicon.ico" sizes="any">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">

@fonts

@vite(['resources/css/app.css', 'resources/js/app.js'])
<script nonce="{{ Vite::cspNonce() }}">window.localStorage.setItem('flux.appearance', 'dark')</script>
{{-- Flux's appearance script is inline, so it is given this request's nonce explicitly. --}}
@fluxAppearance(['nonce' => Vite::cspNonce()])
