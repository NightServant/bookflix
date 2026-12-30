<?php

use App\Access\MatureAccess;
use App\Jobs\ExportUserData;
use App\Library\ExportStorage;
use App\Licensing\Countries;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use App\Livewire\SettingsSection;

/*
 * Settings › Privacy, a section of the settings page (pages::settings.index): personalization, AI explanations, mature titles and the data export.
 * A reader's section with a verified email: an admin, or an account that is not verified yet, is refused on every request, not only when the page
 * leaves it out (the route now carries only `auth`).
 *
 * The switches save the moment they change (SavesToggles): each says "Saved.", and a save that fails puts the switch back and says so. Turning
 * mature titles on waits for the 18-or-older confirmation; ticking it saves both.
 */
new class extends SettingsSection {

    public bool $personalizationEnabled = true;

    public bool $aiExplanationsEnabled = false;

    public bool $emailNewEpisodes = false;

    /** An ISO 3166-1 alpha-2 code, or empty when the reader has not said. */
    public ?string $country = '';

    public bool $showMature = false;

    public bool $confirmAdult = false;

    public function boot(): void
    {
        Gate::authorize('use-reader-side');
        abort_unless(Auth::user()->hasVerifiedEmail(), 403);
    }

    /**
     * Mount the component.
     */
    public function mount(): void
    {
        $profile = Auth::user()->profile;

        $this->personalizationEnabled = $profile->personalization_enabled;
        $this->aiExplanationsEnabled = $profile->ai_explanations_enabled;
        $this->emailNewEpisodes = $profile->email_new_episodes;
        $this->country = (string) $profile->country;
        $this->showMature = MatureAccess::allows(Auth::user());
        $this->confirmAdult = $this->showMature;
    }

    public function updatedPersonalizationEnabled(bool $value): void
    {
        $this->saveToggle('personalizationEnabled', ! $value, fn () => $this->updatePrivacy());
    }

    public function updatedAiExplanationsEnabled(bool $value): void
    {
        $this->saveToggle('aiExplanationsEnabled', ! $value, fn () => $this->updateAi());
    }

    public function updatedEmailNewEpisodes(bool $value): void
    {
        $this->saveToggle('emailNewEpisodes', ! $value, function () use ($value): void {
            $user = Auth::user();
            $user->setRelation('profile', $user->profile()->updateOrCreate([], ['email_new_episodes' => $value]));
        });
    }

    public function updatedCountry(): void
    {
        $this->saveToggle('country', (string) Auth::user()->profile->country, fn () => $this->saveCountry());
    }

    /**
     * Store the reader's country, or forget it when it is empty.
     */
    public function saveCountry(): void
    {
        $this->country = strtoupper(trim((string) $this->country));
        $validated = $this->validate(['country' => ['nullable', 'string', Rule::in(Countries::codes())]], ['country.in' => __('Choose a country from the list.')]);

        $user = Auth::user();
        $user->setRelation('profile', $user->profile()->updateOrCreate([], ['country' => $validated['country'] ?: null]));
    }

    /**
     * Off saves at once and forgets the confirmation. On without the confirmation saves nothing: the error under the box asks for it.
     */
    public function updatedShowMature(bool $value): void
    {
        $this->saveToggle('showMature', ! $value, fn () => $this->updateMature());
    }

    /**
     * Ticking the confirmation with the switch on saves both. If that save fails, the switch and the box go back to what is stored, so the
     * confirmation is asked for again.
     */
    public function updatedConfirmAdult(): void
    {
        if (! $this->showMature) {
            return;
        }

        $stored = MatureAccess::allows(Auth::user());

        $this->saveToggle('showMature', $stored, fn () => $this->updateMature());

        if (! $this->toggleResult['showMature']['ok']) {
            $this->confirmAdult = $stored;
        }
    }

    /**
     * Turn personalization on or off for the signed-in reader.
     */
    public function updatePrivacy(): void
    {
        $validated = $this->validate([
            'personalizationEnabled' => ['boolean'],
        ]);

        $user = Auth::user();

        $user->setRelation('profile', $user->profile()->updateOrCreate([], [
            'personalization_enabled' => $validated['personalizationEnabled'],
        ]));
    }

    /**
     * Turn the AI "Why this?" sentence on recommended tiles on or off (P11-R18). It needs personalization, so with that off it is saved off.
     */
    public function updateAi(): void
    {
        $validated = $this->validate(['aiExplanationsEnabled' => ['boolean']]);

        $user = Auth::user();
        $on = $validated['aiExplanationsEnabled'] && $user->personalizationEnabled();

        $user->setRelation('profile', $user->profile()->updateOrCreate([], ['ai_explanations_enabled' => $on]));

        $this->aiExplanationsEnabled = $on;
    }

    /**
     * Turn mature and adult titles on or off. Turning them on needs the reader's confirmation that they are 18 or older, stored with the moment
     * it was given; turning them off forgets it, so the next time asks again.
     */
    public function updateMature(): void
    {
        $this->validate([
            'showMature' => ['boolean'],
            'confirmAdult' => ['boolean', 'accepted_if:showMature,true'],
        ], [
            'confirmAdult.accepted_if' => __('Confirm that you are 18 or older to show mature and adult titles.'),
        ]);

        $user = Auth::user();
        $confirmedAt = $this->showMature ? ($user->profile->adult_confirmed_at ?? now()) : null;

        $user->setRelation('profile', $user->profile()->updateOrCreate([], ['show_mature' => $this->showMature, 'adult_confirmed_at' => $confirmedAt]));

        $this->confirmAdult = $this->showMature;
    }

    /**
     * Ask for a copy of the signed-in reader's own data (the job writes it and mails the link). It takes no id: it is always the reader who is
     * signed in. One request per reader every `cooldown_minutes`; a second click inside that time only says when the next is possible.
     */
    public function exportData(): void
    {
        $user = Auth::user();

        // The request is stamped before the job is dispatched: `export()` takes the stamp as the request time, and a job that runs at once
        // (a sync queue) and ends in the next second must still count as newer than its request, not as the previous export.
        $queued = ! RateLimiter::tooManyAttempts($this->exportKey($user->id), 1);

        if ($queued) {
            RateLimiter::hit($this->exportKey($user->id), $this->exportCooldown());
            ExportUserData::dispatch($user->id);
        }

        unset($this->export);

        if (! $queued) {
            Flux::toast(variant: 'warning', text: __('You asked for an export a moment ago. You can ask again in :wait.', ['wait' => $this->export['waitText']]));

            return;
        }

        Flux::toast(variant: 'success', text: __('Preparing your export. We will email you when it is ready.'));
    }

    /**
     * Where the export stands: how long until another can be asked for, whether one is being prepared, and the newest file still on disk (with a
     * fresh signed link, which only this signed-in reader can use). A file older than the last request is the previous export, not the new one.
     *
     * @return array{wait: int, waitText: string, preparing: bool, ready: bool, previous: bool, at: Illuminate\Support\Carbon|null, link: string|null}
     */
    #[Computed]
    public function export(): array
    {
        $user = Auth::user();
        $exports = app(ExportStorage::class);
        $wait = RateLimiter::availableIn($this->exportKey($user->id));
        $latest = $exports->latest($user->id);
        $requestedAt = $wait > 0 ? now()->subSeconds($this->exportCooldown() - $wait)->startOfSecond() : null;
        $ready = $latest !== null && ($requestedAt === null || $latest['at']->greaterThanOrEqualTo($requestedAt));

        return [
            'wait' => $wait,
            'waitText' => trans_choice(':count minute|:count minutes', max(1, (int) ceil($wait / 60))),
            'preparing' => $wait > 0 && ! $ready,
            'ready' => $ready,
            'previous' => $latest !== null && ! $ready,
            'at' => $latest['at'] ?? null,
            'link' => $latest === null ? null : $exports->link($user->id, $latest['file']),
        ];
    }

    private function exportKey(int $userId): string
    {
        return "export-data:{$userId}";
    }

    private function exportCooldown(): int
    {
        return (int) config('bookflix.exports.cooldown_minutes') * 60;
    }
}; ?>

<div>
<x-settings.cards>
    <x-settings.group :title="__('Personalization')" :description="__('What Bookflix learns from what you read and search. It stays private to you.')">
    <div class="w-full" data-test="personalization-setting">
        <flux:switch
            wire:model.live="personalizationEnabled"
            :label="__('Personalization')"
            :description="__('Use your activity to recommend books. Turn off to stop recording it.')"
        />

        <x-settings.toggle-status :result="$toggleResult['personalizationEnabled'] ?? null" class="mt-2" />
    </div>

    <p class="mt-4 max-w-prose text-meta text-ink-subtle text-pretty">
        {{ __('What Bookflix keeps about you, and for how long, is in the') }}
        <a href="{{ route('legal.privacy') }}" class="focus-ring rounded-control text-ink underline underline-offset-4 hover:text-ink-subtle">{{ __('Privacy Policy') }}</a>.
    </p>
    </x-settings.group>

    @if (config('bookflix.ai.enabled'))
        <x-settings.group id="ai" :title="__('AI features')" :description="__('An outside AI service answers Ask, helps with search and writes summaries and explanations.')">
            <div class="w-full" data-test="ai-setting">
                <flux:switch
                    wire:model.live="aiExplanationsEnabled"
                    :label="__('AI explanations')"
                    :description="auth()->user()->personalizationEnabled() ? __('Adds a “Why this?” note to recommended stories. Off by default.') : __('Turn on Personalization to use this.')"
                    :disabled="! auth()->user()->personalizationEnabled()"
                />

                <x-settings.toggle-status :result="$toggleResult['aiExplanationsEnabled'] ?? null" class="mt-2" />
            </div>

            <div class="mt-6 max-w-prose space-y-3 border-t border-hairline pt-6 text-meta text-ink-subtle text-pretty">
                @include('legal.sections.ai-what-we-send')
            </div>
        </x-settings.group>
    @endif

    <x-settings.group :title="__('New Episodes')" :description="__('For the series you follow on an official platform.')">
        <div class="w-full" data-test="email-episodes-setting">
            <flux:switch
                wire:model.live="emailNewEpisodes"
                :label="__('Email me about new episodes')"
                :description="__('Off by default. In-app notices stay on for the series you follow.')"
            />

            <x-settings.toggle-status :result="$toggleResult['emailNewEpisodes'] ?? null" class="mt-2" />
        </div>
    </x-settings.group>

    <x-settings.group :title="__('Your Country')" :description="__('Some licensed stories can only be read in the countries their licence covers. If you leave this empty, only the worldwide ones open for you.')">
        <div class="w-full" data-test="country-setting">
            <flux:select wire:model.live="country" :label="__('Country')" :description="__('Bookflix never works it out from your connection. Ask also uses it to list helplines near you.')">
                <flux:select.option value="">{{ __('Not set') }}</flux:select.option>
                @foreach (\App\Licensing\Countries::all() as $code => $name)
                    <flux:select.option :value="$code">{{ $name }}</flux:select.option>
                @endforeach
            </flux:select>

            <x-settings.toggle-status :result="$toggleResult['country'] ?? null" class="mt-2" />
        </div>
    </x-settings.group>

    <x-settings.group :title="__('Mature and Adult Titles')" :description="__('Adult-rated titles and the mature, erotic and controversial genres stay hidden everywhere in Bookflix until you turn this on.')">
        <div class="w-full space-y-4" data-test="mature-setting">
            <flux:switch
                wire:model.live="showMature"
                :label="__('Show mature and adult titles')"
                :description="__('Off by default. When on, they appear in search, Discover, shelves and recommendations. Filters never show them on their own.')"
            />

            <div x-data x-show="$wire.showMature" @if (! $showMature) style="display: none" @endif>
                <flux:field variant="inline">
                    <flux:checkbox wire:model.live="confirmAdult" />
                    <flux:label>{{ __('I confirm that I am 18 years of age or older.') }}</flux:label>
                    <flux:error name="confirmAdult" />
                </flux:field>
            </div>

            <x-settings.toggle-status :result="$toggleResult['showMature'] ?? null" />
        </div>
    </x-settings.group>

    @php($export = $this->export)

    <x-settings.group id="export" :title="__('Export Your Data')" :description="__('Take a copy of what Bookflix holds about you: your profile, preferences, library, followed series, collections, ratings, reading progress, history, activity, searches, reviews, reports and Ask conversations, as JSON files in one zip. We email you a link when it is ready. It works for :hours hours, and the file is deleted after :days days.', ['hours' => config('bookflix.exports.link_hours'), 'days' => config('bookflix.exports.retention_days')])">
        <div class="space-y-4">
            <x-cta variant="secondary" icon="arrow-down-tray" icon:variant="outline" wire:click="exportData" :disabled="$export['wait'] > 0" data-test="export-data-button">
                {{ __('Export my data') }}
            </x-cta>

            <div role="status" aria-live="polite" @if ($export['preparing']) wire:poll.5s @endif class="max-w-prose space-y-2 text-meta text-ink-subtle text-pretty empty:hidden">
                @if ($export['preparing'])
                    <p>{{ __('Preparing your export. We will email :email when it is ready, usually within a few minutes.', ['email' => auth()->user()->email]) }}</p>
                @endif

                @if ($export['ready'])
                    <p class="text-ink">{{ __('Your export is ready.') }} <span class="text-ink-subtle">{{ __('Prepared :when. We emailed a link to :email; this one works for :hours hours.', ['when' => $export['at']->diffForHumans(), 'email' => auth()->user()->email, 'hours' => config('bookflix.exports.link_hours')]) }}</span></p>
                @elseif ($export['previous'])
                    <p>{{ __('Your previous export, prepared :when, stays available until the new one is ready.', ['when' => $export['at']->diffForHumans()]) }}</p>
                @endif

                @if ($export['link'])
                    <p>
                        <a href="{{ $export['link'] }}" data-test="export-download-link" class="focus-ring inline-flex min-h-11 items-center gap-2 rounded-control text-body font-medium text-ink underline underline-offset-4 hover:text-ink-subtle">
                            <flux:icon name="arrow-down-tray" variant="outline" class="size-5" />
                            {{ __('Download the zip') }}
                        </a>
                    </p>
                @endif

                @if ($export['wait'] > 0)
                    <p>{{ __('You can ask for another in :wait.', ['wait' => $export['waitText']]) }}</p>
                @endif
            </div>

            <p class="max-w-prose text-meta text-ink-subtle text-pretty">
                {{ __('Everything else Bookflix keeps, and for how long, is in the') }}
                <a href="{{ route('legal.privacy') }}#collected" class="focus-ring rounded-control text-ink underline underline-offset-4 hover:text-ink-subtle">{{ __('Privacy Policy') }}</a>.
            </p>
        </div>
    </x-settings.group>
</x-settings.cards>
</div>
