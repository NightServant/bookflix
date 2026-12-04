<?php

use App\Actions\Preferences\SavePreferences;
use App\Concerns\ProfileValidationRules;
use App\Discovery\PreferenceChoices;
use Flux\Flux;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use App\Livewire\SettingsSection;

/*
 * Settings › Reading, a section of the settings page (pages::settings.index): languages and reading length (moved here from Profile, P4-R2), and
 * the formats, genres and themes recommendations start from. A reader's section with a verified email: an admin, or an account that is not
 * verified yet, is refused on every request, not only when the page leaves it out (the route now carries only `auth`). One Save button for all
 * of it, confirmed with a toast and a line under the button.
 */
new class extends SettingsSection {
    use ProfileValidationRules;

    /** @var list<string> */
    public array $preferredLanguages = [];

    public string $readingLength = 'any';

    /** @var list<string> media type slugs */
    public array $mediaTypes = [];

    /** @var list<string> genre slugs, families and subgenres */
    public array $genres = [];

    /** @var list<string> theme slugs */
    public array $themes = [];

    public function boot(): void
    {
        Gate::authorize('use-reader-side');
        abort_unless(Auth::user()->hasVerifiedEmail(), 403);
    }

    public function mount(): void
    {
        $profile = Auth::user()->profile;
        $this->preferredLanguages = $profile->preferred_languages;
        $this->readingLength = $profile->reading_length->value;

        ['mediaTypes' => $this->mediaTypes, 'genres' => $this->genres, 'themes' => $this->themes] = app(PreferenceChoices::class)->chosen(Auth::user());
    }

    /**
     * Save the signed-in reader's languages, reading length, formats, genres and themes (what is not ticked is removed).
     */
    public function save(): void
    {
        $user = Auth::user();
        $choices = app(PreferenceChoices::class);

        $validated = $this->validate(
            [...Arr::only($this->readingProfileRules(), ['preferredLanguages', 'preferredLanguages.*', 'readingLength']), ...$choices->rules($user, themes: true)],
            $choices->messages(),
        );

        $user->setRelation('profile', $user->profile()->updateOrCreate([], [
            'preferred_languages' => array_values($validated['preferredLanguages'] ?? []),
            'reading_length' => $validated['readingLength'],
        ]));

        app(SavePreferences::class)->handle($user, $this->mediaTypes, $this->genres, $this->themes);

        $this->markSaved('preferences');

        Flux::toast(variant: 'success', text: __('Preferences saved.'));
    }
}; ?>

@php
    $user = auth()->user();
    $choices = app(\App\Discovery\PreferenceChoices::class);
    $families = $choices->genres($user);
@endphp

<div class="space-y-4">
    <form wire:submit="save" class="space-y-4">
        <x-settings.cards>
        <x-settings.group :title="__('Languages and Length')" :description="__('The languages you read in, and how long you like a story to be.')">
            <div class="space-y-6">
                <flux:checkbox.group wire:model="preferredLanguages" :label="__('Preferred languages')" class="grid grid-cols-2 items-start gap-x-6 gap-y-3 *:data-flux-field:mb-0!">
                    @foreach (config('bookflix.languages') as $code)
                        <flux:checkbox
                            :value="$code"
                            :label="class_exists(Locale::class) ? ucfirst(Locale::getDisplayLanguage($code, app()->getLocale())) : strtoupper($code)"
                        />
                    @endforeach
                </flux:checkbox.group>

                <flux:radio.group wire:model="readingLength" :label="__('Preferred reading length')">
                    @foreach (App\Enums\ReadingLength::cases() as $length)
                        <flux:radio :value="$length->value" :label="__(ucfirst($length->value))" />
                    @endforeach
                </flux:radio.group>
            </div>
        </x-settings.group>

        <x-settings.group :title="__('Formats')" :description="__('What you like to read. Pick as many as you like.')">
            <x-choice-chips :legend="__('Formats')" :hide-legend="true" :options="$choices->types()" wire:model="mediaTypes" data-test="types" />
            <flux:error name="mediaTypes.*" />
        </x-settings.group>

        <x-settings.group :title="__('Genres')" :description="__('Pick a whole family, or open it to choose subgenres.')">
            <x-genre-picker :families="$families" :open="$choices->familiesHolding($families, $genres)" wire:model="genres" data-test="genres" />
            <flux:error name="genres.*" />
        </x-settings.group>

        <x-settings.group :title="__('Themes')" :description="__('The ideas you keep coming back to, such as found family or revenge.')">
            <x-choice-chips :legend="__('Themes')" :hide-legend="true" :options="$choices->themes()" wire:model="themes" data-test="themes" />
            <flux:error name="themes.*" />
        </x-settings.group>
        </x-settings.cards>

        {{-- Phase 7: storage quota card; Phase 9: country field --}}

        <div class="space-y-2">
            <x-cta variant="light" type="submit" icon="check" data-test="update-preferences-button">{{ __('Save') }}</x-cta>

            <x-settings.toggle-status :result="$toggleResult['preferences'] ?? null" />
        </div>
    </form>

    <x-settings.cards>
    <x-settings.group :title="__('Start Over')" :description="__('Go through the short setup again. It starts from what you chose, and lets you add more stories you have read to your library.')">
        <x-cta variant="secondary" icon="arrow-path" :href="route('onboarding')" wire:navigate data-test="retake-onboarding">{{ __('Take the setup again') }}</x-cta>
    </x-settings.group>
    </x-settings.cards>
</div>
