<?php

namespace App\Http\Controllers;

use App\Http\Middleware\SetLocale;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function show(Request $request)
    {
        return response()->json([
            'user' => $request->user(),
        ]);
    }

    // PUT /api/user/locale — the user changed the site language; their emails are sent in it from now on
    public function updateLocale(Request $request)
    {
        $data = $request->validate([
            'locale' => ['required', Rule::in(SetLocale::LOCALES)],
        ]);

        $request->user()->forceFill(['locale' => $data['locale']])->save();

        return response()->json(['locale' => $data['locale']]);
    }
}
