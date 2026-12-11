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
                'message' => __('The credentials you entered are incorrect.'),
            ], 401);
        }

        $user = Auth::user();

        if ($user->isBlocked()) {
            Auth::logout();
            return response()->json([
                'message' => __('Your account has been blocked. Please contact support for more information.'),
            ], 403);
        }

        if (!$user->hasVerifiedEmail()) {
            Auth::logout();
            return response()->json([
                'message' => __('Your email address is not verified. Please check your inbox.'),
            ], 403);
        }

        // Language of the user's last login — their emails are sent in it
        if ($user->locale !== app()->getLocale()) {
            $user->forceFill(['locale' => app()->getLocale()])->save();
        }

        $token = $user->createToken(
            'auth_token',
            ['*'],
            now()->addMinutes(config('sanctum.expiration')),
        )->plainTextToken;

        return response()->json([
            'message' => __('Logged in successfully.'),
            'token'   => $token,
            'user'    => [
                'id'       => $user->id,
                'name'     => $user->name,
                'email'    => $user->email,
                'is_admin' => (bool) $user->is_admin,
                'locale'   => $user->locale,
            ],
        ]);
    }
}
