@props(['bare' => false])

{{--
    One card holding a whole settings section (Profile and Security, P4-R19), with each group inside (<x-settings.group plain>) set off from the
    one before it by a hairline. Security's has the Profile page's surface, as every settings card; `bare` (Profile, P4-R21) drops the background
    and the border, so its groups sit on the page under the section heading, still split by the hairline.
--}}
<div
    data-settings-card
    @if ($bare) data-bare @endif
    {{ $attributes->class([
        'min-w-0 divide-y divide-hairline',
        'rounded-card border border-hairline bg-surface-deep px-5 sm:px-6' => ! $bare,
        '[&>:first-child]:pt-0 [&>:last-child]:pb-0' => $bare,
    ]) }}
>
    {{ $slot }}
</div>
