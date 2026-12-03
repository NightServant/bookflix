{{--
    Deactivation (ledger inventory 1 and 4): what the deactivate dialog (Settings › Profile) and PurgeDeactivatedAccounts do, in that order.
    The days are config('bookflix.privacy.deactivated_retention_days'), the value the dialog and the purge read. Reactivation is
    operator-assisted (P3-R10): no self-service page exists. TODO(owner): confirm reactivation by email within the window.
--}}
@php($days = config('bookflix.privacy.deactivated_retention_days'))
@php($link = 'focus-ring rounded-control text-ink underline underline-offset-4 hover:text-ink-subtle')

<x-legal.section id="deactivation" :title="__('Deactivating your account')">
    <p>{{ __('When you deactivate your account in Settings, you are signed out everywhere and cannot sign in again. Your ratings stop counting toward story scores straight away.') }}</p>
    <p>{{ __('Nothing else is deleted at once. Your account, library, uploaded books and avatar stay where they are, out of reach of other readers, for :days days.', ['days' => $days]) }}</p>
    <p>{{ __('After :days days, a daily job deletes the account and everything tied to it: your profile and preferences, library, collections, ratings, reading progress and history, activity, recommendations, reviews, reports, Ask conversations, passkeys, uploaded books and their files, your avatar and any export file.', ['days' => $days]) }}</p>
    <p>{{ __('Two kinds of records stay, with the link to your account removed: your search history (the words searched and a keyed session code) and the token counts of your AI use, which hold no text.') }}</p>
    <p>
        @if (filled(config('bookflix.legal.contact_email')))
            {{ __('To get a deactivated account back, write to') }}
            <a href="mailto:{{ config('bookflix.legal.contact_email') }}" class="{{ $link }}">{{ config('bookflix.legal.contact_email') }}</a>
            {{ __('before the days are up.') }}
        @else
            {{ __('To get a deactivated account back, write to the contact address on this page before the days are up.') }}
        @endif
    </p>
</x-legal.section>
