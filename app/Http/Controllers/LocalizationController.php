<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class LocalizationController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'language' => ['required', Rule::in(config('accounting.localization.supported_locales', ['en', 'de', 'ar']))],
        ]);

        $previousLocale = $request->user()->language;
        $request->user()->forceFill(['language' => $validated['language']])->save();
        $request->session()->put('locale', $validated['language']);

        Log::info('locale.changed', [
            'locale_from' => $previousLocale,
            'locale_to' => $validated['language'],
            'route' => $request->route()?->getName(),
            'user_id' => $request->user()->getAuthIdentifier(),
        ]);

        return back()->with('success', __('messages.language_updated'));
    }
}
