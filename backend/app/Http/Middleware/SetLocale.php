<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// The API response language (messages, validation errors) is chosen from the Accept-Language header,
// which the frontend sends for the selected language. Without a match it stays Serbian.
class SetLocale
{
    public const LOCALES = ['sr', 'en'];

    /**
     * Sets the application language for this request.
     *
     * @param  Request  $request
     * @param  Closure(Request): Response  $next
     * @return Response
     */
    public function handle(Request $request, Closure $next): Response
    {
        app()->setLocale(self::fromRequest($request));

        return $next($request);
    }

    /**
     * The supported language that best matches the Accept-Language header.
     *
     * @param  Request  $request
     * @return string  one of self::LOCALES; 'sr' if nothing matches
     */
    public static function fromRequest(Request $request): string
    {
        // The first in the list is the default — also returned when the header is missing or does not match
        return $request->getPreferredLanguage(self::LOCALES) ?? self::LOCALES[0];
    }
}
