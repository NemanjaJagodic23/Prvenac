<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

// Pretraga adresa preko OpenStreetMap Nominatim-a, po njihovim pravilima korišćenja:
//  - identifikacija aplikacije (User-Agent iz config/services.php)
//  - najviše 1 zahtev u sekundi za celu aplikaciju (globalni lock)
//  - keš rezultata (isti upit se ne šalje ponovo)
//  - pretraga se pokreće na zahtev korisnika (dugme / Enter), ne na svaki taster
class GeocodeController extends Controller
{
    private const CACHE_DAYS = 30;

    public function search(Request $request)
    {
        $data = $request->validate([
            'q'    => 'required|string|min:3|max:200',
            'city' => 'nullable|string|max:100',
        ], [
            'q.required' => __('Unesite adresu.'),
            'q.min'      => __('Unesite bar 3 znaka.'),
        ]);

        $query = trim($data['q'] . (!empty($data['city']) ? ', ' . $data['city'] : ''));
        $key   = 'geocode:v2:' . sha1(mb_strtolower($query));

        $results = Cache::get($key);
        if ($results === null) {
            $results = $this->fetchThrottled($query);
            if ($results === null) {
                return response()->json(['message' => __('Pretraga adresa trenutno nije dostupna. Pokušajte ponovo.')], 503);
            }
            Cache::put($key, $results, now()->addDays(self::CACHE_DAYS));
        }

        return response()->json(['results' => $results]);
    }

    private function fetchThrottled(string $query): ?array
    {
        // Globalno: najviše jedan zahtev ka Nominatim-u u sekundi
        try {
            return $this->fetchLocked($query);
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException) {
            return null;
        }
    }

    private function fetchLocked(string $query): ?array
    {
        return Cache::lock('geocode:nominatim', 10)->block(8, function () use ($query) {
            $last = (float) Cache::get('geocode:last_request', 0);
            $wait = 1.0 - (microtime(true) - $last);
            if ($wait > 0) {
                usleep((int) ceil($wait * 1_000_000));
            }

            try {
                $response = Http::withHeaders([
                    'User-Agent'      => config('services.nominatim.user_agent'),
                    'Accept-Language' => 'sr-Latn,sr;q=0.8', // latinica, kao ostatak aplikacije
                ])->timeout(8)->get(rtrim(config('services.nominatim.url'), '/') . '/search', [
                    'q'              => $query,
                    'format'         => 'json',
                    'countrycodes'   => 'rs',
                    'limit'          => 8,
                    'addressdetails' => 1,
                ]);
            } catch (\Throwable) {
                return null;
            } finally {
                Cache::put('geocode:last_request', microtime(true), 60);
            }

            if (!$response->successful() || !is_array($response->json())) {
                return null;
            }

            return collect($response->json())->map(fn ($item) => [
                'place_id'     => $item['place_id'] ?? null,
                'lat'          => $item['lat'] ?? null,
                'lon'          => $item['lon'] ?? null,
                'display_name' => $item['display_name'] ?? '',
                'address'      => $item['address'] ?? [],
            ])->values()->all();
        });
    }
}
