<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsAdmin
{
    /**
     * Lets the request through only for a logged-in administrator.
     *
     * @param  Request  $request
     * @param  Closure(Request): Response  $next
     * @return Response  403 JSON response for everyone else
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (!$request->user() || !$request->user()->is_admin) {
            return response()->json(['message' => __('Access denied — administrators only.')], 403);
        }
        return $next($request);
    }
}
