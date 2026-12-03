{{-- Your choices (ledger inventory 2: the export job and its link and file lifetimes from config('bookflix.exports')). --}}
<x-legal.section id="rights" :title="__('Your choices')">
    <p>
        <span class="text-ink">{{ __('Take a copy.') }}</span>
        {{ __('Export my data puts your profile, preferences, library, collections, ratings, reading progress and history, activity, searches, reviews, reports and Ask conversations into one zip of JSON files. We email you a link that works for :hours hours, and the file is deleted after :days days. You find it in', ['hours' => config('bookflix.exports.link_hours'), 'days' => config('bookflix.exports.retention_days')]) }}
        <a href="{{ route('privacy.edit') }}#export" class="focus-ring rounded-control text-ink underline underline-offset-4 hover:text-ink-subtle">{{ __('Settings › Privacy') }}</a>.
    </p>
    <p>
        <span class="text-ink">{{ __('Change it.') }}</span>
        {{ __('You can change your name, email address, profile, preferences and privacy switches in Settings at any time.') }}
    </p>
    <p>
        <span class="text-ink">{{ __('Ask us.') }}</span>
        {{ __('Depending on where you live, you may have the right to see, correct or erase your data, or to object to how it is used. To ask, use the contact details below.') }}
        {{-- TODO(owner): confirm how erasure requests are handled (no erasure on request is built; see the Phase 3 ledger). --}}
    </p>
</x-legal.section>
