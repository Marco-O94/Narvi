<?php

namespace Narvi\Articles;

use App\Http\Controllers\Controller;
use App\Site;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AddressController extends Controller
{
    public function edit(): Response
    {
        $addresses = Addresses::current();

        return Inertia::render('modules/articles/addresses', [
            'languages' => array_map(fn (string $language): array => [
                'language' => $language,
                'start' => $addresses->start($language),
                ...$addresses->words($language),
            ], Site::current()->allLanguages()),
            'revision' => $addresses->revision,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $values = $request->validate(Addresses::rules(), [
            'languages.array' => __('The languages of the site changed in the meantime.'),
            'languages.*.*.regex' => __('Use only lowercase letters, digits and hyphens, such as “garden-tips”.'),
        ], ['languages.*.base' => __('word'), 'languages.*.word' => __('word')]);

        Addresses::save($values['languages'], (int) $values['revision']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Addresses saved.')]);

        return redirect()->route('articles.addresses.edit');
    }
}
