{{--
    The assistant's Usage page (assistant.usage), in the main column beside the chat list: the reader's two AI limits, today's and this week's,
    each as a row on the band (no cards): what share is used, a meter, and when it starts over in their own time zone (BudgetGuard::allowances()).
--}}
@php
    $rows = [
        ['allowance' => $allowances['day'], 'label' => __('Today')],
        ['allowance' => $allowances['week'], 'label' => __('This week')],
    ];
@endphp

<div class="mx-auto w-full max-w-[880px]">
    <h2 class="text-section text-ink">{{ __('Usage') }}</h2>
    <p class="mt-2 max-w-[62ch] text-body text-ink-subtle text-pretty">
        {{ __('Each answer from the assistant uses part of your allowance, and AI help in Search and recommendations uses a little. When a limit runs out, Search and recommendations keep working without it.') }}
    </p>

    <ul class="mt-10 border-t border-hairline" aria-label="{{ __('Your limits') }}">
        @foreach ($rows as ['allowance' => $allowance, 'label' => $label])
            @php($status = $allowance->spent() ? __('Limit reached') : __(':percent% used', ['percent' => $allowance->percent()]))
            <li class="border-b border-hairline py-6" data-usage="{{ $allowance->period }}">
                <div class="flex items-baseline justify-between gap-4">
                    <h3 class="text-lead text-ink">{{ $label }}</h3>
                    <p class="text-lead text-ink tabular-nums">{{ $status }}</p>
                </div>
                <div
                    role="progressbar"
                    aria-label="{{ $label }}"
                    aria-valuemin="0"
                    aria-valuemax="100"
                    aria-valuenow="{{ $allowance->percent() }}"
                    aria-valuetext="{{ $status }}"
                    class="mt-3 h-1.5 overflow-hidden bg-ink-muted/35"
                >
                    <div class="usage-fill h-full bg-ink" style="width: {{ $allowance->percent() }}%"></div>
                </div>
                <p class="mt-3 text-meta text-ink-subtle">{{ $allowance->resetsText() }}</p>
            </li>
        @endforeach
    </ul>

    <p class="mt-6 text-legal text-ink-subtle" data-usage-zone>
        {{ filled($timezone) ? __('Times are in your time zone, :zone.', ['zone' => str_replace('_', ' ', $timezone)]) : __('Times are in UTC.') }}
    </p>
</div>
