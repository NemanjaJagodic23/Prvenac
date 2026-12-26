<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies as Middleware;

/**
 * Which proxies may tell Laravel the visitor's real IP (X-Forwarded-For) and the original
 * host / scheme. The list comes from TRUSTED_PROXIES (config/app.php → trusted_proxies).
 *
 * The header is believed only when the request itself came from one of these addresses;
 * from anyone else it is ignored, so a visitor cannot fake their IP to get around
 * view counting or the attempt limits. Empty list = no proxy is trusted (the address
 * of the connection is the visitor's IP).
 */
class TrustProxies extends Middleware
{
    /**
     * Read at request time, so a config change (or a test) applies immediately.
     * "*" (trust everyone) is never accepted in production, because there anyone could fake the header.
     *
     * @return array<int, string>|string|null
     */
    protected function proxies()
    {
        $proxies = config('app.trusted_proxies', []);

        if (in_array('*', $proxies, true)) {
            return app()->isProduction() ? array_values(array_diff($proxies, ['*'])) : '*';
        }

        return $proxies ?: null;
    }
}
