@props(['field', 'valid' => false])

{{--
    The green check inside a field that checks itself when the reader leaves it (G). Put it in the input's `iconTrailing` slot, which keeps its room
    whether the check is there or not, so the field never changes size. The words are for a screen reader: the live region is always there, and the
    colour is never the only sign.
--}}
<span role="status" aria-live="polite" class="sr-only">{{ $valid ? __('Looks good') : '' }}</span>
@if ($valid)
    <span data-field-valid="{{ $field }}" aria-hidden="true" class="pop pe-1 text-success"><flux:icon name="check" variant="micro" class="size-5" /></span>
@endif
