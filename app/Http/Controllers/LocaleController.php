<?php

namespace App\Http\Controllers;

use App\Http\Middleware\SetLocale;
use Illuminate\Http\Request;

class LocaleController extends Controller
{
    /**
     * Switch the display language for the current session, then go back to
     * the page the user came from. The redirect target is restricted to
     * local paths so the switch cannot be used as an open redirect.
     */
    public function switch(Request $request, string $locale)
    {
        abort_unless(in_array($locale, SetLocale::SUPPORTED_LOCALES, true), 404);

        $request->session()->put('locale', $locale);

        $redirect = $request->query('redirect', '/');
        if (! is_string($redirect) || ! str_starts_with($redirect, '/') || str_starts_with($redirect, '//')) {
            $redirect = '/';
        }

        return redirect($redirect);
    }
}
