<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Symfony\Component\Console\Formatter\OutputFormatter;

#[Signature('bookflix:make-admin {email : The email address of the new admin} {--name=Bookflix Admin : The name shown for the account}')]
#[Description('Create a new admin account with a generated password, printed once')]
class MakeAdmin extends Command
{
    /**
     * Execute the console command.
     *
     * The password is generated here and never taken as an argument, so it cannot land in shell history; it is printed once and logged nowhere.
     */
    public function handle(): int
    {
        $email = $this->stringArgument('email');

        if (Validator::make(['email' => $email], ['email' => ['required', 'email:rfc', 'max:255']])->fails()) {
            $this->error('That is not a valid email address.');

            return self::FAILURE;
        }

        if (User::where('email', $email)->exists()) {
            $this->error('A user with that email address already exists. Use bookflix:grant-admin to promote an existing account.');

            return self::FAILURE;
        }

        $password = Str::password(24);

        DB::transaction(function () use ($email, $password): void {
            $user = new User(['name' => $this->stringOption('name'), 'email' => $email, 'password' => $password]);
            $user->is_admin = true;
            $user->save();
            $user->markEmailAsVerified();

            // An admin never meets onboarding, which is a reader's first-run page (see EnsureOnboarded).
            $user->profile()->updateOrCreate([], ['onboarded_at' => now()]);
        });

        $this->info("Admin created for {$email}.");
        // Escaped: the console reads `\<` and `</>` as markup, and a password containing them would print with characters missing.
        $this->line('Password: '.OutputFormatter::escape($password));
        $this->warn('Store this password now: it is shown only once. Change it after the first sign-in.');

        return self::SUCCESS;
    }

    private function stringArgument(string $name): string
    {
        $value = $this->argument($name);

        return is_string($value) ? $value : '';
    }

    private function stringOption(string $name): string
    {
        $value = $this->option($name);

        return is_string($value) ? $value : '';
    }
}
