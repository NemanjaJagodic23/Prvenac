<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Counters for one ad on one day: views and contact clicks.
 *
 * @property int $ad_id
 * @property \Illuminate\Support\Carbon $date
 * @property int $views
 * @property int $phone_clicks
 * @property int $email_clicks
 */
class AdDailyStat extends Model
{
    public $timestamps = false;

    protected $fillable = ['ad_id', 'date', 'views', 'phone_clicks', 'email_clicks'];

    protected $casts = [
        'date'         => 'date',
        'views'        => 'integer',
        'phone_clicks' => 'integer',
        'email_clicks' => 'integer',
    ];

    public const EVENT_VIEW        = 'view';
    public const EVENT_PHONE_CLICK = 'phone_click';
    public const EVENT_EMAIL_CLICK = 'email_click';

    /** Event sent to POST /api/ads/{ad}/track → the counter column it increments. */
    public const EVENT_COLUMNS = [
        self::EVENT_VIEW        => 'views',
        self::EVENT_PHONE_CLICK => 'phone_clicks',
        self::EVENT_EMAIL_CLICK => 'email_clicks',
    ];

    /** All counter columns. */
    public const COLUMNS = ['views', 'phone_clicks', 'email_clicks'];

    /**
     * The ad the counters belong to.
     *
     * @return BelongsTo
     */
    public function ad(): BelongsTo
    {
        return $this->belongsTo(Ad::class);
    }

    /**
     * SHA-256 hash of the IP address salted with the app key. Used only in the short-lived
     * cache key that stops the same visitor from counting twice; it is never stored in the database.
     *
     * @param  string|null  $ip
     * @return string  empty string if there is no IP
     */
    public static function hashIp(?string $ip): string
    {
        return $ip ? hash('sha256', $ip . config('app.key')) : '';
    }
}
