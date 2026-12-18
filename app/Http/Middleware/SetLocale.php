<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $supportedLocales = config('accounting.localization.supported_locales', ['en', 'ar', 'de']);
        $locale = 'en';

        foreach ([
            $request->query('locale'),
            $request->session()->get('locale'),
            $request->user()?->language,
            config('accounting.localization.default_locale', 'ar'),
        ] as $candidate) {
            if (is_string($candidate) && in_array($candidate, $supportedLocales, true)) {
                $locale = $candidate;
                break;
            }
        }

        App::setLocale($locale);
        $request->session()->put('locale', $locale);

        return $next($request);
    }
}
