<?php

use App\Concerns\PasswordValidationRules;
use App\Support\DeviceLabel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use App\Livewire\SettingsSection;
use Laravel\Passkeys\Actions\DeletePasskey;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;

/*
 * Settings › Security, a section of the settings page (pages::settings.index): the password, two-factor sign-in and passkeys. Needs a verified
 * email, checked on every request (the route now carries only `auth`); an admin keeps this section. The page is no longer behind
 * password.confirm, so every action that weakens sign-in first asks for a recent password confirmation (RequiresRecentPassword); the buttons go
 * through `$store.passwordGate`, which asks for the password in a dialog when it is needed. Changing the password asks for the current one in its
 * own dialog instead.
 *
 * Sessions (P4-R6): where the account is signed in now, from the `sessions` table (the database session driver), and one action that signs out
 * every other one.
 */
new class extends SettingsSection {
    use PasswordValidationRules;

    public string $current_password = '';
    public string $password = '';
    public string $password_confirmation = '';

    public bool $canManageTwoFactor;

    public bool $twoFactorEnabled;

    public bool $requiresConfirmation;

    #[Locked]
    public bool $canManagePasskeys;

    #[Locked]
    public array $passkeys = [];

    public bool $showDeleteModal = false;

    #[Locked]
    public ?int $deletingPasskeyId = null;

    #[Locked]
    public string $deletingPasskeyName = '';

    /** The password typed into the "Sign out other sessions" dialog. */
    public string $sessionsPassword = '';

    /** What the last sign-out did, for the line under the list. */
    #[Locked]
    public string $sessionsStatus = '';

    public function boot(): void
    {
        abort_unless(Auth::user()->hasVerifiedEmail(), 403);
    }

    /**
     * Mount the component.
     */
    public function mount(DisableTwoFactorAuthentication $disableTwoFactorAuthentication): void
    {
        $this->canManageTwoFactor = Features::canManageTwoFactorAuthentication();

        if ($this->canManageTwoFactor) {
            if (Fortify::confirmsTwoFactorAuthentication() && is_null(auth()->user()->two_factor_confirmed_at)) {
                $disableTwoFactorAuthentication(auth()->user());
            }

            $this->twoFactorEnabled = auth()->user()->hasEnabledTwoFactorAuthentication();
            $this->requiresConfirmation = Features::optionEnabled(Features::twoFactorAuthentication(), 'confirm');
        }

        $this->canManagePasskeys = Features::canManagePasskeys();

        if ($this->canManagePasskeys) {
            $this->loadPasskeys();
        }
    }

    /**
     * Update the password for the currently authenticated user.
     */
    public function updatePassword(): void
    {
        try {
            $validated = $this->validate([
                'current_password' => $this->currentPasswordRules(),
                'password' => $this->passwordRules(),
            ]);
        } catch (ValidationException $e) {
            $this->reset('current_password', 'password', 'password_confirmation');

            throw $e;
        }

        Auth::user()->update([
            'password' => $validated['password'],
        ]);

        $this->reset('current_password', 'password', 'password_confirmation');

        Flux::modal('change-password')->close();
        Flux::toast(variant: 'success', text: __('Password updated.'));
    }

    /**
     * Forget what was typed into the change-password dialog when it closes.
     */
    public function resetPasswordForm(): void
    {
        $this->reset('current_password', 'password', 'password_confirmation');
        $this->resetErrorBag();
    }

    /**
     * Load the user's passkeys.
     */
    public function loadPasskeys(): void
    {
        $this->passkeys = auth()->user()->passkeys()
            ->select(['id', 'name', 'credential', 'created_at', 'last_used_at'])
            ->latest()
            ->get()
            ->map(fn ($passkey) => [
                'id' => $passkey->id,
                'name' => $passkey->name,
                'authenticator' => $passkey->authenticator,
                'created_at_diff' => $passkey->created_at->diffForHumans(),
                'last_used_at_diff' => $passkey->last_used_at?->diffForHumans(),
            ])
            ->toArray();
    }

    /**
     * Show the delete confirmation modal.
     */
    public function confirmDelete(int $passkeyId): void
    {
        $passkey = auth()->user()->passkeys()->findOrFail($passkeyId);

        $this->deletingPasskeyId = $passkey->id;
        $this->deletingPasskeyName = $passkey->name;
        $this->showDeleteModal = true;
    }

    /**
     * Delete the passkey.
     */
    public function deletePasskey(DeletePasskey $deletePasskey): void
    {
        if (! $this->deletingPasskeyId || ! $this->requirePassword()) {
            return;
        }

        $passkey = auth()->user()->passkeys()->findOrFail($this->deletingPasskeyId);

        $deletePasskey(auth()->user(), $passkey);

        $this->closeDeleteModal();
        $this->loadPasskeys();
    }

    /**
     * Close the delete confirmation modal.
     */
    public function closeDeleteModal(): void
    {
        $this->showDeleteModal = false;
        $this->deletingPasskeyId = null;
        $this->deletingPasskeyName = '';
    }

    /**
     * Where this account is signed in, newest first, from the database session store; null when sessions are kept elsewhere and cannot be listed.
     *
     * @return list<array{id: string, label: string, mobile: bool, ip: string, lastActive: string, current: bool}>|null
     */
    #[Computed]
    public function sessions(): ?array
    {
        if (config('session.driver') !== 'database') {
            return null;
        }

        return DB::table(config('session.table', 'sessions'))
            ->where('user_id', Auth::id())
            ->orderByDesc('last_activity')
            ->get(['id', 'ip_address', 'user_agent', 'last_activity'])
            ->map(fn (object $session): array => [
                'id' => (string) $session->id,
                'label' => DeviceLabel::fromUserAgent($session->user_agent),
                'mobile' => DeviceLabel::isMobile($session->user_agent),
                'ip' => (string) ($session->ip_address ?? __('Unknown address')),
                'lastActive' => Carbon::createFromTimestamp((int) $session->last_activity)->diffForHumans(),
                'current' => $session->id === session()->getId(),
            ])
            ->values()
            ->all();
    }

    /**
     * Sign out of every other session: after a recent password confirmation, and with the password typed again (it re-keys the account).
     * The remember-me token is replaced first, so a device that ticked "Remember me" cannot sign itself back in; logoutOtherDevices then
     * gives this device a cookie with the new token, and the other sessions' rows are deleted.
     */
    public function signOutOtherSessions(?string $password = null): void
    {
        if (! $this->requirePassword()) {
            return;
        }

        $this->sessionsPassword = $password ?? $this->sessionsPassword;

        try {
            $this->validate(['sessionsPassword' => $this->currentPasswordRules()], [], ['sessionsPassword' => __('password')]);
        } catch (ValidationException $e) {
            $this->reset('sessionsPassword');

            throw $e;
        }

        $user = Auth::user();

        $user->setRememberToken(Str::random(60));
        $user->save();

        Auth::logoutOtherDevices($this->sessionsPassword);

        $signedOut = DB::table(config('session.table', 'sessions'))
            ->where('user_id', $user->id)
            ->where('id', '!=', session()->getId())
            ->delete();

        $this->reset('sessionsPassword');
        unset($this->sessions);

        $this->sessionsStatus = trans_choice('Signed out of :count other session.|Signed out of :count other sessions.', $signedOut);

        Flux::modal('sign-out-sessions')->close();
        Flux::toast(variant: 'success', text: $this->sessionsStatus);
    }

    /**
     * Forget the password typed into the sign-out dialog when it closes.
     */
    public function resetSessionsForm(): void
    {
        $this->reset('sessionsPassword');
        $this->resetErrorBag('sessionsPassword');
    }

    /**
     * Handle the two-factor authentication enabled event.
     */
    #[On('two-factor-enabled')]
    public function onTwoFactorEnabled(): void
    {
        $this->twoFactorEnabled = true;
    }

    /**
     * Disable two-factor authentication for the user.
     */
    public function disable(DisableTwoFactorAuthentication $disableTwoFactorAuthentication): void
    {
        if (! $this->requirePassword()) {
            return;
        }

        $disableTwoFactorAuthentication(auth()->user());

        $this->twoFactorEnabled = false;

        $this->dispatch('setting-saved', setting: 'twoFactor');
        Flux::toast(variant: 'success', text: __('Two-factor sign-in is off.'));
    }
}; ?>

<div>
<x-settings.cards>
    <x-settings.group :title="__('Password')" :description="__('Use a long, random password that you do not use anywhere else.')">
        <flux:modal.trigger name="change-password">
            <x-cta variant="secondary" icon="key" icon:variant="outline" data-test="change-password-button">
                {{ __('Change password') }}
            </x-cta>
        </flux:modal.trigger>
    </x-settings.group>

    @if ($canManageTwoFactor)
        <x-settings.group :title="__('Two-Factor Authentication')" :description="__('Ask for a code from your phone as well as your password when you log in.')">
            <div class="flex w-full flex-col space-y-6 text-sm" wire:cloak>
                @if ($twoFactorEnabled)
                    <div class="space-y-4">
                        <flux:text>
                            {{ __('You will be prompted for a secure, random pin during login, which you can retrieve from the TOTP-supported application on your phone.') }}
                        </flux:text>

                        <div class="flex justify-start">
                            <x-cta
                                variant="danger"
                                icon="shield-exclamation"
                                icon:variant="outline"
                                x-on:click="$store.passwordGate.run(() => $wire.disable())"
                                data-test="disable-two-factor-button"
                            >
                                {{ __('Turn off two-factor') }}
                            </x-cta>
                        </div>

                        <livewire:pages::settings.two-factor.recovery-codes :$requiresConfirmation />
                    </div>
                @else
                    <div class="space-y-4">
                        <flux:text variant="subtle">
                            {{ __('When you enable two-factor authentication, you will be prompted for a secure pin during login. This pin can be retrieved from a TOTP-supported application on your phone.') }}
                        </flux:text>

                        <x-cta
                            variant="secondary"
                            icon="shield-check"
                            icon:variant="outline"
                            x-on:click="$store.passwordGate.run(() => { $flux.modal('two-factor-setup-modal').show(); $wire.$dispatch('start-two-factor-setup'); })"
                            data-test="enable-two-factor-button"
                        >
                            {{ __('Turn on two-factor') }}
                        </x-cta>

                        <livewire:pages::settings.two-factor-setup-modal :requires-confirmation="$requiresConfirmation" />
                    </div>
                @endif
            </div>
        </x-settings.group>
    @endif

    @if ($canManagePasskeys)
        <x-settings.group :title="__('Passkeys')" :description="__('Sign in with your fingerprint, face or device PIN instead of a password.')">
            <div class="flex w-full flex-col space-y-6 text-sm" wire:cloak>
                <div class="overflow-hidden rounded-card border border-hairline">
                    @forelse ($passkeys as $passkey)
                        <div class="flex items-center justify-between p-4 {{ ! $loop->last ? 'border-b border-hairline' : '' }}">
                            <div class="flex items-center gap-4">
                                <div class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-surface-input">
                                    <flux:icon.key class="size-5 text-ink-subtle" />
                                </div>
                                <div class="space-y-1">
                                    <div class="flex items-center gap-2.5">
                                        <p class="font-medium tracking-tight">{{ $passkey['name'] }}</p>
                                        @if ($passkey['authenticator'])
                                            <flux:badge size="sm">{{ $passkey['authenticator'] }}</flux:badge>
                                        @endif
                                    </div>
                                    <p class="text-ink-subtle text-xs">
                                        {{ __('Added :time', ['time' => $passkey['created_at_diff']]) }}
                                        @if ($passkey['last_used_at_diff'])
                                            <span class="opacity-50 mx-1">/</span>
                                            {{ __('Last used :time', ['time' => $passkey['last_used_at_diff']]) }}
                                        @endif
                                    </p>
                                </div>
                            </div>

                            <flux:button
                                variant="ghost"
                                size="sm"
                                icon="trash"
                                icon:variant="outline"
                                aria-label="{{ __('Remove passkey :name', ['name' => $passkey['name']]) }}"
                                wire:click="confirmDelete({{ $passkey['id'] }})"
                                class="min-h-11 min-w-11 text-red-500 hover:text-red-600 hover:bg-red-50 dark:hover:bg-red-950/50"
                            />
                        </div>
                    @empty
                        <div class="p-8 text-center">
                            <div class="mx-auto mb-4 flex size-14 items-center justify-center rounded-2xl bg-surface-input">
                                <flux:icon.key class="size-7 text-ink-subtle" />
                            </div>
                            <p class="font-medium">{{ __('No passkeys yet') }}</p>
                            <flux:text class="mt-1">{{ __('Add a passkey to sign in without a password') }}</flux:text>
                        </div>
                    @endforelse
                </div>

                <x-passkey-registration />
            </div>
        </x-settings.group>
    @endif

    @if ($this->sessions !== null)
        @php($others = collect($this->sessions)->where('current', false)->count())

        <x-settings.group :title="__('Sessions')" :description="__('Where your account is signed in now. Sign out the others if you do not recognise one, or after using a shared computer.')">
            <div class="space-y-4">
                <ul class="overflow-hidden rounded-card border border-hairline" data-test="sessions">
                    @foreach ($this->sessions as $session)
                        <li @class(['flex items-start gap-4 p-4', 'border-b border-hairline' => ! $loop->last]) data-test="session-row" wire:key="session-{{ $loop->index }}">
                            <div class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-surface-input">
                                <flux:icon :name="$session['mobile'] ? 'device-phone-mobile' : 'computer-desktop'" variant="outline" class="size-5 text-ink-subtle" />
                            </div>

                            <div class="min-w-0 flex-1 space-y-1">
                                <p class="flex flex-wrap items-center gap-2 font-medium tracking-tight">
                                    {{ $session['label'] }}
                                    @if ($session['current'])
                                        <flux:badge size="sm" data-test="this-device">{{ __('This device') }}</flux:badge>
                                    @endif
                                </p>
                                <p class="text-meta break-words text-ink-subtle">
                                    {{ $session['ip'] }}
                                    <span aria-hidden="true" class="mx-1 opacity-50">/</span>
                                    {{ $session['current'] ? __('Active now') : __('Last active :time', ['time' => $session['lastActive']]) }}
                                </p>
                            </div>
                        </li>
                    @endforeach
                </ul>

                <p role="status" aria-live="polite" class="text-meta text-ink-subtle empty:hidden" data-test="sessions-status">{{ $sessionsStatus }}</p>

                @if ($others > 0)
                    <x-cta
                        variant="secondary"
                        icon="arrow-right-start-on-rectangle"
                        icon:variant="outline"
                        x-on:click="$store.passwordGate.run(() => $flux.modal('sign-out-sessions').show())"
                        data-test="sign-out-other-sessions-button"
                    >
                        {{ __('Sign out other sessions') }}
                    </x-cta>
                @else
                    <p class="text-meta text-ink-subtle">{{ __('Only this device is signed in.') }}</p>
                @endif
            </div>
        </x-settings.group>
    @endif
</x-settings.cards>

    {{-- The dialogs sit after the cards, so none of them takes a cell of the grid. --}}
    <flux:modal name="change-password" class="max-w-md md:min-w-md" x-on:close="$wire.resetPasswordForm()">
    <form method="POST" wire:submit="updatePassword" class="space-y-6">
        <div class="space-y-2">
            <flux:heading size="lg" level="2">{{ __('Change password') }}</flux:heading>
            <flux:text>{{ __('Enter your current password, then the new one twice.') }}</flux:text>
        </div>

        <flux:input
            wire:model="current_password"
            :label="__('Current password')"
            type="password"
            required
            autocomplete="current-password"
            viewable
        />
        <flux:input
            wire:model="password"
            :label="__('New password')"
            type="password"
            required
            autocomplete="new-password"
            passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
            viewable
        />
        <flux:input
            wire:model="password_confirmation"
            :label="__('Confirm password')"
            type="password"
            required
            autocomplete="new-password"
            passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
            viewable
        />

        <div class="flex flex-wrap justify-end gap-3">
            <flux:modal.close>
                <x-cta variant="secondary" type="button" icon="x-mark">{{ __('Cancel') }}</x-cta>
            </flux:modal.close>

            <x-cta variant="light" type="submit" icon="check" icon:variant="outline" data-test="update-password-button">
                {{ __('Save') }}
            </x-cta>
        </div>
    </form>
    </flux:modal>

    @if ($this->sessions !== null)
        <flux:modal name="sign-out-sessions" class="max-w-md md:min-w-md" x-on:close="$wire.resetSessionsForm()">
            <form wire:submit="signOutOtherSessions" class="space-y-6">
                <div class="space-y-2">
                    <flux:heading size="lg" level="2">{{ __('Sign out other sessions') }}</flux:heading>
                    <flux:text>{{ __('Every other device signed in to your account is signed out, including ones that were remembered. Enter your password to go ahead.') }}</flux:text>
                </div>

                <flux:input wire:model="sessionsPassword" name="sessionsPassword" :label="__('Password')" type="password" required autocomplete="current-password" viewable data-test="sessions-password-input" />

                <div class="flex flex-wrap justify-end gap-3">
                    <flux:modal.close>
                        <x-cta variant="secondary" type="button" icon="x-mark">{{ __('Cancel') }}</x-cta>
                    </flux:modal.close>

                    <x-cta variant="light" type="submit" icon="arrow-right-start-on-rectangle" icon:variant="outline" data-test="confirm-sign-out-sessions-button">
                        {{ __('Sign out') }}
                    </x-cta>
                </div>
            </form>
        </flux:modal>
    @endif

    <flux:modal
        name="delete-passkey-modal"
        class="max-w-md md:min-w-md"
        @close="closeDeleteModal"
        wire:model="showDeleteModal"
    >
        <div class="space-y-6">
            <div class="space-y-2">
                <flux:heading size="lg">{{ __('Remove passkey') }}</flux:heading>
                <flux:text>
                    {{ __('Are you sure you want to remove the passkey ":name"? You will no longer be able to use it to sign in.', ['name' => $deletingPasskeyName]) }}
                </flux:text>
            </div>

            <div class="flex gap-3 justify-end">
                <x-cta
                    variant="secondary"
                    icon="x-mark"
                    wire:click="closeDeleteModal"
                >
                    {{ __('Cancel') }}
                </x-cta>
                <x-cta
                    variant="danger"
                    icon="trash"
                    icon:variant="outline"
                    x-on:click="$store.passwordGate.run(() => $wire.deletePasskey())"
                    data-test="confirm-remove-passkey-button"
                >
                    {{ __('Remove passkey') }}
                </x-cta>
            </div>
        </div>
    </flux:modal>
</div>
