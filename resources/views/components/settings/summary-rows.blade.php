@props(['rows'])

{{--
    The lines of a summary card: each says where a setting stands ("Two-factor on") and links to the section that changes it. A setting that is on
    is ink with a filled check; one that is off is subtle with an open circle, so the state never rests on colour alone.
--}}
<ul {{ $attributes->class('-mx-2 flex flex-col') }}>
    @foreach ($rows as $row)
        <li>
            <a
                href="{{ $row['href'] }}"
                @class([
                    'focus-ring flex min-h-11 items-center gap-3 rounded-control px-2 text-meta hover:bg-surface-card',
                    'text-ink' => $row['on'],
                    'text-ink-subtle' => ! $row['on'],
                ])
            >
                <flux:icon :name="$row['on'] ? 'check-circle' : 'minus-circle'" :variant="$row['on'] ? 'solid' : 'outline'" class="size-5 shrink-0" />
                <span class="min-w-0 flex-1">{{ $row['text'] }}</span>
                <flux:icon name="chevron-right" variant="micro" class="size-4 shrink-0 text-ink-subtle" />
            </a>
        </li>
    @endforeach
</ul>
