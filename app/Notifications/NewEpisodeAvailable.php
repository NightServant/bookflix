<?php

namespace App\Notifications;

use App\Models\PlatformLink;
use App\Models\User;
use App\Platforms\PlatformRegistry;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a reader a new episode of a series they follow is out: in Bookflix always, by email only when they turned that on (P9-R3). The email leads to
 * the story's page here, never straight to the platform.
 */
class NewEpisodeAvailable extends Notification implements ShouldQueue
{
    use Queueable;

    /** The link or its story was removed while the notice waited: there is nothing left to say. */
    public bool $deleteWhenMissingModels = true;

    public function __construct(public readonly PlatformLink $link, public readonly int $episode) {}

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return $notifiable->profile->email_new_episodes && $notifiable->hasVerifiedEmail() ? ['database', 'mail'] : ['database'];
    }

    /**
     * @return array{media_id: int, media_title: string, platform: string, platform_name: string|null, episode: int, url: string}
     */
    public function toDatabase(User $notifiable): array
    {
        return [
            'media_id' => $this->link->media_id,
            'media_title' => (string) $this->link->media?->title,
            'platform' => $this->link->platform,
            'platform_name' => app(PlatformRegistry::class)->name($this->link->platform),
            'episode' => $this->episode,
            'url' => $this->link->series_url,
        ];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $title = (string) $this->link->media?->title;

        return (new MailMessage)
            ->subject(__('New episode: :title, Episode :episode', ['title' => $title, 'episode' => $this->episode]))
            ->line(__('Episode :episode of :title is out on :platform.', ['episode' => $this->episode, 'title' => $title, 'platform' => app(PlatformRegistry::class)->name($this->link->platform)]))
            ->action(__('Open in Bookflix'), route('stories.show', (string) $this->link->media?->slug))
            ->line(__('You get this email because you turned it on. You can turn it off in Settings, under Privacy.'));
    }
}
