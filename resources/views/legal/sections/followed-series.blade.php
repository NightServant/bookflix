{{--
    Following a series on an official platform (Phase 9). Facts about what the feature stores and does, nothing more.
    TODO(owner): legal review
--}}
<x-legal.section id="followed-series" :title="__('Followed series')">
    <p>{{ __('When you follow a series, Bookflix stores which series you follow, the platform it is on, the episode you last read and whether you want notices about new ones. You tell us the episode yourself; the platform tells us nothing about you.') }}</p>
    <p>{{ __('Following a series sends nothing to the platform. A link to it opens a third-party site with its own privacy policy, and Bookflix cannot see what you do there.') }}</p>
    <p>{{ __('Notices about new episodes appear in your library. We email them only if you turn that on in Settings. Notices are deleted after :days days.', ['days' => config('bookflix.privacy.notice_days')]) }}</p>
</x-legal.section>
