<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail as BaseVerifyEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

// Sent through the queue (queue worker), so the HTTP response does not wait for SMTP
class VerifyEmail extends BaseVerifyEmail implements ShouldQueue
{
    use Queueable;

    /**
     * The email with the signed verification link.
     * $notifiable has no native type because the parent method declares none.
     *
     * @param  \App\Models\User  $notifiable
     * @return MailMessage
     */
    public function toMail($notifiable): MailMessage
    {
        $verificationUrl = $this->verificationUrl($notifiable);

        return (new MailMessage)
            ->subject(__('Verify your email address'))
            ->greeting(__('Hello, :name!', ['name' => $notifiable->name]))
            ->line(__('Thank you for signing up. Please verify your email address by clicking the button below.'))
            ->action(__('Verify email address'), $verificationUrl)
            ->line(__('The verification link expires in :minutes minutes.', ['minutes' => config('auth.verification.expire', 60)]))
            ->line(__('If you did not create an account on our platform, you can ignore this email.'))
            ->salutation(__('Kind regards, :app', ['app' => config('app.name')]));
    }
}
