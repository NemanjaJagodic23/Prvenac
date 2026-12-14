<?php

namespace App\Services;

use App\Exceptions\ServiceException;
use App\Models\Ad;
use App\Repositories\AdBookingRepository;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * The ad's availability calendar.
 */
class AdBookingService
{
    public function __construct(private readonly AdBookingRepository $bookings)
    {
    }

    /**
     * Booked dates of the ad in the month.
     *
     * @param  Ad  $ad
     * @param  string|null  $month  Y-m; the current month when empty
     * @return Collection<int, string>  dates as Y-m-d
     *
     * @throws ServiceException  422 for an invalid month
     */
    public function bookedDates(Ad $ad, ?string $month = null): Collection
    {
        $month = $month ?: now()->format('Y-m');

        try {
            $from = Carbon::parse($month . '-01')->startOfMonth();
            $to   = $from->copy()->endOfMonth();
        } catch (\Exception) {
            throw new ServiceException(__('Invalid month format.'), 422);
        }

        return $this->bookings->datesBetween($ad, $from, $to);
    }

    /**
     * Toggles the date between booked and available.
     *
     * @param  Ad  $ad
     * @param  array{date: string, note?: string|null}  $data  validated request data; the note is saved only when the date gets booked
     * @return array{date: string, status: string}  the new state: "booked" or "available"
     */
    public function toggle(Ad $ad, array $data): array
    {
        $date = $data['date'];

        $booking = $this->bookings->findOnDate($ad, $date);

        if ($booking) {
            $this->bookings->delete($booking);
            return ['date' => $date, 'status' => 'available'];
        }

        $this->bookings->create($ad, $date, $data['note'] ?? null);

        return ['date' => $date, 'status' => 'booked'];
    }
}
