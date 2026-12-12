<?php

namespace App\Http\Controllers;

use App\Http\Middleware\SetLocale;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    /**
     * GET /api/user — the logged-in user.
     *
     * @param  Request  $request
     * @return JsonResponse  { user }
     */
    public function show(Request $request): JsonResponse
    {
        return response()->json([
            'user' => $request->user(),
        ]);
    }

    /**
     * PUT /api/user/locale — the user changed the site language; their emails are sent in it from now on.
     *
     * @param  Request  $request  locale (sr|en)
     * @return JsonResponse  { locale }
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function updateLocale(Request $request): JsonResponse
    {
        $data = $request->validate([
            'locale' => ['required', Rule::in(SetLocale::LOCALES)],
        ]);

        $request->user()->forceFill(['locale' => $data['locale']])->save();

        return response()->json(['locale' => $data['locale']]);
    }
}
