<?php

use Laravel\Fortify\Actions\GenerateNewRecoveryCodes;
use Livewire\Attributes\Locked;
use App\Livewire\SettingsSection;

/*
 * The two-factor recovery codes in Settings › Security. They are secrets, so none of them is in the page or its snapshot until the person asks to
 * see them with a recent password confirmation (RequiresRecentPassword); hiding them drops them from the component's state again.
 */
new class extends SettingsSection {
    #[Locked]
    public array $recoveryCodes = [];

    #[Locked]
    public bool $shown = false;

    /**
     * Show the recovery codes, after a recent password confirmation.
     */
    public function showCodes(): void
    {
        if (! $this->requirePassword()) {
            return;
        }

        $this->loadRecoveryCodes();
        $this->shown = true;
    }

    /**
     * Hide the recovery codes and forget them.
     */
    public function hideCodes(): void
    {
        $this->reset('recoveryCodes', 'shown');
    }

    /**
     * Generate new recovery codes for the user, after a recent password confirmation, and show them.
     */
    public function regenerateRecoveryCodes(GenerateNewRecoveryCodes $generateNewRecoveryCodes): void
    {
        if (! $this->requirePassword()) {
            return;
        }

        $generateNewRecoveryCodes(auth()->user());

        $this->loadRecoveryCodes();
        $this->shown = true;
    }

    /**
     * Load the recovery codes for the user.
     */
    private function loadRecoveryCodes(): void
    {
        $user = auth()->user();

        if ($user->hasEnabledTwoFactorAuthentication() && $user->two_factor_recovery_codes) {
            try {
                $this->recoveryCodes = json_decode(decrypt($user->two_factor_recovery_codes), true);
            } catch (Exception) {
                $this->addError('recoveryCodes', 'Failed to load recovery codes');

                $this->recoveryCodes = [];
            }
        }
    }
}; ?>

<div class="space-y-6 rounded-card border border-hairline py-6">
    <div class="px-6 space-y-2">
        <div class="flex items-center gap-2">
            <flux:icon.lock-closed variant="outline" class="size-4"/>
            <flux:heading size="lg" level="3">{{ __('2FA recovery codes') }}</flux:heading>
        </div>
        <flux:text variant="subtle">
            {{ __('Recovery codes let you regain access if you lose your 2FA device. Store them in a secure password manager.') }}
        </flux:text>
    </div>

    <div class="px-6">
        {{-- Two equal columns on a wide screen, two full-width rows on a phone. White, not red: red is kept for reading. --}}
        <div class="grid gap-3 sm:grid-cols-2" data-test="recovery-code-actions">
            @if ($shown)
                <x-cta
                    variant="light"
                    class="w-full"
                    icon="eye-slash"
                    icon:variant="outline"
                    wire:click="hideCodes"
                    aria-expanded="true"
                    aria-controls="recovery-codes-section"
                    data-test="hide-recovery-codes"
                >
                    {{ __('Hide recovery codes') }}
                </x-cta>

                <x-cta
                    icon="arrow-path"
                    variant="secondary"
                    class="w-full"
                    x-on:click="$store.passwordGate.run(() => $wire.regenerateRecoveryCodes())"
                    :loading="true"
                    wire:target="regenerateRecoveryCodes"
                    data-test="regenerate-recovery-codes"
                >
                    {{ __('Regenerate codes') }}
                </x-cta>
            @else
                <x-cta
                    variant="light"
                    class="w-full"
                    icon="eye"
                    icon:variant="outline"
                    x-on:click="$store.passwordGate.run(() => $wire.showCodes())"
                    :loading="true"
                    wire:target="showCodes"
                    aria-expanded="false"
                    aria-controls="recovery-codes-section"
                    data-test="show-recovery-codes"
                >
                    {{ __('View recovery codes') }}
                </x-cta>
            @endif
        </div>

        <div id="recovery-codes-section" @class(['relative overflow-hidden', 'hidden' => ! $shown])>
            <div class="mt-3 space-y-3">
                @error('recoveryCodes')
                    <flux:callout variant="danger" icon="x-circle" heading="{{$message}}"/>
                @enderror

                @if (filled($recoveryCodes))
                    <div
                        class="grid gap-1 p-4 font-mono text-sm rounded-control bg-surface-input"
                        role="list"
                        aria-label="{{ __('Recovery codes') }}"
                    >
                        @foreach($recoveryCodes as $code)
                            <div
                                role="listitem"
                                class="select-text"
                                wire:loading.class="opacity-50 animate-pulse"
                            >
                                {{ $code }}
                            </div>
                        @endforeach
                    </div>
                    <flux:text variant="subtle" class="text-xs">
                        {{ __('Each recovery code can be used once to access your account and will be removed after use. If you need more, click Regenerate codes above.') }}
                    </flux:text>
                @endif
            </div>
        </div>
    </div>
</div>
