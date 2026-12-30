@props(['result' => null])

{{--
    The line under a setting that saves (A3): "Saved." for a moment, or the error, which stays. The live region is always there so a screen reader
    hears each new line, and its height is fixed, so nothing moves when one comes; the line inside it is keyed by the save's count, so each save draws it again and `settingToggle` starts its timer anew.
--}}
<div role="status" aria-live="polite" {{ $attributes->class('min-h-6 text-meta') }}>
    @if ($result)
        <p
            wire:key="toggle-status-{{ $result['n'] }}"
            x-data="settingToggle({{ $result['ok'] ? 'true' : 'false' }})"
            x-show="shown"
            x-transition:enter="transition-opacity duration-(--motion-base)"
            x-transition:enter-start="opacity-0"
            x-transition:leave="transition-opacity duration-(--motion-slow)"
            x-transition:leave-end="opacity-0"
            @class(['flex items-center gap-2', 'text-ink-subtle' => $result['ok'], 'text-red-400' => ! $result['ok']])
        >
            <flux:icon :name="$result['ok'] ? 'check' : 'exclamation-triangle'" variant="micro" @class(['size-4 shrink-0', 'pop text-success' => $result['ok']]) />
            {{ $result['ok'] ? __('Saved.') : __('We could not save that. Your choice was put back.') }}
        </p>
    @endif
</div>
