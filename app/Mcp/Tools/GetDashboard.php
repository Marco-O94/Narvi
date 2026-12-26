<?php

namespace App\Mcp\Tools;

use App\Dashboard;
use App\Mcp\Administration;
use App\Site;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get_dashboard')]
#[Description('Read what the dashboard of the admin panel shows, and where. It is one layout for everybody who uses the panel, and visitors never see it. "sections" go from top to bottom, each with 1 to 3 "columns" from left to right, and each column is a list of names of components. "wide" in a section of two columns makes the first twice as wide as the second. "components" is every component there is, those of the modules that are on included, with what each shows and whether it is "placed". There are no others, and none has a setting. One that was placed before its module was turned off is there too: it shows nothing until the module is on, and its description says so. Keep it where it is, unless the user wants it away. "default" is the layout that every site starts with. save_dashboard needs the revision given here, which is that of the site.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class GetDashboard extends NarviTool implements Administration
{
    public function run(Request $request, Dashboard $dashboard): ResponseFactory
    {
        if (($violations = $this->check($request, [])) !== []) {
            return $this->refuse($violations);
        }

        // Read once: the revision goes with this layout.
        $site = Site::current();
        $sections = $dashboard->sections($site);
        $placed = Dashboard::placed($sections);
        $components = $dashboard->components($site);

        return Response::structured([
            'sections' => $sections,
            'components' => array_map(fn (string $name, array $component): array => ['name' => $name, ...$component, 'placed' => in_array($name, $placed, true)], array_keys($components), $components),
            'default' => Dashboard::default(),
            'revision' => $site->revision,
        ]);
    }
}
