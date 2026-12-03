{{-- Who runs Bookflix and how to reach them: config('bookflix.legal.operator_name', 'contact_email'), shown only when set. --}}
<x-legal.section id="contact" :title="__('Contact')">
    @if (filled(config('bookflix.legal.operator_name')))
        <p>{{ __('Bookflix is run by :operator.', ['operator' => config('bookflix.legal.operator_name')]) }}</p>
    @endif

    @if (filled(config('bookflix.legal.contact_email')))
        <p>
            {{ __('For questions about this page or your data, or to use your rights, write to') }}
            <a href="mailto:{{ config('bookflix.legal.contact_email') }}" class="focus-ring rounded-control text-ink underline underline-offset-4 hover:text-ink-subtle">{{ config('bookflix.legal.contact_email') }}</a>.
            {{ __('This address reaches the person responsible for data protection at Bookflix.') }}
        </p>
    @else
        <p>{{ __('A contact address for this Bookflix has not been published yet.') }}</p>
    @endif

    <p>{{ __('When this page changes, the date at the top changes too.') }}</p>
</x-legal.section>
