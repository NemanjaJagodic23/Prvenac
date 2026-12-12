<?php

namespace App\Notifications;

use App\Models\Ad;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

// Sent to the owner after the ad is approved (through the queue, like the other emails)
class AdApproved extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  Ad  $ad  the approved ad
     */
    public function __construct(public Ad $ad)
    {
    }

    /**
     * Channels the notification is sent through.
     *
     * @param  \App\Models\User  $notifiable
     * @return list<string>
     */
    public function via($notifiable): array
    {
        return ['mail'];
    }

    /**
     * The email: a link to the public ad if it is visible, otherwise a link to activate it.
     *
     * @param  \App\Models\User  $notifiable  the ad owner
     * @return MailMessage
     */
    public function toMail($notifiable): MailMessage
    {
        $base = rtrim(config('frontend.url'), '/');

        $mail = (new MailMessage)
            ->subject(__('Your listing has been approved'))
            ->greeting(__('Hello, :name!', ['name' => $notifiable->name]));

        // Same condition as the public ad page: link to /listing/{id} only if the ad is actually visible there.
        // Otherwise (not paid/activated or expired) the link leads to activation.
        if ($this->ad->isPubliclyVisible()) {
            $mail->line(__('Your listing ":title" has been approved.', ['title' => $this->ad->title]))
                ->line(__('The listing is now publicly visible to all visitors.'))
                ->action(__('View listing'), $base . '/listing/' . $this->ad->id);
        } else {
            $mail->line(__('Your listing has been approved. Activate it to make it publicly visible.'))
                ->line(__('Listing: ":title"', ['title' => $this->ad->title]))
                ->action(__('Activate listing'), $base . '/ads/' . $this->ad->id . '/pay');
        }

        return $mail->salutation(__('Kind regards, :app', ['app' => config('app.name')]));
    }
}
