<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mcp\Servers\NarviServer;
use App\Models\Revision;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Narvi\Core\Modules\Modules;

class AiController extends Controller
{
    /** By the last word of the name of a tool of the core, without its plural. Any other is in "Other", and each module has a group. */
    private const array AREAS = [
        'page' => 'Pages',
        'site' => 'Site and theme',
        'theme' => 'Site and theme',
        'block' => 'Blocks',
        'media' => 'Media',
        'redirect' => 'Redirects',
        'revision' => 'History',
        'module' => 'Modules',
        'dashboard' => 'Dashboard',
        'integration' => 'Integrations',
        'update' => 'Updates',
    ];

    private const string PLACEHOLDER = 'YOUR_TOKEN';

    /**
     * Show how an agent works on the site: how to connect it, and the tools it gets.
     */
    public function __invoke(Modules $modules): Response
    {
        $endpoint = url('/mcp');
        $header = 'Bearer '.self::PLACEHOLDER;

        return Inertia::render('admin/ai', [
            'groups' => $this->groups($modules),
            'revisionsKept' => Revision::KEPT,
            'placeholder' => self::PLACEHOLDER,
            'connect' => [
                'local' => [
                    'server' => 'php artisan mcp:start narvi',
                    'claude' => 'claude mcp add narvi -- php artisan mcp:start narvi',
                    'config' => ['mcpServers' => ['narvi' => [
                        'command' => 'php',
                        'args' => ['artisan', 'mcp:start', 'narvi'],
                    ]]],
                ],
                'http' => [
                    'endpoint' => $endpoint,
                    'claude' => "claude mcp add --transport http narvi $endpoint --header \"Authorization: $header\"",
                    'config' => ['mcpServers' => ['narvi' => [
                        'type' => 'http',
                        'url' => $endpoint,
                        'headers' => ['Authorization' => $header],
                    ]]],
                ],
            ],
        ]);
    }

    /**
     * @return list<array{title: string, tools: list<array<string, mixed>>}>
     */
    private function groups(Modules $modules): array
    {
        $titles = array_column($modules->all(), 'title', 'name');
        $groups = array_fill_keys([...array_values(self::AREAS), 'Other'], []);

        foreach (NarviServer::catalogue() as $tool) {
            $module = $titles[$tool['module'] ?? ''] ?? null;
            $title = $module ?? self::AREAS[rtrim(Str::afterLast($tool['name'], '_'), 's')] ?? 'Other';
            // The rest tells the agent how to call it.
            $summary = Str::match('/^.*?(?=[.:!?](?:\s|$))/s', $tool['description']);

            // A module can have the title of an area, or of another module.
            $group = $module === null ? $title : 'module '.$tool['module'];
            $groups[$group]['title'] = $title;
            $groups[$group]['tools'][] = [...$tool, 'description' => $summary === '' ? $tool['description'] : $summary];
        }

        return array_values(array_filter($groups));
    }
}
