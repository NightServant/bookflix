<?php

use App\Concerns\ProfileValidationRules;
use Flux\Flux;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Laravel\Fortify\Features;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
 * Admin settings (A6): the reader settings page's design (A3) for an admin account. Profile holds the name, edited in a dialog, and the email,
 * shown as text: an admin's email cannot be changed here or anywhere else signed in as that admin (the User model refuses it, P5-R4), so this
 * page has no field for it. Security is the settings page's own section, embedded: two-factor, passkeys and sessions, behind the same password
 * dialog (D2-18, P5-R11). Changing the password is the sign-in pages' reset flow, as for a reader (P4-R20, P5-R13).
 */
new #[Title('Settings')] class extends Component {
    use ProfileValidationRules;

    public string $name = '';

    public function boot(): void
    {
        Gate::authorize('access-admin');
    }

    public function mount(): void
    {
        $this->name = Auth::user()->name;
    }

    /**
     * Opening the dialog starts from the saved name, not a half-typed one from before.
     */
    public function editName(): void
    {
        $this->name = Auth::user()->name;
        $this->resetErrorBag();

        Flux::modal('edit-name')->show();
    }

    /**
     * Save the name, and only the name.
     */
    public function updateName(): void
    {
        $validated = $this->validate(Arr::only($this->profileRules(Auth::id()), ['name']));

        Auth::user()->forceFill(['name' => $validated['name']])->save();

        Flux::modal('edit-name')->close();
        Flux::toast(variant: 'success', text: __('Name updated.'));
    }

    public function showsSecurity(): bool
    {
        return Auth::user()->hasVerifiedEmail()
            && (Features::canManageTwoFactorAuthentication() || Features::canManagePasskeys() || config('session.driver') === 'database');
    }
}; ?>

@php($admin = auth()->user())

<div class="py-8">
    <x-admin-header :eyebrow="__('Account')" :title="__('Settings')" :description="__('Your name, how you sign in, and where you are signed in.')" />

    {{-- The sections, with the summary column beside them from 1024px and under them below that, as on the reader settings page. --}}
    <div class="mt-6 grid gap-8 lg:grid-cols-[minmax(0,1fr)_22.5rem]">
        <div class="flex min-w-0 flex-col gap-10">
            <x-settings.section id="profile" :title="__('Profile')" :description="__('The name other admins see, and the email you sign in with.')">
                <x-settings.card bare>
                    <x-settings.group plain :title="__('Name')" :description="__('Shown in the admin sidebar and on what you change.')">
                        <div class="flex flex-wrap items-center gap-x-6 gap-y-3">
                            <p class="min-w-0 text-body text-ink wrap-anywhere" data-test="admin-name">{{ $admin->name }}</p>
                            <x-cta variant="outline" icon="pencil-square" wire:click="editName" data-test="edit-name-button">{{ __('Edit name') }}</x-cta>
                        </div>
                    </x-settings.group>

                    <x-settings.group plain :title="__('Email')" :description="__('Admin emails are set by the system owner and cannot be changed here.')">
                        <p class="text-body text-ink wrap-anywhere" data-test="admin-email">{{ $admin->email }}</p>
                    </x-settings.group>
                </x-settings.card>
            </x-settings.section>

            @if ($this->showsSecurity())
                <x-settings.section id="security" :title="__('Security')" :description="__('Keep your account safe with two-factor authentication and passkeys, and see where you are signed in.')">
                    <livewire:pages::settings.security />
                </x-settings.section>
            @endif
        </div>

        <aside aria-label="{{ __('Summary') }}" class="min-w-0 lg:sticky lg:top-6 lg:self-start">
            <livewire:pages::settings.summary />
        </aside>
    </div>

    <flux:modal name="edit-name" class="max-w-md md:min-w-md">
        <form wire:submit="updateName" class="space-y-6">
            <flux:heading size="lg" level="2">{{ __('Edit name') }}</flux:heading>

            <flux:input wire:model="name" :label="__('Name')" type="text" required maxlength="255" autocomplete="name" data-test="edit-name-input" />

            <div class="flex flex-wrap justify-end gap-3">
                <flux:modal.close>
                    <x-cta variant="outline" type="button">{{ __('Cancel') }}</x-cta>
                </flux:modal.close>

                <x-cta variant="primary" type="submit" icon="check" data-test="save-name-button">{{ __('Save') }}</x-cta>
            </div>
        </form>
    </flux:modal>

    {{-- The password check the Security section's actions ask for, outside the sections so their updates never redraw it. --}}
    @if ($this->showsSecurity())
        <x-settings.password-dialog />
    @endif
</div>
