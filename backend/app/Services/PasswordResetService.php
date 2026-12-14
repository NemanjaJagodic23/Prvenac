<?php

namespace App\Services;

use App\Exceptions\ServiceException;
use App\Models\User;
use App\Repositories\UserRepository;
use App\Support\ServiceResult;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Forgotten password: the reset link and setting a new password.
 */
class PasswordResetService
{
    public function __construct(private readonly UserRepository $users)
    {
    }

    /**
     * Sends the reset link if the user exists. The message is the same when the user
     * does not exist — so registered emails are not revealed.
     *
     * @param  string  $email
     * @return ServiceResult  message only
     *
     * @throws ServiceException  429 if a link was requested too recently
     */
    public function sendLink(string $email): ServiceResult
    {
        $status = Password::sendResetLink(['email' => $email]);

        if ($status === Password::RESET_THROTTLED) {
            throw new ServiceException(__($status), 429);
        }

        return new ServiceResult(message: __('If an account with this email address exists, we have sent a password reset link.'));
    }

    /**
     * Sets the new password and logs out all existing sessions (API tokens).
     *
     * @param  array{email: string, password: string, password_confirmation: string, token: string}  $credentials
     * @return ServiceResult  message only
     *
     * @throws ServiceException  422 for an invalid or expired token
     */
    public function reset(array $credentials): ServiceResult
    {
        $status = Password::reset($credentials, function (User $user, string $password) {
            $this->users->forceUpdate($user, [
                'password'       => $password,
                'remember_token' => Str::random(60),
            ]);

            // Log out all existing sessions (API tokens)
            $this->users->deleteAllTokens($user);

            event(new PasswordReset($user));
        });

        if ($status !== Password::PASSWORD_RESET) {
            throw new ServiceException(__($status), 422);
        }

        return new ServiceResult(message: __($status));
    }
}
