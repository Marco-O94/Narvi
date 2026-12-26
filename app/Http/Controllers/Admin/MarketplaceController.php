<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\ModuleSwitch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Narvi\Core\Modules\Modules;

class MarketplaceController extends Controller
{
    /**
     * Show the modules that come with this release, and what the site would lose without each one.
     */
    public function index(Modules $modules, ModuleSwitch $switch): Response
    {
        return Inertia::render('admin/marketplace', [
            'modules' => array_map(fn (array $module): array => [
                ...$module,
                'usages' => $module['switchable'] && $module['on'] ? $switch->usages($module['name']) : [],
                // Of one that is on: nothing knows what the others would add to the menu.
                'screens' => array_values(array_map(fn (array $entry): array => ['title' => $entry['title'], 'href' => route($entry['route'], absolute: false)], $modules->navigation[$module['name']] ?? [])),
                'turning_off' => $modules->turningOff[$module['name']]['says'] ?? null,
            ], $modules->all()),
        ]);
    }

    public function update(Request $request, string $module, Modules $modules, ModuleSwitch $switch): RedirectResponse
    {
        abort_unless(isset($modules->included[$module]), 404);

        $on = $request->validate(['on' => ['required', 'boolean']])['on'] == true;
        $switch->turn($module, $on);

        Inertia::flash('toast', ['type' => 'success', 'message' => __($on ? ':module is on.' : ':module is off.', ['module' => __($modules->included[$module]['title'])])]);

        return redirect()->route('admin.marketplace.index');
    }
}
