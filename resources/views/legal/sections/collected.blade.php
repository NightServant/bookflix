{{--
    What Bookflix keeps (ledger inventory 1-4). Each group comes from config('bookflix.legal.collected'); the numbers in "How long" are
    filled from config here, so the policy and the jobs that delete data read the same values.
--}}
@php
    $fill = [
        'purge_days' => config('bookflix.privacy.deactivated_retention_days'),
        'reset_minutes' => config('auth.passwords.users.expire'),
        'session_minutes' => config('session.lifetime'),
        'recommendation_days' => config('bookflix.recommendations.retention_days'),
        'notice_days' => config('bookflix.privacy.notice_days'),
        'notice_day' => config('bookflix.privacy.deactivated_retention_days') - config('bookflix.privacy.deletion_notice_days'),
        'interaction_days' => config('bookflix.privacy.interaction_days'),
        'search_days' => config('bookflix.privacy.search_days'),
        'ai_usage_days' => config('bookflix.privacy.ai_usage_days'),
        'chat_archive_days' => config('bookflix.privacy.chat_archive_days'),
        'chat_delete_days' => config('bookflix.privacy.chat_delete_days'),
    ];
@endphp

<x-legal.section id="collected" :title="__('What Bookflix keeps, why, and for how long')">
    <p>{{ __('Bookflix keeps what it needs to run your account and your library. Each kind of data is below, with why it is kept and when it is deleted.') }}</p>

    <div class="space-y-4">
        @foreach (config('bookflix.legal.collected') as $group)
            <div class="rounded-card bg-surface-deep p-5" data-inventory="{{ $group['key'] }}">
                <h3 class="text-body font-medium text-ink">{{ __($group['title']) }}</h3>
                <dl class="mt-3 grid gap-x-6 gap-y-2 text-meta sm:grid-cols-[8rem_minmax(0,1fr)]">
                    <dt class="text-ink">{{ __('What') }}</dt>
                    <dd>{{ __($group['what']) }}</dd>
                    <dt class="text-ink">{{ __('Why') }}</dt>
                    <dd>{{ __($group['why']) }}</dd>
                    <dt class="text-ink">{{ __('How long') }}</dt>
                    <dd>{{ __($group['kept'], $fill) }}</dd>
                </dl>
            </div>
        @endforeach
    </div>

    {{-- Ledger inventory 3: cookies and device storage. --}}
    <h3 class="pt-2 text-body font-medium text-ink">{{ __('On your device') }}</h3>
    <p>{{ __('Bookflix sets three cookies and no advertising or tracking cookies:') }}</p>
    <ul class="list-disc space-y-2 ps-5">
        <li><code class="text-ink">laravel_session</code>: {{ __('keeps you signed in between pages.') }}</li>
        <li><code class="text-ink">XSRF-TOKEN</code>: {{ __('protects forms from being sent by another site.') }}</li>
        <li><code class="text-ink">remember_web_…</code>: {{ __('only when you tick Remember me, so you stay signed in after closing the browser.') }}</li>
    </ul>
    <p>
        {{ __('Your browser also keeps a few settings that never leave the device:') }}
        <code class="text-ink">flux.appearance</code> {{ __('(the dark theme),') }}
        <code class="text-ink">bookflix.reader.settings</code> {{ __('(your reader settings),') }}
        <code class="text-ink">bookflix.reader.comic.…</code> {{ __('(the reading direction for each comic) and') }}
        <code class="text-ink">bookflix.guest.progress.…</code> {{ __('(where you are in each book, when you read without signing in).') }}
    </p>
    <p>{{ __('You can read public-domain books, and books licensed for the whole world, on Bookflix without an account. Your reading position is stored only in your browser.') }}</p>

    {{-- Ledger inventory 3: logs. TODO(owner): state how long the hosting provider keeps server logs. --}}
    <h3 class="pt-2 text-body font-medium text-ink">{{ __('Logs') }}</h3>
    <p>{{ __('To find faults and abuse, the server keeps an error log, which can include your email address when an error happens while you are signed in, and a security log of failed sign-ins, lockouts and admin actions with the IP address and account number. Neither holds your password or your messages.') }}</p>
</x-legal.section>
