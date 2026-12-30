{{--
    The terms of use, under Philippine law (P3-R21). Plain statements of how Bookflix works and what a reader may do; no prices,
    subscriptions or refunds (there is no billing code). The age rule matches the 18+ confirmation in Settings › Privacy (P3-R22).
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
        'law' => __('Governing law'),
        'contact' => __('Contact'),
    ]"
>
    <x-legal.section id="who" :title="__('Who runs Bookflix')">
        @if (filled(config('bookflix.legal.operator_name')))
            <p>{{ __('Bookflix is run by :operator. These terms apply when you use it, and you agree to them when you create an account.', ['operator' => config('bookflix.legal.operator_name')]) }}</p>
        @else
            <p>{{ __('These terms apply when you use Bookflix, and you agree to them when you create an account.') }}</p>
        @endif
        <p>
            {{ __('How Bookflix handles your data is in the') }}
            <a href="{{ route('legal.privacy') }}" class="{{ $link }}">{{ __('Privacy Policy') }}</a>.
        </p>
    </x-legal.section>

    <x-legal.section id="account" :title="__('Your account')">
        <p>{{ __('You need to be 18 or older to agree to these terms yourself. If you are younger, use Bookflix only with the permission of a parent or guardian, who agrees to these terms for you. Mature and adult titles stay hidden until you confirm in Settings that you are 18 or older.') }}</p>
        <p>{{ __('You sign up with an email address and a password. Keep them to yourself, and add two-factor sign-in or a passkey in Settings if you can.') }}</p>
        <p>{{ __('Do not use Bookflix to break the law, to get into someone else\'s account, or to disrupt the service. Bookflix may remove content that breaks these terms, and may close an account that keeps breaking them.') }}</p>
        <p>{{ __('You can deactivate your account in Settings at any time. The Privacy Policy says what happens to your data after that.') }}</p>
    </x-legal.section>

    <x-legal.section id="reading" :title="__('What you can read and upload')">
        <p>{{ __('The books you can read in Bookflix are in the public domain, openly licensed, or files you upload yourself. The rest of the catalog is information about stories: titles, creators, descriptions and covers from open catalogs.') }}</p>
        <p>{{ __('Upload only files you have the right to read this way, such as books in the public domain or books you own without copy protection. Never upload anything that sexualises minors.') }}</p>
        <p>{{ __('You can read public-domain books, and books licensed for the whole world, on Bookflix without an account. Your reading position is stored only in your browser.') }}</p>
    </x-legal.section>

    <x-legal.section id="copyright" :title="__('Copyright')">
        <p>{{ __('Covers, titles and descriptions belong to their owners, and Bookflix is not affiliated with the catalogs it draws from. Copyright is protected by the Intellectual Property Code of the Philippines (Republic Act No. 8293).') }}</p>
        @if (filled(config('bookflix.legal.contact_email')))
            <p>
                {{ __('If you believe something on Bookflix infringes your copyright, write to') }}
                <a href="mailto:{{ config('bookflix.legal.contact_email') }}" class="{{ $link }}">{{ config('bookflix.legal.contact_email') }}</a>
                {{ __('with the page address and what you own.') }}
            </p>
        @endif
    </x-legal.section>

    <x-legal.section id="ai" :title="__('AI answers')">
        <p>{{ __('When AI features are on, Ask, summaries and "Why this?" notes are written by an AI service and can be wrong. Check anything that matters before you rely on it.') }}</p>
    </x-legal.section>

    <x-legal.section id="service" :title="__('The service')">
        <p>{{ __('Bookflix is free and is provided as it is. Features may change, and the service may sometimes be unavailable.') }}</p>
        <p>{{ __('As far as Philippine law allows, Bookflix is not liable for losses that come from using it or from not being able to use it. This never limits liability for fraud, bad faith or gross negligence, or any other liability the law does not allow to be limited.') }}</p>
        <p>{{ __('When these terms change, the date at the top changes too.') }}</p>
    </x-legal.section>

    <x-legal.section id="law" :title="__('Governing law')">
        <p>{{ __('These terms are governed by the laws of the Republic of the Philippines. A dispute about them that cannot be settled by talking it through goes to the proper courts of the Philippines.') }}</p>
        <p>{{ __('Nothing in these terms takes away a right that Philippine law gives you, including your rights under the Data Privacy Act of 2012. If a court finds part of these terms invalid, the rest still applies.') }}</p>
    </x-legal.section>

    <x-legal.section id="contact" :title="__('Contact')">
        @if (filled(config('bookflix.legal.contact_email')))
            <p>
                {{ __('For questions about these terms, write to') }}
                <a href="mailto:{{ config('bookflix.legal.contact_email') }}" class="{{ $link }}">{{ config('bookflix.legal.contact_email') }}</a>.
            </p>
        @else
            <p>{{ __('A contact address for this Bookflix has not been published yet.') }}</p>
        @endif
    </x-legal.section>
</x-legal.page>
