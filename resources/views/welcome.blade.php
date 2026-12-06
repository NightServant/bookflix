@props(['books' => [], 'covers' => [], 'topTen' => []])

<x-layouts::landing
    :title="__('Your Library. Every Story.')"
    :has-top-ten="count($topTen) > 0"
    :description="__('Bookflix keeps every comic, manga, novel and webcomic you own, read and love on one calm shelf, filed the way a library would.')"
>
    <x-landing.hero :books="$books" />
    <x-landing.top-ten :items="$topTen" />
    <x-landing.scattered :covers="$covers" />
    <x-landing.together :covers="$covers" :top-ten="$topTen" />
    <x-landing.faq />
    {{--
        The header (and the phone's sticky Get started) stay over the FAQ and leave once this line, the end of the FAQ, passes under the header, so
        neither shows over the closing section; see landingSentinel in landing.js. The observed box reaches up from the line past the top of the
        page, so a jump straight past the FAQ (a reload at the bottom) still crosses it.
    --}}
    <div x-data="landingSentinel" data-faq-sentinel aria-hidden="true" class="relative h-px">
        <div data-faq-region class="pointer-events-none invisible absolute inset-x-0 bottom-0 h-[100000px]"></div>
    </div>
    <x-landing.closing :covers="array_reverse($covers)" />
</x-layouts::landing>
