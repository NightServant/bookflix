{{--
    The head of an admin table page (A4, P5-R39). From 1536px the stat cards sit beside the chart, and the two columns are the same height: the
    cards' rows share the chart's height (or the chart's card stretches to theirs). Below that, on small and default laptop screens too, it is
    one column: the cards, then the chart at full width. The cards make one row from 1280px and go two a row below it (an odd last one spans
    the row), where a figure like "Succeeded" would break in a quarter of the width. Every card is the height of the tallest. `stats` holds
    the <x-admin.stat-card>s, `chart` the one <x-admin.chart-card>.
--}}
<div {{ $attributes->class('mt-6 grid gap-4 2xl:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]') }}>
    <div data-test="admin-stats" class="grid min-w-0 auto-rows-fr grid-cols-2 gap-4 [&>:nth-child(odd):last-child]:col-span-2 xl:flex xl:[&>*]:flex-1 xl:[&>*]:basis-0 2xl:grid">
        {{ $stats }}
    </div>

    {{ $chart }}
</div>
