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
            'name.required'      => __('Ime i prezime je obavezno.'),
            'name.max'           => __('Ime i prezime ne sme biti duže od 255 karaktera.'),
            'email.required'     => __('Email adresa je obavezna.'),
            'email.email'        => __('Unesite ispravnu email adresu.'),
            'email.unique'       => __('Korisnik sa ovom email adresom već postoji.'),
            'password.required'  => __('Lozinka je obavezna.'),
            'password.confirmed' => __('Potvrda lozinke se ne poklapa.'),
            'password.min'       => __('Lozinka mora imati najmanje 8 karaktera.'),
            'terms.accepted'     => __('Morate prihvatiti Uslove korišćenja i Politiku privatnosti.'),
        ];
    }
}
