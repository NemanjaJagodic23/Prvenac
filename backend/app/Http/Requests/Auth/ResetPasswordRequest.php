<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/**
 * POST /api/reset-password — the token from the email and the new password.
 */
class ResetPasswordRequest extends FormRequest
{
    /**
     * Anyone may send this request (resetting a password is for guests).
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'token'    => ['required'],
            'email'    => ['required', 'email'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.required'     => __('Email address is required.'),
            'email.email'        => __('Enter a valid email address.'),
            'password.required'  => __('Password is required.'),
            'password.confirmed' => __('The password confirmation does not match.'),
            'password.min'       => __('The password must be at least 8 characters.'),
        ];
    }
}
