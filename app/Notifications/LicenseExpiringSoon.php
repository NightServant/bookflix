<?php

namespace App\Notifications;

use App\Models\ContentLicense;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the admins a licence ends within `bookflix.licensing.warn_days`, once per licence. It names the licensor, the day and how many stories go; what
 * was agreed is not in it.
 */
class LicenseExpiringSoon extends Notification implements ShouldQueue
{
    use Queueable;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public readonly ContentLicense $license) {}

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $day = $this->license->ends_on->format('j F Y');
        $stories = $this->license->media()->count();

        return (new MailMessage)
            ->subject(__('A licence ends on :day: :licensor', ['day' => $day, 'licensor' => $this->license->licensor]))
            ->line(trans_choice('The licence from :licensor for :count story ends on :day. After that day readers can no longer open its files.|The licence from :licensor for :count stories ends on :day. After that day readers can no longer open its files.', $stories, ['licensor' => $this->license->licensor, 'day' => $day]))
            ->action(__('Review licences'), route('admin.licenses'));
    }

    /**
     * @return array{license_id: int, licensor: string, ends_on: string, stories: int}
     */
    public function toDatabase(User $notifiable): array
    {
        return [
            'license_id' => $this->license->id,
            'licensor' => $this->license->licensor,
            'ends_on' => $this->license->ends_on->toDateString(),
            'stories' => $this->license->media()->count(),
        ];
    }
}
