@props(['name', 'label', 'hint' => null, 'type' => 'text', 'rows' => null, 'required' => true, 'maxlength' => null, 'first' => false])

{{--
    One field of "Publish on Bookflix": a native label, input and message, so the form works before (and without) any script. What was typed comes back
    after a mistake; `first` puts the focus on it when the page is drawn.
--}}
@php
    $id = 'publish-'.$name;
    $error = $errors->first($name);
    $describedBy = implode(' ', array_filter([$hint ? $id.'-hint' : null, $error !== '' ? $id.'-error' : null]));
    $typed = old($name);
    $box = 'focus-ring mt-2 w-full rounded-control border bg-surface-input px-3 text-body text-ink '.($error !== '' ? 'border-red-400' : 'border-border-input');
    $shared = $attributes->merge(array_filter([
        'id' => $id,
        'name' => $name,
        'maxlength' => $maxlength,
        'aria-describedby' => $describedBy ?: null,
        'aria-invalid' => $error !== '' ? 'true' : null,
    ]));
@endphp

<div>
    <label for="{{ $id }}" class="text-body font-medium text-ink">{{ $label }}@unless ($required)<span class="font-normal text-ink-subtle"> {{ __('(optional)') }}</span>@endunless</label>
    @if ($hint)
        <p id="{{ $id }}-hint" class="mt-1 text-meta text-ink-subtle text-pretty">{{ $hint }}</p>
    @endif

    @if ($rows)
        <textarea {{ $shared }} rows="{{ $rows }}" @required($required) @if ($first) autofocus @endif class="{{ $box }} py-2.5 leading-relaxed">{{ is_string($typed) ? $typed : '' }}</textarea>
    @else
        <input {{ $shared }} type="{{ $type }}" value="{{ is_string($typed) ? $typed : '' }}" @required($required) @if ($first) autofocus @endif class="{{ $box }} h-11">
    @endif

    @if ($error !== '')
        <p id="{{ $id }}-error" class="mt-2 text-meta text-red-400">{{ $error }}</p>
    @endif
</div>
