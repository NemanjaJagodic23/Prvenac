<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdEvent extends Model
{
    public $timestamps = false;

    protected $fillable = ['ad_id', 'event_type', 'ip_hash', 'user_agent', 'referer', 'created_at'];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    public const TYPE_VIEW         = 'view';
    public const TYPE_PHONE_CLICK  = 'phone_click';
    public const TYPE_EMAIL_CLICK  = 'email_click';
    public const TYPE_MAP_CLICK    = 'map_click';

    public const TYPES = [
        self::TYPE_VIEW,
        self::TYPE_PHONE_CLICK,
        self::TYPE_EMAIL_CLICK,
        self::TYPE_MAP_CLICK,
    ];

    /**
     * The ad the event happened on.
     *
     * @return BelongsTo
     */
    public function ad(): BelongsTo
    {
        return $this->belongsTo(Ad::class);
    }

    /**
     * SHA-256 hash of the IP address salted with the app key, so the raw IP is never stored.
     *
     * @param  string|null  $ip
     * @return string|null  null if there is no IP
     */
    public static function hashIp(?string $ip): ?string
    {
        if (!$ip) return null;
        return hash('sha256', $ip . config('app.key'));
    }
}
