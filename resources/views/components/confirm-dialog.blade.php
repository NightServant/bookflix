@props(['name', 'title', 'body' => null, 'confirm', 'action', 'danger' => true, 'icon' => null])

{{--
    The question in front of an action that cannot be taken back (A4, D2-26), in place of the browser's own confirm: a title, what will happen,
    Cancel, and the action named by its verb. A danger dialog's confirm is the danger button with its trash (or `icon`) mark; `danger=false` is for
    an action that changes data but destroys nothing (merging a pair), whose confirm is the secondary button. Open it with the `trigger` slot, or
    from anywhere with `$flux.modal('<name>').show()` (a row menu). Each row gives its dialog its own name, so a dialog only acts on its own row.
--}}
@isset($trigger)
    <flux:modal.trigger :name="$name">{{ $trigger }}</flux:modal.trigger>
@endisset

<flux:modal :name="$name" class="max-w-md md:min-w-md">
    <div class="space-y-6" data-confirm-dialog="{{ $name }}">
        <div class="space-y-2">
            <flux:heading size="lg" level="2">{{ $title }}</flux:heading>
            @if ($body)
                <flux:text>{{ $body }}</flux:text>
            @endif
        </div>

        <div class="flex flex-wrap justify-end gap-3">
            <flux:modal.close>
                <x-cta variant="outline" type="button" data-test="cancel-{{ $name }}">{{ __('Cancel') }}</x-cta>
            </flux:modal.close>

            <x-cta
                :variant="$danger ? 'danger' : 'secondary'"
                :icon="$icon ?? ($danger ? 'trash' : null)"
                type="button"
                wire:click="{{ $action }}"
                x-on:click="$flux.modal('{{ $name }}').close()"
                data-test="confirm-{{ $name }}"
            >{{ $confirm }}</x-cta>
        </div>
    </div>
</flux:modal>
