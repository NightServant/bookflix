<?php

namespace App\Console\Commands;

use App\Notifications\NewEpisodeAvailable;
use App\Platforms\CopyExternalLinks;
use App\Platforms\NewEpisodes;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Notifications\DatabaseNotification;

#[Signature('bookflix:check-new-episodes')]
#[Description('Look for new episodes of followed series and tell their followers')]
class CheckNewEpisodes extends Command
{
    /**
     * A "Where to read" link an admin verified since the last run becomes a platform link first, so its story can be followed (P9-R16). Notices older
     * than `bookflix.privacy.notice_days` are deleted.
     */
    public function handle(CopyExternalLinks $links, NewEpisodes $episodes): int
    {
        $copied = $links->run();
        $sent = $episodes->check();

        DatabaseNotification::query()
            ->where('type', NewEpisodeAvailable::class)
            ->where('created_at', '<', now()->subDays((int) config('bookflix.privacy.notice_days')))
            ->delete();

        $this->info("Copied {$copied} platform link(s), sent {$sent} new-episode notice(s).");

        return self::SUCCESS;
    }
}
