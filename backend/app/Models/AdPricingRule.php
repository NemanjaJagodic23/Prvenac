<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdPricingRule extends Model
{
    protected $fillable = [
        'ad_id', 'label', 'day_of_week', 'days_of_week',
        'date_from', 'date_to',
        'guest_min', 'guest_max',
        'price_type', 'price', 'is_promotion',
    ];

    protected $casts = [
        'date_from'    => 'date',
        'date_to'      => 'date',
        'price'        => 'float',
        'is_promotion' => 'boolean',
        'days_of_week' => 'array',
    ];

    /**
     * The ad the rule belongs to.
     *
     * @return BelongsTo
     */
    public function ad(): BelongsTo
    {
        return $this->belongsTo(Ad::class);
    }
}
