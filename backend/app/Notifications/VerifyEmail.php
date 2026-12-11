<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail as BaseVerifyEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

// Šalje se kroz red (queue worker), da HTTP odgovor ne čeka SMTP
class VerifyEmail extends BaseVerifyEmail implements ShouldQueue
{
    use Queueable;

    public function toMail($notifiable): MailMessage
    {
        $verificationUrl = $this->verificationUrl($notifiable);

        return (new MailMessage)
            ->subject(__('Potvrdite vašu email adresu'))
            ->greeting(__('Zdravo, :name!', ['name' => $notifiable->name]))
            ->line(__('Hvala što ste se registrovali. Molimo vas da potvrdite vašu email adresu klikom na dugme ispod.'))
            ->action(__('Potvrdi email adresu'), $verificationUrl)
            ->line(__('Link za potvrdu ističe za :minutes minuta.', ['minutes' => config('auth.verification.expire', 60)]))
            ->line(__('Ako niste kreirali nalog na našoj platformi, možete ignorisati ovaj email.'))
            ->salutation(__('Srdačan pozdrav, :app', ['app' => config('app.name')]));
    }
}
