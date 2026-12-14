<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateLocaleRequest;
use App\Http\Resources\UserResource;
use App\Http\Responses\ApiResponse;
use App\Services\UserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserController extends Controller
{
    public function __construct(private readonly UserService $users)
    {
    }

    /**
     * GET /api/user — the logged-in user.
     *
     * @param  Request  $request
     * @return JsonResponse  data: UserResource
     */
    public function show(Request $request): JsonResponse
    {
        return ApiResponse::success(new UserResource($request->user()));
    }

    /**
     * PUT /api/user/locale — the user changed the site language; their emails are sent in it from now on.
     *
     * @param  UpdateLocaleRequest  $request  locale (sr|en)
     * @return JsonResponse  data: { locale }
     */
    public function updateLocale(UpdateLocaleRequest $request): JsonResponse
    {
        return ApiResponse::success($this->users->updateLocale($request->user(), $request->validated('locale')));
    }
}
