<?php

namespace App\Notifications;

use App\Models\Ad;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

// Sent to the owner after the ad is rejected, with the reason and a link to edit it
class AdRejected extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Ad $ad, public string $reason)
    {
    }

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $editUrl = rtrim(config('frontend.url'), '/') . '/ads/' . $this->ad->id . '/edit';

        return (new MailMessage)
            ->subject(__('Your listing was not approved'))
            ->greeting(__('Hello, :name!', ['name' => $notifiable->name]))
            ->line(__('Unfortunately, your listing ":title" was not approved.', ['title' => $this->ad->title]))
            ->line(__('Reason: :reason', ['reason' => $this->reason]))
            ->line(__('Edit the listing according to the note and it will automatically be sent for review again.'))
            ->action(__('Edit listing'), $editUrl)
            ->salutation(__('Kind regards, :app', ['app' => config('app.name')]));
    }
}
