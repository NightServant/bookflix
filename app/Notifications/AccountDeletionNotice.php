<?php

namespace App\Notifications;

use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a reader who deactivated their account that it is about to be permanently deleted (P3-R24), and how to keep it: reactivation is by
 * email to the contact address (P3-R10). Sent by `bookflix:send-deletion-notices`; the purge waits for it.
 */
class AccountDeletionNotice extends Notification
{
    public function __construct(public readonly CarbonInterface $deletesOn) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $email = config('bookflix.legal.contact_email');

        $mail = (new MailMessage)
            ->subject(__('Your Bookflix account will be deleted soon'))
            ->greeting(__('Hello :name,', ['name' => $notifiable->name]))
            ->line(__('You deactivated your Bookflix account on :date. On or soon after :deletes, it will be permanently deleted with everything tied to it: your profile, library, collections, ratings, reading history, reviews, Ask conversations and uploaded books. This cannot be undone.', [
                'date' => $notifiable->deactivated_at?->format('j F Y'),
                'deletes' => $this->deletesOn->format('j F Y'),
            ]));

        $mail = filled($email)
            ? $mail->line(__('To keep your account, write to :email before then.', ['email' => $email]))
            : $mail->line(__('To keep your account, write to the contact address in the Privacy Policy before then.'));

        return $mail
            ->action(__('What is deleted'), route('legal.privacy').'#deactivation')
            ->line(__('If you want it deleted, you do not need to do anything.'));
    }
}
