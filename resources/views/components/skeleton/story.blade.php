{{--
    The part of a story page that loads by itself: the reviews. The rest of the page arrives whole, under the progress bar. The shape is theirs: the
    ratings beside the first reviews, a line about the writer and four lines of text each.
--}}
<div data-skeleton="story" aria-hidden="true" {{ $attributes->class('flex flex-col gap-10 lg:flex-row-reverse lg:items-start lg:gap-20') }}>
    <div class="skeleton h-40 w-full shrink-0 rounded-card lg:w-[22.5rem]"></div>

    <div class="min-w-0 flex-1 lg:max-w-[47.5rem]">
        <div class="skeleton h-7 w-48 rounded-control"></div>
        @for ($i = 0; $i < 2; $i++)
            <div class="flex flex-col gap-3 py-5">
                <div class="skeleton h-4 w-1/3 rounded-control"></div>
                @foreach (['w-full', 'w-11/12', 'w-full', 'w-2/3'] as $width)
                    <div class="skeleton h-3 rounded-control {{ $width }}"></div>
                @endforeach
            </div>
        @endfor
    </div>
</div>
<span role="status" class="sr-only">{{ __('Loading') }}</span>
