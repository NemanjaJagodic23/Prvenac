<?php

namespace Database\Seeders;

use App\Models\Ad;
use App\Models\City;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CitySeeder extends Seeder
{
    public function run(): void
    {
        // Largest Serbian cities and towns — alphabetical within a region, cities first
        $cities = [
            // Largest — top of the list
            'Beograd', 'Novi Sad', 'Niš', 'Kragujevac', 'Subotica',
            'Pančevo', 'Čačak', 'Novi Pazar', 'Kraljevo', 'Smederevo',
            'Leskovac', 'Užice', 'Vranje', 'Šabac', 'Sombor',
            'Zrenjanin', 'Pirot', 'Zaječar', 'Kikinda', 'Sremska Mitrovica',
            'Jagodina', 'Vršac', 'Bor', 'Prokuplje', 'Loznica',
            'Lazarevac', 'Inđija', 'Valjevo', 'Mladenovac', 'Bačka Palanka',
            'Aleksinac', 'Aranđelovac', 'Apatin', 'Bačka Topola', 'Bečej',
            'Despotovac', 'Dimitrovgrad', 'Gornji Milanovac', 'Ivanjica', 'Kanjiža',
            'Knjaževac', 'Kruševac', 'Kula', 'Lapovo', 'Negotin',
            'Nova Pazova', 'Nova Varoš', 'Obrenovac', 'Odžaci', 'Paraćin',
            'Petrovaradin', 'Petrovac na Mlavi', 'Požarevac', 'Priboj', 'Prijepolje',
            'Ruma', 'Senta', 'Sjenica', 'Smederevska Palanka', 'Stara Pazova',
            'Surdulica', 'Šid', 'Topola', 'Trstenik', 'Tutin',
            'Velika Plana', 'Vladičin Han', 'Vrbas', 'Vrnjačka Banja', 'Žitište',

            // Smaller towns and municipalities — alphabetical
            'Ada', 'Alibunar', 'Arilje', 'Babušnica', 'Bač', 'Bačka Petrovac',
            'Bajina Bašta', 'Batočina', 'Bela Crkva', 'Bela Palanka', 'Beočin',
            'Blace', 'Bogatić', 'Bojnik', 'Boljevac', 'Bosilegrad', 'Bujanovac',
            'Crna Trava', 'Čajetina', 'Čoka', 'Ćićevac', 'Ćuprija',
            'Doljevac', 'Gadžin Han', 'Golubac', 'Irig',
            'Kladovo', 'Koceljeva', 'Kosjerić', 'Kovačica', 'Kovin',
            'Krupanj', 'Kučevo', 'Kuršumlija', 'Lajkovac', 'Lebane',
            'Ljig', 'Ljubovija', 'Lučani', 'Majdanpek', 'Mali Iđoš',
            'Mali Zvornik', 'Medveđa', 'Merošina', 'Mionica',
            'Novi Bečej', 'Opovo', 'Osečina', 'Pećinci', 'Plandište',
            'Požega', 'Preševo', 'Rača', 'Ražanj', 'Rekovac',
            'Sečanj', 'Sokobanja', 'Sremski Karlovci', 'Svilajnac', 'Svrljig',
            'Temerin', 'Titel', 'Trgovište', 'Ub', 'Veliko Gradište',
            'Vladimirci', 'Vlasotince', 'Vrbas', 'Žabalj', 'Žabari',
            'Žagubica', 'Žitorađa',

            // Tourist centres
            'Zlatibor', 'Kopaonik', 'Tara', 'Divčibare', 'Banja Koviljača',
        ];

        $cities = array_values(array_unique($cities));

        $this->command->info('Seedovanje gradova...');
        DB::table('cities')->delete();

        foreach ($cities as $i => $name) {
            City::create([
                'name'       => $name,
                'sort_order' => $i + 1,
            ]);
        }

        $this->command->info('Ukupno gradova: ' . count($cities));

        // Fix existing location values — take the first part before the comma
        $this->command->info('Popravka location polja na postojećim oglasima...');
        $fixed = 0;
        Ad::query()->each(function (Ad $ad) use (&$fixed) {
            if (!$ad->location) return;
            $cityName = trim(explode(',', $ad->location)[0]);
            if ($cityName !== $ad->location) {
                $ad->update(['location' => $cityName]);
                $fixed++;
            }
        });
        $this->command->info("Popravljeno oglasa: {$fixed}");
    }
}
