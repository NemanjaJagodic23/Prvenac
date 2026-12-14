<?php

namespace App\Services;

use App\Repositories\CityRepository;
use Illuminate\Support\Collection;

/**
 * Cities offered in forms and filters.
 */
class CityService
{
    public function __construct(private readonly CityRepository $cities)
    {
    }

    /**
     * City names in display order.
     *
     * @return Collection<int, string>
     */
    public function names(): Collection
    {
        return $this->cities->orderedNames();
    }
}
