@props(['skeleton', 'target' => null])

{{--
    A list that is drawn again when a filter, a sort or a page changes. While the request is out the old list dims; if it takes longer than 300ms
    (`--skeleton-delay`) the list gives way to the `skeleton` slot, which lies over it, so the page keeps its height and nothing moves. `target`
    names the actions and properties that change the list; without one, every action of the component counts. `flow-root` keeps the list's own top
    margin inside, where the skeleton has the same one.
--}}
<div {{ $attributes->class('relative') }}>
    <div wire:loading.class="is-refreshing" @if ($target) wire:target="{{ $target }}" @endif class="flow-root">
        {{ $slot }}
    </div>

    <div wire:loading.block @if ($target) wire:target="{{ $target }}" @endif class="absolute inset-0 overflow-hidden">
        {{ $skeleton }}
    </div>
</div>
