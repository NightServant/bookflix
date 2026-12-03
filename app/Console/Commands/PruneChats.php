<?php

namespace App\Console\Commands;

use App\Models\AssistantConversation;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('bookflix:prune-chats')]
#[Description('Archive Ask chats left unused, and delete chats archived long enough ago')]
class PruneChats extends Command
{
    /**
     * Archive first, delete later (P3-R25). A chat not touched for `chat_archive_days` (no message, rename or restore: each moves `updated_at`)
     * is archived; a chat archived more than `chat_delete_days` ago, by the reader or by this rule, is deleted with its messages (foreign key
     * cascade). Restoring a chat clears `archived_at` and moves `updated_at`, so it starts again from the beginning.
     */
    public function handle(): int
    {
        $archived = AssistantConversation::query()
            ->whereNull('archived_at')
            ->where('updated_at', '<', now()->subDays((int) config('bookflix.privacy.chat_archive_days')))
            ->update(['archived_at' => now(), 'updated_at' => now()]);

        $deleted = AssistantConversation::query()
            ->where('archived_at', '<', now()->subDays((int) config('bookflix.privacy.chat_delete_days')))
            ->delete();

        $this->info("Archived {$archived} chat(s), deleted {$deleted}.");

        return self::SUCCESS;
    }
}
