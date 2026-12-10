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
            'name.required'      => 'Ime i prezime je obavezno.',
            'name.max'           => 'Ime i prezime ne sme biti duže od 255 karaktera.',
            'email.required'     => 'Email adresa je obavezna.',
            'email.email'        => 'Unesite ispravnu email adresu.',
            'email.unique'       => 'Korisnik sa ovom email adresom već postoji.',
            'password.required'  => 'Lozinka je obavezna.',
            'password.confirmed' => 'Potvrda lozinke se ne poklapa.',
            'password.min'       => 'Lozinka mora imati najmanje 8 karaktera.',
            'terms.accepted'     => 'Morate prihvatiti Uslove korišćenja i Politiku privatnosti.',
        ];
    }
}
