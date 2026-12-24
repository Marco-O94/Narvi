<?php

namespace App\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Narvi\Core\Modules\Modules;

#[Name('list_modules')]
#[Description('List the modules that come with this site, which are optional functions such as a contact form, with what each one adds and whether it is on. The blocks and the tools of a module that is off are not there. You cannot turn one on or off: an administrator does it in the admin panel, under Marketplace.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class ListModules extends NarviTool
{
    public function run(Request $request, Modules $modules): ResponseFactory
    {
        if (($violations = $this->check($request, [])) !== []) {
            return $this->refuse($violations);
        }

        return Response::structured(['modules' => array_map(
            fn (array $module): array => array_diff_key($module, ['switchable' => null, 'icon' => null]),
            $modules->all(),
        )]);
    }
}
