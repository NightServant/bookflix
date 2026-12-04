{{--
    The cards of one settings section, in a grid: one column on a phone, two from 768px, one from 1024px (where the summary column takes the side),
    and two again from 1280px. A card stays about 340 to 480px wide, so its fields keep a standard width. A card left alone at the end takes
    the whole row. Only cards go in here: a modal's wrapper would take a cell of its own.
--}}
<div {{ $attributes->class([
    'grid gap-4 md:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2',
    'md:[&>:last-child:nth-child(odd)]:col-span-2 lg:[&>:last-child:nth-child(odd)]:col-span-1 xl:[&>:last-child:nth-child(odd)]:col-span-2',
]) }}>
    {{ $slot }}
</div>
