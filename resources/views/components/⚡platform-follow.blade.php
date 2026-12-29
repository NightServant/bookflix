<?php

use App\Actions\Library\AddToLibrary;
use App\Enums\ReadingStatus;
use App\Library\WriteLimit;
use App\Models\Media;
use App\Models\PlatformLink;
use App\Models\User;
use App\Models\UserFollow;
use App\Platforms\PlatformRegistry;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Following a story on the official platforms it is published on: follow or unfollow it, and "Continue on Webtoon, Episode 43", which opens that
 * episode in a new tab (the series page, with a note, when the platform has no usable episode address). Only confirmed platforms are shown or acted
 * on (PlatformRegistry), and every action works on the signed-in reader's own follow and nothing else. The story page is public, so each action
 * checks its caller; a guest or an admin gets nothing.
 */
new class extends Component {
    #[Locked]
    public int $mediaId;

    public function mount(Media $media): void
    {
        $this->mediaId = $media->id;
    }

    /**
     * The story's addresses on confirmed platforms.
     *
     * @return Collection<int, PlatformLink>
     */
    #[Computed]
    public function links(): Collection
    {
        return Gate::allows('use-reader-side')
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
     * The "Continue on" link was used. The browser opens it in a new tab by itself.
     */
    public function opened(string $platform): void
    {
        $this->reader()->follows()->where('media_id', $this->mediaId)->where('platform', $platform)->firstOrFail();

        $this->skipRender();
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

<div data-platform-follow class="mt-4 flex flex-col gap-4 empty:hidden">
    @foreach ($this->links as $link)
        @php
            $name = $platforms->name($link->platform);
            $follow = $this->follows->get($link->platform);
        @endphp

        @if ($follow === null)
            <x-cta variant="secondary" icon="plus" wire:key="follow-{{ $link->id }}" wire:click="follow('{{ $link->platform }}')" class="w-full">{{ __('Follow on :platform', ['platform' => $name]) }}</x-cta>
        @else
            @php $to = $this->destination($link, $follow->nextEpisode()); @endphp

            <div wire:key="following-{{ $link->id }}" data-test="following-{{ $link->platform }}">
                <x-cta
                    variant="light"
                    icon:trailing="arrow-top-right-on-square"
                    :href="$to['url']"
                    target="_blank"
                    rel="noopener noreferrer"
                    wire:click="opened('{{ $link->platform }}')"
                    :loading="false"
                    class="w-full whitespace-normal!"
                    data-test="continue-{{ $link->platform }}"
                >{{ __('Continue on :platform, Episode :episode', ['platform' => $name, 'episode' => $follow->nextEpisode()]) }}<span class="sr-only"> {{ __('(opens in a new tab)') }}</span></x-cta>

                @unless ($to['direct'])
                    <p class="mt-2 text-meta text-ink-subtle text-pretty">{{ __('This platform has no direct episode link, so this opens the series page.') }}</p>
                @endunless

                <div class="mt-3 flex flex-wrap gap-3">
                    <x-cta variant="outline" :icon="$follow->notify ? 'bell' : 'bell-slash'" wire:click="toggleNotify('{{ $link->platform }}')">
                        {{ $follow->notify ? __('Alerts on') : __('Alerts off') }}<span class="sr-only">. {{ __('Change the notice about new episodes on :platform', ['platform' => $name]) }}</span>
                    </x-cta>
                    <x-cta variant="outline" icon="x-mark" wire:click="unfollow('{{ $link->platform }}')">{{ __('Unfollow') }}<span class="sr-only"> {{ __('on :platform', ['platform' => $name]) }}</span></x-cta>
                </div>
            </div>
        @endif
    @endforeach
</div>
