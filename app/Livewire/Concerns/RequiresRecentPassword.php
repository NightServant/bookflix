<?php

namespace App\Livewire\Concerns;

/**
 * The server's half of the settings page's password dialog (A3, D2-18). The security section is no longer behind the password.confirm route
 * middleware, so each security action starts with `requirePassword()`: with a password confirmed within `auth.password_timeout` seconds it goes
 * on, the same rule and the same session stamp as password.confirm; otherwise it does nothing and asks the browser for the password
 * (`password-confirmation-required`, answered by the `passwordGate` store in resources/js/settings.js). The person then clicks again: a stale
 * action is never replayed on its own.
 */
trait RequiresRecentPassword
{
    protected function passwordIsFresh(): bool
    {
        return time() - (int) session('auth.password_confirmed_at', 0) <= (int) config('auth.password_timeout', 10800);
    }

    protected function requirePassword(): bool
    {
        if ($this->passwordIsFresh()) {
            return true;
        }

        $this->dispatch('password-confirmation-required');

        return false;
    }
}
