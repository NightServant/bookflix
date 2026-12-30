@props(['title', 'type' => 'line', 'labels' => [], 'datasets' => [], 'description' => null, 'axis' => null])

{{--
    One chart on an admin page (A4, A5). `labels` are the days (Y-m-d) or names along the bottom; `datasets` are {label, data, stack?, tone?}, one
    number per label; `axis` names what the labels are in the table (Day unless given). Chart.js arrives as its own chunk when the card is drawn
    (resources/js/admin-chart.js), in the token colours, never the brand red. The canvas is hidden from assistive technology: the table under
    it, visually hidden, holds the same numbers.
--}}
@php
    $id = 'chart-'.Illuminate\Support\Str::slug($title);
    $dayLabel = fn (string $label): string => preg_match('/^\d{4}-\d{2}-\d{2}$/', $label) === 1 ? Illuminate\Support\Carbon::parse($label)->format('M j') : $label;
    $shown = array_map($dayLabel, array_map('strval', $labels));
@endphp

<section data-test="admin-chart" aria-labelledby="{{ $id }}-title" {{ $attributes->class('flex min-w-0 flex-col rounded-card bg-surface-card p-5') }}>
    <h2 id="{{ $id }}-title" class="text-lead text-ink">{{ $title }}</h2>
    @if ($description)
        <p class="mt-1 text-meta text-ink-subtle text-pretty">{{ $description }}</p>
    @endif

    <div
        wire:ignore
        x-data="adminChart(@js(['type' => $type === 'bar' ? 'bar' : 'line', 'labels' => $shown, 'datasets' => array_values($datasets)]))"
        class="relative mt-4 h-56 w-full max-w-full min-w-0"
    >
        <canvas x-ref="canvas" aria-hidden="true"></canvas>
        <div x-show="! drawn" class="absolute inset-0"><x-skeleton.chart /></div>
    </div>

    {{-- In a visually hidden box: a table is never narrower than its widest cell, so it cannot carry sr-only itself. --}}
    <div class="sr-only">
        <table>
            <caption>{{ $title }}</caption>
            <thead>
                <tr>
                    <th scope="col">{{ $axis ?? __('Day') }}</th>
                    @foreach ($datasets as $dataset)
                        <th scope="col">{{ $dataset['label'] }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($shown as $index => $label)
                    <tr>
                        <th scope="row">{{ $label }}</th>
                        @foreach ($datasets as $dataset)
                            <td>{{ $dataset['data'][$index] ?? 0 }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>
