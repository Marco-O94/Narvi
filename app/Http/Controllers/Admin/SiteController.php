<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SiteRequest;
use App\Site;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Narvi\Core\Blocks\BlockRegistry;

class SiteController extends Controller
{
    public function edit(BlockRegistry $registry): Response
    {
        return Inertia::render('admin/site', [
            'site' => get_object_vars(Site::current()),
            'catalogue' => $registry->catalogue(),
        ]);
    }

    public function update(SiteRequest $request): RedirectResponse
    {
        Site::save($request->site());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Site saved.')]);

        return redirect()->route('admin.site.edit');
    }
}
