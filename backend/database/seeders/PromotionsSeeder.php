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

        // Last-minute promo date (15 days from today)
        $lastMinute = Carbon::now()->addDays(15)->format('Y-m-d');
        // Next Monday (a slow weekday coming up soon)
        $nextMonday = Carbon::now()->next(Carbon::MONDAY)->format('Y-m-d');

        $promos = [
            // New Year's Eve — premium price for luxury venues
            'Grand Hall Belvedere' => [
                'label'      => '🎉 Nova godina',
                'date_from'  => "{$year}-12-31",
                'date_to'    => "{$nextYear}-01-01",
                'price_type' => 'flat',
                'price'      => 850000,
                'is_promotion' => false, // premium, not a discount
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

            // Last-minute promotions for some venues
            'Restoran & Sala Fontana' => [
                'label'      => '🏷️ Last-minute popust',
                'date_from'  => $lastMinute,
                'date_to'    => $lastMinute,
                'price_type' => 'flat',
                'price'      => 65000, // discount from 95k
                'is_promotion' => true,
            ],
            'Sala Zora' => [
                'label'      => '🏷️ Specijalna ponuda',
                'date_from'  => $lastMinute,
                'date_to'    => $lastMinute,
                'price_type' => 'flat',
                'price'      => 55000, // discount from 80k
                'is_promotion' => true,
            ],
            'Etno kuća Šumadija' => [
                'label'      => '🏷️ Slabi dan u sedmici',
                'day_of_week' => 1, // Monday
                'price_type' => 'flat',
                'price'      => 45000,
                'is_promotion' => true,
            ],

            // Holidays — Saint Sava (27 January)
            'Svečani prostor Palatium' => [
                'label'      => '✨ Sveti Sava',
                'date_from'  => "{$nextYear}-01-27",
                'date_to'    => "{$nextYear}-01-27",
                'price_type' => 'flat',
                'price'      => 220000,
                'is_promotion' => false,
            ],

            // Summer season — discount for venues outside the main season
            'Vila Perun na Zlatiboru' => [
                'label'      => '🏷️ Promo cena (skori datum)',
                'date_from'  => $lastMinute,
                'date_to'    => $lastMinute,
                'price_type' => 'flat',
                'price'      => 75000, // discount from 115k
                'is_promotion' => true,
            ],

            // Corporate — Monday promo
            'Loft 35 Industrial Events' => [
                'label'        => '🏷️ Ponedeljak promo',
                'day_of_week'  => 1,
                'price_type'   => 'flat',
                'price'        => 95000, // discount from 140k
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

            // No duplicates — check whether a rule with the same label already exists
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
