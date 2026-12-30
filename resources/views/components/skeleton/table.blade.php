@props(['rows' => 8])

{{-- An admin table's rows on their way: a heading, then `rows` bars as tall as a row, or as a row's card on a phone. --}}
<div data-skeleton="table" aria-hidden="true" {{ $attributes }}>
    <div class="my-3 hidden h-4 md:block"><div class="skeleton h-3 w-40 rounded-control"></div></div>
    @for ($i = 0; $i < (int) $rows; $i++)
        <div data-skeleton-row class="skeleton mb-3 h-36 rounded-card md:mb-2 md:h-12 md:rounded-control"></div>
    @endfor
</div>
<span role="status" class="sr-only">{{ __('Loading') }}</span>
