<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BlockPackageRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Narvi\Core\Blocks\BlockDefinition;
use Narvi\Core\Blocks\BlockLoader;
use Narvi\Core\Blocks\BlockPackage;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Blocks\Installer;
use Narvi\Core\Blocks\InvalidBlock;
use Narvi\Core\Blocks\Violation;
use stdClass;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BlockController extends Controller
{
    /**
     * Show every block, shipped and installed, with its examples.
     */
    public function index(Request $request, BlockRegistry $registry): Response
    {
        // One limit for the whole screen: the examples of a block must not break the page that removes it.
        $budget = BlockRegistry::MAX_BLOCKS;
        $bytes = BlockRegistry::MAX_BYTES;

        return Inertia::render('admin/blocks/index', [
            'canManage' => $request->user()?->can('administer') === true,
            // shortcut: every example of every block on one screen, those over the limit without a preview: load them on demand when a site has many blocks
            'blocks' => array_map(function (BlockDefinition $block) use ($registry, &$budget, &$bytes): array {
                $fixtures = [];

                foreach ($block->fixtures as $fixture) {
                    $fixtures[] = ['name' => $fixture->name, 'tree' => $this->preview($registry, $block, $fixture, $budget, $bytes)];
                }

                return [
                    'type' => $block->type,
                    'kind' => $block->kind,
                    'source' => $block->source(),
                    'title' => $block->title,
                    'description' => $block->description,
                    'props' => $block->props,
                    'fixtures' => $fixtures,
                ];
            }, array_values($registry->blocks)),
        ]);
    }

    public function store(BlockPackageRequest $request, Installer $installer): RedirectResponse
    {
        try {
            $blocks = BlockPackage::read($request->file('package')->path());
        } catch (InvalidBlock $exception) {
            $this->refuse($exception->violations);
        }

        if (($violations = $installer->install($blocks)) !== []) {
            $this->refuse($violations);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Installed: :types.', ['types' => implode(', ', array_keys($blocks))])]);

        return redirect()->route('admin.blocks.index');
    }

    public function destroy(string $namespace, string $name, Installer $installer): RedirectResponse
    {
        $violations = $installer->remove("$namespace/$name");

        abort_if(($violations[0]->rule ?? null) === 'exists', 404);

        if ($violations !== []) {
            $this->refuse($violations);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':type removed.', ['type' => "$namespace/$name"])]);

        return redirect()->route('admin.blocks.index');
    }

    public function download(string $namespace, string $name, BlockRegistry $registry): BinaryFileResponse
    {
        $block = $registry->blocks["$namespace/$name"] ?? null;

        abort_unless($block?->installed === true, 404);

        return $this->package([$block], "$namespace-$name.zip");
    }

    public function downloadAll(BlockRegistry $registry): BinaryFileResponse
    {
        $installed = array_filter($registry->blocks, fn (BlockDefinition $block): bool => $block->installed);

        abort_if($installed === [], 404);

        return $this->package($installed, 'blocks.zip');
    }

    /**
     * @param  array<BlockDefinition>  $blocks
     */
    private function package(array $blocks, string $name): BinaryFileResponse
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'narvi');

        BlockPackage::write($path, $blocks);

        return response()->download($path, $name, ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }

    /**
     * An example as the public site would show it, or null when a block it needs is missing or has changed, or the limit is reached.
     */
    private function preview(BlockRegistry $registry, BlockDefinition $block, stdClass $fixture, int &$budget, int &$bytes): ?stdClass
    {
        $instance = (object) [
            'type' => $block->type,
            'version' => $block->version,
            'props' => $fixture->props,
            'children' => $fixture->children ?? [],
        ];

        return $registry->check($instance, BlockLoader::FIXTURES, '', $budget, $bytes) === [] ? $registry->expand($instance) : null;
    }

    /**
     * One key per violation: Inertia sends the browser only the first message of a key.
     *
     * @param  non-empty-list<Violation>  $violations
     */
    private function refuse(array $violations): never
    {
        $messages = [];

        foreach ($violations as $index => $violation) {
            $messages["violations/$index"] = trim("$violation->file $violation->path").": $violation->message";
        }

        throw ValidationException::withMessages($messages);
    }
}
