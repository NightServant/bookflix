<?php

use App\Actions\Library\AddToLibrary;
use App\Enums\ReadingStatus;
use App\Library\WriteLimit;
use App\Models\Media;
use App\Models\PlatformLink;
use App\Models\User;
use App\Models\UserFollow;
use App\Platforms\FollowProgress;
use App\Platforms\PlatformRegistry;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Following a story on the official platforms it is published on: follow or unfollow it, and "Continue on Webtoon, Episode 43", which opens that
 * episode in a new tab (the series page, with a note, when the platform has no usable episode address). Afterwards it asks once "Did you finish
 * Episode 43?" (P9-R5): on a later load, or when the tab is looked at again, never in the answer to the click. With no story (the Library page)
 * it is only that question, for every series the reader has one open for.
 *
 * Only confirmed platforms are shown or acted on (PlatformRegistry), and every action works on the signed-in reader's own follow and nothing else.
 * The story page is public, so each action checks its caller; a guest or an admin gets nothing.
 */
new class extends Component {
    /** The most questions asked at once on the Library page; answering one brings the next. */
    private const PROMPTS = 5;

    #[Locked]
    public ?int $mediaId = null;

    public function mount(?Media $media = null): void
    {
        $this->mediaId = $media?->id;
    }

    /**
     * The story's addresses on confirmed platforms.
     *
     * @return Collection<int, PlatformLink>
     */
    #[Computed]
    public function links(): Collection
    {
        return $this->mediaId !== null && Gate::allows('use-reader-side')
            ? app(PlatformRegistry::class)->visible(PlatformLink::query()->where('media_id', $this->mediaId)->get())
            : new Collection;
    }

    /**
     * The reader's follows of this story, by platform.
     *
     * @return Collection<string, UserFollow>
     */
    #[Computed]
    public function follows(): Collection
    {
        return auth()->user()?->follows()->where('media_id', $this->mediaId)->get()->keyBy('platform') ?? new Collection;
    }

    /**
     * The reader's follows with an episode opened and not answered for, the latest first: of this story, or of any story they may see.
     *
     * @return Collection<int, UserFollow>
     */
    #[Computed]
    public function pendingFollows(): Collection
    {
        $confirmed = array_keys(app(PlatformRegistry::class)->confirmed());

        if ($confirmed === [] || ! Gate::allows('use-reader-side')) {
            return new Collection;
        }

        return auth()->user()->follows()
            ->whereNotNull('opened_at')->whereNotNull('opened_episode')
            ->whereIn('platform', $confirmed)
            ->when($this->mediaId !== null, fn ($follows) => $follows->where('media_id', $this->mediaId))
            ->whereHas('media', fn ($media) => $media->unmerged()->visibleTo(auth()->user()))
            ->with('media')
            ->latest('opened_at')->latest('id')
            ->limit(self::PROMPTS)
            ->get();
    }

    /**
     * Where "Continue on" goes: the episode, or the series page when there is no episode address or it leads off the platform's own hosts.
     *
     * @return array{url: string, direct: bool}
     */
    public function destination(PlatformLink $link, int $episode): array
    {
        $url = $link->episodeUrl($episode);

        return $url !== null && app(PlatformRegistry::class)->matches($link->platform, $url)
            ? ['url' => $url, 'direct' => true]
            : ['url' => $link->series_url, 'direct' => false];
    }

    /**
     * Follow the story there. It goes in the reader's library as Reading when it is not in it yet (P9-R2). A platform that is unknown, not
     * confirmed, or not one this story is on changes nothing.
     */
    public function follow(string $platform): void
    {
        $user = $this->reader();
        $media = $this->story($user);

        if (! $this->links->contains('platform', $platform)) {
            return;
        }

        UserFollow::query()->createOrFirst(['user_id' => $user->id, 'media_id' => $media->id, 'platform' => $platform]);
        app(AddToLibrary::class)->handle($user, $media, ReadingStatus::Reading);

        unset($this->follows);
        $this->dispatch('library-changed');
    }

    /**
     * Stop following. The story stays in the library.
     */
    public function unfollow(string $platform): void
    {
        $this->reader()->follows()->where('media_id', $this->mediaId)->where('platform', $platform)->delete();

        unset($this->follows);
    }

    /**
     * Turn the new-episode notice for this series on or off.
     */
    public function toggleNotify(string $platform): void
    {
        $follow = $this->reader()->follows()->where('media_id', $this->mediaId)->where('platform', $platform)->first();

        $follow?->update(['notify' => ! $follow->notify]);

        unset($this->follows);
    }

    /**
     * The "Continue on" link was used; the browser opens it in a new tab by itself. Nothing is drawn again: this very tab must not ask yet.
     */
    public function opened(string $platform): void
    {
        $follow = $this->reader()->follows()->where('media_id', $this->mediaId)->where('platform', $platform)->firstOrFail();

        app(FollowProgress::class)->opened($follow);

        $this->skipRender();
    }

    /**
     * The answer to "Did you finish Episode n?".
     */
    public function answer(int $followId, bool $finished): void
    {
        app(FollowProgress::class)->answer($this->ownFollow($followId), $finished);

        $this->progressed();
    }

    /**
     * Where the reader is, typed by hand. The message goes under the field of that series.
     */
    public function setEpisode(int $followId, int $episode): void
    {
        $follow = $this->ownFollow($followId);

        try {
            app(FollowProgress::class)->setEpisode($follow, $episode);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(["episodes.{$followId}" => $e->validator->errors()->first()]);
        }

        $this->progressed();
    }

    /**
     * One of the reader's own follows; another reader's is a 404.
     */
    private function ownFollow(int $followId): UserFollow
    {
        return $this->reader()->follows()->findOrFail($followId);
    }

    private function progressed(): void
    {
        unset($this->follows, $this->pendingFollows);
        $this->dispatch('library-changed');
    }

    /**
     * The signed-in, verified reader every action here starts from; a change counts against their minute (WriteLimit).
     */
    private function reader(): User
    {
        Gate::authorize('use-reader-side');

        $user = auth()->user();
        abort_unless($user !== null && $user->hasVerifiedEmail(), 403);

        app(WriteLimit::class)->ensure($user);

        return $user;
    }

    /**
     * The story, if this reader may see it: one behind the mature gate, or merged away or deleted, is as good as missing.
     */
    private function story(User $user): Media
    {
        return Media::query()->unmerged()->visibleTo($user)->find($this->mediaId) ?? abort(404);
    }
}; ?>

@inject('platforms', 'App\Platforms\PlatformRegistry')

{{-- `left` is set by the "Continue on" link, so a tab that opened nothing asks the server nothing when it is looked at again. --}}
<div data-platform-follow x-data="{ left: false }" x-on:visibilitychange.document="if (! document.hidden && left) { left = false; $wire.$refresh() }">
    <div aria-live="polite">
        @foreach ($this->pendingFollows as $follow)
            <div wire:key="prompt-{{ $follow->id }}-{{ $follow->opened_episode }}" data-test="prompt-{{ $follow->id }}" @class(['rounded-control bg-surface-input p-4', 'mt-4' => $mediaId !== null, 'mt-6 flex flex-wrap items-center justify-between gap-x-6 gap-y-3' => $mediaId === null])>
                <div class="min-w-0">
                    <p class="text-body text-ink">{{ __('Did you finish Episode :episode?', ['episode' => $follow->opened_episode]) }}</p>
                    @if ($mediaId === null)
                        <p class="text-meta text-ink-subtle wrap-break-word">{{ __(':title on :platform', ['title' => $follow->media->title, 'platform' => $platforms->name($follow->platform)]) }}</p>
                    @endif
                </div>

                <div @class(['flex flex-wrap gap-3', 'mt-3' => $mediaId !== null])>
                    <x-cta variant="light" icon="check" wire:click="answer({{ $follow->id }}, true)">{{ __('Yes') }}</x-cta>
                    <x-cta variant="outline" wire:click="answer({{ $follow->id }}, false)">{{ __('Not yet') }}</x-cta>
                </div>
            </div>
        @endforeach
    </div>

    @foreach ($this->links as $link)
        @php
            $name = $platforms->name($link->platform);
            $follow = $this->follows->get($link->platform);
        @endphp

        @if ($follow === null)
            <x-cta variant="secondary" icon="plus" wire:key="follow-{{ $link->id }}" wire:click="follow('{{ $link->platform }}')" class="mt-4 w-full">{{ __('Follow on :platform', ['platform' => $name]) }}</x-cta>
        @else
            @php
                $to = $this->destination($link, $follow->nextEpisode());
                $field = 'episode-'.$link->platform;
            @endphp

            <div wire:key="following-{{ $link->id }}" data-test="following-{{ $link->platform }}" class="mt-4">
                <x-cta
                    variant="light"
                    icon:trailing="arrow-top-right-on-square"
                    :href="$to['url']"
                    target="_blank"
                    rel="noopener noreferrer"
                    wire:click="opened('{{ $link->platform }}')"
                    x-on:click="left = true"
                    :loading="false"
                    class="w-full whitespace-normal!"
                    data-test="continue-{{ $link->platform }}"
                >{{ __('Continue on :platform, Episode :episode', ['platform' => $name, 'episode' => $follow->nextEpisode()]) }}<span class="sr-only"> {{ __('(opens in a new tab)') }}</span></x-cta>

                @unless ($to['direct'])
                    <p class="mt-2 text-meta text-ink-subtle text-pretty">{{ __('This platform has no direct episode link, so this opens the series page.') }}</p>
                @endunless

                {{-- Keyed by the place it shows, so an answer above brings a fresh field. The number is checked again by FollowProgress. --}}
                <form
                    wire:key="set-{{ $follow->id }}-{{ $follow->last_episode_read ?? 'none' }}"
                    x-data="{ episode: @js((string) ($follow->last_episode_read ?? '')) }"
                    x-on:submit.prevent="$wire.setEpisode({{ $follow->id }}, Number(episode))"
                    class="mt-4"
                >
                    <label for="{{ $field }}" class="text-meta text-ink">{{ __('Last episode you finished') }}</label>
                    <div class="mt-2 flex gap-3">
                        <input
                            id="{{ $field }}"
                            type="number"
                            inputmode="numeric"
                            min="0"
                            max="{{ \App\Platforms\FollowProgress::MAX_EPISODE }}"
                            step="1"
                            required
                            x-model="episode"
                            @error("episodes.{$follow->id}") aria-invalid="true" aria-describedby="{{ $field }}-error" @enderror
                            data-test="{{ $field }}"
                            class="focus-ring h-11 w-28 rounded-control border border-border-input bg-surface-input px-3 text-body tabular-nums text-ink"
                        >
                        <x-cta type="submit" variant="secondary" icon="check" wire:target="setEpisode">{{ __('Save') }}<span class="sr-only"> {{ __('your place on :platform', ['platform' => $name]) }}</span></x-cta>
                    </div>
                    @error("episodes.{$follow->id}")
                        <p id="{{ $field }}-error" role="alert" class="mt-2 text-meta text-red-400">{{ $message }}</p>
                    @enderror
                </form>

                <div class="mt-4 flex flex-wrap gap-3">
                    <x-cta variant="outline" :icon="$follow->notify ? 'bell' : 'bell-slash'" wire:click="toggleNotify('{{ $link->platform }}')">
                        {{ $follow->notify ? __('Alerts on') : __('Alerts off') }}<span class="sr-only">. {{ __('Change the notice about new episodes on :platform', ['platform' => $name]) }}</span>
                    </x-cta>
                    <x-cta variant="outline" icon="x-mark" wire:click="unfollow('{{ $link->platform }}')">{{ __('Unfollow') }}<span class="sr-only"> {{ __('on :platform', ['platform' => $name]) }}</span></x-cta>
                </div>
            </div>
        @endif
    @endforeach
</div>
