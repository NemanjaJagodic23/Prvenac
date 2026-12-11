<?php

namespace Database\Seeders;

use App\Models\Ad;
use Illuminate\Database\Seeder;

class AddressesSeeder extends Seeder
{
    public function run(): void
    {
        // Real locations with approximate coordinates in Serbia
        $map = [
            'Svečana sala Magnolija'        => ['address' => 'Bulevar oslobođenja 165',  'lat' => 44.7861, 'lng' => 20.4625],
            'Grand Hall Belvedere'           => ['address' => 'Senjak 5',                  'lat' => 44.7795, 'lng' => 20.4396],
            'Villa Anastazija'               => ['address' => 'Petrovaradinska tvrđava bb','lat' => 45.2517, 'lng' => 19.8625],
            'Dečiji raj Fun Zone'            => ['address' => 'Bulevar Mihajla Pupina 165','lat' => 44.8156, 'lng' => 20.4097],
            'Sala Imperijal'                 => ['address' => 'Glavna 24',                 'lat' => 44.8447, 'lng' => 20.4011],
            'Etno kuća Šumadija'             => ['address' => 'Oplenac bb',                'lat' => 44.2533, 'lng' => 20.6772],
            'Sky Lounge 360°'                => ['address' => 'Bulevar vojvode Mišića 17', 'lat' => 44.7867, 'lng' => 20.4475],
            'Garden Palace'                  => ['address' => 'Korzo 8',                   'lat' => 46.1006, 'lng' => 19.6675],
            'Restoran & Sala Fontana'        => ['address' => 'Gradsko šetalište 11',      'lat' => 43.8917, 'lng' => 20.3497],
            'Event Centar Nova'              => ['address' => 'Patrijarha Dimitrija 7',    'lat' => 44.7456, 'lng' => 20.4658],
            'Sala Olimp'                     => ['address' => 'Bulevar Nemanjića 25',      'lat' => 43.3209, 'lng' => 21.8958],
            'Rustica Farm & Events'          => ['address' => 'Vašarište bb',              'lat' => 44.9694, 'lng' => 19.6125],
            'Crystal Ballroom Novi Sad'      => ['address' => 'Bulevar oslobođenja 75',    'lat' => 45.2454, 'lng' => 19.8425],
            'Play & Party Kids'              => ['address' => 'Futoška 17',                'lat' => 45.2581, 'lng' => 19.8311],
            'Event House Dunav'              => ['address' => 'Višnjička 8',               'lat' => 44.8200, 'lng' => 20.4789],
            'Sala Zora'                      => ['address' => 'Kralja Aleksandra I 84',    'lat' => 44.0167, 'lng' => 20.9114],
            'Aqua Events Center'             => ['address' => 'Sunčani kej 45',            'lat' => 45.2497, 'lng' => 19.8439],
            'Loft 35 Industrial Events'      => ['address' => 'Karađorđeva 35',            'lat' => 44.8128, 'lng' => 20.4517],
            'Vila Perun na Zlatiboru'        => ['address' => 'Partizanske vode bb',       'lat' => 43.7286, 'lng' => 19.7008],
            'Svečani prostor Palatium'       => ['address' => 'Kralja Petra 14',           'lat' => 44.8197, 'lng' => 20.4544],
        ];

        $updated = 0;
        foreach ($map as $title => $data) {
            $count = Ad::where('title', $title)->update([
                'address'   => $data['address'],
                'latitude'  => $data['lat'],
                'longitude' => $data['lng'],
            ]);
            if ($count > 0) {
                $this->command->info("📍 {$title}: {$data['address']} ({$data['lat']}, {$data['lng']})");
                $updated++;
            } else {
                $this->command->warn("✗ {$title}: oglas nije pronađen");
            }
        }

        $this->command->info("Ukupno ažurirano: {$updated}/" . count($map));
    }
}
