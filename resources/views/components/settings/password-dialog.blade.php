{{--
    The password check in front of the actions that weaken sign-in (A3, D2-18): turning two-factor off or on, the recovery codes, and passkeys.
    `$store.passwordGate` (resources/js/settings.js) opens it when the password has not been confirmed in the last three hours, posts it to
    Fortify's confirm endpoint as JSON, and then runs the action that asked. The server checks the same thing on every one of those actions
    (RequiresRecentPassword), so this dialog is only where the question is asked, never the guard itself. It sits outside the sections, so their
    updates never redraw it.
--}}
<div wire:ignore>
    <flux:modal name="confirm-password" class="max-w-md md:min-w-md" x-on:close="$store.passwordGate.closed()">
        <form
            method="POST"
            action="{{ route('password.confirm.store') }}"
            data-password-dialog
            data-status-url="{{ route('password.confirmation') }}"
            data-wrong-password="{{ __('That password is not right.') }}"
            data-throttled="{{ __('Too many attempts. Try again in a minute.') }}"
            data-failed="{{ __('We could not check your password. Reload the page and try again.') }}"
            x-on:submit.prevent="$store.passwordGate.submit($event.target)"
            class="space-y-6"
        >
            @csrf

            <div class="space-y-2">
                <flux:heading size="lg" level="2">{{ __('Confirm your password to continue') }}</flux:heading>
                <flux:text>{{ __('This keeps your sign-in safe if someone else is at your device. You will not be asked again for :time.', ['time' => trans_choice(':count hour|:count hours', max(1, intdiv((int) config('auth.password_timeout'), 3600)))]) }}</flux:text>
            </div>

            <flux:input
                name="password"
                type="password"
                :label="__('Password')"
                required
                autocomplete="current-password"
                autofocus
                viewable
                data-test="confirm-password-input"
                x-on:input="$store.passwordGate.error = ''"
            />

            <p
                role="alert"
                data-test="confirm-password-error"
                x-show="$store.passwordGate.error"
                x-text="$store.passwordGate.error"
                class="text-meta text-red-400"
                style="display: none"
            ></p>

            <div class="flex flex-wrap justify-end gap-3">
                <flux:modal.close>
                    <x-cta variant="secondary" type="button" icon="x-mark">{{ __('Cancel') }}</x-cta>
                </flux:modal.close>

                <x-cta variant="light" type="submit" icon="check" data-test="confirm-password-submit" x-bind:disabled="$store.passwordGate.busy">
                    {{ __('Confirm') }}
                </x-cta>
            </div>
        </form>
    </flux:modal>
</div>
