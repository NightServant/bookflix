<?php

use App\Concerns\ProfileValidationRules;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Flux\Flux;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use App\Livewire\SettingsSection;
use Livewire\WithFileUploads;

/*
 * Settings › Profile, a section of the settings page (pages::settings.index): the name and email on the account, and a reader's avatar, headline
 * and bio. Languages and reading length are in the Reading section (P4-R2); deactivation is in the Account section. Each form saves with its
 * own Save button and confirms with a toast and a line under the button. The name, the email and the headline are checked when the reader leaves
 * them: a green check, or the error, before anything is saved.
 */
new class extends SettingsSection {
    use ProfileValidationRules, WithFileUploads;

    public string $name = '';
    public string $email = '';

    public string $headline = '';

    public string $bio = '';

    public $avatar = null;

    /** @var array<string, bool> The fields that passed their check since the last save, by name. */
    #[Locked]
    public array $checked = [];

    /**
     * Mount the component.
     */
    public function mount(): void
    {
        $this->name = Auth::user()->name;
        $this->email = Auth::user()->email;

        // An admin has no reading profile on this page, so none of it is loaded into the page's state.
        if (Gate::denies('use-reader-side')) {
            return;
        }

        $profile = Auth::user()->profile;
        $this->headline = $profile->headline ?? '';
        $this->bio = $profile->bio ?? '';
    }

    /**
     * The reader left one of the three fields that check themselves. An empty optional field passes, but there is nothing to confirm.
     */
    public function updated(string $property): void
    {
        $rules = [
            ...Arr::only($this->profileRules((int) Auth::id()), ['name', 'email']),
            ...(Gate::allows('use-reader-side') ? Arr::only($this->readingProfileRules(), 'headline') : []),
        ];

        if (! array_key_exists($property, $rules)) {
            return;
        }

        unset($this->checked[$property]);
        $this->validateOnly($property, $rules);
        $this->checked[$property] = filled($this->{$property});
    }

    /**
     * Update the profile information for the currently authenticated user.
     */
    public function updateProfileInformation(): void
    {
        $user = Auth::user();

        $validated = $this->validate($this->profileRules($user->id));

        $user->fill($validated);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        unset($this->checked['name'], $this->checked['email']);
        $this->markSaved('profile');

        Flux::toast(variant: 'success', text: __('Profile updated.'));
    }

    /**
     * Update the reading profile (avatar, headline, bio).
     *
     * ponytail: avatar is stored as uploaded, no resizing; add an image library if avatar bandwidth becomes a problem.
     */
    public function updateReadingProfile(): void
    {
        // An admin account has no reader side, so it has no reading profile to save (see EnsureReaderAccount).
        Gate::authorize('use-reader-side');

        // Spaces around the line are not part of it, and a line of nothing but spaces is no line.
        $this->headline = trim($this->headline);

        $validated = $this->validate(Arr::only($this->readingProfileRules(), ['headline', 'bio', 'avatar']));

        $user = Auth::user();
        $disk = Storage::disk(config('bookflix.avatar_disk'));
        $previousAvatarPath = $user->profile->avatar_path;

        $data = [
            'headline' => $validated['headline'] ?: null,
            'bio' => $validated['bio'] ?: null,
        ];

        if ($this->avatar) {
            $data['avatar_path'] = $this->avatar->storeAs(
                "avatars/{$user->id}",
                Str::ulid().'.'.$this->avatar->extension(),
                config('bookflix.avatar_disk'),
            );
        }

        $user->setRelation('profile', $user->profile()->updateOrCreate([], $data));

        if ($this->avatar && $previousAvatarPath) {
            $disk->delete($previousAvatarPath);
        }

        $this->reset('avatar');

        unset($this->checked['headline']);
        $this->markSaved('readingProfile');

        Flux::toast(variant: 'success', text: __('Reading profile updated.'));
    }

    /**
     * Send an email verification notification to the current user.
     */
    public function resendVerificationNotification(): void
    {
        $user = Auth::user();

        if ($user->hasVerifiedEmail()) {
            $this->redirectIntended(default: $user->homePath());

            return;
        }

        $user->sendEmailVerificationNotification();

        Session::flash('status', 'verification-link-sent');
    }

    #[Computed]
    public function hasUnverifiedEmail(): bool
    {
        return Auth::user() instanceof MustVerifyEmail && ! Auth::user()->hasVerifiedEmail();
    }
}; ?>

@php($reader = auth()->user()->can('use-reader-side'))

<div>
<x-settings.card bare>
    <x-settings.group plain :title="__('Name and Email')" :description="__('How you appear on Bookflix, and where we reach you.')">
        <form wire:submit="updateProfileInformation" class="w-full max-w-md space-y-6">
            <flux:input wire:model.live.blur="name" :label="__('Name')" :description:trailing="$reader ? __('Shown on your profile and next to reviews you post.') : null" type="text" required autocomplete="name">
                <x-slot name="iconTrailing"><x-field-check field="name" :valid="$checked['name'] ?? false" /></x-slot>
            </flux:input>

            <div>
                <flux:input wire:model.live.blur="email" :label="__('Email')" type="email" required autocomplete="email">
                    <x-slot name="iconTrailing"><x-field-check field="email" :valid="$checked['email'] ?? false" /></x-slot>
                </flux:input>

                @if ($this->hasUnverifiedEmail)
                    <div>
                        <flux:text class="mt-4">
                            {{ __('Your email address is unverified.') }}

                            <flux:link class="text-sm cursor-pointer" wire:click.prevent="resendVerificationNotification">
                                {{ __('Click here to re-send the verification email.') }}
                            </flux:link>
                        </flux:text>

                        @if (session('status') === 'verification-link-sent')
                            <flux:text class="mt-2 font-medium !dark:text-green-400 !text-green-600">
                                {{ __('A new verification link has been sent to your email address.') }}
                            </flux:text>
                        @endif
                    </div>
                @endif
            </div>

            <div class="space-y-2">
                <x-cta variant="light" type="submit" icon="check" icon:variant="outline" data-test="update-profile-button">
                    {{ __('Save') }}
                </x-cta>

                <x-settings.toggle-status :result="$toggleResult['profile'] ?? null" />
            </div>
        </form>
    </x-settings.group>

    {{-- A reader's group: an admin account has no reading side to describe. --}}
    @if ($reader)
        <x-settings.group plain :title="__('Reading Profile')" :description="__('Your avatar, a short bio and a headline. They show on your profile, and your name and headline go next to reviews you post.')">
            <form wire:submit="updateReadingProfile" class="w-full max-w-md space-y-6">
                <div class="flex items-center gap-4">
                    <flux:avatar
                        size="lg"
                        :name="auth()->user()->name"
                        :initials="auth()->user()->initials()"
                        :src="$avatar?->isPreviewable() ? $avatar->temporaryUrl() : auth()->user()->avatarUrl()"
                    />

                    <div class="min-w-0 flex-1 [&_ui-field>*]:min-w-0">
                        <flux:input wire:model="avatar" :label="__('Avatar')" type="file" accept="image/jpeg,image/png,image/webp" />
                    </div>
                </div>

                <flux:input wire:model.live.blur="headline" :label="__('Headline (optional)')" :description:trailing="__('Shown under your name on your profile and next to reviews you post. Up to 120 characters.')" maxlength="120" autocomplete="off">
                    <x-slot name="iconTrailing"><x-field-check field="headline" :valid="$checked['headline'] ?? false" /></x-slot>
                </flux:input>

                <flux:textarea wire:model="bio" :label="__('Bio')" rows="3" maxlength="1000" />

                <div class="space-y-2">
                    <x-cta variant="light" type="submit" icon="check" icon:variant="outline" data-test="update-reading-profile-button">
                        {{ __('Save') }}
                    </x-cta>

                    <x-settings.toggle-status :result="$toggleResult['readingProfile'] ?? null" />
                </div>
            </form>
        </x-settings.group>
    @endif
</x-settings.card>
</div>
