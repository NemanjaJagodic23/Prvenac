<?php

namespace Database\Seeders;

use App\Models\Ad;
use Illuminate\Database\Seeder;

class AmenitiesSeeder extends Seeder
{
    public function run(): void
    {
        $map = [
            'Svečana sala Magnolija' => [
                'food', 'drinks', 'music', 'decoration', 'parking', 'waiters',
                'lighting', 'sound_system', 'projector', 'airconditioning', 'bar',
            ],
            'Grand Hall Belvedere' => [
                'food', 'drinks', 'music', 'decoration', 'parking', 'valet', 'waiters',
                'lighting', 'sound_system', 'photographer', 'bar', 'airconditioning',
                'accommodation', 'security',
            ],
            'Villa Anastazija' => [
                'food', 'drinks', 'music', 'decoration', 'parking', 'waiters',
                'garden', 'airconditioning', 'photographer',
            ],
            'Dečiji raj Fun Zone' => [
                'food', 'drinks', 'decoration', 'kids_animator', 'cake',
                'parking', 'photographer', 'wifi',
            ],
            'Sala Imperijal' => [
                'food', 'drinks', 'music', 'decoration', 'parking', 'valet',
                'waiters', 'lighting', 'sound_system', 'bar', 'airconditioning',
                'projector', 'security',
            ],
            'Etno kuća Šumadija' => [
                'food', 'drinks', 'music', 'decoration', 'parking', 'waiters',
                'garden', 'accommodation',
            ],
            'Sky Lounge 360°' => [
                'drinks', 'music', 'decoration', 'parking', 'waiters', 'lighting',
                'sound_system', 'projector', 'wifi', 'bar', 'airconditioning',
            ],
            'Garden Palace' => [
                'food', 'drinks', 'music', 'decoration', 'parking', 'waiters',
                'garden', 'photographer', 'cake', 'airconditioning',
            ],
            'Restoran & Sala Fontana' => [
                'food', 'drinks', 'music', 'decoration', 'parking', 'waiters',
                'garden', 'airconditioning', 'bar',
            ],
            'Event Centar Nova' => [
                'food', 'drinks', 'music', 'decoration', 'parking', 'valet', 'waiters',
                'lighting', 'sound_system', 'projector', 'wifi', 'security',
                'airconditioning', 'photographer',
            ],
            'Sala Olimp' => [
                'food', 'drinks', 'music', 'decoration', 'parking', 'waiters',
                'lighting', 'sound_system', 'bar', 'airconditioning', 'projector',
            ],
            'Rustica Farm & Events' => [
                'food', 'drinks', 'music', 'decoration', 'parking', 'waiters',
                'garden', 'accommodation', 'photographer',
            ],
            'Crystal Ballroom Novi Sad' => [
                'food', 'drinks', 'music', 'decoration', 'parking', 'valet', 'waiters',
                'lighting', 'sound_system', 'bar', 'airconditioning', 'projector',
                'photographer', 'security',
            ],
            'Play & Party Kids' => [
                'food', 'drinks', 'decoration', 'kids_animator', 'cake',
                'parking', 'photographer', 'wifi',
            ],
            'Event House Dunav' => [
                'food', 'drinks', 'music', 'decoration', 'parking', 'waiters',
                'garden', 'photographer', 'bar', 'airconditioning', 'sound_system',
            ],
            'Sala Zora' => [
                'food', 'drinks', 'music', 'decoration', 'parking', 'waiters',
                'garden', 'airconditioning',
            ],
            'Aqua Events Center' => [
                'food', 'drinks', 'music', 'decoration', 'parking', 'waiters',
                'kids_animator', 'photographer', 'sound_system', 'bar', 'airconditioning',
            ],
            'Loft 35 Industrial Events' => [
                'drinks', 'music', 'lighting', 'sound_system', 'projector',
                'wifi', 'bar', 'airconditioning', 'parking',
            ],
            'Vila Perun na Zlatiboru' => [
                'food', 'drinks', 'music', 'decoration', 'parking', 'waiters',
                'accommodation', 'garden', 'airconditioning',
            ],
            'Svečani prostor Palatium' => [
                'food', 'drinks', 'music', 'decoration', 'parking', 'valet', 'waiters',
                'lighting', 'sound_system', 'photographer', 'airconditioning', 'bar',
            ],
        ];

        $updated = 0;
        foreach ($map as $title => $amenities) {
            $count = Ad::where('title', $title)->update(['amenities' => json_encode($amenities)]);
            if ($count > 0) {
                $this->command->info("✓ {$title}: " . count($amenities) . " stavki");
                $updated++;
            } else {
                $this->command->warn("✗ {$title}: oglas nije pronađen");
            }
        }

        $this->command->info("Ažurirano oglasa: {$updated}/" . count($map));
    }
}
