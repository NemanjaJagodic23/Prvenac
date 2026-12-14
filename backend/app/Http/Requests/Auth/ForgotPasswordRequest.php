<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

/**
 * POST /api/forgot-password — the email to send the reset link to.
 */
class ForgotPasswordRequest extends FormRequest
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
            'email' => ['required', 'email'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.required' => __('Email address is required.'),
            'email.email'    => __('Enter a valid email address.'),
        ];
    }
}
