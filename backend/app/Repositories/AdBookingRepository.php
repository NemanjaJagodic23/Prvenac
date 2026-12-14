<?php

namespace App\Repositories;

use App\Models\Ad;
use App\Models\AdBooking;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Database access for booked dates.
 */
class AdBookingRepository
{
    /**
     * Booked dates of the ad between two days, inclusive.
     *
     * @param  Ad  $ad
     * @param  CarbonInterface  $from
     * @param  CarbonInterface  $to
     * @return Collection<int, string>  dates as Y-m-d
     */
    public function datesBetween(Ad $ad, CarbonInterface $from, CarbonInterface $to): Collection
    {
        return $ad->bookings()
            ->whereBetween('date', [$from, $to])
            ->pluck('date')
            ->map(fn ($d) => $d->format('Y-m-d'));
    }

    /**
     * The booking of the ad on the given date, if any.
     *
     * @param  Ad  $ad
     * @param  string  $date  Y-m-d
     * @return AdBooking|null
     */
    public function findOnDate(Ad $ad, string $date): ?AdBooking
    {
        return $ad->bookings()->where('date', $date)->first();
    }

    /**
     * Books the date.
     *
     * @param  Ad  $ad
     * @param  string  $date  Y-m-d
     * @param  string|null  $note
     * @return AdBooking
     */
    public function create(Ad $ad, string $date, ?string $note): AdBooking
    {
        return $ad->bookings()->create(['date' => $date, 'note' => $note]);
    }

    /**
     * Frees the date.
     *
     * @param  AdBooking  $booking
     * @return void
     */
    public function delete(AdBooking $booking): void
    {
        $booking->delete();
    }
}
