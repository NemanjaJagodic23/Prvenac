<?php

namespace App\Http\Controllers\Auth;

use App\Exceptions\ServiceException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Http\Responses\ApiResponse;
use App\Services\PasswordResetService;
use Illuminate\Http\JsonResponse;

class PasswordResetController extends Controller
{
    public function __construct(private readonly PasswordResetService $passwords)
    {
    }

    /**
     * POST /api/forgot-password — sends a reset link by email.
     *
     * @param  ForgotPasswordRequest  $request  email
     * @return JsonResponse  message (the same whether or not the user exists)
     *
     * @throws ServiceException  429 if a link was requested too recently
     */
    public function sendLink(ForgotPasswordRequest $request): JsonResponse
    {
        return ApiResponse::fromResult($this->passwords->sendLink($request->validated('email')));
    }

    /**
     * POST /api/reset-password — sets the new password and logs out all existing sessions.
     *
     * @param  ResetPasswordRequest  $request  token, email, password, password_confirmation
     * @return JsonResponse  message
     *
     * @throws ServiceException  422 for an invalid or expired token
     */
    public function reset(ResetPasswordRequest $request): JsonResponse
    {
        return ApiResponse::fromResult(
            $this->passwords->reset($request->only('email', 'password', 'password_confirmation', 'token')),
        );
    }
}
