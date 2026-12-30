@props(['label', 'paginator' => null, 'noun' => null])

{{--
    An admin table (A4): the `admin-table` styles (muted headers over a hairline; below 768px each row a card whose cells carry their column's name,
    resources/css/app.css), in a region that can scroll sideways if a wide table needs it: Flux's own scroll area is not reachable by keyboard, so
    the scrolling happens here, on a focusable, named region (the region is `relative`, so a screen-reader-only span in a header cell is clipped
    with the rest and cannot widen the page). With a `paginator`, a footer says which rows are shown, of how many `noun` (`'pair|pairs'`, picked by the total), beside the pager.
    While the rows change a skeleton stands in for them. `$refreshes` is what changes them: the search, the sort, the pager and every admin page's
    filters. A row's own action (accept, edit) is not in it, so the table stays put under an open drawer.
--}}
@php($refreshes = 'search, sort, sortBy, nextPage, previousPage, gotoPage, $set, role, source, type, reason, severity, trashed, format, classCode, band')

<div {{ $attributes->class('min-w-0') }}>
    <div role="region" tabindex="0" aria-label="{{ $label }}" class="admin-table focus-ring relative overflow-x-auto rounded-control [&_ui-table-scroll-area]:overflow-visible">
        <x-refreshing :target="$refreshes">
            {{ $slot }}

            <x-slot:skeleton><x-skeleton.table /></x-slot:skeleton>
        </x-refreshing>
    </div>

    @if ($paginator && $paginator->total() > 0)
        <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
            <p class="text-meta text-ink-subtle tabular-nums" data-test="admin-table-count">
                {{ __('Showing :from–:to of :total :noun', [
                    'from' => Illuminate\Support\Number::format($paginator->firstItem()),
                    'to' => Illuminate\Support\Number::format($paginator->lastItem()),
                    'total' => Illuminate\Support\Number::format($paginator->total()),
                    'noun' => trans_choice($noun ?? __('row|rows'), $paginator->total()),
                ]) }}
            </p>
            <x-pager :paginator="$paginator" class="justify-end" />
        </div>
    @endif
</div>
