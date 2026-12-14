<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Services\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LogoutController extends Controller
{
    public function __construct(private readonly AuthService $auth)
    {
    }

    /**
     * POST /api/logout — deletes the token the request was made with.
     *
     * @param  Request  $request
     * @return JsonResponse  message
     */
    public function logout(Request $request): JsonResponse
    {
        return ApiResponse::fromResult($this->auth->logout($request->user()));
    }
}
