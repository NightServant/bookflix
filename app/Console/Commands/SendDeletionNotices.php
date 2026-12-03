<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Notifications\AccountDeletionNotice;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('bookflix:send-deletion-notices')]
#[Description('Email readers whose deactivated account is about to be permanently deleted')]
class SendDeletionNotices extends Command
{
    /** The least time between the email and the deletion: the purge leaves an account alone until its notice is this old. */
    public const NOTICE_HOURS = 12;

    /**
     * Each account deactivated at least `deactivated_retention_days - deletion_notice_days` days ago (day 29 of 30) that has had no notice since
     * it was deactivated gets one (P3-R24). An account whose email fails is tried again on the next run, and is not deleted until then.
     */
    public function handle(): int
    {
        $retention = (int) config('bookflix.privacy.deactivated_retention_days');
        $due = now()->subDays($retention - (int) config('bookflix.privacy.deletion_notice_days'));
        $sent = 0;

        User::query()
            ->where('deactivated_at', '<=', $due)
            ->where(fn ($query) => $query->whereNull('deletion_notice_sent_at')->orWhereColumn('deletion_notice_sent_at', '<=', 'deactivated_at'))
            ->lazyById()
            ->each(function (User $user) use ($retention, &$sent) {
                // Never before the end of the window, and never sooner than NOTICE_HOURS from now, which is when the purge may first take it.
                $deletesOn = $user->deactivated_at->copy()->addDays($retention)->max(now()->addHours(self::NOTICE_HOURS));

                try {
                    $user->notify(new AccountDeletionNotice($deletesOn));
                } catch (Throwable $e) {
                    report($e);

                    return;
                }

                $user->forceFill(['deletion_notice_sent_at' => now()])->save();
                $sent++;
            });

        $this->info("Sent {$sent} deletion notice(s).");

        return self::SUCCESS;
    }
}
