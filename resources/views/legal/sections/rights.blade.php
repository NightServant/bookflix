{{--
    Your rights under sections 16 to 18 of the Data Privacy Act of 2012 (P3-R21), each with the way to use it in Bookflix: the export job
    and its link and file lifetimes from config('bookflix.exports'), the Settings switches, deactivation and its purge days, or an email.
    There is no erasure tool; a request to delete sooner is handled by hand from the contact address.
--}}
@php($link = 'focus-ring rounded-control text-ink underline underline-offset-4 hover:text-ink-subtle')
@php($email = config('bookflix.legal.contact_email'))

<x-legal.section id="rights" :title="__('Your rights')">
    <p>
        {{ __('The Data Privacy Act gives you the rights below.') }}
        @if (filled($email))
            {{ __('To use one that Settings does not cover, write to') }}
            <a href="mailto:{{ $email }}" class="{{ $link }}">{{ $email }}</a>
            {{ __('from the email address on your account, so we know the request is yours.') }}
        @else
            {{ __('To use one that Settings does not cover, use the contact details below.') }}
        @endif
    </p>
    <p>
        <span class="text-ink">{{ __('To be told.') }}</span>
        {{ __('This page says what Bookflix keeps and why. If Bookflix wants to use your data for something new, it will tell you first.') }}
    </p>
    <p>
        <span class="text-ink">{{ __('To get a copy.') }}</span>
        {{ __('Export my data puts your profile, preferences, library, followed series, collections, ratings, reading progress and history, bookmarks and notes, activity, searches, reviews, reports and Ask conversations into one zip of JSON files, a common format other services can read. We email you a link that works for :hours hours, and the file is deleted after :days days. You find it in', ['hours' => config('bookflix.exports.link_hours'), 'days' => config('bookflix.exports.retention_days')]) }}
        <a href="{{ route('settings.edit') }}#export" class="{{ $link }}">{{ __('Settings › Privacy') }}</a>.
    </p>
    <p>
        <span class="text-ink">{{ __('To correct it.') }}</span>
        {{ __('You can change your name, email address, profile, preferences and privacy switches in Settings at any time. If something is wrong that you cannot change yourself, write to us.') }}
    </p>
    <p>
        <span class="text-ink">{{ __('To object.') }}</span>
        {{ __('Switch Personalization off in Settings › Privacy and Bookflix stops recording your activity for recommendations. AI explanations are off unless you turn them on.') }}
    </p>
    <p>
        <span class="text-ink">{{ __('To have it deleted or blocked.') }}</span>
        {{ __('You can delete an Ask conversation or a review yourself, and unused Ask chats are archived and later deleted on their own (see What Bookflix keeps). When you deactivate your account, everything listed under Deactivating your account is deleted after :days days. To have something deleted sooner, or one thing deleted while you keep your account, write to us.', ['days' => config('bookflix.privacy.deactivated_retention_days')]) }}
    </p>
    <p>
        <span class="text-ink">{{ __('To be compensated.') }}</span>
        {{ __('You can claim damages if you are harmed by inaccurate, incomplete, outdated, false or unlawfully obtained data about you, or by its unauthorised use.') }}
    </p>
    <p>
        <span class="text-ink">{{ __('To complain.') }}</span>
        {{ __('If you think Bookflix has handled your data wrongly, please write to us first so we can put it right. You can also complain to the National Privacy Commission at') }}
        <a href="https://privacy.gov.ph/" class="{{ $link }}" rel="noopener noreferrer">privacy.gov.ph</a>.
    </p>
    <p>{{ __('If you die or can no longer act for yourself, your lawful heirs or assigns can use these rights for you.') }}</p>
</x-legal.section>
