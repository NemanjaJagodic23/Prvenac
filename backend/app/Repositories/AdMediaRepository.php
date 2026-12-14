<?php

namespace App\Repositories;

use App\Models\Ad;
use App\Models\AdMedia;

/**
 * Database access for ad images and videos.
 */
class AdMediaRepository
{
    /**
     * Number of the ad's files of the given type.
     *
     * @param  Ad  $ad
     * @param  string  $type  image|video
     * @return int
     */
    public function countOfType(Ad $ad, string $type): int
    {
        return $ad->media()->where('type', $type)->count();
    }

    /**
     * Adds a file record at the end of the ad's gallery.
     *
     * @param  Ad  $ad
     * @param  string  $type  image|video
     * @param  string  $path  path on the public disk
     * @return AdMedia
     */
    public function append(Ad $ad, string $type, string $path): AdMedia
    {
        return $ad->media()->create([
            'type'  => $type,
            'path'  => $path,
            'order' => $ad->media()->count(),
        ]);
    }

    /**
     * Deletes the file record.
     *
     * @param  AdMedia  $media
     * @return void
     */
    public function delete(AdMedia $media): void
    {
        $media->delete();
    }

    /**
     * Paths of all files registered for the ad.
     *
     * @param  int  $adId
     * @return list<string>
     */
    public function pathsForAd(int $adId): array
    {
        return AdMedia::where('ad_id', $adId)->pluck('path')->all();
    }
}
