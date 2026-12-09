<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LocalizationController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'language' => ['required', Rule::in(config('accounting.localization.supported_locales', ['en', 'de', 'ar']))],
        ]);

        $request->user()->forceFill(['language' => $validated['language']])->save();
        $request->session()->put('locale', $validated['language']);

        return back()->with('success', __('messages.language_updated'));
    }
}
