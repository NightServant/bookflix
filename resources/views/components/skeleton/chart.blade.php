{{-- A chart whose script is on its way: five bars on a baseline, filling the box the canvas will fill. It sits on a card, so its grey is one step up. --}}
<div data-skeleton="chart" aria-hidden="true" {{ $attributes->class('flex size-full flex-col gap-2 [--skeleton-color:var(--color-surface-input)]') }}>
    <div class="flex min-h-0 flex-1 items-end justify-between gap-4 px-4">
        @foreach (['h-1/3', 'h-1/2', 'h-2/5', 'h-3/4', 'h-3/5'] as $height)
            <div class="skeleton flex-1 rounded-t-control {{ $height }}"></div>
        @endforeach
    </div>
    <div class="skeleton h-0.5"></div>
</div>
<span role="status" class="sr-only">{{ __('Loading') }}</span>
