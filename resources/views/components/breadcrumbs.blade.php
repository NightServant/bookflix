@props(['items' => [], 'leaf' => null])

@php
    /*
     * The trail as a list of [label, url or null]; the last item is the current page (no link). `leaf` names one more step for the
     * structured data only (P6-R10: a story's visible trail ends at its shelf, its BreadcrumbList ends at the story).
     *
     * @var list<array{0: string, 1: ?string}> $items
     */
    $items = array_values($items);
    $last = array_key_last($items);
    $hasMiddle = count($items) > 2;

    $schemaItems = $items;
    if (filled($leaf)) {
        $schemaItems[] = [$leaf, null];
    }

    $schema = [
        '@context' => 'https://schema.org',
        '@type' => 'BreadcrumbList',
        'itemListElement' => array_map(
            fn (array $item, int $index): array => array_filter([
                '@type' => 'ListItem',
                'position' => $index + 1,
                'name' => $item[0],
                'item' => filled($item[1] ?? null) ? url($item[1]) : null,
            ], fn ($value) => $value !== null),
            $schemaItems,
            array_keys($schemaItems),
        ),
    ];
@endphp

{{--
    A breadcrumb trail (Task 6.4) and its BreadcrumbList structured data, in a script with this request's CSP nonce; @json escapes "<", ">",
    "&" and quotes, so a title cannot close the script. On a phone the middle crumbs fold into one ellipsis, so the trail stays on one line:
    first, …, current. Empty items render nothing.
--}}
@if ($items !== [])
    <nav aria-label="{{ __('Breadcrumb') }}" {{ $attributes }}>
        <ol class="flex flex-nowrap items-center text-meta sm:flex-wrap">
            @foreach ($items as $index => [$label, $url])
                @if ($index === $last)
                    <li class="flex min-w-0 items-center">
                        @if ($index > 0)
                            <flux:icon.chevron-right variant="micro" class="mx-1 shrink-0 text-ink-muted" />
                        @endif
                        <span aria-current="page" class="truncate text-ink">{{ $label }}</span>
                    </li>
                @elseif ($index === 0)
                    <li class="flex shrink-0 items-center">
                        <a href="{{ $url }}" wire:navigate class="focus-ring inline-flex min-h-11 items-center rounded-control text-link hover:underline">{{ $label }}</a>
                    </li>

                    @if ($hasMiddle)
                        <li class="flex items-center sm:hidden" aria-hidden="true">
                            <flux:icon.chevron-right variant="micro" class="mx-1 text-ink-muted" />
                            <span class="text-ink-subtle">…</span>
                        </li>
                    @endif
                @else
                    <li class="hidden items-center sm:flex">
                        <flux:icon.chevron-right variant="micro" class="mx-1 text-ink-muted" />
                        <a href="{{ $url }}" wire:navigate class="focus-ring inline-flex min-h-11 items-center rounded-control text-link hover:underline">{{ $label }}</a>
                    </li>
                @endif
            @endforeach
        </ol>
    </nav>

    <script type="application/ld+json" nonce="{{ Vite::cspNonce() }}">@json($schema, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)</script>
@endif
