<?php

namespace App\Http\Controllers\Auth;

use App\Exceptions\ServiceException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\AuthTokenResource;
use App\Http\Responses\ApiResponse;
use App\Services\AuthService;
use Illuminate\Http\JsonResponse;

class LoginController extends Controller
{
    public function __construct(private readonly AuthService $auth)
    {
    }

    /**
     * POST /api/login — logs in with email and password and returns a Sanctum token.
     * Saves the request language as the user's language for emails.
     *
     * @param  LoginRequest  $request
     * @return JsonResponse  message, data: { token, user }
     *
     * @throws ServiceException  401 wrong credentials, 403 blocked or email not verified
     */
    public function login(LoginRequest $request): JsonResponse
    {
        return ApiResponse::fromResult($this->auth->login($request->validated()), AuthTokenResource::class);
    }
}
