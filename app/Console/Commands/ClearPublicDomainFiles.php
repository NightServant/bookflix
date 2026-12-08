<?php

namespace App\Console\Commands;

use App\Actions\Reader\VerifyContentSource;
use App\Enums\AccessType;
use App\Models\ContentSource;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/**
 * The owner's bulk verification of the catalogue's public-domain files from Project Gutenberg and Standard Ebooks: each one is verified as if an
 * admin saved it by hand (VerifyContentSource), with the provider's own licence text and "the United States" as the jurisdiction, which queues
 * its download. Gutenberg's record of each book is still read before its file is fetched, so a copyrighted book is refused there. The files go
 * to the reader disk, so the command refuses while that disk is this machine's own.
 */
#[Signature('reader:clear-public-domain {--admin-email= : The email address of the admin verifying the files (the owner)}')]
#[Description('Verify every unverified Project Gutenberg and Standard Ebooks file and queue its download to the reader disk')]
class ClearPublicDomainFiles extends Command
{
    public function handle(VerifyContentSource $verify): int
    {
        $email = $this->option('admin-email');
        $admin = is_string($email) && trim($email) !== '' ? User::query()->where('email', trim($email))->first() : null;

        if ($admin === null || ! $admin->is_admin || $admin->deactivated_at !== null) {
            $this->error('Give the email address of an active admin with --admin-email.');

            return self::FAILURE;
        }

        $disk = ContentSource::disk();

        if (config("filesystems.disks.{$disk}.driver") === 'local') {
            $this->error("The reader disk ({$disk}) is on this machine. Set BOOKFLIX_READER_DISK to the hosted bucket first.");

            return self::FAILURE;
        }

        $sources = ContentSource::query()
            ->awaitingVerification()
            ->where('access_type', AccessType::PublicDomain->value)
            ->where(fn (Builder $query) => $query->where('external_key', 'like', 'gutenberg:%')->orWhere('external_key', 'like', 'standardebooks:%'));

        $count = (clone $sources)->count();

        if ($count === 0) {
            $this->info('No Project Gutenberg or Standard Ebooks file is waiting for verification.');

            return self::SUCCESS;
        }

        // Two requests a book (its rights record and its file), one every pace_seconds.
        $hours = round($count * 2 * (float) config('bookflix.reader.fetch.pace_seconds') / 3600, 1);

        if (! $this->confirm("Verify {$count} files as {$admin->email}, public domain in the United States, and queue their downloads to the {$disk} disk (about {$hours} hours)?")) {
            return self::FAILURE;
        }

        $cleared = 0;
        $skipped = 0;

        $sources->lazyById()->each(function (ContentSource $source) use ($verify, $admin, &$cleared, &$skipped): void {
            if (trim((string) $source->license) === '') {
                $skipped++;

                return;
            }

            $verify->handle($source, $admin, (string) $source->license, $source->rights_holder, 'the United States');
            $cleared++;
        });

        $this->info("Verified {$cleared} files and queued their downloads. Horizon's downloads queue fetches them one at a time.");

        if ($skipped > 0) {
            $this->warn("{$skipped} files have no licence text and were left for an admin to verify by hand.");
        }

        return self::SUCCESS;
    }
}
