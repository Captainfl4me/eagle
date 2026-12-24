<?php

namespace App\Http\Middleware;

use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    /**
     * Locales the UI is translated into. Keep in sync with the directories
     * present in lang/ and with the switcher in partials/locale-switcher.
     */
    public const SUPPORTED_LOCALES = ['en', 'fr'];

    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->session()->get('locale', config('app.locale'));

        if (! is_string($locale) || ! in_array($locale, self::SUPPORTED_LOCALES, true)) {
            $fallback = config('app.fallback_locale', 'en');
            $locale = in_array($fallback, self::SUPPORTED_LOCALES, true) ? $fallback : 'en';
        }

        App::setLocale($locale);

        // Carbon keeps its own locale, independent from the translator:
        // align it so translatedFormat() renders month/day names in the
        // selected language.
        Carbon::setLocale($locale);
        CarbonImmutable::setLocale($locale);

        return $next($request);
    }
}
