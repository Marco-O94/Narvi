<?php

namespace Narvi\Seo;

use App\Http\Controllers\Controller;
use App\Listing;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MissingAddressController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $canRedirect = $request->user()?->can('administer') === true;

        return Inertia::render('modules/seo/missing', [
            'addresses' => Listing::page($request, MissingAddress::open(), ['path'], fn (MissingAddress $address): array => [
                'path' => $address->path,
                'hits' => $address->hits,
                'referrer' => $address->referrer,
                'lastSeenAt' => $address->last_seen_at,
                'draft' => $address->draft,
                'redirectUrl' => $canRedirect && $address->draft === null ? route('admin.site.edit', ['redirect_from' => $address->written()], absolute: false).'#redirects' : null,
            ]),
            'keepDays' => MissingAddress::KEEP_DAYS,
        ]);
    }
}
