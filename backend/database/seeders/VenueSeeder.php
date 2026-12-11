<?php

namespace Database\Seeders;

use App\Models\Ad;
use App\Models\AdBooking;
use App\Models\AdMedia;
use App\Models\AdPricingRule;
use App\Models\Payment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class VenueSeeder extends Seeder
{
    public function run(): void
    {
        $this->command->info('Brisanje postojećih podataka...');
        Payment::query()->delete();
        AdMedia::query()->delete();
        AdPricingRule::query()->delete();
        AdBooking::query()->delete();
        Ad::query()->delete();
        User::query()->delete();
        Storage::disk('public')->deleteDirectory('ads');

        $this->command->info('Kreiranje korisnika...');
        $users = $this->createUsers();

        $venues = $this->venueData();
        $phones = ['+381 64 123 4567', '+381 63 987 6543', '+381 65 111 2233',
                   '+381 69 444 5566', '+381 60 777 8899', '+381 62 321 0987'];

        foreach ($venues as $i => $v) {
            $this->command->info("[" . ($i + 1) . "/" . count($venues) . "] " . $v['title']);
            $owner = $users[$i % count($users)];

            $ad = Ad::create([
                'user_id'         => $owner->id,
                'type'            => $v['type'] ?? 'venue',
                'title'           => $v['title'],
                'content'         => $v['content'],
                'location'        => $v['location'],
                'address'         => $v['address'] ?? null,
                'latitude'        => $v['lat']     ?? null,
                'longitude'       => $v['lng']     ?? null,
                'capacity'        => $v['capacity'] ?? null,
                'min_guests'      => $v['min_guests'] ?? null,
                'event_types'     => $v['event_types'],
                'amenities'       => $v['amenities'] ?? null,
                'paid_until'      => Carbon::now()->addMonths(rand(2, 12)),
                'sponsored_until' => !empty($v['is_sponsored']) ? Carbon::now()->addMonths(rand(2, 6)) : null,
                'contact_name'    => $owner->name,
                'contact_phone'   => $phones[$i % count($phones)],
                'contact_email'   => $owner->email,
            ]);

            foreach ($v['pricing'] as $rule) {
                $ad->pricingRules()->create($rule);
            }

            $this->seedBookings($ad);
            $this->downloadImages($ad, $v['img_seeds']);

            if (!empty($v['video'])) {
                $this->downloadVideo($ad, $v['video']);
            }
        }

        $this->command->info('Generisanje istorije plaćanja po mesecima...');
        $this->seedMonthlyPayments();

        $this->command->info('Seeder završen — ukupno: ' . count($venues) . ' sala, ' . Payment::count() . ' plaćanja.');
    }

    // ─── Payment history (spread evenly over 12 months) ───────────────────────

    private function seedMonthlyPayments(): void
    {
        $allAds = Ad::all();
        $planKeys = array_keys(Ad::PLANS);

        // Monthly profiles — the number of payments varies (grows towards peak season)
        // index 0 = 12 months ago, index 12 = current month
        $monthlyVolume = [12, 14, 16, 18, 20, 22, 24, 26, 22, 18, 16, 14, 10];

        // The promo started 3 months ago (simulated) → last 3 months 30% of payments discounted
        for ($monthsAgo = 12; $monthsAgo >= 0; $monthsAgo--) {
            $volume = $monthlyVolume[12 - $monthsAgo] + rand(-3, 3);
            $isPromoMonth = $monthsAgo <= 3;

            for ($i = 0; $i < $volume; $i++) {
                $ad = $allAds->random();
                $planKey = $planKeys[array_rand($planKeys)];
                $base = Ad::PLANS[$planKey]['price'];

                // Sponsored — ~20% chance for sponsored venues, 0 for the rest
                $sponsored = $ad->sponsored_until !== null && rand(1, 5) === 1;

                // Promo price — 40% in promo months, 0% before that
                $usePromo = $isPromoMonth && rand(1, 100) <= 40;
                $price = $usePromo ? (int) round($base * 0.5) : $base;
                $amount = $sponsored ? $price * 2 : $price;

                // Random date within that month
                $startOfMonth = Carbon::now()->subMonths($monthsAgo)->startOfMonth();
                $endOfMonth   = Carbon::now()->subMonths($monthsAgo)->endOfMonth();
                // For the current month, do not go past today
                if ($monthsAgo === 0) {
                    $endOfMonth = Carbon::now();
                }
                $daysInMonth = (int) $startOfMonth->diffInDays($endOfMonth);
                $randomDate  = $startOfMonth->copy()->addDays(rand(0, max(0, $daysInMonth)));

                Payment::create([
                    'user_id'   => $ad->user_id,
                    'ad_id'     => $ad->id,
                    'plan'      => $planKey,
                    'amount'    => $amount,
                    'sponsored' => $sponsored,
                    'paid_at'   => $randomDate,
                ]);
            }
        }
    }

    // ─── Users ────────────────────────────────────────────────────────────────

    private function createUsers(): array
    {
        $data = [
            ['name' => 'Test Korisnik',      'email' => 'test@test.com'],
            ['name' => 'Marko Nikolić',      'email' => 'marko.nikolic@example.com'],
            ['name' => 'Ana Jovanović',      'email' => 'ana.jovanovic@example.com'],
            ['name' => 'Stefan Petrović',    'email' => 'stefan.petrovic@example.com'],
            ['name' => 'Jelena Đorđević',    'email' => 'jelena.djordjevic@example.com'],
            ['name' => 'Nikola Stanković',   'email' => 'nikola.stankovic@example.com'],
            ['name' => 'Milica Popović',     'email' => 'milica.popovic@example.com'],
            ['name' => 'Aleksandar Ilić',    'email' => 'aleksandar.ilic@example.com'],
            ['name' => 'Jovana Pavlović',    'email' => 'jovana.pavlovic@example.com'],
            ['name' => 'Vladimir Đukić',     'email' => 'vladimir.djukic@example.com'],
            ['name' => 'Maja Stojanović',    'email' => 'maja.stojanovic@example.com'],
            ['name' => 'Dragan Marković',    'email' => 'dragan.markovic@example.com'],
            ['name' => 'Sanja Janković',     'email' => 'sanja.jankovic@example.com'],
            ['name' => 'Milan Đorđević',     'email' => 'milan.djordjevic@example.com'],
            ['name' => 'Katarina Lukić',     'email' => 'katarina.lukic@example.com'],
            ['name' => 'Bojan Petrović',     'email' => 'bojan.petrovic2@example.com'],
            ['name' => 'Nina Milošević',     'email' => 'nina.milosevic@example.com'],
            ['name' => 'Ivan Todorović',     'email' => 'ivan.todorovic@example.com'],
            ['name' => 'Tijana Knežević',    'email' => 'tijana.knezevic@example.com'],
            ['name' => 'Nemanja Savić',      'email' => 'nemanja.savic@example.com'],
        ];

        $users = [];

        // Admin user
        User::create([
            'name'              => 'Admin',
            'email'             => 'admin@nadjisalu.rs',
            'password'          => Hash::make('admin123'),
            'email_verified_at' => now(),
            'is_admin'          => true,
        ]);

        foreach ($data as $d) {
            $users[] = User::create([
                'name'              => $d['name'],
                'email'             => $d['email'],
                'password'          => Hash::make('password'),
                'email_verified_at' => now(),
                'is_admin'          => false,
            ]);
        }
        return $users;
    }

    // ─── Booked dates ─────────────────────────────────────────────────────────

    private function seedBookings(Ad $ad): void
    {
        $used = [];
        $count = rand(4, 10);
        for ($i = 0; $i < $count; $i++) {
            $date = Carbon::now()->addDays(rand(3, 240))->format('Y-m-d');
            if (!in_array($date, $used)) {
                $used[] = $date;
                try {
                    $ad->bookings()->create(['date' => $date]);
                } catch (\Exception $e) {}
            }
        }
    }

    // ─── Images ───────────────────────────────────────────────────────────────

    private function downloadImages(Ad $ad, array $seeds): void
    {
        Storage::disk('public')->makeDirectory("ads/{$ad->id}");
        foreach ($seeds as $i => $seed) {
            try {
                $url = "https://picsum.photos/seed/{$seed}/960/640";
                $ctx = stream_context_create(['http' => ['timeout' => 15]]);
                $contents = @file_get_contents($url, false, $ctx);
                if ($contents !== false) {
                    $path = "ads/{$ad->id}/img_{$i}.jpg";
                    Storage::disk('public')->put($path, $contents);
                    $ad->media()->create(['type' => 'image', 'path' => $path, 'order' => $i]);
                }
            } catch (\Exception $e) {}
        }
    }

    // ─── Video ────────────────────────────────────────────────────────────────

    private function downloadVideo(Ad $ad, string $url): void
    {
        try {
            $ctx = stream_context_create(['http' => ['timeout' => 30]]);
            $contents = @file_get_contents($url, false, $ctx);
            if ($contents !== false) {
                $path = "ads/{$ad->id}/video.mp4";
                Storage::disk('public')->put($path, $contents);
                $ad->media()->create(['type' => 'video', 'path' => $path, 'order' => 99]);
            }
        } catch (\Exception $e) {}
    }

    // ─── Helper for standard amenity sets ─────────────────────────────────────

    private function aSet(string $type): array
    {
        $sets = [
            'wedding_full'   => ['food','drinks','music','decoration','parking','waiters','lighting','sound_system','airconditioning','bar','photographer'],
            'luxury'         => ['food','drinks','music','decoration','parking','valet','waiters','lighting','sound_system','bar','airconditioning','projector','photographer','security'],
            'kids'           => ['food','drinks','decoration','kids_animator','cake','parking','photographer','wifi'],
            'corporate'      => ['drinks','music','lighting','sound_system','projector','wifi','bar','airconditioning','parking'],
            'rustic'         => ['food','drinks','music','decoration','parking','waiters','garden','accommodation'],
            'small_intimate' => ['food','drinks','music','decoration','parking','waiters','airconditioning'],
        ];
        return $sets[$type] ?? [];
    }

    // ─── Venue data (50) ──────────────────────────────────────────────────────

    private function venueData(): array
    {
        $video = 'https://download.samplelib.com/mp4/sample-5s.mp4';

        $venues = [
            // ── 1-20: Existing venues (prices in EUR) ───────────────────────
            [
                'title' => 'Svečana sala Magnolija', 'location' => 'Beograd',
                'address' => 'Bulevar oslobođenja 165', 'lat' => 44.7861, 'lng' => 20.4625,
                'capacity' => 200, 'min_guests' => 30,
                'event_types' => ['wedding', 'anniversary', 'corporate'],
                'amenities' => $this->aSet('wedding_full'),
                'content' => "Elegantna svečana sala Magnolija smještena u mirnom delu Voždovca nudi savršen prostor za nezaboravna venčanja i proslave. Sala raspolaže modernom klimatizacijom, LED rasvjetom i prostranim foajeom.",
                'pricing' => [
                    ['label' => 'Saturday',           'days_of_week' => [6], 'price_type' => 'flat', 'price' => 1670],
                    ['label' => 'Radni dan',        'price_type' => 'flat', 'price' => 1110],
                    ['label' => 'Korporativna',     'price_type' => 'per_guest', 'price' => 16, 'guest_max' => 80],
                ],
                'img_seeds' => ['magnolia1', 'magnolia2', 'magnolia3', 'magnolia4', 'magnolia5', 'magnolia6'],
                'video' => $video,
            ],
            [
                'title' => 'Grand Hall Belvedere', 'location' => 'Beograd',
                'address' => 'Senjak 5', 'lat' => 44.7795, 'lng' => 20.4396,
                'capacity' => 450, 'min_guests' => 80,
                'event_types' => ['wedding', 'corporate', 'prom', 'anniversary'],
                'amenities' => $this->aSet('luxury'),
                'is_sponsored' => true,
                'content' => "Luksuzni Grand Hall Belvedere na Dedinjem pruža jedinstven doživljaj proslave u prestoničkom ambijentu sa pogledom na Savu. Tri odvojena prostora, sommelier usluga, valet parking.",
                'pricing' => [
                    ['label' => 'Standardna',      'price_type' => 'flat', 'price' => 2390],
                    ['label' => 'Saturday',          'days_of_week' => [6], 'price_type' => 'flat', 'price' => 2990],
                    ['label' => 'Matura',          'price_type' => 'per_guest', 'price' => 19, 'guest_min' => 100, 'guest_max' => 450],
                ],
                'img_seeds' => ['belvedere1', 'belvedere2', 'belvedere3', 'belvedere4', 'belvedere5', 'belvedere6', 'belvedere7'],
                'video' => $video,
            ],
            [
                'title' => 'Villa Anastazija', 'location' => 'Novi Sad',
                'address' => 'Petrovaradinska tvrđava bb', 'lat' => 45.2517, 'lng' => 19.8625,
                'capacity' => 160, 'min_guests' => 25,
                'event_types' => ['wedding', 'baptism', 'anniversary', 'birthday_adult'],
                'amenities' => array_merge($this->aSet('wedding_full'), ['garden']),
                'content' => "Villa Anastazija u srcu Petrovaradina, uz Dunav, u rekonstruisanoj vili iz 19. veka. Bašta sa fontanom idealna za venčanja i letnje proslave.",
                'pricing' => [
                    ['label' => 'Osnovna',         'price_type' => 'flat', 'price' => 1240],
                    ['label' => 'Vikend',          'days_of_week' => [6], 'price_type' => 'flat', 'price' => 1495],
                    ['label' => 'Krštenje',        'price_type' => 'flat', 'price' => 640, 'guest_max' => 60],
                ],
                'img_seeds' => ['villa1', 'villa2', 'villa3', 'villa4', 'villa5'],
                'video' => null,
            ],
            [
                'title' => 'Dečiji raj Fun Zone', 'location' => 'Beograd',
                'address' => 'Bulevar Mihajla Pupina 165', 'lat' => 44.8156, 'lng' => 20.4097,
                'capacity' => 80, 'min_guests' => 5,
                'event_types' => ['birthday_child'],
                'amenities' => $this->aSet('kids'),
                'content' => "Specijalizovani prostor za dečije proslave (1-12 godina). Trampolinska zona, igraonica, mini pozornica, animator uključen.",
                'pricing' => [
                    ['label' => 'Mali heroj (do 20)',     'price_type' => 'flat', 'price' => 300, 'guest_max' => 20],
                    ['label' => 'Srednji (21-40)',         'price_type' => 'flat', 'price' => 470, 'guest_min' => 21, 'guest_max' => 40],
                    ['label' => 'Veliki (41-80)',          'price_type' => 'flat', 'price' => 685, 'guest_min' => 41, 'guest_max' => 80],
                ],
                'img_seeds' => ['kids1', 'kids2', 'kids3', 'kids4', 'kids5'],
                'video' => $video,
            ],
            [
                'title' => 'Sala Imperijal', 'location' => 'Beograd',
                'address' => 'Glavna 24', 'lat' => 44.8447, 'lng' => 20.4011,
                'capacity' => 500, 'min_guests' => 100,
                'event_types' => ['wedding', 'corporate', 'prom', 'anniversary'],
                'amenities' => $this->aSet('luxury'),
                'content' => "Jedna od najvećih event lokacija u Beogradu, kapacitet 500 gostiju. Modularna sala, sopstveni restoran, valet parking.",
                'pricing' => [
                    ['label' => 'Radni dan',  'price_type' => 'flat', 'price' => 1880],
                    ['label' => 'Saturday',     'days_of_week' => [6], 'price_type' => 'flat', 'price' => 2735],
                    ['label' => 'Matura',     'price_type' => 'per_guest', 'price' => 21, 'guest_min' => 150, 'guest_max' => 500],
                ],
                'img_seeds' => ['imperijal1', 'imperijal2', 'imperijal3', 'imperijal4', 'imperijal5', 'imperijal6'],
                'video' => $video,
            ],
            [
                'title' => 'Etno kuća Šumadija', 'location' => 'Topola',
                'address' => 'Oplenac bb', 'lat' => 44.2533, 'lng' => 20.6772,
                'capacity' => 90, 'min_guests' => 15,
                'event_types' => ['wedding', 'baptism', 'anniversary', 'birthday_adult'],
                'amenities' => $this->aSet('rustic'),
                'content' => "Autentični srpski seoski ambijent usred vinograda Oplenca. Sopstveni vinograd, roštilj, folklorna muzika.",
                'pricing' => [
                    ['label' => 'Osnovna (do 50)', 'price_type' => 'flat', 'price' => 555, 'guest_max' => 50],
                    ['label' => 'Do 90 gostiju',    'price_type' => 'flat', 'price' => 810, 'guest_min' => 51, 'guest_max' => 90],
                    ['label' => 'Saturday',           'days_of_week' => [6], 'price_type' => 'flat', 'price' => 940],
                ],
                'img_seeds' => ['etno1', 'etno2', 'etno3', 'etno4', 'etno5'],
                'video' => null,
            ],
            [
                'title' => 'Sky Lounge 360°', 'location' => 'Beograd',
                'address' => 'Bulevar vojvode Mišića 17', 'lat' => 44.7867, 'lng' => 20.4475,
                'capacity' => 180, 'min_guests' => 15,
                'event_types' => ['corporate', 'birthday_adult', 'prom', 'anniversary'],
                'amenities' => $this->aSet('corporate'),
                'is_sponsored' => true,
                'content' => "Na 22. spratu sa panoramskim pogledom na Beograd. Moderan enterijer, otvoreni bar, plesni podij. Posebno popularno za korporativne događaje.",
                'pricing' => [
                    ['label' => 'Standardno',                'price_type' => 'flat', 'price' => 1280],
                    ['label' => 'Friday',                     'days_of_week' => [5], 'price_type' => 'flat', 'price' => 1710],
                    ['label' => 'Saturday',                    'days_of_week' => [6], 'price_type' => 'flat', 'price' => 2050],
                    ['label' => 'Mali korporativni (<30)',   'price_type' => 'per_guest', 'price' => 36, 'guest_max' => 30],
                    ['label' => 'Srednji (31-60)',           'price_type' => 'per_guest', 'price' => 26, 'guest_min' => 31, 'guest_max' => 60],
                    ['label' => 'Veliki (61-120)',           'price_type' => 'per_guest', 'price' => 21, 'guest_min' => 61, 'guest_max' => 120],
                ],
                'img_seeds' => ['sky1', 'sky2', 'sky3', 'sky4', 'sky5', 'sky6'],
                'video' => $video,
            ],
            [
                'title' => 'Garden Palace', 'location' => 'Subotica',
                'address' => 'Korzo 8', 'lat' => 46.1006, 'lng' => 19.6675,
                'capacity' => 250, 'min_guests' => 40,
                'event_types' => ['wedding', 'birthday_adult', 'anniversary', 'baptism'],
                'amenities' => array_merge($this->aSet('wedding_full'), ['garden']),
                'content' => "Neobarokna vila iz 1910. sa vrtom od 5000 m². Venčanja u vrtu pod vedrim nebom — sa pergolom od divlje lozice i fontanom.",
                'pricing' => [
                    ['label' => 'Venčanje',         'price_type' => 'flat', 'price' => 1880],
                    ['label' => 'Saturday',           'days_of_week' => [6], 'price_type' => 'flat', 'price' => 2310],
                ],
                'img_seeds' => ['garden1', 'garden2', 'garden3', 'garden4', 'garden5', 'garden6'],
                'video' => null,
            ],
            [
                'title' => 'Restoran & Sala Fontana', 'location' => 'Čačak',
                'address' => 'Gradsko šetalište 11', 'lat' => 43.8917, 'lng' => 20.3497,
                'capacity' => 140, 'min_guests' => 20,
                'event_types' => ['wedding', 'birthday_adult', 'baptism', 'anniversary'],
                'amenities' => array_merge($this->aSet('wedding_full'), ['garden', 'bar']),
                'content' => "Posluje 25 godina, jedna od najcenjenijih destinacija za proslave u Šumadiji. Interijerne sale i letnja bašta sa fontanom.",
                'pricing' => [
                    ['label' => 'Osnovna',          'price_type' => 'flat', 'price' => 810],
                    ['label' => 'Saturday',           'days_of_week' => [6], 'price_type' => 'flat', 'price' => 1070],
                ],
                'img_seeds' => ['fontana1', 'fontana2', 'fontana3', 'fontana4', 'fontana5'],
                'video' => null,
            ],
            [
                'title' => 'Event Centar Nova', 'location' => 'Beograd',
                'address' => 'Patrijarha Dimitrija 7', 'lat' => 44.7456, 'lng' => 20.4658,
                'capacity' => 300, 'min_guests' => 60,
                'event_types' => ['corporate', 'prom', 'birthday_adult', 'wedding'],
                'amenities' => $this->aSet('luxury'),
                'content' => "Otvoren 2021. — najmoderniji event prostor u Beogradu. Bioklimatska pergola, 600 gostiju u koktelu, underground parking za 200 vozila.",
                'pricing' => [
                    ['label' => 'Radni dan',        'price_type' => 'flat', 'price' => 1455],
                    ['label' => 'Friday',            'days_of_week' => [5], 'price_type' => 'flat', 'price' => 1795],
                    ['label' => 'Saturday',           'days_of_week' => [6], 'price_type' => 'flat', 'price' => 2225],
                ],
                'img_seeds' => ['nova1', 'nova2', 'nova3', 'nova4', 'nova5', 'nova6'],
                'video' => $video,
            ],
            [
                'title' => 'Sala Olimp', 'location' => 'Niš',
                'address' => 'Bulevar Nemanjića 25', 'lat' => 43.3209, 'lng' => 21.8958,
                'capacity' => 380, 'min_guests' => 80,
                'event_types' => ['wedding', 'corporate', 'prom', 'anniversary'],
                'amenities' => $this->aSet('luxury'),
                'content' => "Referentna lokacija u Nišu — kolonade, mramorni foaje, profesionalni event menadžer i live streaming proslave.",
                'pricing' => [
                    ['label' => 'Osnovna',          'price_type' => 'flat', 'price' => 1540],
                    ['label' => 'Saturday',           'days_of_week' => [6], 'price_type' => 'flat', 'price' => 2050],
                ],
                'img_seeds' => ['olimp1', 'olimp2', 'olimp3', 'olimp4', 'olimp5'],
                'video' => null,
            ],
            [
                'title' => 'Rustica Farm & Events', 'location' => 'Sremska Mitrovica',
                'address' => 'Vašarište bb', 'lat' => 44.9694, 'lng' => 19.6125,
                'capacity' => 160, 'min_guests' => 30,
                'event_types' => ['wedding', 'baptism', 'anniversary', 'birthday_adult'],
                'amenities' => $this->aSet('rustic'),
                'content' => "Rustično imanje 10km od Sremske Mitrovice. Stara štala renovirana u luksuzni event prostor, sopstveni vinograd, sobe za smeštaj.",
                'pricing' => [
                    ['label' => 'Venčanje',         'price_type' => 'flat', 'price' => 1325],
                    ['label' => 'Saturday',           'days_of_week' => [6], 'price_type' => 'flat', 'price' => 1665],
                ],
                'img_seeds' => ['rustica1', 'rustica2', 'rustica3', 'rustica4', 'rustica5'],
                'video' => $video,
            ],
            [
                'title' => 'Crystal Ballroom Novi Sad', 'location' => 'Novi Sad',
                'address' => 'Bulevar oslobođenja 75', 'lat' => 45.2454, 'lng' => 19.8425,
                'capacity' => 320, 'min_guests' => 50,
                'event_types' => ['wedding', 'corporate', 'anniversary', 'prom'],
                'amenities' => $this->aSet('luxury'),
                'is_sponsored' => true,
                'content' => "Najelegantnija event lokacija u Vojvodini. Luster od Murano stakla, svilene tapete, parket od egzotičnog drveta. Michelin-iskusni kuvar.",
                'pricing' => [
                    ['label' => 'Standardno',                'price_type' => 'flat', 'price' => 1965],
                    ['label' => 'Saturday',                    'days_of_week' => [6], 'price_type' => 'flat', 'price' => 2650],
                    ['label' => 'VIP grupa (<30)',           'price_type' => 'per_guest', 'price' => 43, 'guest_max' => 30],
                    ['label' => 'Premium (31-80)',           'price_type' => 'per_guest', 'price' => 30, 'guest_min' => 31, 'guest_max' => 80],
                    ['label' => 'Standardni (81-200)',       'price_type' => 'per_guest', 'price' => 24, 'guest_min' => 81, 'guest_max' => 200],
                ],
                'img_seeds' => ['crystal1', 'crystal2', 'crystal3', 'crystal4', 'crystal5', 'crystal6'],
                'video' => $video,
            ],
            [
                'title' => 'Play & Party Kids', 'location' => 'Novi Sad',
                'address' => 'Futoška 17', 'lat' => 45.2581, 'lng' => 19.8311,
                'capacity' => 60, 'min_guests' => 5,
                'event_types' => ['birthday_child'],
                'amenities' => $this->aSet('kids'),
                'content' => "Specijalizovana igraonica za decu 1-10 godina. Suvi bazen kuglica, penjalica, kuhinjica za decu, bioskopska sala.",
                'pricing' => [
                    ['label' => 'Basic (2h, <15)',  'price_type' => 'flat', 'price' => 190, 'guest_max' => 15],
                    ['label' => 'Standard (3h, 16-30)', 'price_type' => 'flat', 'price' => 325, 'guest_min' => 16, 'guest_max' => 30],
                    ['label' => 'Premium (4h, 31-60)',  'price_type' => 'flat', 'price' => 495, 'guest_min' => 31, 'guest_max' => 60],
                ],
                'img_seeds' => ['play1', 'play2', 'play3', 'play4', 'play5'],
                'video' => null,
            ],
            [
                'title' => 'Event House Dunav', 'location' => 'Beograd',
                'address' => 'Višnjička 8', 'lat' => 44.8200, 'lng' => 20.4789,
                'capacity' => 270, 'min_guests' => 50,
                'event_types' => ['wedding', 'corporate', 'birthday_adult', 'prom'],
                'amenities' => array_merge($this->aSet('wedding_full'), ['garden']),
                'content' => "Direktno na obali Dunava, jedinstven pogled na reku i Kalemegdan. Sunset venčanja na terasi od maja do oktobra.",
                'pricing' => [
                    ['label' => 'Radni dan',        'price_type' => 'flat', 'price' => 1410],
                    ['label' => 'Saturday',           'days_of_week' => [6], 'price_type' => 'flat', 'price' => 1925],
                ],
                'img_seeds' => ['dunav1', 'dunav2', 'dunav3', 'dunav4', 'dunav5'],
                'video' => $video,
            ],
            [
                'title' => 'Sala Zora', 'location' => 'Kragujevac',
                'address' => 'Kralja Aleksandra I 84', 'lat' => 44.0167, 'lng' => 20.9114,
                'capacity' => 130, 'min_guests' => 20,
                'event_types' => ['wedding', 'baptism', 'anniversary', 'birthday_adult'],
                'amenities' => array_merge($this->aSet('wedding_full'), ['garden']),
                'content' => "U centru Kragujevca, idealna za intimna porodična slavlja i venčanja do 130 gostiju. Bašta za letnje proslave.",
                'pricing' => [
                    ['label' => 'Osnovna',          'price_type' => 'flat', 'price' => 685],
                    ['label' => 'Saturday',           'days_of_week' => [6], 'price_type' => 'flat', 'price' => 900],
                ],
                'img_seeds' => ['zora1', 'zora2', 'zora3', 'zora4', 'zora5'],
                'video' => null,
            ],
            [
                'title' => 'Aqua Events Center', 'location' => 'Novi Sad',
                'address' => 'Sunčani kej 45', 'lat' => 45.2497, 'lng' => 19.8439,
                'capacity' => 350, 'min_guests' => 40,
                'event_types' => ['birthday_child', 'birthday_adult', 'corporate', 'prom'],
                'amenities' => array_merge($this->aSet('wedding_full'), ['kids_animator']),
                'content' => "Jedinstven kompleks na Sunčanom keju — zatvoreni bazen, event sala i restoran pod jednim krovom.",
                'pricing' => [
                    ['label' => 'Sala bez bazena',  'price_type' => 'flat', 'price' => 1450],
                    ['label' => 'Sala + bazen',     'price_type' => 'flat', 'price' => 2050],
                    ['label' => 'Saturday',           'days_of_week' => [6], 'price_type' => 'flat', 'price' => 2565],
                ],
                'img_seeds' => ['aqua1', 'aqua2', 'aqua3', 'aqua4', 'aqua5'],
                'video' => $video,
            ],
            [
                'title' => 'Loft 35 Industrial Events', 'location' => 'Beograd',
                'address' => 'Karađorđeva 35', 'lat' => 44.8128, 'lng' => 20.4517,
                'capacity' => 220, 'min_guests' => 25,
                'event_types' => ['corporate', 'birthday_adult', 'prom', 'anniversary'],
                'amenities' => $this->aSet('corporate'),
                'content' => "Renomirani kreativni event prostor u renoviranoj fabrici iz 1935. Sirovi beton, plafoni 8m, stalni DJ booth, LED wall 20m².",
                'pricing' => [
                    ['label' => 'Radni dan',                 'price_type' => 'flat', 'price' => 1195],
                    ['label' => 'Friday',                     'days_of_week' => [5], 'price_type' => 'flat', 'price' => 1580],
                    ['label' => 'Saturday',                    'days_of_week' => [6], 'price_type' => 'flat', 'price' => 2010],
                    ['label' => 'Intimno (<25)',             'price_type' => 'per_guest', 'price' => 32, 'guest_max' => 25],
                    ['label' => 'Privatno (26-60)',          'price_type' => 'per_guest', 'price' => 23, 'guest_min' => 26, 'guest_max' => 60],
                ],
                'img_seeds' => ['loft1', 'loft2', 'loft3', 'loft4', 'loft5'],
                'video' => $video,
            ],
            [
                'title' => 'Vila Perun na Zlatiboru', 'location' => 'Zlatibor',
                'address' => 'Partizanske vode bb', 'lat' => 43.7286, 'lng' => 19.7008,
                'capacity' => 100, 'min_guests' => 15,
                'event_types' => ['wedding', 'anniversary', 'baptism', 'birthday_adult'],
                'amenities' => $this->aSet('rustic'),
                'content' => "Na 1100m nadmorske visine, okružena borovom šumom. 12 soba za smeštaj gostiju, sauna, jacuzzi, zatvoreni bazen.",
                'pricing' => [
                    ['label' => 'Osnovna',          'price_type' => 'flat', 'price' => 985],
                    ['label' => 'Leto (jun-avg)',   'date_from' => '2026-06-01', 'date_to' => '2026-08-31', 'price_type' => 'flat', 'price' => 1325],
                ],
                'img_seeds' => ['perun1', 'perun2', 'perun3', 'perun4', 'perun5'],
                'video' => null,
            ],
            [
                'title' => 'Svečani prostor Palatium', 'location' => 'Beograd',
                'address' => 'Kralja Petra 14', 'lat' => 44.8197, 'lng' => 20.4544,
                'capacity' => 180, 'min_guests' => 30,
                'event_types' => ['wedding', 'corporate', 'anniversary', 'prom'],
                'amenities' => $this->aSet('luxury'),
                'content' => "Palata iz 1928. — secesijski ornamenti, mramorni podovi. Biblioteka i Balska sala. U pješačkoj zoni Starog grada.",
                'pricing' => [
                    ['label' => 'Osnovna',          'price_type' => 'flat', 'price' => 1495],
                    ['label' => 'Saturday',           'days_of_week' => [6], 'price_type' => 'flat', 'price' => 1965],
                ],
                'img_seeds' => ['palatium1', 'palatium2', 'palatium3', 'palatium4', 'palatium5', 'palatium6'],
                'video' => $video,
            ],

            // ── 21-50: 30 new venues ────────────────────────────────────────
            [
                'title' => 'Sala Carmen', 'location' => 'Niš',
                'address' => 'Bulevar 12 februar 18', 'lat' => 43.3170, 'lng' => 21.9015,
                'capacity' => 250, 'min_guests' => 40,
                'event_types' => ['wedding', 'corporate', 'prom'],
                'amenities' => $this->aSet('wedding_full'),
                'content' => "Moderna sala u centru Niša sa prostranim foajeom i terasom. Idealna za maturske proslave i venčanja srednje veličine.",
                'pricing' => [
                    ['label' => 'Standardno', 'price_type' => 'flat', 'price' => 1110],
                    ['label' => 'Saturday',     'days_of_week' => [6], 'price_type' => 'flat', 'price' => 1410],
                    ['label' => 'Matura',     'price_type' => 'per_guest', 'price' => 18, 'guest_min' => 80],
                ],
                'img_seeds' => ['carmen1', 'carmen2', 'carmen3', 'carmen4'],
                'video' => null,
            ],
            [
                'title' => 'Restoran Bagdala', 'location' => 'Kraljevo',
                'address' => 'Trg svetog Save 1', 'lat' => 43.7256, 'lng' => 20.6892,
                'capacity' => 180, 'min_guests' => 30,
                'event_types' => ['wedding', 'baptism', 'anniversary'],
                'amenities' => $this->aSet('wedding_full'),
                'content' => "Tradicionalni restoran sa salom za proslave u Kraljevu. Domaća kuhinja, živa muzika vikendom.",
                'pricing' => [
                    ['label' => 'Osnovna', 'price_type' => 'flat', 'price' => 770],
                    ['label' => 'Saturday',  'days_of_week' => [6], 'price_type' => 'flat', 'price' => 985],
                ],
                'img_seeds' => ['bagdala1', 'bagdala2', 'bagdala3', 'bagdala4'],
                'video' => null,
            ],
            [
                'title' => 'Vila Marija', 'location' => 'Užice',
                'address' => 'Slanuša bb', 'lat' => 43.8581, 'lng' => 19.8419,
                'capacity' => 130, 'min_guests' => 25,
                'event_types' => ['wedding', 'birthday_adult', 'anniversary'],
                'amenities' => array_merge($this->aSet('wedding_full'), ['garden']),
                'content' => "Romantična vila na uzvišenju iznad Užica, sa terasom i vrtom. Pogled na grad — idealna za pre-svadbene fotografije.",
                'pricing' => [
                    ['label' => 'Osnovna', 'price_type' => 'flat', 'price' => 855],
                    ['label' => 'Saturday',  'days_of_week' => [6], 'price_type' => 'flat', 'price' => 1110],
                ],
                'img_seeds' => ['marija1', 'marija2', 'marija3', 'marija4', 'marija5'],
                'video' => $video,
            ],
            [
                'title' => 'Kasina Šabac Lux', 'location' => 'Šabac',
                'address' => 'Karađorđeva 12', 'lat' => 44.7547, 'lng' => 19.6953,
                'capacity' => 350, 'min_guests' => 70,
                'event_types' => ['wedding', 'corporate', 'prom'],
                'amenities' => $this->aSet('luxury'),
                'content' => "Najveća sala u Šablučkom kraju, prostor podeljen na dva dela koja se mogu spojiti. Kompletna usluga uključujući DJ.",
                'pricing' => [
                    ['label' => 'Standard', 'price_type' => 'flat', 'price' => 1455],
                    ['label' => 'Saturday',   'days_of_week' => [6], 'price_type' => 'flat', 'price' => 1880],
                    ['label' => 'Matura',   'price_type' => 'per_guest', 'price' => 17, 'guest_min' => 120],
                ],
                'img_seeds' => ['kasina1', 'kasina2', 'kasina3', 'kasina4', 'kasina5'],
                'video' => $video,
            ],
            [
                'title' => 'Vrnjci Spa Salon', 'location' => 'Vrnjačka Banja',
                'address' => 'Vrnjačka 25', 'lat' => 43.6225, 'lng' => 20.9008,
                'capacity' => 200, 'min_guests' => 40,
                'event_types' => ['wedding', 'anniversary'],
                'amenities' => array_merge($this->aSet('wedding_full'), ['accommodation']),
                'content' => "U srcu banje, vezana za hotel. Idealno za venčanja sa smeštajem gostiju — wellness paket za mladence uključen.",
                'pricing' => [
                    ['label' => 'Standardno', 'price_type' => 'flat', 'price' => 1325],
                    ['label' => 'Saturday',     'days_of_week' => [6], 'price_type' => 'flat', 'price' => 1710],
                ],
                'img_seeds' => ['vrnjci1', 'vrnjci2', 'vrnjci3', 'vrnjci4'],
                'video' => null,
            ],
            [
                'title' => 'Etno selo Drina', 'location' => 'Bajina Bašta',
                'address' => 'Perućac bb', 'lat' => 43.9603, 'lng' => 19.4292,
                'capacity' => 100, 'min_guests' => 20,
                'event_types' => ['wedding', 'baptism', 'anniversary'],
                'amenities' => $this->aSet('rustic'),
                'content' => "Autentično etno selo uz reku Drinu, pogled na nacionalni park Tara. Brvnare za smeštaj, tradicionalni roštilj.",
                'pricing' => [
                    ['label' => 'Osnovna', 'price_type' => 'flat', 'price' => 770],
                    ['label' => 'Saturday',  'days_of_week' => [6], 'price_type' => 'flat', 'price' => 985],
                ],
                'img_seeds' => ['drina1', 'drina2', 'drina3', 'drina4', 'drina5'],
                'video' => $video,
            ],
            [
                'title' => 'Hotel Slavija Salon', 'location' => 'Sombor',
                'address' => 'Trg cara Lazara 5', 'lat' => 45.7739, 'lng' => 19.1122,
                'capacity' => 250, 'min_guests' => 40,
                'event_types' => ['wedding', 'corporate', 'anniversary'],
                'amenities' => $this->aSet('luxury'),
                'content' => "Tradicionalni hotel u Somboru, klasična sala sa lusterima. Catering iz hotelske kuhinje, mogućnost smeštaja.",
                'pricing' => [
                    ['label' => 'Radni dan', 'price_type' => 'flat', 'price' => 940],
                    ['label' => 'Saturday',    'days_of_week' => [6], 'price_type' => 'flat', 'price' => 1280],
                ],
                'img_seeds' => ['slavija1', 'slavija2', 'slavija3', 'slavija4'],
                'video' => null,
            ],
            [
                'title' => 'Sala Stari grad', 'location' => 'Pančevo',
                'address' => 'Vojvode Putnika 8', 'lat' => 44.8714, 'lng' => 20.6403,
                'capacity' => 180, 'min_guests' => 30,
                'event_types' => ['wedding', 'baptism', 'corporate'],
                'amenities' => $this->aSet('wedding_full'),
                'content' => "U centru Pančeva, u staroj zgradi sa istorijskim šarmom. Krštenja, godišnjice, manje korporativne događaje.",
                'pricing' => [
                    ['label' => 'Osnovna', 'price_type' => 'flat', 'price' => 855],
                    ['label' => 'Saturday',  'days_of_week' => [6], 'price_type' => 'flat', 'price' => 1110],
                ],
                'img_seeds' => ['staripa1', 'staripa2', 'staripa3', 'staripa4'],
                'video' => null,
            ],
            [
                'title' => 'Glow Lounge', 'location' => 'Beograd',
                'address' => 'Krunska 35', 'lat' => 44.8056, 'lng' => 20.4731,
                'capacity' => 220, 'min_guests' => 30,
                'event_types' => ['corporate', 'birthday_adult', 'prom'],
                'amenities' => $this->aSet('corporate'),
                'content' => "Moderni lounge bar u Vračaru sa profesionalnim ozvučenjem i LED rasvjetom. Korporativne zabave, rođendani, maturska promotivna druženja.",
                'pricing' => [
                    ['label' => 'Radni dan', 'price_type' => 'flat', 'price' => 1110],
                    ['label' => 'Friday',     'days_of_week' => [5], 'price_type' => 'flat', 'price' => 1455],
                    ['label' => 'Saturday',    'days_of_week' => [6], 'price_type' => 'flat', 'price' => 1750],
                ],
                'img_seeds' => ['glow1', 'glow2', 'glow3', 'glow4', 'glow5'],
                'video' => $video,
            ],
            [
                'title' => 'Tipsy Bar Bistro', 'location' => 'Novi Sad',
                'address' => 'Zmaj Jovina 21', 'lat' => 45.2543, 'lng' => 19.8419,
                'capacity' => 90, 'min_guests' => 15,
                'event_types' => ['birthday_adult', 'corporate'],
                'amenities' => $this->aSet('corporate'),
                'content' => "Hipsterski bistro u centru Novog Sada — opušten ambijent za rezervaciju za rođendane i tim-build-ove. Kreativni koktel meni.",
                'pricing' => [
                    ['label' => 'Standardno', 'price_type' => 'flat', 'price' => 555],
                    ['label' => 'Vikend',     'days_of_week' => [6], 'price_type' => 'flat', 'price' => 770],
                ],
                'img_seeds' => ['tipsy1', 'tipsy2', 'tipsy3', 'tipsy4'],
                'video' => null,
            ],
            [
                'title' => 'Sala Kraljica Marija', 'location' => 'Kragujevac',
                'address' => 'Dr Zorana Đinđića 10', 'lat' => 44.0144, 'lng' => 20.9258,
                'capacity' => 280, 'min_guests' => 50,
                'event_types' => ['wedding', 'anniversary', 'baptism'],
                'amenities' => $this->aSet('luxury'),
                'content' => "U klasičnom kraljevskom stilu — zlatni ornamenti, ručno tkani tepisi, kristalni lusteri. Specijalno za venčanja u tradicionalnom maniru.",
                'pricing' => [
                    ['label' => 'Standard', 'price_type' => 'flat', 'price' => 1110],
                    ['label' => 'Saturday',   'days_of_week' => [6], 'price_type' => 'flat', 'price' => 1495],
                ],
                'img_seeds' => ['kmarija1', 'kmarija2', 'kmarija3', 'kmarija4', 'kmarija5'],
                'video' => $video,
            ],
            [
                'title' => 'Hotel Tara Konferencije', 'location' => 'Bajina Bašta',
                'address' => 'Mitrovac na Tari', 'lat' => 43.9789, 'lng' => 19.5500,
                'capacity' => 400, 'min_guests' => 60,
                'event_types' => ['corporate', 'wedding'],
                'amenities' => array_merge($this->aSet('luxury'), ['accommodation']),
                'content' => "Hotel na Tari sa konferencijskom dvoranom za do 400 osoba. Bagrem, sneg, planinski venčani paketi.",
                'pricing' => [
                    ['label' => 'Konferencija', 'price_type' => 'flat', 'price' => 1880],
                    ['label' => 'Saturday',       'days_of_week' => [6], 'price_type' => 'flat', 'price' => 2480],
                ],
                'img_seeds' => ['tara1', 'tara2', 'tara3', 'tara4', 'tara5'],
                'video' => null,
            ],
            [
                'title' => 'Sala Diamond', 'location' => 'Beograd',
                'address' => 'Bulevar oslobođenja 220', 'lat' => 44.7710, 'lng' => 20.4675,
                'capacity' => 320, 'min_guests' => 50,
                'event_types' => ['wedding', 'prom', 'corporate'],
                'amenities' => $this->aSet('luxury'),
                'is_sponsored' => true,
                'content' => "Premium sala u Voždovcu, sa pozadinom od kristalnih dijamanata. Bilo koji event u stilu glamuroznosti.",
                'pricing' => [
                    ['label' => 'Standardno', 'price_type' => 'flat', 'price' => 1665],
                    ['label' => 'Saturday',     'days_of_week' => [6], 'price_type' => 'flat', 'price' => 2225],
                ],
                'img_seeds' => ['diamond1', 'diamond2', 'diamond3', 'diamond4', 'diamond5'],
                'video' => $video,
            ],
            [
                'title' => 'Restoran Skadarlija Stara', 'location' => 'Beograd',
                'address' => 'Skadarska 29', 'lat' => 44.8203, 'lng' => 20.4628,
                'capacity' => 140, 'min_guests' => 20,
                'event_types' => ['wedding', 'birthday_adult', 'anniversary'],
                'amenities' => $this->aSet('wedding_full'),
                'content' => "Kultni boemski kvart, restoran sa živom muzikom svaku noć. Tradicionalna srpska jela, vino, harmonika.",
                'pricing' => [
                    ['label' => 'Standardno', 'price_type' => 'flat', 'price' => 940],
                    ['label' => 'Saturday',     'days_of_week' => [6], 'price_type' => 'flat', 'price' => 1240],
                ],
                'img_seeds' => ['skadar1', 'skadar2', 'skadar3', 'skadar4'],
                'video' => null,
            ],
            [
                'title' => 'Vila Korak', 'location' => 'Kopaonik',
                'address' => 'Bajkina ulica bb', 'lat' => 43.2839, 'lng' => 20.7972,
                'capacity' => 180, 'min_guests' => 30,
                'event_types' => ['wedding', 'corporate'],
                'amenities' => array_merge($this->aSet('luxury'), ['accommodation']),
                'content' => "Na 1700m, sa prostranim panoramskim prozorima. Skijaški izgled — venčanja u snegu uz kamin.",
                'pricing' => [
                    ['label' => 'Letnja sezona', 'date_from' => '2026-06-01', 'date_to' => '2026-09-01', 'price_type' => 'flat', 'price' => 1495],
                    ['label' => 'Zimska sezona', 'date_from' => '2026-12-01', 'date_to' => '2027-03-01', 'price_type' => 'flat', 'price' => 1880],
                ],
                'img_seeds' => ['korak1', 'korak2', 'korak3', 'korak4', 'korak5'],
                'video' => $video,
            ],
            [
                'title' => 'Salon Aurora', 'location' => 'Pirot',
                'address' => 'Srpskih vladara 15', 'lat' => 43.1531, 'lng' => 22.5856,
                'capacity' => 200, 'min_guests' => 35,
                'event_types' => ['wedding', 'birthday_adult', 'corporate'],
                'amenities' => $this->aSet('wedding_full'),
                'content' => "Moderni salon u centru Pirota, kreativna ekipa za dekoraciju, in-house DJ.",
                'pricing' => [
                    ['label' => 'Standardno', 'price_type' => 'flat', 'price' => 770],
                    ['label' => 'Saturday',     'days_of_week' => [6], 'price_type' => 'flat', 'price' => 1025],
                ],
                'img_seeds' => ['aurora1', 'aurora2', 'aurora3', 'aurora4'],
                'video' => null,
            ],
            [
                'title' => 'Hotel Park Banja Vrnjci', 'location' => 'Vrnjačka Banja',
                'address' => 'Vrnjačka 8', 'lat' => 43.6244, 'lng' => 20.8919,
                'capacity' => 250, 'min_guests' => 50,
                'event_types' => ['wedding', 'corporate'],
                'amenities' => array_merge($this->aSet('luxury'), ['accommodation']),
                'content' => "Tradicionalan hotel u srcu Banje, ogroman park i bogati cvetni vrtovi. Smeštaj za 60 gostiju.",
                'pricing' => [
                    ['label' => 'Standard', 'price_type' => 'flat', 'price' => 1280],
                    ['label' => 'Saturday',   'days_of_week' => [6], 'price_type' => 'flat', 'price' => 1665],
                ],
                'img_seeds' => ['park1', 'park2', 'park3', 'park4'],
                'video' => null,
            ],
            [
                'title' => 'Bistro Carmen', 'location' => 'Beograd',
                'address' => 'Strahinjića bana 25', 'lat' => 44.8181, 'lng' => 20.4622,
                'capacity' => 60, 'min_guests' => 10,
                'event_types' => ['birthday_adult', 'anniversary'],
                'amenities' => $this->aSet('small_intimate'),
                'is_sponsored' => true,
                'content' => "Intimni bistro u Dorćolu, za mali krug ljudi. Privatni rođendani i godišnjice u tihom ambijentu.",
                'pricing' => [
                    ['label' => 'Mali skup (<25)', 'price_type' => 'per_guest', 'price' => 45, 'guest_max' => 25],
                    ['label' => 'Srednji (26-60)', 'price_type' => 'per_guest', 'price' => 35, 'guest_min' => 26, 'guest_max' => 60],
                ],
                'img_seeds' => ['carmen21', 'carmen22', 'carmen23', 'carmen24'],
                'video' => null,
            ],
            [
                'title' => 'Sala Princeza', 'location' => 'Smederevo',
                'address' => 'Karađorđeva 47', 'lat' => 44.6644, 'lng' => 20.9281,
                'capacity' => 220, 'min_guests' => 40,
                'event_types' => ['wedding', 'baptism', 'birthday_child'],
                'amenities' => $this->aSet('wedding_full'),
                'content' => "Tradicionalna sala u Smederevu, posebno popularna za krštenja i dečje proslave. Animator uključen.",
                'pricing' => [
                    ['label' => 'Standardno', 'price_type' => 'flat', 'price' => 855],
                    ['label' => 'Saturday',     'days_of_week' => [6], 'price_type' => 'flat', 'price' => 1110],
                ],
                'img_seeds' => ['prince1', 'prince2', 'prince3', 'prince4'],
                'video' => null,
            ],
            [
                'title' => 'Restoran Lipa', 'location' => 'Valjevo',
                'address' => 'Karađorđeva 32', 'lat' => 44.2706, 'lng' => 19.8919,
                'capacity' => 150, 'min_guests' => 25,
                'event_types' => ['wedding', 'baptism'],
                'amenities' => $this->aSet('wedding_full'),
                'content' => "Tradicionalni restoran u Valjevu sa domaćom kuhinjom, posluje preko 30 godina.",
                'pricing' => [
                    ['label' => 'Osnovna', 'price_type' => 'flat', 'price' => 685],
                    ['label' => 'Saturday',  'days_of_week' => [6], 'price_type' => 'flat', 'price' => 900],
                ],
                'img_seeds' => ['lipa1', 'lipa2', 'lipa3', 'lipa4'],
                'video' => null,
            ],
            [
                'title' => 'MOOD Lounge', 'location' => 'Beograd',
                'address' => 'Marka Oreškovića 12', 'lat' => 44.8081, 'lng' => 20.5008,
                'capacity' => 130, 'min_guests' => 20,
                'event_types' => ['birthday_adult', 'corporate'],
                'amenities' => $this->aSet('corporate'),
                'content' => "Urbani lounge u Karaburmi, popularan među mlađom publikom. Konstantno menjajući set DJ-eva vikendom.",
                'pricing' => [
                    ['label' => 'Radni dan', 'price_type' => 'flat', 'price' => 685],
                    ['label' => 'Friday',     'days_of_week' => [5], 'price_type' => 'flat', 'price' => 940],
                    ['label' => 'Saturday',    'days_of_week' => [6], 'price_type' => 'flat', 'price' => 1110],
                ],
                'img_seeds' => ['mood1', 'mood2', 'mood3', 'mood4'],
                'video' => null,
            ],
            [
                'title' => 'Sala Lavanda', 'location' => 'Subotica',
                'address' => 'Palić — Park 5', 'lat' => 46.1011, 'lng' => 19.7642,
                'capacity' => 200, 'min_guests' => 35,
                'event_types' => ['wedding', 'anniversary', 'baptism'],
                'amenities' => array_merge($this->aSet('wedding_full'), ['garden']),
                'is_sponsored' => true,
                'content' => "Na obali Palićkog jezera, sa terasom i ogromnim vrtovima lavandinog cveća. Letnja venčanja na otvorenom — naša najveća priča.",
                'pricing' => [
                    ['label' => 'Standardno', 'price_type' => 'flat', 'price' => 1325],
                    ['label' => 'Saturday',     'days_of_week' => [6], 'price_type' => 'flat', 'price' => 1750],
                ],
                'img_seeds' => ['lavanda1', 'lavanda2', 'lavanda3', 'lavanda4', 'lavanda5'],
                'video' => $video,
            ],
            [
                'title' => 'Hotel Premier Loznica', 'location' => 'Loznica',
                'address' => 'Karađorđeva 1', 'lat' => 44.5333, 'lng' => 19.2256,
                'capacity' => 280, 'min_guests' => 50,
                'event_types' => ['wedding', 'corporate'],
                'amenities' => $this->aSet('luxury'),
                'content' => "Najnoviji hotel u Loznici, otvoren 2024. Korporativni eventi, venčanja, sale za sastanke.",
                'pricing' => [
                    ['label' => 'Standardno', 'price_type' => 'flat', 'price' => 1325],
                    ['label' => 'Saturday',     'days_of_week' => [6], 'price_type' => 'flat', 'price' => 1710],
                ],
                'img_seeds' => ['premier1', 'premier2', 'premier3', 'premier4'],
                'video' => null,
            ],
            [
                'title' => 'Tiamo Lounge', 'location' => 'Beograd',
                'address' => 'Vojvode Stepe 50', 'lat' => 44.7711, 'lng' => 20.4733,
                'capacity' => 160, 'min_guests' => 25,
                'event_types' => ['wedding', 'birthday_adult', 'corporate', 'anniversary'],
                'amenities' => $this->aSet('wedding_full'),
                'content' => "Moderan lounge na Voždovcu, klasičan dizajn sa zlatnim detaljima. Sve vrste eventa — od privatnih do korporativnih.",
                'pricing' => [
                    ['label' => 'Standardno', 'price_type' => 'flat', 'price' => 1025],
                    ['label' => 'Saturday',     'days_of_week' => [6], 'price_type' => 'flat', 'price' => 1325],
                ],
                'img_seeds' => ['tiamo1', 'tiamo2', 'tiamo3', 'tiamo4'],
                'video' => null,
            ],
            [
                'title' => 'Sala Atrijum', 'location' => 'Pančevo',
                'address' => 'Žarka Zrenjanina 15', 'lat' => 44.8714, 'lng' => 20.6403,
                'capacity' => 220, 'min_guests' => 40,
                'event_types' => ['wedding', 'prom'],
                'amenities' => $this->aSet('wedding_full'),
                'content' => "Sala sa modernim atrijumom, prirodno osvetljenje. Specijalitet: maturske proslave i prolećna venčanja.",
                'pricing' => [
                    ['label' => 'Standardno', 'price_type' => 'flat', 'price' => 1025],
                    ['label' => 'Saturday',     'days_of_week' => [6], 'price_type' => 'flat', 'price' => 1325],
                    ['label' => 'Matura',     'price_type' => 'per_guest', 'price' => 17, 'guest_min' => 80],
                ],
                'img_seeds' => ['atrijum1', 'atrijum2', 'atrijum3', 'atrijum4'],
                'video' => null,
            ],
            [
                'title' => 'Stara Vrana Restoran', 'location' => 'Vranje',
                'address' => 'Stevana Sremca 8', 'lat' => 42.5514, 'lng' => 21.8997,
                'capacity' => 180, 'min_guests' => 30,
                'event_types' => ['wedding', 'birthday_adult', 'anniversary'],
                'amenities' => $this->aSet('wedding_full'),
                'content' => "Tradicionalni restoran u Vranju, ambijent stare gradske kuće. Domaća jela i živa muzika.",
                'pricing' => [
                    ['label' => 'Osnovna', 'price_type' => 'flat', 'price' => 600],
                    ['label' => 'Saturday',  'days_of_week' => [6], 'price_type' => 'flat', 'price' => 810],
                ],
                'img_seeds' => ['vrana1', 'vrana2', 'vrana3', 'vrana4'],
                'video' => null,
            ],
            [
                'title' => 'Restoran Marina Ada', 'location' => 'Beograd',
                'address' => 'Ada Ciganlija bb', 'lat' => 44.7906, 'lng' => 20.4097,
                'capacity' => 250, 'min_guests' => 50,
                'event_types' => ['wedding', 'birthday_adult'],
                'amenities' => array_merge($this->aSet('wedding_full'), ['garden']),
                'content' => "Na obali jezera Ada Ciganlija. Velike letnje terase, mogućnost vožnje brodom za mladence.",
                'pricing' => [
                    ['label' => 'Standardno', 'price_type' => 'flat', 'price' => 1240],
                    ['label' => 'Saturday',     'days_of_week' => [6], 'price_type' => 'flat', 'price' => 1625],
                    ['label' => 'Leto',       'date_from' => '2026-06-01', 'date_to' => '2026-09-01', 'price_type' => 'flat', 'price' => 1495],
                ],
                'img_seeds' => ['marina1', 'marina2', 'marina3', 'marina4', 'marina5'],
                'video' => $video,
            ],
            [
                'title' => 'Sala Hortikultura', 'location' => 'Novi Sad',
                'address' => 'Dunavska 25', 'lat' => 45.2587, 'lng' => 19.8281,
                'capacity' => 200, 'min_guests' => 35,
                'event_types' => ['wedding', 'baptism'],
                'amenities' => array_merge($this->aSet('wedding_full'), ['garden']),
                'is_sponsored' => true,
                'content' => "Botanička bašta unutar sale — venčanja u zelenoj oazi usred grada. Cvetne dekoracije po porudžbini.",
                'pricing' => [
                    ['label' => 'Standardno', 'price_type' => 'flat', 'price' => 1240],
                    ['label' => 'Saturday',     'days_of_week' => [6], 'price_type' => 'flat', 'price' => 1665],
                ],
                'img_seeds' => ['hortik1', 'hortik2', 'hortik3', 'hortik4', 'hortik5'],
                'video' => null,
            ],
            [
                'title' => 'Hotel Splendid Salon', 'location' => 'Vrnjačka Banja',
                'address' => 'Vrnjačka 100', 'lat' => 43.6225, 'lng' => 20.9100,
                'capacity' => 350, 'min_guests' => 70,
                'event_types' => ['wedding', 'corporate'],
                'amenities' => array_merge($this->aSet('luxury'), ['accommodation']),
                'content' => "Najveći hotel u Vrnjačkoj Banji, sale do 350 gostiju. Wellness paketi za venčane parove uključeni.",
                'pricing' => [
                    ['label' => 'Standardno', 'price_type' => 'flat', 'price' => 1880],
                    ['label' => 'Saturday',     'days_of_week' => [6], 'price_type' => 'flat', 'price' => 2480],
                ],
                'img_seeds' => ['splendid1', 'splendid2', 'splendid3', 'splendid4'],
                'video' => $video,
            ],
            [
                'title' => 'Coca Lounge', 'location' => 'Beograd',
                'address' => 'Dedinje, Pere Velimirovića 8', 'lat' => 44.7790, 'lng' => 20.4350,
                'capacity' => 180, 'min_guests' => 30,
                'event_types' => ['wedding', 'birthday_adult', 'corporate', 'anniversary'],
                'amenities' => $this->aSet('luxury'),
                'is_sponsored' => true,
                'content' => "Premium lounge na Dedinju, prepoznatljiv po stilu i diskreciji. Visoka klijentela, posebne mere obezbeđenja.",
                'pricing' => [
                    ['label' => 'Standardno', 'price_type' => 'flat', 'price' => 1495],
                    ['label' => 'Saturday',     'days_of_week' => [6], 'price_type' => 'flat', 'price' => 2010],
                ],
                'img_seeds' => ['coca1', 'coca2', 'coca3', 'coca4', 'coca5'],
                'video' => $video,
            ],

            // ── BANDS (10) ───────────────────────────────────────────────
            [
                'type' => 'band', 'title' => 'Trio Zlatibor', 'location' => 'Beograd',
                'event_types' => ['wedding', 'anniversary', 'baptism'],
                'amenities' => ['live_vocal','serbian_repertoire','folk_traditional','wedding_specialists','sound_system','own_equipment'],
                'content' => "Trio Zlatibor sa 15+ godina iskustva specijalizovan za svadbe i tradicionalne proslave. Repertoar pokriva narodnu i izvornu muziku celokupnih Balkana.",
                'pricing' => [
                    ['label' => 'Standardna večera (4-5h)', 'price_type' => 'flat', 'price' => 800],
                    ['label' => 'Subota / vikend',          'days_of_week' => [6], 'price_type' => 'flat', 'price' => 1000],
                ],
                'img_seeds' => ['triozlatibor1','triozlatibor2','triozlatibor3','triozlatibor4'],
                'video' => $video,
                'is_sponsored' => true,
            ],
            [
                'type' => 'band', 'title' => 'DJ Marko Music', 'location' => 'Beograd',
                'event_types' => ['wedding', 'birthday_adult', 'corporate', 'prom'],
                'amenities' => ['dj_set','mc','sound_system','lighting','smoke_machine','custom_playlist','serbian_repertoire','english_repertoire','own_equipment'],
                'content' => "Profesionalni DJ sa modernim ozvučenjem i light-show-om. Mix svetske i domaće muzike, prilagođeno publici i događaju. Voditelj uključen po želji.",
                'pricing' => [
                    ['label' => 'DJ set 4h',     'price_type' => 'flat', 'price' => 500],
                    ['label' => 'DJ set 6h',     'price_type' => 'flat', 'price' => 700],
                    ['label' => 'Sa MC-jem',     'price_type' => 'flat', 'price' => 850],
                ],
                'img_seeds' => ['djmarko1','djmarko2','djmarko3'],
                'video' => $video,
            ],
            [
                'type' => 'band', 'title' => 'Big Band Beograd', 'location' => 'Beograd',
                'event_types' => ['wedding', 'corporate', 'anniversary'],
                'amenities' => ['live_vocal','jazz_swing','english_repertoire','sound_system','lighting','own_equipment','transport_included'],
                'content' => "12-člani jazz/swing big band za luksuzne događaje. Repertoar pokriva američki swing, jazz standards i modernije aranžmane.",
                'pricing' => [
                    ['label' => 'Standardno',  'price_type' => 'flat', 'price' => 1800],
                    ['label' => 'Saturday',      'days_of_week' => [6], 'price_type' => 'flat', 'price' => 2200],
                ],
                'img_seeds' => ['bigband1','bigband2','bigband3','bigband4','bigband5'],
                'video' => $video,
                'is_sponsored' => true,
            ],
            [
                'type' => 'band', 'title' => 'Bend Šljiva', 'location' => 'Subotica',
                'event_types' => ['wedding', 'birthday_adult', 'baptism'],
                'amenities' => ['live_vocal','folk_traditional','serbian_repertoire','wedding_specialists','sound_system','own_equipment','transport_included'],
                'content' => "Tradicionalni vojvođanski bend sa harmonikom, gitarom i vokalom. Specijalisti za svadbe i krštenja u Vojvodini.",
                'pricing' => [
                    ['label' => 'Cela noć',  'price_type' => 'flat', 'price' => 600],
                    ['label' => 'Saturday',    'days_of_week' => [6], 'price_type' => 'flat', 'price' => 750],
                ],
                'img_seeds' => ['sljiva1','sljiva2','sljiva3'],
                'video' => null,
            ],
            [
                'type' => 'band', 'title' => 'Cover Band Echo', 'location' => 'Beograd',
                'event_types' => ['wedding', 'birthday_adult', 'corporate', 'prom'],
                'amenities' => ['live_vocal','rock_pop','english_repertoire','serbian_repertoire','sound_system','lighting','own_equipment'],
                'content' => "4-člani cover bend sa modernim repertoarom — od domaćih hitova do svetskih rock i pop balada. Idealan za venčanja i maturske.",
                'pricing' => [
                    ['label' => 'Standardno', 'price_type' => 'flat', 'price' => 700],
                    ['label' => 'Vikend',     'days_of_week' => [6], 'price_type' => 'flat', 'price' => 900],
                ],
                'img_seeds' => ['echo1','echo2','echo3','echo4'],
                'video' => $video,
            ],
            [
                'type' => 'band', 'title' => 'Akustika Trio', 'location' => 'Niš',
                'event_types' => ['wedding', 'anniversary', 'birthday_adult'],
                'amenities' => ['live_vocal','rock_pop','serbian_repertoire','english_repertoire','custom_playlist','own_equipment'],
                'content' => "Akustični trio (vokal, gitara, kahon) za intimnije proslave. Reditelj sopstvenih aranžmana svetskih hitova.",
                'pricing' => [
                    ['label' => 'Set 3h',     'price_type' => 'flat', 'price' => 450],
                    ['label' => 'Set 5h',     'price_type' => 'flat', 'price' => 700],
                ],
                'img_seeds' => ['akustika1','akustika2','akustika3'],
                'video' => null,
            ],
            [
                'type' => 'band', 'title' => 'Garage Rockers', 'location' => 'Beograd',
                'event_types' => ['birthday_adult', 'corporate', 'prom'],
                'amenities' => ['live_vocal','rock_pop','english_repertoire','sound_system','lighting','smoke_machine','own_equipment'],
                'content' => "Energija rock & roll-a uživo. Cover-i klasika (Stones, AC/DC, Nirvana, Guns N' Roses) za publike koje vole dobar zvuk.",
                'pricing' => [
                    ['label' => 'Standardno', 'price_type' => 'flat', 'price' => 800],
                    ['label' => 'Vikend',     'days_of_week' => [6], 'price_type' => 'flat', 'price' => 1050],
                ],
                'img_seeds' => ['garage1','garage2','garage3','garage4'],
                'video' => $video,
            ],
            [
                'type' => 'band', 'title' => 'Bend Veselje', 'location' => 'Kragujevac',
                'event_types' => ['wedding', 'baptism'],
                'amenities' => ['live_vocal','folk_traditional','serbian_repertoire','wedding_specialists','sound_system','own_equipment','transport_included'],
                'content' => "Klasični srpski svadbeni bend (harmonika, klavijature, vokal, gitara). Specijalitet: tradicionalne svadbe sa narodnim kolom.",
                'pricing' => [
                    ['label' => 'Cela noć',  'price_type' => 'flat', 'price' => 550],
                    ['label' => 'Saturday',    'days_of_week' => [6], 'price_type' => 'flat', 'price' => 700],
                ],
                'img_seeds' => ['veselje1','veselje2','veselje3'],
                'video' => null,
            ],
            [
                'type' => 'band', 'title' => 'Tamburaši Sava', 'location' => 'Novi Sad',
                'event_types' => ['wedding', 'anniversary', 'baptism', 'birthday_adult'],
                'amenities' => ['live_vocal','folk_traditional','serbian_repertoire','wedding_specialists','own_equipment'],
                'content' => "Klasična vojvođanska tamburaška grupa. Stari gradski šlageri, narodne pesme, tradicionalna trpeza muzike.",
                'pricing' => [
                    ['label' => 'Standardno', 'price_type' => 'flat', 'price' => 500],
                    ['label' => 'Vikend',     'days_of_week' => [6], 'price_type' => 'flat', 'price' => 650],
                ],
                'img_seeds' => ['tamburasi1','tamburasi2','tamburasi3'],
                'video' => $video,
            ],
            [
                'type' => 'band', 'title' => 'Latino Vibes', 'location' => 'Beograd',
                'event_types' => ['wedding', 'birthday_adult', 'corporate'],
                'amenities' => ['live_vocal','rock_pop','english_repertoire','sound_system','lighting','own_equipment'],
                'content' => "5-člani bend sa latinoameričkim ritmovima — salsa, bachata, samba. Energična zabava za otvoreni podijum.",
                'pricing' => [
                    ['label' => 'Standardno', 'price_type' => 'flat', 'price' => 950],
                    ['label' => 'Saturday',     'days_of_week' => [6], 'price_type' => 'flat', 'price' => 1200],
                ],
                'img_seeds' => ['latino1','latino2','latino3','latino4'],
                'video' => $video,
            ],
        ];

        return $venues;
    }
}
