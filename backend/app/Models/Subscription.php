<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Subscription extends Model
{
    protected $fillable = ['user_id', 'plan', 'amount', 'starts_at', 'expires_at'];

    protected $casts = [
        'starts_at'  => 'datetime',
        'expires_at' => 'datetime',
        'amount'     => 'float',
    ];

    public const PLANS = [
        'monthly'     => ['label' => '1 month',   'price' => 500,  'months' => 1],
        'quarterly'   => ['label' => '3 months',  'price' => 1200, 'months' => 3],
        'semi_annual' => ['label' => '6 months',  'price' => 2000, 'months' => 6],
        'annual'      => ['label' => '1 year',  'price' => 3500, 'months' => 12],
    ];

    /**
     * The subscribed user.
     *
     * @return BelongsTo
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Whether the subscription has not expired yet.
     *
     * @return bool
     */
    public function isActive(): bool
    {
        return $this->expires_at->isFuture();
    }
}
