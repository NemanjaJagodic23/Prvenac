<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Support\Facades\Auth;

class LoginController extends Controller
{
    public function login(LoginRequest $request)
    {
        if (!Auth::attempt($request->only('email', 'password'))) {
            return response()->json([
                'message' => 'Uneseni podaci nisu ispravni.',
            ], 401);
        }

        $user = Auth::user();

        if ($user->isBlocked()) {
            Auth::logout();
            return response()->json([
                'message' => 'Vaš nalog je blokiran. Za više informacija obratite se podršci.',
            ], 403);
        }

        if (!$user->hasVerifiedEmail()) {
            Auth::logout();
            return response()->json([
                'message' => 'Email adresa nije potvrđena. Molimo proverite inbox.',
            ], 403);
        }

        $token = $user->createToken(
            'auth_token',
            ['*'],
            now()->addMinutes(config('sanctum.expiration')),
        )->plainTextToken;

        return response()->json([
            'message' => 'Uspešna prijava.',
            'token'   => $token,
            'user'    => [
                'id'       => $user->id,
                'name'     => $user->name,
                'email'    => $user->email,
                'is_admin' => (bool) $user->is_admin,
            ],
        ]);
    }
}
