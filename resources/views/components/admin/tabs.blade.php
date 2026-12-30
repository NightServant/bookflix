@props(['items'])

{{--
    The pages of an admin section as link tabs (A6, D2-9): each keeps its own URL, so a bookmark still opens it. `items` are
    {label, route, badge?, active?, current?}; the current one is `current` when given, else the page whose route matches `active` (or `route`).
    On a phone the row scrolls sideways, so the current tab is brought into view when the page opens.
--}}
<nav
    aria-label="{{ __('Section pages') }}"
    data-test="admin-tabs"
    x-data
    x-init="$nextTick(() => { const tab = $el.querySelector('[aria-current]'); if (tab) $el.scrollLeft += tab.getBoundingClientRect().right - $el.getBoundingClientRect().right + 4 })"
    {{ $attributes->class('-mx-1 flex gap-1 overflow-x-auto border-b border-hairline px-1 [scrollbar-width:none]') }}
>
    @foreach ($items as $item)
        @php
            $current = $item['current'] ?? request()->routeIs(...($item['active'] ?? [$item['route']]));
            $badge = (int) ($item['badge'] ?? 0);
        @endphp
        <a
            href="{{ route($item['route']) }}"
            wire:navigate
            @if ($current) aria-current="page" @endif
            @class([
                'focus-ring -mb-px inline-flex min-h-11 shrink-0 items-center gap-2 rounded-t-control border-b-2 px-3 text-meta font-medium whitespace-nowrap transition-colors',
                'border-ink text-ink' => $current,
                'border-transparent text-ink-subtle hover:text-ink' => ! $current,
            ])
        >
            {{ $item['label'] }}
            @if ($badge > 0)
                <span class="rounded-control bg-surface-input px-1.5 text-legal tabular-nums text-ink">{{ Illuminate\Support\Number::format($badge) }}</span>
            @endif
        </a>
    @endforeach
</nav>
