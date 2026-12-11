<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;

class PasswordResetController extends Controller
{
    // POST /api/forgot-password — šalje link za resetovanje na email
    public function sendLink(Request $request)
    {
        $request->validate(
            ['email' => ['required', 'email']],
            [
                'email.required' => __('Email adresa je obavezna.'),
                'email.email'    => __('Unesite ispravnu email adresu.'),
            ]
        );

        $status = Password::sendResetLink($request->only('email'));

        if ($status === Password::RESET_THROTTLED) {
            return response()->json(['message' => __($status)], 429);
        }

        // Isti odgovor i kad korisnik ne postoji — da se ne otkriva koji emailovi su registrovani
        return response()->json([
            'message' => __('Ako nalog sa ovom email adresom postoji, poslali smo link za resetovanje lozinke.'),
        ]);
    }

    // POST /api/reset-password — postavlja novu lozinku
    public function reset(Request $request)
    {
        $request->validate(
            [
                'token'    => ['required'],
                'email'    => ['required', 'email'],
                'password' => ['required', 'confirmed', PasswordRule::min(8)],
            ],
            [
                'email.required'     => __('Email adresa je obavezna.'),
                'email.email'        => __('Unesite ispravnu email adresu.'),
                'password.required'  => __('Lozinka je obavezna.'),
                'password.confirmed' => __('Potvrda lozinke se ne poklapa.'),
                'password.min'       => __('Lozinka mora imati najmanje 8 karaktera.'),
            ]
        );

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password) {
                $user->forceFill([
                    'password'       => $password,
                    'remember_token' => Str::random(60),
                ])->save();

                // Odjavi sve postojeće sesije (API tokene)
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
