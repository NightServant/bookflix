<?php

namespace App\Console\Commands;

use App\Actions\Ratings\RecalculateRatedMedia;
use App\Enums\AccessType;
use App\Library\ExportStorage;
use App\Models\ContentSource;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

#[Signature('bookflix:purge-deactivated-accounts')]
#[Description('Permanently delete accounts deactivated longer than the retention period')]
class PurgeDeactivatedAccounts extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(RecalculateRatedMedia $ratings, ExportStorage $exports): int
    {
        $cutoff = now()->subDays(config('bookflix.privacy.deactivated_retention_days'));
        $purged = 0;

        // Only once the reader was told (P3-R24): the notice for this deactivation went out at least NOTICE_HOURS ago. An account whose notice
        // has not gone out yet waits for `bookflix:send-deletion-notices`, and is deleted on a later run.
        User::query()
            ->where('deactivated_at', '<', $cutoff)
            ->whereColumn('deletion_notice_sent_at', '>', 'deactivated_at')
            ->where('deletion_notice_sent_at', '<=', now()->subHours(SendDeletionNotices::NOTICE_HOURS))
            ->lazyById()
            ->each(function (User $user) use ($ratings, $exports, &$purged) {
                if ($user->profile->avatar_path) {
                    Storage::disk(config('bookflix.avatar_disk'))->delete($user->profile->avatar_path);
                }

                // Their uploaded books go one by one through the model, so each file leaves the reader disk with its row. The walk is by id, not by
                // offset: an offset chunk would skip rows as the ones before them are deleted.
                ContentSource::query()
                    ->where('access_type', AccessType::UserOwned)
                    ->where('owner_user_id', $user->id)
                    ->lazyById(500)
                    ->each(fn (ContentSource $source) => $source->delete());

                // The account's scores go with it. Its stories are refreshed first: a reader deactivated before that was wired never refreshed them.
                $ratings->handle($user);
                $exports->clear($user->id);
                // Notices point at their reader without a foreign key, so the database does not take them along.
                $user->notifications()->delete();
                $user->delete();
                $purged++;
            });

        $this->info("Purged {$purged} deactivated account(s).");

        return self::SUCCESS;
    }
}
