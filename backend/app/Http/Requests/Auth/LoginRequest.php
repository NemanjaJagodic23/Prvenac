<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'email'    => ['required', 'email'],
            'password' => ['required'],
        ];
    }

    public function messages(): array
    {
        return [
            'email.required'    => __('Email adresa je obavezna.'),
            'email.email'       => __('Unesite ispravnu email adresu.'),
            'password.required' => __('Lozinka je obavezna.'),
        ];
    }
}
