<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class AdMedia extends Model
{
    // Limits — same as in frontend/src/constants/media.js and nginx client_max_body_size (220M)
    public const MAX_IMAGES     = 10;
    public const MAX_VIDEOS     = 1;
    public const IMAGE_MAX_KB   = 10 * 1024;   // 10 MB
    public const VIDEO_MAX_KB   = 200 * 1024;  // 200 MB
    public const IMAGE_MIMES    = ['jpeg', 'jpg', 'png', 'webp'];
    public const VIDEO_MIMETYPES = ['video/mp4', 'video/webm', 'video/quicktime'];

    protected $fillable = ['ad_id', 'type', 'path', 'order'];

    /**
     * The ad the file belongs to.
     *
     * @return BelongsTo
     */
    public function ad(): BelongsTo
    {
        return $this->belongsTo(Ad::class);
    }

    /**
     * Public URL of the file (the "url" attribute, always appended).
     *
     * @return string
     */
    public function getUrlAttribute(): string
    {
        return Storage::disk('public')->url($this->path);
    }

    protected $appends = ['url'];
}
