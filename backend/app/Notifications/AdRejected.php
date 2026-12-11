<?php

namespace App\Notifications;

use App\Models\Ad;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

// Šalje se vlasniku posle odbijanja oglasa, sa razlogom i linkom na izmenu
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
            ->subject('Vaš oglas nije odobren')
            ->greeting('Zdravo, ' . $notifiable->name . '!')
            ->line('Nažalost, vaš oglas „' . $this->ad->title . '“ nije odobren.')
            ->line('Razlog: ' . $this->reason)
            ->line('Izmenite oglas prema napomeni i biće automatski ponovo poslat na proveru.')
            ->action('Izmeni oglas', $editUrl)
            ->salutation('Srdačan pozdrav, ' . config('app.name'));
    }
}
