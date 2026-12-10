<?php

namespace Database\Seeders;

use App\Models\Ad;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class PromotionsSeeder extends Seeder
{
    public function run(): void
    {
        $year     = Carbon::now()->year;
        $nextYear = $year + 1;

        // Last-minute promo datum (15 dana od danas)
        $lastMinute = Carbon::now()->addDays(15)->format('Y-m-d');
        // Sledeći ponedeljak (skoriji slab dan u sedmici)
        $nextMonday = Carbon::now()->next(Carbon::MONDAY)->format('Y-m-d');

        $promos = [
            // Nova godina — premium cena za luksuzne sale
            'Grand Hall Belvedere' => [
                'label'      => '🎉 Nova godina',
                'date_from'  => "{$year}-12-31",
                'date_to'    => "{$nextYear}-01-01",
                'price_type' => 'flat',
                'price'      => 850000,
                'is_promotion' => false, // premium, nije popust
            ],
            'Crystal Ballroom Novi Sad' => [
                'label'      => '🎉 Doček Nove godine',
                'date_from'  => "{$year}-12-31",
                'date_to'    => "{$nextYear}-01-01",
                'price_type' => 'flat',
                'price'      => 750000,
                'is_promotion' => false,
            ],
            'Sala Imperijal' => [
                'label'      => '🎉 Doček Nove godine',
                'date_from'  => "{$year}-12-31",
                'date_to'    => "{$nextYear}-01-01",
                'price_type' => 'per_guest',
                'price'      => 5500,
                'guest_min'  => 200,
                'guest_max'  => 500,
                'is_promotion' => false,
            ],

            // Last-minute promocije za neke sale
            'Restoran & Sala Fontana' => [
                'label'      => '🏷️ Last-minute popust',
                'date_from'  => $lastMinute,
                'date_to'    => $lastMinute,
                'price_type' => 'flat',
                'price'      => 65000, // popust sa 95k
                'is_promotion' => true,
            ],
            'Sala Zora' => [
                'label'      => '🏷️ Specijalna ponuda',
                'date_from'  => $lastMinute,
                'date_to'    => $lastMinute,
                'price_type' => 'flat',
                'price'      => 55000, // popust sa 80k
                'is_promotion' => true,
            ],
            'Etno kuća Šumadija' => [
                'label'      => '🏷️ Slabi dan u sedmici',
                'day_of_week' => 1, // ponedeljak
                'price_type' => 'flat',
                'price'      => 45000,
                'is_promotion' => true,
            ],

            // Praznici — Sveti Sava (27. januar)
            'Svečani prostor Palatium' => [
                'label'      => '✨ Sveti Sava',
                'date_from'  => "{$nextYear}-01-27",
                'date_to'    => "{$nextYear}-01-27",
                'price_type' => 'flat',
                'price'      => 220000,
                'is_promotion' => false,
            ],

            // Letnja sezona — popust za sale van glavnog sezone
            'Vila Perun na Zlatiboru' => [
                'label'      => '🏷️ Promo cena (skori datum)',
                'date_from'  => $lastMinute,
                'date_to'    => $lastMinute,
                'price_type' => 'flat',
                'price'      => 75000, // popust sa 115k
                'is_promotion' => true,
            ],

            // Korporativni — promo za ponedeljak
            'Loft 35 Industrial Events' => [
                'label'        => '🏷️ Ponedeljak promo',
                'day_of_week'  => 1,
                'price_type'   => 'flat',
                'price'        => 95000, // popust sa 140k
                'is_promotion' => true,
            ],
        ];

        $added = 0;
        foreach ($promos as $title => $rule) {
            $ad = Ad::where('title', $title)->first();
            if (!$ad) {
                $this->command->warn("✗ {$title}: nije pronađen");
                continue;
            }

            // Ne dupliraj — proveri da li pravilo sa istim labelom već postoji
            $exists = $ad->pricingRules()->where('label', $rule['label'])->exists();
            if ($exists) {
                $this->command->line("- {$title}: '{$rule['label']}' već postoji (preskačem)");
                continue;
            }

            $ad->pricingRules()->create($rule);
            $tag = !empty($rule['is_promotion']) ? '🏷️' : '✨';
            $this->command->info("{$tag} {$title}: {$rule['label']}");
            $added++;
        }

        $this->command->info("Dodato pravila: {$added}");
    }
}
