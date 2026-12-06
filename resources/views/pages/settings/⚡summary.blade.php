<?php

use App\Access\MatureAccess;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Laravel\Fortify\Features;
use Livewire\Attributes\On;
use Livewire\Component;

/*
 * The settings page's summary column (A3): the account at a glance and, for a reader, the choices that decide what Bookflix does with their
 * activity, each a link to the section that changes it. A saved setting (`setting-saved`) or two-factor turned on redraws it from what is stored.
 * An admin gets the account card only (Phase 5 builds the admin settings).
 */
new class extends Component {
    #[On('setting-saved')]
    #[On('two-factor-enabled')]
    public function refresh(): void
    {
        // Nothing to change: answering the event redraws the column from the saved values.
    }

    /**
     * The rows of the summary: what each says, whether it is on, and the section that changes it.
     *
     * @return array{account: list<array{text: string, on: bool, href: string}>, choices: list<array{text: string, on: bool, href: string}>}
     */
    public function with(): array
    {
        $user = Auth::user();
        $verified = $user->hasVerifiedEmail();
        $account = [['text' => $verified ? __('Email verified') : __('Email not verified'), 'on' => $verified, 'href' => '#profile']];

        // Two-factor lives in the Security section, which an account that is not verified does not have yet.
        if ($verified && Features::canManageTwoFactorAuthentication()) {
            $twoFactor = $user->hasEnabledTwoFactorAuthentication();
            $account[] = ['text' => $twoFactor ? __('Two-factor on') : __('Two-factor off'), 'on' => $twoFactor, 'href' => '#security'];
        }

        $choices = [];

        if (Gate::allows('use-reader-side') && $verified) {
            $profile = $user->profile;
            $choices[] = ['text' => $profile->personalization_enabled ? __('Personalization on') : __('Personalization off'), 'on' => $profile->personalization_enabled, 'href' => '#privacy'];

            if (config('bookflix.ai.enabled')) {
                $ai = $profile->ai_explanations_enabled && $profile->personalization_enabled;
                $choices[] = ['text' => $ai ? __('AI explanations on') : __('AI explanations off'), 'on' => $ai, 'href' => '#ai'];
            }

            $mature = MatureAccess::allows($user);
            $choices[] = ['text' => $mature ? __('Mature titles shown') : __('Mature titles hidden'), 'on' => $mature, 'href' => '#privacy'];
        }

        return ['account' => $account, 'choices' => $choices];
    }
}; ?>

@php($user = auth()->user())

<div class="flex flex-col gap-4" data-test="settings-summary">
    <x-settings.summary-card :title="__('Your account')" data-test="summary-account">
        <div class="flex items-center gap-3">
            <flux:avatar
                :name="$user->name"
                :initials="$user->initials()"
                :src="$user->can('use-reader-side') ? $user->avatarUrl() : null"
            />

            <div class="min-w-0">
                <p class="truncate font-medium text-ink">{{ $user->name }}</p>
                <p class="truncate text-meta text-ink-subtle">{{ $user->email }}</p>
            </div>
        </div>

        <x-settings.summary-rows :rows="$account" class="mt-3" />
    </x-settings.summary-card>

    @if ($choices !== [])
        <x-settings.summary-card :title="__('Your choices')" data-test="summary-choices">
            <x-settings.summary-rows :rows="$choices" />
        </x-settings.summary-card>
    @endif

    @can('use-reader-side')
        <x-settings.upload-quota />
    @endcan

    {{-- Phase 9: country field --}}
</div>
