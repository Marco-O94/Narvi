<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BlockPackageRequest;
use App\Models\BlockReview;
use App\Models\BlockVersion;
use App\Models\Page;
use App\Models\Proposal;
use App\PublicPage;
use App\Site;
use App\StoredText;
use App\Theme;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Vite;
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
use Narvi\Core\Pages\PageValidator;
use stdClass;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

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
                    'review' => $block->review,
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
        $usages = $installer->usages($block->type);
        $types = [...$block->children, ...($block->inner() === null ? [] : self::types($block->inner()))];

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
                'fallback' => $block->isSent() ? $block->fallback : null,
                'slots' => $block->drawing->slots ?? [],
                'written' => $block->written,
                'review' => $this->review($block),
                'code' => $block->isSent() && $request->user()?->can('administer') === true ? $this->code($block, $registry, $usages) : null,
                'fixtures' => $this->examples($registry, $block, $block->fixtures, $budget, $bytes),
            ],
            // The blocks of the tree and those it can hold that are there, for their names.
            'parts' => (object) array_map(fn (BlockDefinition $part): string => $part->title, array_intersect_key($registry->blocks, array_flip($types))),
            'usages' => array_values(self::places(array_values(array_unique(array_column($usages, 'file'))))),
            // Only when the dialog that goes back to it asks: an old version can be large.
            'version' => Inertia::optional(fn (): ?array => $request->user()?->can('administer') === true
                ? BlockVersion::query()->where('type', $block->type)->findOrFail($request->integer('version'))->only(['id', 'files'])
                : null),
        ]);
    }

    /**
     * Behind the middleware that asks for the password: whoever is here typed it, and finds the dialog open that needed it.
     */
    public function unlock(Request $request, BlockRegistry $registry, ?string $namespace = null, ?string $name = null): RedirectResponse
    {
        // For an approval, the content that the administrator looked at before the password.
        $hash = $request->query('approve');

        if (ctype_digit($version = $request->query('version'))) {
            Inertia::flash('unlocked', "version $version");
        } elseif ($hash === null || $hash === ($registry->blocks["$namespace/$name"] ?? null)?->hash) {
            // Which dialog, on a screen with more than one: "approve", "version" with an id, or the one that changes the files.
            Inertia::flash('unlocked', $hash === null ? true : 'approve');
        } else {
            Inertia::flash('toast', ['type' => 'warning', 'message' => __('This block was replaced after you opened it. Look at what it is now, and approve it only then.')]);
        }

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

        $held = array_filter(array_intersect_key(app(BlockRegistry::class)->blocks, $blocks), fn (BlockDefinition $block): bool => $block->isHeld());
        Inertia::flash('toast', ['type' => 'success', 'message' => $held === []
            ? __('Installed: :types.', ['types' => implode(', ', array_keys($blocks))])
            : __('Installed: :types. Visitors do not see :held until you approve it.', ['types' => implode(', ', array_keys($blocks)), 'held' => implode(', ', array_keys($held))])]);

        return redirect()->route('admin.blocks.index');
    }

    /**
     * An example of a markup block on a page of the public site, for a frame: nothing of the panel is around it. The frame has the session of who
     * looks, so whatever would pass the filter still runs no script, asks the server nothing and loads no image from another address.
     */
    public function example(string $namespace, string $name, Request $request, BlockRegistry $registry): SymfonyResponse
    {
        $block = $this->reviewable($registry, "$namespace/$name");
        $example = $request->query('example');
        $fixture = array_find($block->fixtures, fn (stdClass $fixture): bool => $fixture->name === $example) ?? $block->fixtures[0];
        $revealed = $registry->revealed();

        // Only for the answer to this request, also of the pieces that the public page is made of.
        app()->instance(BlockRegistry::class, $revealed);

        try {
            // From edge to edge and with the look of its page, as visitors will have it.
            [$blocks] = (new PageValidator($revealed))->inSections([self::withIds(self::instance($block, $fixture))], isBlank: true);

            $nonce = Vite::useCspNonce();
            $response = app(PublicPage::class)->show($request, new Page(['path' => '/', 'title' => $block->title, 'layout' => 'blank', 'theme' => $this->pageOf(app(Installer::class)->usages($block->type))?->theme, 'noindex' => true, 'blocks' => $blocks]), isExample: true);
            $response->headers->set('Content-Security-Policy', "script-src 'nonce-$nonce' 'strict-dynamic'; connect-src 'none'; img-src 'self' data:; object-src 'none'; base-uri 'none'; form-action 'none'; frame-ancestors 'self'");

            return $response;
        } finally {
            app()->forgetInstance(BlockRegistry::class);
        }
    }

    public function approve(string $namespace, string $name, string $hash, Request $request, BlockRegistry $registry): RedirectResponse
    {
        $block = $this->reviewable($registry, "$namespace/$name", $hash);

        if ($block->isSent()) {
            $this->approveCode($block, $request);
        } else {
            BlockReview::answer($block, 'approved');
        }

        return $this->approved($block->type);
    }

    /**
     * A block with code is approved with the file that the browser built from its source, and only once the checks passed.
     */
    private function approveCode(BlockDefinition $block, Request $request): void
    {
        if (BlockReview::query()->firstWhere(['type' => $block->type, 'hash' => $block->hash])?->violations !== []) {
            throw ValidationException::withMessages(['checks' => __('The checks of this block did not pass, so it cannot be approved. Wait until they end, or have what they found corrected.')]);
        }

        $built = $request->validate([
            'built' => ['required', 'string', 'not_regex:/\x00/', fn (string $attribute, mixed $value, Closure $fail) => is_string($value) && strlen($value) > BlockVersion::MAX_BUILT ? $fail(__('The built file is larger than :size KB.', ['size' => intdiv(BlockVersion::MAX_BUILT, 1024)])) : null],
        ])['built'];
        // Sent twice, such as from a second tab: the file that visitors have is the one that is kept.
        if (! $block->isHeld()) {
            return;
        }

        $files = self::files($block);

        try {
            // Another process may have replaced the files since the registry read them.
            $isSame = (new BlockLoader)->load($block->directory, installed: true)->hash === $block->hash;
        } catch (InvalidBlock) {
            $isSame = false;
        }

        $isSame ? BlockReview::run($block, $files, $built) : throw self::replaced();
    }

    private function approved(string $type): RedirectResponse
    {
        // Read again: what visitors get now, which for one with code depends on the switch of the site too.
        Inertia::flash('toast', match (self::stopped(app(BlockRegistry::class)->blocks[$type])) {
            'switch' => ['type' => 'warning', 'message' => __('Approved, but visitors do not see :type yet: “Run blocks with code” is off under Site, Identity.', ['type' => $type])],
            'file' => ['type' => 'warning', 'message' => __('Approved, but visitors do not see :type yet: its file could not be written. The web server needs permission to write in storage/app/public/blocks.', ['type' => $type])],
            null => ['type' => 'success', 'message' => __('Approved. Visitors see :type on the pages that use it.', ['type' => $type])],
        });

        return redirect()->route('admin.blocks.show', explode('/', $type));
    }

    /**
     * Why visitors do not get a block with code that is approved. Null when they do, and for one that is not approved.
     *
     * @return 'switch'|'file'|null
     */
    private static function stopped(BlockDefinition $block): ?string
    {
        return match (true) {
            $block->review !== 'approved' || ! $block->isHeld() => null,
            Site::current()->runs_code_blocks => 'file',
            default => 'switch',
        };
    }

    /**
     * Keep what the checks found in the browser of the administrator, for the approval and for who wrote the block.
     */
    public function check(string $namespace, string $name, string $hash, Request $request, BlockRegistry $registry): RedirectResponse
    {
        $block = $this->reviewable($registry, "$namespace/$name", $hash);

        abort_unless($block->isSent(), 404);

        $text = fn (int $max): array => ['present', 'nullable', 'string', "max:$max", 'not_regex:/\x00/'];
        $violations = $request->validate([
            'violations' => ['present', 'array', 'list', 'max:100'],
            'violations.*' => ['array:file,path,rule,message'],
            'violations.*.file' => ['required', 'in:'.implode(',', [BlockLoader::MANIFEST, BlockLoader::FIXTURES, BlockLoader::COMPONENT])],
            'violations.*.path' => $text(500),
            'violations.*.rule' => $text(50),
            'violations.*.message' => $text(2000),
        ])['violations'];

        // An empty text arrives as null.
        BlockReview::note($block, ['violations' => array_map(fn (array $violation): array => array_map(strval(...), $violation), $violations)]);

        return redirect()->route('admin.blocks.show', [$namespace, $name]);
    }

    /**
     * Put a version that was approved before in place of the block there is, at once. The rules on the source may be stricter since, and the
     * server may have no Node to ask them again: the browser of the administrator did, when it showed the version.
     */
    public function goBack(string $namespace, string $name, int $version, Request $request, Installer $installer): RedirectResponse
    {
        $version = BlockVersion::query()->where('type', "$namespace/$name")->findOrFail($version);
        $known = BlockReview::query()->firstWhere(['type' => $version->type, 'hash' => $version->hash])?->violations;

        if (! $request->boolean('checked') || ! in_array($known, [null, []], true)) {
            throw ValidationException::withMessages(['checks' => __('This version does not pass the checks of today, so you cannot go back to it.')]);
        }

        // The files and the approval together, or none of them.
        $violations = $installer->together(fn (): array => DB::transaction(function () use ($installer, $version): array {
            $block = null;
            $violations = $installer->install([$version->type => $version->files], inspect: function (BlockRegistry $future) use ($version, &$block): array {
                $block = $future->blocks[$version->type];

                return [];
            });

            if ($violations === [] && $block !== null) {
                BlockReview::run($block, $version->files, $version->built);
            }

            return $violations;
        }));

        if ($violations !== []) {
            $this->refuse($violations);
        }

        return $this->approved($version->type);
    }

    public function refuseReview(string $namespace, string $name, string $hash, BlockRegistry $registry): RedirectResponse
    {
        BlockReview::answer($this->reviewable($registry, "$namespace/$name", $hash), 'refused');
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Refused. Visitors do not see :type.', ['type' => "$namespace/$name"])]);

        return redirect()->route('admin.blocks.show', [$namespace, $name]);
    }

    /**
     * The one page with a look of its own that a block was drawn for. Null when it has the look of the site, or more pages use it.
     *
     * @param  list<Violation>  $usages  of the block, from the Installer
     */
    private function pageOf(array $usages): ?Page
    {
        // "page /about", and the version of it that waits.
        $paths = array_unique(array_filter(array_map(fn (Violation $usage): string => Str::after($usage->file, 'page '), $usages), fn (string $path): bool => str_starts_with($path, '/')));

        return count($paths) === 1 ? Page::query()->where('layout', 'blank')->where('path', reset($paths))->first(['id', 'path', 'layout', 'theme']) : null;
    }

    /**
     * The blocks of an example have none, and those of a page do.
     */
    private static function withIds(stdClass $node): stdClass
    {
        return (object) [...(array) $node, 'id' => (string) Str::uuid(), 'children' => array_map(self::withIds(...), $node->children)];
    }

    /**
     * A block that needs an approval, in the content that the administrator looked at.
     */
    private function reviewable(BlockRegistry $registry, string $type, ?string $hash = null): BlockDefinition
    {
        $block = $registry->blocks[$type] ?? null;

        abort_if($block?->review === null, 404);

        return $hash === null || $block->hash === $hash
            ? $block
            : throw self::replaced();
    }

    private static function replaced(): ValidationException
    {
        return ValidationException::withMessages(['hash' => __('This block was replaced after you opened it. Close this, and look at what it is now.')]);
    }

    /**
     * @return array<string, string> the content of the three files of a block with code, by name
     */
    private static function files(BlockDefinition $block): array
    {
        return array_map(fn (string $file): string => (string) file_get_contents("$block->directory/$file"), array_combine($names = [BlockLoader::COMPONENT, BlockLoader::MANIFEST, BlockLoader::FIXTURES], $names));
    }

    /**
     * What an administrator needs to check, build, look at and compare a block with code. Its code runs only in the frame of the screen.
     *
     * @param  list<Violation>  $usages
     * @return array<string, mixed>
     */
    private function code(BlockDefinition $block, BlockRegistry $registry, array $usages): array
    {
        $versions = BlockVersion::query()->with('user:id,name')->where('type', $block->type)->latest('approved_at')->latest('id')->get(['id', 'type', 'hash', 'user_id', 'approved_at']);
        $before = $versions->firstWhere(fn (BlockVersion $version): bool => $version->hash !== $block->hash);
        $revealed = $registry->revealed();
        $budget = BlockRegistry::MAX_BLOCKS;
        $bytes = BlockRegistry::MAX_BYTES;

        return [
            'files' => self::files($block),
            // The version that was approved before this content, to compare with.
            'before' => $before === null ? null : BlockVersion::query()->whereKey($before->id)->sole()->files,
            'examples' => $this->examples($revealed, $revealed->blocks[$block->type], $block->fixtures, $budget, $bytes),
            'theme' => Theme::css($this->pageOf($usages)?->look(Site::current()) ?? Site::current()->theme),
            // What visitors have while they do not get the block, for its first example.
            'fallback' => $this->fallback($block, $registry),
            'stopped' => self::stopped($block),
            'versions' => $versions->map(fn (BlockVersion $version): array => [
                'id' => $version->id,
                'isCurrent' => $version->hash === $block->hash && $block->review === 'approved',
                'user' => $version->user?->name,
                'at' => $version->approved_at,
            ])->all(),
        ];
    }

    private function fallback(BlockDefinition $block, BlockRegistry $registry): ?stdClass
    {
        if ($block->fallback === null) {
            return null;
        }

        $tree = $registry->tree($block, $block->fixtures[0]->props, '', $block->fixtures[0]->children ?? []);

        return $registry->check($tree, BlockLoader::FIXTURES, '') === [] ? $registry->example($tree) : null;
    }

    /**
     * What an administrator said of a block, and who sent it. Null for a block that needs no approval.
     *
     * @return array<string, mixed>|null
     */
    private function review(BlockDefinition $block): ?array
    {
        if ($block->review === null) {
            return null;
        }

        $review = BlockReview::query()->with(['user:id,name', 'reviewer:id,name'])->firstWhere(['type' => $block->type, 'hash' => $block->hash]);

        return [
            'state' => $block->review,
            'hash' => $block->hash,
            'user' => $review?->user?->name,
            'token' => $review?->token_name,
            'local' => $review->is_local ?? false,
            'sentAt' => $review?->created_at,
            'reviewer' => $review?->reviewer?->name,
            'reviewedAt' => $review?->reviewed_at,
            // Only of a block with code: null until the checks ran.
            'violations' => $review?->violations,
        ];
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
        $instance = self::instance($block, $fixture);

        return ! $block->isHeld() && $registry->check($instance, BlockLoader::FIXTURES, '', $budget, $bytes) === [] ? $registry->example($instance, $fixture->data ?? null) : null;
    }

    private static function instance(BlockDefinition $block, stdClass $fixture): stdClass
    {
        return (object) ['type' => $block->type, 'version' => $block->version, 'props' => $fixture->props, 'children' => $fixture->children ?? []];
    }

    /**
     * @return non-empty-list<string> the types in the tree of a composite
     */
    private static function types(stdClass $node): array
    {
        return array_values(array_unique([$node->type, ...array_merge([], ...array_map(self::types(...), array_values(BlockRegistry::blocksIn($node))))]));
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
                preg_match('~^(.+)/((?:block|fixtures)\.json|index\.tsx)$~D', $violation->file, $file) === 1 => [$violation->path === ''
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
