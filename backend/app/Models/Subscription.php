<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Subscription extends Model
{
    protected $fillable = ['user_id', 'plan', 'amount', 'starts_at', 'expires_at'];

    protected $casts = [
        'starts_at'  => 'datetime',
        'expires_at' => 'datetime',
        'amount'     => 'float',
    ];

    public const PLANS = [
        'monthly'     => ['label' => '1 mesec',   'price' => 500,  'months' => 1],
        'quarterly'   => ['label' => '3 meseca',  'price' => 1200, 'months' => 3],
        'semi_annual' => ['label' => '6 meseci',  'price' => 2000, 'months' => 6],
        'annual'      => ['label' => '1 godina',  'price' => 3500, 'months' => 12],
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function isActive(): bool
    {
        return $this->expires_at->isFuture();
    }
}
