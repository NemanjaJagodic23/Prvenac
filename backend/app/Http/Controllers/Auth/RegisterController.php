<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Http\Responses\ApiResponse;
use App\Services\AuthService;
use Illuminate\Http\JsonResponse;

class RegisterController extends Controller
{
    public function __construct(private readonly AuthService $auth)
    {
    }

    /**
     * POST /api/register — creates an account and sends the verification email.
     *
     * @param  RegisterRequest  $request
     * @return JsonResponse  message, data: UserResource; status 201
     */
    public function register(RegisterRequest $request): JsonResponse
    {
        return ApiResponse::fromResult($this->auth->register($request->validated()), UserResource::class, 201);
    }
}
