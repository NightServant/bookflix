{{--
    The head of an admin table page (A4, P5-R39). From 1536px the stat cards sit beside the chart, and the two columns are the same height: the
    cards' rows share the chart's height (or the chart's card stretches to theirs); two cards there stack, one a row, rather than stand as two tall
    columns. Below that, on small and default laptop screens too, it is
    one column: the cards, then the chart at full width. The cards make one row from 1280px, go two a row from 640px (an odd last one spans
    the row) and one a row on a phone, so each figure keeps its large size (P5-R40). Every card is the height of the tallest. `stats` holds
    the <x-admin.stat-card>s, `chart` the one <x-admin.chart-card>.
--}}
<div {{ $attributes->class('mt-6 grid gap-4 2xl:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]') }}>
    <div data-test="admin-stats" class="grid min-w-0 auto-rows-fr grid-cols-1 gap-4 sm:grid-cols-2 sm:[&>:nth-child(odd):last-child]:col-span-2 xl:flex xl:[&>*]:flex-1 xl:[&>*]:basis-0 2xl:grid 2xl:[&:has(>:nth-child(2):last-child)]:grid-cols-1">
        {{ $stats }}
    </div>

    {{ $chart }}
</div>
