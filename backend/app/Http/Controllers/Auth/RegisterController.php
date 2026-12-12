<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;

class RegisterController extends Controller
{
    /**
     * POST /api/register — creates an account and sends the verification email.
     *
     * @param  RegisterRequest  $request
     * @return JsonResponse  { message, user } with status 201
     */
    public function register(RegisterRequest $request): JsonResponse
    {
        $user = User::create([
            'name'     => $request->name,
            'email'    => $request->email,
            'password' => Hash::make($request->password),
        ]);

        // When the Terms of Service and Privacy Policy were accepted, and the language the user signed up in
        $user->forceFill(['terms_accepted_at' => now(), 'locale' => app()->getLocale()])->save();

        event(new Registered($user));

        return response()->json([
            'message' => __('Registration successful. Please verify your email address.'),
            'user'    => [
                'id'    => $user->id,
                'name'  => $user->name,
                'email' => $user->email,
            ],
        ], 201);
    }
}
