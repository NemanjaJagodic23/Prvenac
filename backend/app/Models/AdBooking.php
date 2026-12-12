<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdBooking extends Model
{
    protected $fillable = ['ad_id', 'date', 'note'];

    protected $casts = [
        'date' => 'date',
    ];

    /**
     * The ad the date is booked for.
     *
     * @return BelongsTo
     */
    public function ad(): BelongsTo
    {
        return $this->belongsTo(Ad::class);
    }
}
