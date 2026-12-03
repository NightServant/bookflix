<x-layouts::auth :title="__('Register')">
    <div class="flex flex-col gap-6">
        <x-auth-header :title="__('Create an account')" :description="__('Enter your details to create your account. You will get an email to verify your address, then you can start browsing.')" />

        <!-- Session Status -->
        <x-auth-session-status :status="session('status')" />

        <form method="POST" action="{{ route('register.store') }}" class="flex flex-col gap-6">
            @csrf
            <!-- Name -->
            <flux:input
                name="name"
                :label="__('Name')"
                :value="old('name')"
                type="text"
                required
                autofocus
                autocomplete="name"
                :placeholder="__('Full name')"
            />

            <!-- Email Address -->
            <flux:input
                name="email"
                :label="__('Email address')"
                :value="old('email')"
                type="email"
                required
                autocomplete="email"
                placeholder="email@example.com"
            />

            <!-- Password -->
            <flux:input
                name="password"
                :label="__('Password')"
                type="password"
                required
                autocomplete="new-password"
                :placeholder="__('Password')"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                viewable
            />

            <!-- Confirm Password -->
            <flux:input
                name="password_confirmation"
                :label="__('Confirm password')"
                type="password"
                required
                autocomplete="new-password"
                :placeholder="__('Confirm password')"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                viewable
            />

            {{-- Agreeing to the terms only; the policy informs and asks no consent, so no consent is bundled with signing up (P3-R23). --}}
            <p class="text-center text-meta text-ink-subtle text-pretty">
                {{ __('By creating an account, you agree to the') }}
                <a href="{{ route('legal.terms') }}" class="focus-ring rounded-control text-ink underline underline-offset-4 hover:text-ink-subtle">{{ __('Terms of Use') }}</a>.
                {{ __('The') }}
                <a href="{{ route('legal.privacy') }}" class="focus-ring rounded-control text-ink underline underline-offset-4 hover:text-ink-subtle">{{ __('Privacy Policy') }}</a>
                {{ __('says what Bookflix keeps and why.') }}
            </p>

            <div class="flex items-center justify-end">
                <x-cta type="submit" icon="user-plus" icon:variant="outline" class="w-full" data-test="register-user-button">
                    {{ __('Create account') }}
                </x-cta>
            </div>
        </form>

        <div class="space-x-1 rtl:space-x-reverse text-center text-meta text-ink-subtle">
            <span>{{ __('Already have an account?') }}</span>
            <flux:link :href="route('login')" wire:navigate>{{ __('Log in') }}</flux:link>
        </div>
    </div>
</x-layouts::auth>
