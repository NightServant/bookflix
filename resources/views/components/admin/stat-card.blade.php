@props(['title', 'value', 'subtext' => null, 'tone' => 'default'])

{{--
    One figure on an admin page (A4): what it counts, the number large, and a line under it (how old the oldest is, how many this month).
    Numbers come from real queries; a figure nothing computes is left out, never invented. `tone="error"` marks a figure that means something is
    broken (a failed sync) in the red text the danger button uses. The figure is sized to its card (18% of the card's width, from 1.75rem to
    3rem), so a word such as "Succeeded" fits whole and is never split; a value of several words ("2 months ago") may wrap at a space (P5-R40).
--}}
<div data-test="stat-card" {{ $attributes->class('@container flex min-w-0 flex-col rounded-card bg-surface-card p-5') }}>
    <p class="text-meta text-ink-subtle">{{ $title }}</p>
    <p data-test="stat-value" @class(['mt-2 text-[clamp(1.75rem,18cqi,3rem)] leading-tight font-semibold tabular-nums break-normal', 'text-ink' => $tone !== 'error', 'text-red-400' => $tone === 'error'])>{{ is_int($value) ? Illuminate\Support\Number::format($value) : $value }}</p>
    @if (filled($subtext))
        <p class="mt-1 text-meta text-ink-subtle text-pretty">{{ $subtext }}</p>
    @endif
</div>
