<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    protected $fillable = ['user_id', 'ad_id', 'plan', 'amount', 'sponsored', 'paid_at'];

    protected $casts = [
        'amount'    => 'float',
        'sponsored' => 'boolean',
        'paid_at'   => 'datetime',
    ];

    /**
     * The user who paid.
     *
     * @return BelongsTo
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The ad that was paid for.
     *
     * @return BelongsTo
     */
    public function ad(): BelongsTo
    {
        return $this->belongsTo(Ad::class);
    }
}
