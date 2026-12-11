<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Jezik odgovora API-ja (poruke, greške validacije) bira se po zaglavlju Accept-Language,
// koje frontend šalje prema izabranom jeziku. Bez poklapanja ostaje srpski.
class SetLocale
{
    public const LOCALES = ['sr', 'en'];

    public function handle(Request $request, Closure $next): Response
    {
        app()->setLocale(self::fromRequest($request));

        return $next($request);
    }

    public static function fromRequest(Request $request): string
    {
        // Prvi u listi je podrazumevani — vraća se i kad zaglavlje ne postoji ili ne odgovara
        return $request->getPreferredLanguage(self::LOCALES) ?? self::LOCALES[0];
    }
}
