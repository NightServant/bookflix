{{--
    The terms of use. Plain statements of how Bookflix works and what a reader may do; no prices, subscriptions or refunds (there is no
    billing code). Wording that needs counsel is marked TODO(owner).
--}}
@php($link = 'focus-ring rounded-control text-ink underline underline-offset-4 hover:text-ink-subtle')

<x-legal.page
    :title="__('Terms of Use')"
    :description="__('The rules for using Bookflix, in plain words.')"
    :contents="[
        'who' => __('Who runs Bookflix'),
        'account' => __('Your account'),
        'reading' => __('What you can read and upload'),
        'copyright' => __('Copyright'),
        'ai' => __('AI answers'),
        'service' => __('The service'),
        'contact' => __('Contact'),
    ]"
>
    {{-- TODO(owner): governing law and jurisdiction. --}}
    <x-legal.section id="who" :title="__('Who runs Bookflix')">
        @if (filled(config('bookflix.legal.operator_name')))
            <p>{{ __('Bookflix is run by :operator. These terms apply when you use it.', ['operator' => config('bookflix.legal.operator_name')]) }}</p>
        @else
            <p>{{ __('These terms apply when you use Bookflix.') }}</p>
        @endif
        <p>
            {{ __('How Bookflix handles your data is in the') }}
            <a href="{{ route('legal.privacy') }}" class="{{ $link }}">{{ __('Privacy Policy') }}</a>.
        </p>
    </x-legal.section>

    <x-legal.section id="account" :title="__('Your account')">
        <p>{{ __('You sign up with an email address and a password. Keep them to yourself, and add two-factor sign-in or a passkey in Settings if you can.') }}</p>
        <p>{{ __('You can deactivate your account in Settings at any time. The Privacy Policy says what happens to your data after that.') }}</p>
    </x-legal.section>

    <x-legal.section id="reading" :title="__('What you can read and upload')">
        <p>{{ __('The books you can read in Bookflix are in the public domain, openly licensed, or files you upload yourself. The rest of the catalog is information about stories: titles, creators, descriptions and covers from open catalogs.') }}</p>
        <p>{{ __('Upload only files you have the right to read this way, such as books in the public domain or books you own without copy protection. Never upload anything that sexualises minors.') }}</p>
    </x-legal.section>

    <x-legal.section id="copyright" :title="__('Copyright')">
        <p>{{ __('Covers, titles and descriptions belong to their owners, and Bookflix is not affiliated with the catalogs it draws from.') }}</p>
        @if (filled(config('bookflix.legal.contact_email')))
            <p>
                {{ __('If you believe something on Bookflix infringes your copyright, write to') }}
                <a href="mailto:{{ config('bookflix.legal.contact_email') }}" class="{{ $link }}">{{ config('bookflix.legal.contact_email') }}</a>
                {{ __('with the page address and what you own.') }}
            </p>
        @else
            {{-- TODO(owner): takedown contact address (BOOKFLIX_LEGAL_CONTACT_EMAIL). --}}
        @endif
    </x-legal.section>

    <x-legal.section id="ai" :title="__('AI answers')">
        <p>{{ __('When AI features are on, Ask, summaries and "Why this?" notes are written by an AI service and can be wrong. Check anything that matters before you rely on it.') }}</p>
    </x-legal.section>

    {{-- TODO(owner): counsel review of the warranty and liability wording. --}}
    <x-legal.section id="service" :title="__('The service')">
        <p>{{ __('Bookflix is provided as it is. Features may change, and the service may sometimes be unavailable.') }}</p>
        <p>{{ __('When these terms change, the date at the top changes too.') }}</p>
    </x-legal.section>

    <x-legal.section id="contact" :title="__('Contact')">
        @if (filled(config('bookflix.legal.contact_email')))
            <p>
                {{ __('For questions about these terms, write to') }}
                <a href="mailto:{{ config('bookflix.legal.contact_email') }}" class="{{ $link }}">{{ config('bookflix.legal.contact_email') }}</a>.
            </p>
        @else
            {{-- TODO(owner): operator name and contact address (BOOKFLIX_LEGAL_OPERATOR, BOOKFLIX_LEGAL_CONTACT_EMAIL). --}}
            <p>{{ __('A contact address for this Bookflix has not been published yet.') }}</p>
        @endif
    </x-legal.section>
</x-legal.page>
