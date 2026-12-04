{{--
    The head of an admin table page (A4): its stat cards beside its chart from 1024px, the cards above the chart below that. `stats` holds the
    <x-admin.stat-card>s (two a row; an odd last one spans the row), `chart` the one <x-admin.chart-card>.
--}}
<div {{ $attributes->class('mt-6 grid gap-4 lg:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]') }}>
    <div data-test="admin-stats" class="grid min-w-0 grid-cols-2 content-start gap-4 [&>:nth-child(odd):last-child]:col-span-2">
        {{ $stats }}
    </div>

    {{ $chart }}
</div>
