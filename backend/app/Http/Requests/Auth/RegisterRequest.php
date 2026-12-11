<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name'     => ['required', 'string', 'max:255'],
            'email'    => ['required', 'string', 'email', 'max:255', 'unique:users'],
            'password' => ['required', 'confirmed', Password::min(8)],
            'terms'    => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required'      => __('Full name is required.'),
            'name.max'           => __('Full name may not be longer than 255 characters.'),
            'email.required'     => __('Email address is required.'),
            'email.email'        => __('Enter a valid email address.'),
            'email.unique'       => __('A user with this email address already exists.'),
            'password.required'  => __('Password is required.'),
            'password.confirmed' => __('The password confirmation does not match.'),
            'password.min'       => __('The password must be at least 8 characters.'),
            'terms.accepted'     => __('You must accept the Terms of Service and the Privacy Policy.'),
        ];
    }
}
