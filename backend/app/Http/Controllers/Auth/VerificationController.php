<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ResendVerificationRequest;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\Request;

class VerificationController extends Controller
{
    public function verify(Request $request, string $id, string $hash)
    {
        $user = User::findOrFail($id);

        if (!hash_equals($hash, sha1($user->getEmailForVerification()))) {
            return redirect(config('frontend.url') . '/login?verified=invalid');
        }

        if (!$request->hasValidSignature()) {
            return redirect(config('frontend.url') . '/login?verified=expired');
        }

        if (!$user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
            event(new Verified($user));
        }

        return redirect(config('frontend.url') . '/login?verified=1');
    }

    public function resend(ResendVerificationRequest $request)
    {
        $user = User::where('email', $request->email)->first();

        if (!$user || $user->hasVerifiedEmail()) {
            return response()->json([
                'message' => __('A verification link has been sent if the account exists and is not yet verified.'),
            ]);
        }

        $user->sendEmailVerificationNotification();

        return response()->json([
            'message' => __('A verification link has been sent to your email address.'),
        ]);
    }
}
