<?php

namespace App\Http\Controllers;

use App\Models\City;

class CitiesController extends Controller
{
    public function index()
    {
        $cities = City::orderBy('sort_order')->orderBy('name')->pluck('name');

        return response()->json(['cities' => $cities]);
    }
}
