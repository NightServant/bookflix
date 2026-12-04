@props(['columns' => 2])

{{--
    The cards of one settings section, in a grid (P4-R17, P4-R18). With two columns (Profile, Security): one column on a phone, two from 768px,
    one from 1024px (where the summary column takes the side), and two again from 1280px, so a card stays about 340 to 500px wide and its fields
    a standard width; a card left alone at the end takes the whole row. With one column (Reading, Privacy, Account: long lists of choices and
    switches that read top to bottom), the cards stack at every width. Only cards go in here: a modal's wrapper would take a cell of its own.
--}}
<div {{ $attributes->class([
    'grid gap-4',
    'md:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2' => $columns === 2,
    'md:[&>:last-child:nth-child(odd)]:col-span-2 lg:[&>:last-child:nth-child(odd)]:col-span-1 xl:[&>:last-child:nth-child(odd)]:col-span-2' => $columns === 2,
]) }}>
    {{ $slot }}
</div>
