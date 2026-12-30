@props(['layout' => 'shelf', 'count' => null, 'status' => false])

{{--
    Where covers are on their way. `layout` is the shape of what is coming: `shelf` (a title over one row of tiles, like <x-shelf>), `grid` (the
    Library's and Search's cover grid) or `list` (<x-result-row>). `status` adds the line the Library writes under a tile. Every grey block is a
    `skeleton`, which stays invisible for the first 300ms; nothing else in here may draw a line or a fill, or it would show at once.
--}}
@php($count ??= $layout === 'list' ? 4 : 6)

<div data-skeleton="{{ $layout }}" aria-hidden="true" {{ $attributes->class([
    'grid grid-cols-2 gap-x-4 gap-y-6 sm:grid-cols-[repeat(auto-fill,minmax(11rem,1fr))]' => $layout === 'grid',
    'flex flex-col gap-4' => $layout === 'list',
]) }}>
    @if ($layout === 'shelf')
        <div class="skeleton h-7 w-48 rounded-control"></div>
        <div class="mt-4 flex gap-4 overflow-hidden">
    @endif

    @for ($i = 0; $i < $count; $i++)
        @if ($layout === 'list')
            <div class="flex gap-4 p-3 sm:p-4">
                <div class="skeleton aspect-[2/3] w-16 shrink-0 self-start rounded-card sm:w-20"></div>
                <div class="flex min-w-0 flex-1 flex-col gap-3 pt-3">
                    <div class="skeleton h-5 w-1/2 rounded-control"></div>
                    <div class="skeleton h-3 w-1/3 rounded-control"></div>
                    <div class="skeleton h-3 w-full rounded-control"></div>
                    <div class="skeleton h-3 w-4/5 rounded-control"></div>
                </div>
            </div>
        @else
            <div @class(['w-36 shrink-0 sm:w-40' => $layout === 'shelf'])>
                <div class="skeleton aspect-[2/3] rounded-card"></div>
                <div class="mt-2 flex h-[2lh] flex-col gap-2 pt-1 text-meta">
                    <div class="skeleton h-3 w-4/5 rounded-control"></div>
                    <div class="skeleton h-3 w-1/2 rounded-control"></div>
                </div>
                @if ($status)
                    <div class="mt-1 flex h-[1lh] items-center text-legal"><div class="skeleton h-3 w-2/5 rounded-control"></div></div>
                @endif
            </div>
        @endif
    @endfor

    @if ($layout === 'shelf')
        </div>
    @endif
</div>
<span role="status" class="sr-only">{{ __('Loading') }}</span>
