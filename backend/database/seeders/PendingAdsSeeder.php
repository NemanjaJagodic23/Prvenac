<?php

namespace Database\Seeders;

use App\Models\Ad;
use App\Models\User;
use Illuminate\Database\Seeder;

class PendingAdsSeeder extends Seeder
{
    public function run(): void
    {
        $userIds = User::where('is_admin', false)->pluck('id')->all();
        if (empty($userIds)) {
            $this->command->warn('Nema običnih korisnika — pokrenite VenueSeeder prvo.');
            return;
        }

        $pendingAds = [
            [
                'type'        => 'venue',
                'title'       => 'Restoran Lipa - velika sala',
                'content'     => "Velika sala u centru Čačka, kapacitet do 200 ljudi.\nIdealno za svadbe, krštenja i firmske proslave.\nProstrana terasa, parking u dvorištu.",
                'location'    => 'Čačak',
                'address'     => 'Bulevar Vuka Karadžića 15, Čačak',
                'latitude'    => 43.8914,
                'longitude'   => 20.3497,
                'capacity'    => 200,
                'min_guests'  => 50,
                'event_types' => ['wedding', 'baptism', 'corporate', 'anniversary'],
                'amenities'   => ['food', 'drinks', 'music', 'parking', 'airconditioning', 'sound_system'],
            ],
            [
                'type'        => 'venue',
                'title'       => 'Salon Diana',
                'content'     => 'Elegantan prostor za manje proslave i privatne događaje. Maksimum 80 mesta, mogućnost ketering usluga.',
                'location'    => 'Novi Sad',
                'address'     => 'Bulevar Oslobođenja 76, Novi Sad',
                'latitude'    => 45.2517,
                'longitude'   => 19.8369,
                'capacity'    => 80,
                'min_guests'  => 25,
                'event_types' => ['birthday_adult', 'anniversary', 'corporate'],
                'amenities'   => ['food', 'drinks', 'decoration', 'parking', 'wifi'],
            ],
            [
                'type'        => 'band',
                'title'       => 'Bend "Akord" — uživo za svadbe',
                'content'     => "5-člani sastav sa dugogodišnjim iskustvom.\nRepertoar: narodna, pop, rock, evergreen.\nDolazimo sa sopstvenom opremom.",
                'location'    => 'Kragujevac',
                'capacity'    => null,
                'min_guests'  => null,
                'event_types' => ['wedding', 'birthday_adult', 'anniversary'],
                'amenities'   => ['live_vocal', 'sound_system', 'serbian_repertoire', 'wedding_specialists', 'own_equipment'],
            ],
            [
                'type'        => 'venue',
                'title'       => 'Vila Jasen - sala za venčanja',
                'content'     => 'Premium prostor sa baštom za venčanja na otvorenom. Sopstveni parking, smeštaj za goste.',
                'location'    => 'Beograd',
                'address'     => 'Pionirska 22, Beograd',
                'latitude'    => 44.7866,
                'longitude'   => 20.4489,
                'capacity'    => 150,
                'min_guests'  => 40,
                'event_types' => ['wedding', 'anniversary'],
                'amenities'   => ['food', 'drinks', 'music', 'parking', 'garden', 'accommodation', 'waiters', 'decoration'],
            ],
            [
                'type'        => 'band',
                'title'       => 'DJ Marko & MC',
                'content'     => 'Profesionalni DJ set sa MC voditeljem. Sva vrsta muzike po želji.',
                'location'    => 'Niš',
                'event_types' => ['wedding', 'birthday_adult', 'corporate', 'prom'],
                'amenities'   => ['dj_set', 'mc', 'sound_system', 'lighting', 'smoke_machine', 'custom_playlist'],
            ],
            [
                'type'        => 'venue',
                'title'       => 'Sala u podrumu',
                'content'     => 'mala sala',
                'location'    => 'Subotica',
                'capacity'    => 30,
                'event_types' => ['birthday_adult'],
                'amenities'   => [],
            ],
        ];

        $created = 0;
        foreach ($pendingAds as $i => $data) {
            $userId = $userIds[$i % count($userIds)];
            Ad::create(array_merge($data, [
                'user_id'       => $userId,
                'status'        => Ad::STATUS_PENDING,
                'contact_name'  => 'Vlasnik ' . ($i + 1),
                'contact_phone' => '+38163' . str_pad((string) random_int(1000000, 9999999), 7, '0', STR_PAD_LEFT),
                'contact_email' => 'kontakt' . ($i + 1) . '@example.com',
            ]));
            $created++;
        }

        $this->command->info("Kreirano {$created} oglasa sa statusom 'pending'.");
    }
}
