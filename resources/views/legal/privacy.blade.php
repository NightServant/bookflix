{{--
    The privacy policy, written from the data inventory in docs/superpowers/plans/mp2-phase-3-ledger.md. Every section reads config, so
    a number of days, a service or a contact is written in one place only. Phases 7 and 9 add to the sections in legal/sections/.
--}}
<x-legal.page
    :title="__('Privacy Policy')"
    :description="__('What Bookflix keeps about you, why, for how long, and which other services see any of it.')"
    :contents="[
        'collected' => __('What Bookflix keeps'),
        'ai' => __('AI features'),
        'third-parties' => __('Other services'),
        'uploads' => __('Books you upload'),
        'deactivation' => __('Deactivating your account'),
        'rights' => __('Your choices'),
        'contact' => __('Contact'),
    ]"
>
    @include('legal.sections.collected')
    @include('legal.sections.ai')
    @include('legal.sections.third-parties')
    @include('legal.sections.uploads')
    @include('legal.sections.deactivation')
    @include('legal.sections.rights')
    @include('legal.sections.contact')
</x-legal.page>
