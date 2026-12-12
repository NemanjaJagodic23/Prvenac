<?php

namespace App\Observers;

use App\Models\Ad;
use Illuminate\Support\Facades\Storage;

class AdObserver
{
    /**
     * Deletes the ad's files (storage/ads/{id}) before the ad is deleted.
     *
     * @param  Ad  $ad
     * @return void
     */
    public function deleting(Ad $ad): void
    {
        Storage::disk('public')->deleteDirectory("ads/{$ad->id}");
    }
}
