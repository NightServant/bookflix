@props(['notices'])

{{--
    New episodes of followed series on the Library page: one plain row each (App\Platforms\EpisodeNotices), with the same link the story page has.
    Following a row's link reads its notice and records the episode, so the page asks about it when the reader comes back (`episode-opened`,
    heard by platform-follow). The page that shows it has the `openedNotice` and `markEpisodeNoticesRead` actions.
--}}
@if ($notices !== [])
    <section aria-labelledby="new-episodes" {{ $attributes->class('rounded-card bg-surface-card p-5') }} data-test="new-episodes">
        <div class="flex flex-wrap items-center justify-between gap-x-6 gap-y-2">
            <h2 id="new-episodes" class="text-lead text-ink">{{ __('New Episodes') }}</h2>
            <x-cta variant="outline" icon="check" wire:click="markEpisodeNoticesRead">{{ __('Mark as read') }}</x-cta>
        </div>

        <ul class="mt-3 divide-y divide-hairline">
            @foreach ($notices as $notice)
                <li wire:key="notice-{{ $notice['follow'] }}-{{ $notice['episode'] }}" class="flex flex-wrap items-center justify-between gap-x-6 gap-y-1 py-3">
                    <p class="min-w-0 text-body text-ink wrap-break-word">{{ __('Episode :episode of :title is out.', ['episode' => $notice['episode'], 'title' => $notice['title']]) }}</p>
                    <a
                        href="{{ $notice['url'] }}"
                        target="_blank"
                        rel="noopener noreferrer"
                        wire:click="openedNotice({{ $notice['follow'] }})"
                        x-data
                        x-on:click="$dispatch('episode-opened')"
                        class="focus-ring inline-flex min-h-11 items-center gap-2 rounded-control text-body font-medium text-ink underline underline-offset-4 hover:text-ink-subtle"
                    >
                        {{ __('Continue on :platform, Episode :episode', ['platform' => $notice['platform'], 'episode' => $notice['next']]) }}
                        <span class="sr-only">{{ __('(opens in a new tab)') }}</span>
                        <flux:icon name="arrow-top-right-on-square" variant="micro" class="size-4 shrink-0" />
                    </a>
                </li>
            @endforeach
        </ul>
    </section>
@endif
