<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Languages;
use App\PanelLanguage;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class AppearanceController extends Controller
{
    public function edit(): Response
    {
        return Inertia::render('settings/appearance', [
            'languages' => collect(PanelLanguage::ALL)->mapWithKeys(fn (string $tag): array => [$tag => Languages::ownName($tag)]),
        ]);
    }

    /**
     * Choose the language of the panel for this account. Without one it is that of the browser.
     */
    public function update(Request $request): HttpResponse
    {
        $request->validate(['language' => ['present', 'nullable', Rule::in(PanelLanguage::ALL)]]);
        $request->user()->forceFill(['language' => $request->input('language')])->save();

        // Not a visit of Inertia: what is on screen was drawn in the old language. Back to where it was chosen, which the menu of the account lets be any screen.
        return Inertia::location(url()->previous(route('appearance.edit')));
    }
}
