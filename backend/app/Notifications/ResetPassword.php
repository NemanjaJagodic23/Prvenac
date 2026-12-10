<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword as BaseResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

// Šalje se kroz red (queue worker), da HTTP odgovor ne čeka SMTP
class ResetPassword extends BaseResetPassword implements ShouldQueue
{
    use Queueable;

    public function toMail($notifiable): MailMessage
    {
        // Link vodi na frontend stranicu za unos nove lozinke
        $url = rtrim(config('frontend.url'), '/') . '/reset-password?' . http_build_query([
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ]);

        $expire = config('auth.passwords.' . config('auth.defaults.passwords') . '.expire');

        return (new MailMessage)
            ->subject('Resetovanje lozinke')
            ->greeting('Zdravo, ' . $notifiable->name . '!')
            ->line('Dobili ste ovaj email jer je zatraženo resetovanje lozinke za vaš nalog.')
            ->action('Postavi novu lozinku', $url)
            ->line('Link za resetovanje ističe za ' . $expire . ' minuta.')
            ->line('Ako niste vi zatražili resetovanje lozinke, možete ignorisati ovaj email.')
            ->salutation('Srdačan pozdrav, ' . config('app.name'));
    }
}
