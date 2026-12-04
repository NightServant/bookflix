<?php

use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/*
 * Settings › Account: deactivation, in its dashed danger box, behind the password dialog (pages::settings.deactivate-account-modal). Needs a
 * verified email, checked on every request.
 */
new class extends Component {
    public function boot(): void
    {
        abort_unless(Auth::user()->hasVerifiedEmail(), 403);
    }
}; ?>

<div>
<x-settings.cards :columns="1">
    <x-settings.group danger :title="__('Deactivate account')" :description="__('Deactivate your account and sign out everywhere. Its data is permanently deleted after :days days.', ['days' => config('bookflix.privacy.deactivated_retention_days')])">
        <flux:modal.trigger name="confirm-account-deactivation">
            <x-cta variant="danger" icon="trash" icon:variant="outline" data-test="deactivate-account-button">
                {{ __('Deactivate account') }}
            </x-cta>
        </flux:modal.trigger>

        <livewire:pages::settings.deactivate-account-modal />
    </x-settings.group>
</x-settings.cards>
</div>
