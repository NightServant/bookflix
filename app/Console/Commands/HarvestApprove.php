<?php

namespace App\Console\Commands;

use App\Harvest\Models\Source;
use App\Harvest\SourceRefused;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * The owner's written approval of a harvest source, and the only way a source is approved (Phase 8). It records the approving admin, the time and
 * the date the source's terms were checked, after printing the vetting fields being approved; `--enable` also switches the source on. A source on
 * the F4 list is never approved. Nothing runs until HARVEST_ENABLED is true as well.
 */
#[Signature('harvest:approve {key : The source key, for example gutenberg} {--admin-email= : The email address of the admin approving it (the owner)} {--enable : Also switch the source on}')]
#[Description('Record the owner\'s approval of a harvest source (and switch it on with --enable)')]
class HarvestApprove extends Command
{
    public function handle(): int
    {
        $email = $this->option('admin-email');
        $admin = is_string($email) && trim($email) !== '' ? User::query()->where('email', trim($email))->first() : null;

        if ($admin === null || ! $admin->is_admin || $admin->deactivated_at !== null) {
            $this->error('Give the email address of an active admin with --admin-email.');

            return self::FAILURE;
        }

        $key = $this->argument('key');
        $source = is_string($key) ? Source::query()->where('key', $key)->first() : null;

        if ($source === null) {
            $this->error('No harvest source has that key. Seed the sources first: php artisan db:seed --class=HarvestSourceSeeder');

            return self::FAILURE;
        }

        $refusal = $source->refusal();

        if ($refusal !== null) {
            $this->error($refusal);

            return self::FAILURE;
        }

        $this->line("Approving {$source->name} ({$source->base_url}), licence policy {$source->license_policy}, on these vetting notes:");
        $this->table(['Field', 'Value'], collect($source->vetting ?? [])->map(fn (mixed $value, string $field): array => [$field, is_scalar($value) ? (string) $value : (string) json_encode($value)])->values()->all());

        try {
            $source->forceFill([
                'terms_checked_at' => now(),
                'approved_by' => $admin->id,
                'approved_at' => now(),
                'enabled' => $this->option('enable') ? true : $source->enabled,
            ])->save();
        } catch (SourceRefused $refused) {
            $this->error($refused->getMessage());

            return self::FAILURE;
        }

        $this->info($source->enabled
            ? "{$source->name} is approved by {$admin->email} and switched on. It runs once HARVEST_ENABLED is true."
            : "{$source->name} is approved by {$admin->email}. Switch it on with --enable.");

        return self::SUCCESS;
    }
}
