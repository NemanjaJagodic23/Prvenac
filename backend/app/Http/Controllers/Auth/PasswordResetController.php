<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;

class PasswordResetController extends Controller
{
    /**
     * POST /api/forgot-password — sends a reset link by email.
     *
     * @param  Request  $request  email
     * @return JsonResponse  { message } (the same whether or not the user exists), or 429 if throttled
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function sendLink(Request $request): JsonResponse
    {
        $request->validate(
            ['email' => ['required', 'email']],
            [
                'email.required' => __('Email address is required.'),
                'email.email'    => __('Enter a valid email address.'),
            ]
        );

        $status = Password::sendResetLink($request->only('email'));

        if ($status === Password::RESET_THROTTLED) {
            return response()->json(['message' => __($status)], 429);
        }

        // Same response when the user does not exist — so registered emails are not revealed
        return response()->json([
            'message' => __('If an account with this email address exists, we have sent a password reset link.'),
        ]);
    }

    /**
     * POST /api/reset-password — sets the new password and logs out all existing sessions.
     *
     * @param  Request  $request  token, email, password, password_confirmation
     * @return JsonResponse  { message }, or 422 for an invalid or expired token
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function reset(Request $request): JsonResponse
    {
        $request->validate(
            [
                'token'    => ['required'],
                'email'    => ['required', 'email'],
                'password' => ['required', 'confirmed', PasswordRule::min(8)],
            ],
            [
                'email.required'     => __('Email address is required.'),
                'email.email'        => __('Enter a valid email address.'),
                'password.required'  => __('Password is required.'),
                'password.confirmed' => __('The password confirmation does not match.'),
                'password.min'       => __('The password must be at least 8 characters.'),
            ]
        );

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password) {
                $user->forceFill([
                    'password'       => $password,
                    'remember_token' => Str::random(60),
                ])->save();

                // Log out all existing sessions (API tokens)
                $user->tokens()->delete();

                event(new PasswordReset($user));
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            return response()->json(['message' => __($status)], 422);
        }

        return response()->json(['message' => __($status)]);
    }
}
