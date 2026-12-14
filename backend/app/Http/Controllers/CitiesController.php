<?php

namespace App\Http\Controllers;

use App\Http\Responses\ApiResponse;
use App\Services\CityService;
use Illuminate\Http\JsonResponse;

class CitiesController extends Controller
{
    public function __construct(private readonly CityService $cities)
    {
    }

    /**
     * GET /api/cities — city names in display order.
     *
     * @return JsonResponse  data: list of city names
     */
    public function index(): JsonResponse
    {
        return ApiResponse::success($this->cities->names());
    }
}
