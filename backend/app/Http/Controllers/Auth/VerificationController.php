<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ResendVerificationRequest;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class VerificationController extends Controller
{
    /**
     * GET /email/verify/{id}/{hash} — the link from the verification email. Marks the email
     * as verified and redirects to the frontend login page with the result.
     *
     * @param  Request  $request  must carry a valid signature
     * @param  string  $id  user id
     * @param  string  $hash  sha1 of the user's email
     * @return RedirectResponse  to /login?verified=1|invalid|expired
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException  unknown user
     */
    public function verify(Request $request, string $id, string $hash): RedirectResponse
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

    /**
     * POST /api/email/verification-notification — sends the verification email again.
     * The answer does not reveal whether the account exists.
     *
     * @param  ResendVerificationRequest  $request
     * @return JsonResponse  { message }
     */
    public function resend(ResendVerificationRequest $request): JsonResponse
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
