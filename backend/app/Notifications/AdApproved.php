<?php

namespace App\Notifications;

use App\Models\Ad;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

// Šalje se vlasniku posle odobravanja oglasa (kroz red, kao i ostali mejlovi)
class AdApproved extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Ad $ad)
    {
    }

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $base = rtrim(config('frontend.url'), '/');

        $mail = (new MailMessage)
            ->subject('Vaš oglas je odobren')
            ->greeting('Zdravo, ' . $notifiable->name . '!');

        // Isti uslov kao javna strana oglasa: link na /oglas/{id} samo ako se oglas tamo zaista vidi.
        // Inače (nije plaćen/aktiviran ili je istekao) link vodi na aktivaciju.
        if ($this->ad->isPubliclyVisible()) {
            $mail->line('Vaš oglas „' . $this->ad->title . '“ je odobren.')
                ->line('Oglas je sada javno vidljiv svim posetiocima.')
                ->action('Pogledaj oglas', $base . '/oglas/' . $this->ad->id);
        } else {
            $mail->line('Vaš oglas je odobren. Aktivirajte ga da bi postao javno vidljiv.')
                ->line('Oglas: „' . $this->ad->title . '“')
                ->action('Aktiviraj oglas', $base . '/ads/' . $this->ad->id . '/pay');
        }

        return $mail->salutation('Srdačan pozdrav, ' . config('app.name'));
    }
}
