<?php

namespace Database\Seeders;

use App\Models\Ad;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

class VideoSeeder extends Seeder
{
    // Venues that get a video tour
    private const VENUES_WITH_VIDEO = [
        'Svečana sala Magnolija',
        'Grand Hall Belvedere',
        'Dečiji raj Fun Zone',
        'Sala Imperijal',
        'Sky Lounge 360°',
        'Event Centar Nova',
        'Rustica Farm & Events',
        'Crystal Ballroom Novi Sad',
        'Aqua Events Center',
        'Loft 35 Industrial Events',
        'Svečani prostor Palatium',
    ];

    private const VIDEO_URL = 'https://download.samplelib.com/mp4/sample-5s.mp4';

    public function run(): void
    {
        $this->command->info('Preuzimanje sample videa...');
        $videoContents = $this->fetchVideo();

        if ($videoContents === null) {
            $this->command->error('Ne mogu da preuzmem video. Prekidam.');
            return;
        }

        $size = round(strlen($videoContents) / 1024 / 1024, 2);
        $this->command->info("Video preuzet ({$size} MB). Dodelujem oglasima...");

        foreach (self::VENUES_WITH_VIDEO as $title) {
            $ad = Ad::where('title', $title)->first();
            if (!$ad) {
                $this->command->warn("  ✗ {$title}: oglas nije pronađen");
                continue;
            }

            // Delete the existing video if there is one
            $ad->media()->where('type', 'video')->each(function ($m) {
                Storage::disk('public')->delete($m->path);
                $m->delete();
            });

            // Store the video file and create the media record
            $path = "ads/{$ad->id}/video.mp4";
            Storage::disk('public')->put($path, $videoContents);
            $ad->media()->create(['type' => 'video', 'path' => $path, 'order' => 99]);

            $this->command->info("  ✓ {$title}");
        }

        $this->command->info('Završeno.');
    }

    private function fetchVideo(): ?string
    {
        $ctx = stream_context_create([
            'http' => [
                'timeout'    => 60,
                'user_agent' => 'Mozilla/5.0 (compatible; Laravel-Seeder)',
            ],
        ]);

        $contents = @file_get_contents(self::VIDEO_URL, false, $ctx);
        return $contents !== false ? $contents : null;
    }
}
