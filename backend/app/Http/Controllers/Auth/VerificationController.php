<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ResendVerificationRequest;
use App\Http\Responses\ApiResponse;
use App\Services\EmailVerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class VerificationController extends Controller
{
    public function __construct(private readonly EmailVerificationService $verification)
    {
    }

    /**
     * GET /email/verify/{id}/{hash} — the link from the verification email. Marks the email
     * as verified and redirects to the frontend login page with the result (a browser page, not JSON).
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
        return redirect($this->verification->verify($id, $hash, fn () => $request->hasValidSignature()));
    }

    /**
     * POST /api/email/verification-notification — sends the verification email again.
     * The answer does not reveal whether the account exists.
     *
     * @param  ResendVerificationRequest  $request
     * @return JsonResponse  message
     */
    public function resend(ResendVerificationRequest $request): JsonResponse
    {
        return ApiResponse::fromResult($this->verification->resend($request->validated('email')));
    }
}
