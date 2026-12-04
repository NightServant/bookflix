<?php

use App\Concerns\PasswordValidationRules;
use App\Livewire\Actions\Logout;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

new class extends Component {
    use PasswordValidationRules;

    public string $password = '';

    public function boot(): void
    {
        abort_unless(Auth::user()->hasVerifiedEmail(), 403);
    }

    /**
     * Deactivate the currently authenticated user and sign them out everywhere.
     */
    public function deactivateAccount(Logout $logout): void
    {
        $this->validate([
            'password' => $this->currentPasswordRules(),
        ]);

        $user = Auth::user();

        $user->forceFill(['deactivated_at' => now()])->save();

        DB::table('sessions')->where('user_id', $user->id)->delete();

        $logout();

        $this->redirect('/', navigate: true);
    }
}; ?>

<flux:modal name="confirm-account-deactivation" :show="$errors->isNotEmpty()" focusable class="max-w-lg">
    <form method="POST" wire:submit="deactivateAccount" class="space-y-6">
        <div>
            <flux:heading size="lg">{{ __('Are you sure you want to deactivate your account?') }}</flux:heading>

            <flux:subheading>
                {{ __('You will be signed out everywhere and will not be able to log in again. Your account and all of its data will be permanently deleted after :days days, and we will email you on day :notice_day before that happens. Please enter your password to confirm.', ['days' => config('bookflix.privacy.deactivated_retention_days'), 'notice_day' => config('bookflix.privacy.deactivated_retention_days') - config('bookflix.privacy.deletion_notice_days')]) }}
            </flux:subheading>

            <p class="mt-3 text-meta">
                <a href="{{ route('legal.privacy') }}#deactivation" class="focus-ring rounded-control text-ink underline underline-offset-4 hover:text-ink-subtle">{{ __('What happens to my data') }}</a>
            </p>
        </div>

        <flux:input wire:model="password" :label="__('Password')" type="password" viewable />

        <div class="flex flex-wrap justify-end gap-2">
            <flux:modal.close>
                <x-cta variant="secondary" icon="x-mark" icon:variant="outline">{{ __('Cancel') }}</x-cta>
            </flux:modal.close>

            <x-cta variant="danger" type="submit" icon="trash" icon:variant="outline" data-test="confirm-deactivate-account-button">
                {{ __('Deactivate account') }}
            </x-cta>
        </div>
    </form>
</flux:modal>
