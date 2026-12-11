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
            ->subject(__('Vaš oglas je odobren'))
            ->greeting(__('Zdravo, :name!', ['name' => $notifiable->name]));

        // Isti uslov kao javna strana oglasa: link na /oglas/{id} samo ako se oglas tamo zaista vidi.
        // Inače (nije plaćen/aktiviran ili je istekao) link vodi na aktivaciju.
        if ($this->ad->isPubliclyVisible()) {
            $mail->line(__('Vaš oglas „:title“ je odobren.', ['title' => $this->ad->title]))
                ->line(__('Oglas je sada javno vidljiv svim posetiocima.'))
                ->action(__('Pogledaj oglas'), $base . '/oglas/' . $this->ad->id);
        } else {
            $mail->line(__('Vaš oglas je odobren. Aktivirajte ga da bi postao javno vidljiv.'))
                ->line(__('Oglas: „:title“', ['title' => $this->ad->title]))
                ->action(__('Aktiviraj oglas'), $base . '/ads/' . $this->ad->id . '/pay');
        }

        return $mail->salutation(__('Srdačan pozdrav, :app', ['app' => config('app.name')]));
    }
}
