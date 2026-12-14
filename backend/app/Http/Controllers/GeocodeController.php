<?php

namespace App\Http\Controllers;

use App\Exceptions\ServiceException;
use App\Http\Requests\GeocodeRequest;
use App\Http\Responses\ApiResponse;
use App\Services\GeocodeService;
use Illuminate\Http\JsonResponse;

/**
 * Address search for the ad form (see GeocodeService for the Nominatim usage policy).
 */
class GeocodeController extends Controller
{
    public function __construct(private readonly GeocodeService $geocode)
    {
    }

    /**
     * GET /api/geocode — searches for an address in Serbia; results are cached for 30 days.
     *
     * @param  GeocodeRequest  $request  q (3–200 characters), city (optional)
     * @return JsonResponse  data: list of results
     *
     * @throws ServiceException  503 if Nominatim is unavailable
     */
    public function search(GeocodeRequest $request): JsonResponse
    {
        return ApiResponse::success($this->geocode->search($request->validated()));
    }
}
