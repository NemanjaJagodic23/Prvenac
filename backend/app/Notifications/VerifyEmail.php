<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail as BaseVerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;

class VerifyEmail extends BaseVerifyEmail
{
    public function toMail($notifiable): MailMessage
    {
        $verificationUrl = $this->verificationUrl($notifiable);

        return (new MailMessage)
            ->subject('Potvrdite vašu email adresu')
            ->greeting('Zdravo, ' . $notifiable->name . '!')
            ->line('Hvala što ste se registrovali. Molimo vas da potvrdite vašu email adresu klikom na dugme ispod.')
            ->action('Potvrdi email adresu', $verificationUrl)
            ->line('Link za potvrdu ističe za ' . config('auth.verification.expire', 60) . ' minuta.')
            ->line('Ako niste kreirali nalog na našoj platformi, možete ignorisati ovaj email.')
            ->salutation('Srdačan pozdrav, ' . config('app.name'));
    }
}
