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
        $locale = $request->user()?->language
            ?? $request->query('locale')
            ?? $request->session()->get('locale', config('accounting.localization.default_locale', 'ar'));
        $locale = in_array($locale, config('accounting.localization.supported_locales', ['en', 'ar', 'de']), true) ? $locale : 'en';
        App::setLocale($locale);
        $request->session()->put('locale', $locale);

        return $next($request);
    }
}
