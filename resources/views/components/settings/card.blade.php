{{--
    One card holding a whole settings section (Profile and Security, P4-R19): the Profile page's surface, as every settings card, with each group
    inside (<x-settings.group plain>) set off from the one before it by a hairline.
--}}
<div data-settings-card {{ $attributes->class('min-w-0 divide-y divide-hairline rounded-card border border-hairline bg-surface-deep px-5 sm:px-6') }}>
    {{ $slot }}
</div>
