<?php

namespace App\Http\Controllers;

use App\Models\City;
use Illuminate\Http\JsonResponse;

class CitiesController extends Controller
{
    /**
     * GET /api/cities — city names in display order.
     *
     * @return JsonResponse  { cities: list<string> }
     */
    public function index(): JsonResponse
    {
        $cities = City::orderBy('sort_order')->orderBy('name')->pluck('name');

        return response()->json(['cities' => $cities]);
    }
}
