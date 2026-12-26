<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BlockPackageRequest;
use App\Models\Page;
use App\Models\Proposal;
use App\Site;
use App\StoredText;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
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
     * Show every block, shipped and installed, with its first example.
     */
    public function index(Request $request, BlockRegistry $registry): Response
    {
        // One limit for the whole screen: the examples of a block must not break the page that lists it.
        $budget = BlockRegistry::MAX_BLOCKS;
        $bytes = BlockRegistry::MAX_BYTES;

        return Inertia::render('admin/blocks/index', [
            'canManage' => $request->user()?->can('administer') === true,
            'isLocked' => self::isLocked($request),
            'blocks' => array_map(function (BlockDefinition $block) use ($registry, &$budget, &$bytes): array {
                return [
                    'type' => $block->type,
                    'source' => $block->source(),
                    'title' => $block->title,
                    'description' => $block->description,
                    'fixtures' => $this->examples($registry, $block, array_slice($block->fixtures, 0, 1), $budget, $bytes),
                ];
            }, array_values($registry->blocks)),
        ]);
    }

    /**
     * Show one block, with all its examples, its props and where it is used.
     */
    public function show(string $namespace, string $name, Request $request, BlockRegistry $registry, Installer $installer): Response
    {
        $block = $registry->blocks["$namespace/$name"] ?? null;

        abort_if($block === null, 404);

        $budget = BlockRegistry::MAX_BLOCKS;
        $bytes = BlockRegistry::MAX_BYTES;
        $types = [...$block->children, ...($block->tree === null ? [] : self::types($block->tree))];

        return Inertia::render('admin/blocks/show', [
            'canManage' => $request->user()?->can('administer') === true,
            'isLocked' => self::isLocked($request),
            'block' => [
                'type' => $block->type,
                'source' => $block->source(),
                'title' => $block->title,
                'description' => $block->description,
                'props' => $block->props,
                'children' => $block->children,
                'data' => $block->data->source ?? null,
                'tree' => $block->tree,
                'fixtures' => $this->examples($registry, $block, $block->fixtures, $budget, $bytes),
            ],
            // The blocks of the tree and those it can hold that are there, for their names.
            'parts' => (object) array_map(fn (BlockDefinition $part): string => $part->title, array_intersect_key($registry->blocks, array_flip($types))),
            'usages' => array_values(self::places(array_values(array_unique(array_column($installer->usages($block->type), 'file'))))),
        ]);
    }

    /**
     * Behind the middleware that asks for the password: whoever is here typed it, and finds the dialog open that needed it.
     */
    public function unlock(?string $namespace = null, ?string $name = null): RedirectResponse
    {
        Inertia::flash('unlocked', true);

        return $name === null ? redirect()->route('admin.blocks.index') : redirect()->route('admin.blocks.show', [$namespace, $name]);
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
     * @param  list<stdClass>  $fixtures
     * @return list<array{name: string, tree: stdClass|null}>
     */
    private function examples(BlockRegistry $registry, BlockDefinition $block, array $fixtures, int &$budget, int &$bytes): array
    {
        $examples = [];

        foreach ($fixtures as $fixture) {
            $examples[] = ['name' => $fixture->name, 'tree' => $this->preview($registry, $block, $fixture, $budget, $bytes)];
        }

        return $examples;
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

        return $registry->check($instance, BlockLoader::FIXTURES, '', $budget, $bytes) === [] ? $registry->example($instance, $fixture->data ?? null) : null;
    }

    /**
     * @return non-empty-list<string> the types in the tree of a composite
     */
    private static function types(stdClass $node): array
    {
        return array_values(array_unique([$node->type, ...array_merge([], ...array_map(self::types(...), $node->children))]));
    }

    /**
     * What uses a block, for a person: by each owner as Installer::usages() names it, a name and the screen that changes it.
     *
     * @param  list<string>  $owners
     * @return array<string, array{name: string, href: string|null}>
     */
    private static function places(array $owners): array
    {
        $path = fn (string $owner): string => Str::after($owner, 'page ');
        $pages = Page::query()->whereIn('path', array_map($path, $owners))->get(['id', 'title', 'path'])->keyBy('path');
        $places = [];

        foreach ($owners as $owner) {
            $page = $pages[$path($owner)] ?? null;
            $named = $page?->only(['title', 'path']) ?? [];

            $places[$owner] = match (true) {
                str_ends_with($owner, '/'.BlockLoader::MANIFEST) => ['name' => __('block ":type"', ['type' => dirname($owner)]), 'href' => route('admin.blocks.show', explode('/', dirname($owner)), absolute: false)],
                $page !== null && $owner === Proposal::owner($page->path) => ['name' => __('proposed version of ":title" (:path)', $named), 'href' => route('admin.pages.proposal.show', $page, absolute: false)],
                $page !== null => ['name' => __('page ":title" (:path)', $named), 'href' => route('admin.pages.edit', $page, absolute: false)],
                default => Site::place($owner),
            };
        }

        return $places;
    }

    /**
     * Say why in sentences for a person, each with the address of what has to change first as "usedAt", as the media library does.
     *
     * @param  non-empty-list<Violation>  $violations
     */
    private function refuse(array $violations): never
    {
        $places = self::places(array_values(array_unique(array_column($violations, 'file'))));
        $reasons = [];

        foreach ($violations as $violation) {
            $place = $places[$violation->file];
            // The Verifier adds the example after the sentence.
            [$message, $example] = [...explode(' (with fixture ', $violation->message, 2), null];
            $message = (string) preg_replace('/\.$/D', '', StoredText::inPanel($message)).($example === null ? '' : ' '.StoredText::inPanel("(with fixture $example"));
            [$says, $href] = match (true) {
                $violation->rule === 'in_use' => [__('The :name uses this block.', ['name' => $place['name']]), $place['href']],
                $violation->file === 'package' => [StoredText::inPanel($violation->message), null],
                preg_match('~^(.+)/((?:block|fixtures)\.json)$~D', $violation->file, $file) === 1 => [$violation->path === ''
                    ? __('In the block ":type": :message. See in :file.', ['type' => $file[1], 'message' => $message, 'file' => $file[2]])
                    : __('In the block ":type": :message. See :path in :file.', ['type' => $file[1], 'message' => $message, 'path' => $violation->path, 'file' => $file[2]]), null],
                // Something of the site that would break, which the message names as the Installer does.
                default => [Str::replaceFirst($violation->file, $place['name'], $message).'.'.($violation->path === '' ? '' : ' '.__('See :path.', ['path' => $violation->path])), $place['href']],
            };
            // Once for a page that holds the block more than once.
            $reasons[$says] = $href;
        }

        // One key per reason: Inertia sends the browser only the first message of a key.
        $keys = array_map(fn (int $index): string => "violations/$index", array_keys(array_keys($reasons)));
        Inertia::flash('usedAt', array_filter(array_combine($keys, array_values($reasons))));

        throw ValidationException::withMessages(array_combine($keys, array_keys($reasons)));
    }
}
