{{--
    The cards of a settings section that has a card per group (Reading, Privacy, Account), stacked in one column at every width (P4-R18, P4-R19).
    Profile and Security are one card each instead (<x-settings.card>). Only cards go in here: a modal's wrapper would take a row of its own.
--}}
<div {{ $attributes->class('grid gap-4') }}>
    {{ $slot }}
</div>
