<?php

namespace Narvi\Seo;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BusinessController extends Controller
{
    public function edit(): Response
    {
        $business = Business::current();

        return Inertia::render('modules/seo/business', ['facts' => $business->toArray(), 'revision' => $business->revision]);
    }

    public function update(Request $request): RedirectResponse
    {
        $revision = $request->validate(['revision' => ['required', 'integer']])['revision'];
        $facts = $request->validate(Business::rules(), Business::messages(), [
            'hours.*.days' => 'days', 'hours.*.opens' => '“Opens”', 'hours.*.closes' => '“Closes”',
            'exceptions.*.from' => '“From”', 'exceptions.*.to' => '“To, included”', 'exceptions.*.opens' => '“Opens”', 'exceptions.*.closes' => '“Closes”',
            'profiles.*' => 'address',
        ]);

        // The form stays open: what it sends next is based on this change, and not on one that came after it.
        Inertia::flash('revision', Business::save($facts, (int) $revision));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Facts saved.')]);

        return redirect()->route('seo.business.edit');
    }
}
