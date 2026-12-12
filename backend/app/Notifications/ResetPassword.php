<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword as BaseResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

// Sent through the queue (queue worker), so the HTTP response does not wait for SMTP
class ResetPassword extends BaseResetPassword implements ShouldQueue
{
    use Queueable;

    /**
     * The email with a link to the frontend page for setting a new password.
     * $notifiable has no native type because the parent method declares none.
     *
     * @param  \App\Models\User  $notifiable
     * @return MailMessage
     */
    public function toMail($notifiable): MailMessage
    {
        // The link leads to the frontend page for entering a new password
        $url = rtrim(config('frontend.url'), '/') . '/reset-password?' . http_build_query([
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ]);

        $expire = config('auth.passwords.' . config('auth.defaults.passwords') . '.expire');

        return (new MailMessage)
            ->subject(__('Password reset'))
            ->greeting(__('Hello, :name!', ['name' => $notifiable->name]))
            ->line(__('You are receiving this email because a password reset was requested for your account.'))
            ->action(__('Set a new password'), $url)
            ->line(__('The reset link expires in :minutes minutes.', ['minutes' => $expire]))
            ->line(__('If you did not request a password reset, you can ignore this email.'))
            ->salutation(__('Kind regards, :app', ['app' => config('app.name')]));
    }
}
