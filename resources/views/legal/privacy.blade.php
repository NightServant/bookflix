{{--
    The privacy policy, written from the data inventory in docs/superpowers/plans/mp2-phase-3-ledger.md and following the Data Privacy
    Act of 2012 of the Philippines (P3-R21). Every section reads config, so a number of days, a service or a contact is written in one
    place only. Phases 7 and 9 add to the sections in legal/sections/.
--}}
<x-legal.page
    :title="__('Privacy Policy')"
    :description="__('What Bookflix keeps about you, why, for how long, and which other services see any of it.')"
    :contents="[
        'collected' => __('What Bookflix keeps'),
        'basis' => __('Why Bookflix may use it'),
        'ai' => __('AI features'),
        'third-parties' => __('Other services'),
        'uploads' => __('Books you upload'),
        'followed-series' => __('Followed series'),
        'deactivation' => __('Deactivating your account'),
        'security' => __('Keeping your data safe'),
        'rights' => __('Your rights'),
        'contact' => __('Contact'),
    ]"
>
    @include('legal.sections.collected')
    @include('legal.sections.basis')
    @include('legal.sections.ai')
    @include('legal.sections.third-parties')
    @include('legal.sections.uploads')
    @include('legal.sections.followed-series')
    @include('legal.sections.deactivation')
    @include('legal.sections.security')
    @include('legal.sections.rights')
    @include('legal.sections.contact')
</x-legal.page>
