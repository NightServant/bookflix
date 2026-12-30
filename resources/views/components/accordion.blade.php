@props(['title', 'name' => null, 'open' => false])

{{--
    A disclosure built on <details>. Give siblings the same `name` and only one stays open (native exclusive group).
    The panel takes its room at once and fades in; closing, it fades out and then gives the room back. With reduced motion it does neither.
--}}
<details
    @if ($name) name="{{ $name }}" @endif
    @if ($open) open @endif
    x-data="accordion(@js((bool) $open))"
    @toggle="sync()"
    {{ $attributes->class('border-b border-hairline') }}
>
    <summary
        @click.prevent="toggle()"
        class="focus-ring flex min-h-11 cursor-pointer list-none items-center justify-between gap-4 rounded-control py-3 text-lead text-ink [&::-webkit-details-marker]:hidden"
    >
        <span>{{ $title }}</span>
        <flux:icon
            name="chevron-down"
            :class="'size-5 shrink-0 text-ink-subtle motion-safe:transition-transform motion-safe:duration-(--motion-fast) motion-safe:ease-out-bookflix'.($open ? ' rotate-180' : '')"
            x-bind:class="{ 'rotate-180': expanded }"
        />
    </summary>

    <div
        data-accordion-panel
        x-show="expanded"
        x-transition:enter="transition-opacity duration-(--motion-base) ease-out-bookflix"
        x-transition:enter-start="opacity-0"
        x-transition:leave="transition-opacity duration-(--motion-fast) ease-out-bookflix"
        x-transition:leave-end="opacity-0"
        class="pb-4 text-body text-ink-subtle"
    >
        {{ $slot }}
    </div>
</details>
