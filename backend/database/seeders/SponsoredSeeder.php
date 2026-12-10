<?php

namespace Database\Seeders;

use App\Models\Ad;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class SponsoredSeeder extends Seeder
{
    public function run(): void
    {
        // Sale koje dobijaju sponzorisani status (demo)
        $titles = [
            'Grand Hall Belvedere',
            'Sky Lounge 360°',
            'Crystal Ballroom Novi Sad',
        ];

        foreach ($titles as $title) {
            $count = Ad::where('title', $title)
                ->update(['sponsored_until' => Carbon::now()->addMonths(rand(2, 6))]);

            if ($count > 0) {
                $this->command->info("⭐ {$title}: označen kao sponzorisan");
            } else {
                $this->command->warn("✗ {$title}: nije pronađen");
            }
        }
    }
}
