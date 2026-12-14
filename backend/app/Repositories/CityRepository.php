<?php

namespace App\Repositories;

use App\Models\City;
use Illuminate\Support\Collection;

/**
 * Database access for cities.
 */
class CityRepository
{
    /**
     * City names in display order (sort_order, then name).
     *
     * @return Collection<int, string>
     */
    public function orderedNames(): Collection
    {
        return City::orderBy('sort_order')->orderBy('name')->pluck('name');
    }
}
