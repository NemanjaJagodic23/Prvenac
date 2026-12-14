<?php

namespace App\Repositories;

use App\Models\Payment;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Database access for payments.
 */
class PaymentRepository
{
    /**
     * Records a payment.
     *
     * @param  array{user_id: int, ad_id: int, plan: string, amount: int|float, sponsored: bool, paid_at: CarbonInterface}  $data
     * @return Payment
     */
    public function create(array $data): Payment
    {
        return Payment::create($data);
    }

    /**
     * Number of all payments.
     *
     * @return int
     */
    public function count(): int
    {
        return Payment::count();
    }

    /**
     * Sum of payment amounts, optionally only since the given moment.
     *
     * @param  CarbonInterface|null  $since
     * @return float
     */
    public function sumAmount(?CarbonInterface $since = null): float
    {
        return (float) Payment::when($since, fn ($q) => $q->where('paid_at', '>=', $since))->sum('amount');
    }

    /**
     * Payments, newest first, with user and ad, for the admin panel.
     *
     * @param  array{date_from: ?string, date_to: ?string, plan: ?string, sponsored: bool, search: string}  $f
     * @param  int  $perPage
     * @return LengthAwarePaginator
     */
    public function paginateLatest(array $f, int $perPage): LengthAwarePaginator
    {
        $query = Payment::with(['user:id,name,email', 'ad:id,title']);

        if ($f['date_from']) {
            $query->where('paid_at', '>=', $f['date_from'] . ' 00:00:00');
        }
        if ($f['date_to']) {
            $query->where('paid_at', '<=', $f['date_to'] . ' 23:59:59');
        }
        if ($f['plan']) {
            $query->where('plan', $f['plan']);
        }
        if ($f['sponsored']) {
            $query->where('sponsored', true);
        }
        if ($f['search'] !== '') {
            $search = $f['search'];
            $query->where(fn ($q) =>
                $q->whereHas('user', fn ($q2) =>
                    $q2->where('name', 'LIKE', "%{$search}%")->orWhere('email', 'LIKE', "%{$search}%")
                )->orWhereHas('ad', fn ($q2) => $q2->where('title', 'LIKE', "%{$search}%"))
            );
        }

        return $query->latest('paid_at')->paginate($perPage);
    }

    /**
     * Revenue and payment count per month since the given moment, in total and split
     * into venues and bands.
     *
     * @param  CarbonInterface  $start
     * @return Collection<string, object>  keyed by month (Y-m)
     */
    public function monthlyTotalsSince(CarbonInterface $start): Collection
    {
        return Payment::select(
                DB::raw("DATE_FORMAT(payments.paid_at, '%Y-%m') as month"),
                DB::raw("SUM(payments.amount) as revenue"),
                DB::raw("COUNT(*) as count"),
                DB::raw("SUM(CASE WHEN ads.type = 'venue' THEN payments.amount ELSE 0 END) as revenue_venue"),
                DB::raw("SUM(CASE WHEN ads.type = 'band'  THEN payments.amount ELSE 0 END) as revenue_band"),
                DB::raw("COUNT(CASE WHEN ads.type = 'venue' THEN 1 END) as count_venue"),
                DB::raw("COUNT(CASE WHEN ads.type = 'band'  THEN 1 END) as count_band")
            )
            ->join('ads', 'ads.id', '=', 'payments.ad_id')
            ->where('payments.paid_at', '>=', $start)
            ->groupBy('month')
            ->orderBy('month')
            ->get()
            ->keyBy('month');
    }
}
