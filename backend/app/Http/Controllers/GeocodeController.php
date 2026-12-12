<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

// Address search via OpenStreetMap Nominatim, following its usage policy:
//  - application identification (User-Agent from config/services.php)
//  - at most 1 request per second for the whole application (global lock)
//  - cached results (the same query is not sent again)
//  - search runs on user request (button / Enter), not on every keystroke
class GeocodeController extends Controller
{
    private const CACHE_DAYS = 30;

    /**
     * GET /api/geocode — searches for an address in Serbia; results are cached for 30 days.
     *
     * @param  Request  $request  q (3–200 characters), city (optional)
     * @return JsonResponse  { results }, or 503 if Nominatim is unavailable
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function search(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q'    => 'required|string|min:3|max:200',
            'city' => 'nullable|string|max:100',
        ], [
            'q.required' => __('Enter an address.'),
            'q.min'      => __('Enter at least 3 characters.'),
        ]);

        $query = trim($data['q'] . (!empty($data['city']) ? ', ' . $data['city'] : ''));
        $key   = 'geocode:v2:' . sha1(mb_strtolower($query));

        $results = Cache::get($key);
        if ($results === null) {
            $results = $this->fetchThrottled($query);
            if ($results === null) {
                return response()->json(['message' => __('Address search is currently unavailable. Please try again.')], 503);
            }
            Cache::put($key, $results, now()->addDays(self::CACHE_DAYS));
        }

        return response()->json(['results' => $results]);
    }

    /**
     * Calls Nominatim, waiting for the global one-request-per-second lock.
     *
     * @param  string  $query
     * @return list<array<string, mixed>>|null  null if the lock was not acquired or the request failed
     */
    private function fetchThrottled(string $query): ?array
    {
        // Global: at most one request to Nominatim per second
        try {
            return $this->fetchLocked($query);
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException) {
            return null;
        }
    }

    /**
     * Sends the request to Nominatim while holding the lock, at least one second after the previous one.
     *
     * @param  string  $query
     * @return list<array{place_id: mixed, lat: mixed, lon: mixed, display_name: string, address: array<string, string>}>|null
     *
     * @throws \Illuminate\Contracts\Cache\LockTimeoutException  the lock was not acquired within 8 seconds
     */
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
                    'Accept-Language' => 'sr-Latn,sr;q=0.8', // Latin script, like the rest of the application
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
