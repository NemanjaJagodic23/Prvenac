<?php

namespace App\Observers;

use App\Models\Ad;
use Illuminate\Support\Facades\Storage;

class AdObserver
{
    public function deleting(Ad $ad): void
    {
        Storage::disk('public')->deleteDirectory("ads/{$ad->id}");
    }
}
