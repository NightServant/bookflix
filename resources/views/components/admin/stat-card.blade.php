@props(['title', 'value', 'subtext' => null, 'tone' => 'default'])

{{--
    One figure on an admin page (A4): what it counts, the number large, and a line under it (how old the oldest is, how many this month).
    Numbers come from real queries; a figure nothing computes is left out, never invented. `tone="error"` marks a figure that means something is
    broken (a failed sync) in the red text the danger button uses.
--}}
<div data-test="stat-card" {{ $attributes->class('flex min-w-0 flex-col rounded-card bg-surface-card p-5') }}>
    <p class="text-meta text-ink-subtle">{{ $title }}</p>
    <p @class(['mt-2 text-3xl font-semibold tabular-nums wrap-anywhere', 'text-ink' => $tone !== 'error', 'text-red-400' => $tone === 'error'])>{{ is_int($value) ? Illuminate\Support\Number::format($value) : $value }}</p>
    @if (filled($subtext))
        <p class="mt-1 text-meta text-ink-subtle text-pretty">{{ $subtext }}</p>
    @endif
</div>
