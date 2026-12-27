<?php

namespace App\Mcp\Tools;

use App\Listing;
use App\Mcp\Servers\NarviServer;
use App\Models\Media;
use App\Models\Page;
use App\Models\Revision;
use App\PageWarnings;
use App\RevisionConflict;
use App\Site;
use Closure;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\JsonSchema\Types\ArrayType;
use Illuminate\JsonSchema\Types\BooleanType;
use Illuminate\JsonSchema\Types\IntegerType;
use Illuminate\JsonSchema\Types\StringType;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;
use Narvi\Core\Blocks\BlockLoader;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Blocks\Installer;
use Narvi\Core\Blocks\SchemaValidator;
use Narvi\Core\Blocks\Violation;
use stdClass;
use Throwable;

abstract class NarviTool extends Tool
{
    /** PostgreSQL refuses a NUL character in any text, also in a comparison. */
    protected const string NO_NUL = 'not_regex:/\x00/';

    /** Refused when out of bounds, and not clamped: an agent would take a shorter page for the end of the list. */
    protected const array PAGING = [
        'page' => ['nullable', 'integer:strict', 'between:1,'.Listing::MAX_PAGE],
        'per_page' => ['nullable', 'integer:strict', 'between:1,100'],
    ];

    /** The texts of a page beside its blocks. */
    protected const array PAGE_TEXTS = [
        'title' => ['required', 'string', 'max:255', self::NO_NUL],
        'seo_title' => ['nullable', 'string', 'max:255', self::NO_NUL],
        'description' => ['nullable', 'string', self::NO_NUL],
    ];

    /** Of the value in a violation: the caller sent it, so the start is enough to know it again. */
    private const int MAX_FOUND = 200;

    protected const array SEARCH = ['search' => ['nullable', 'string', 'max:255', self::NO_NUL]];

    public function toArray(): array
    {
        $tool = parent::toArray();
        $tool['inputSchema']['additionalProperties'] = false;

        return $tool;
    }

    /**
     * Call run(), which each tool defines with the services it needs, and let no exception out: the package
     * would answer with its message, which may hold SQL and the address of the database.
     */
    public function handle(): ResponseFactory
    {
        try {
            if (NarviServer::writes($this) && Site::current()->person_publishes && $this->changesPublicSite(app(Request::class))) {
                return $this->refuse([
                    new Violation('server', '', 'person', 'On this site a person publishes: an agent does not change what visitors see, or a block of a version that waits for a person. Nothing was written, and "dry_run" makes no difference. You can save drafts, and leave a change of a public page for a person with "propose": true of save_page. For the rest, tell the user what to do in the admin panel.'),
                ]);
            }

            return app()->call([$this, 'run']); // @phpstan-ignore argument.type
        } catch (RevisionConflict $conflict) {
            return $this->refuse([$conflict->violation]);
        } catch (ValidationException $exception) {
            // Another page took the path between the checks and the write.
            return $this->refuse($this->argumentViolations($exception->errors()));
        } catch (Throwable $exception) {
            self::reportLost($exception);

            return $this->refuse([
                new Violation('server', '', 'internal', 'The server could not complete the call, and the log of the application says why. The usual causes are a database that is stopped or not migrated, and a storage directory that cannot be written.'),
            ]);
        }
    }

    /**
     * Whether this call would change what visitors see. It is asked only while the site wants a person to publish, and then the
     * call is refused. Every tool that writes does, unless it says otherwise here. The arguments are not checked yet.
     */
    protected function changesPublicSite(Request $request): bool
    {
        return true;
    }

    /**
     * Whether visitors see this row, of a model with a "published_at".
     *
     * @template T of Model
     *
     * @param  Builder<T>  $rows
     */
    protected static function isPublic(Builder $rows, mixed $id): bool
    {
        return is_int($id) && $rows->whereKey($id)->whereNotNull('published_at')->exists();
    }

    /**
     * Whether visitors meet a block of this type: in a public page, in the header or the footer, or inside another block that is
     * there. Or a person will, in a version that waits for them: they accept what they read.
     *
     * @param  string|null  $except  the owner of a version that this call replaces, as Proposal::owner() names it
     */
    protected static function isShown(string $type, ?string $except = null): bool
    {
        return array_any(app(Installer::class)->usages($type), fn (Violation $usage): bool => match (true) {
            $usage->file === $except => false,
            str_starts_with($usage->file, 'page ') => Page::query()->where('path', substr($usage->file, 5))->whereNotNull('published_at')->exists(),
            str_ends_with($usage->file, '/'.BlockLoader::MANIFEST) => self::isShown(dirname($usage->file), $except),
            default => true,
        });
    }

    /**
     * Why this site does not take a block, or null: one of kind "markup" comes from an agent only where an administrator allows it.
     *
     * @param  string  $path  a JSON Pointer to the block in the arguments
     */
    protected static function refusedMarkup(mixed $block, string $path): ?Violation
    {
        return ($block->kind ?? null) !== 'markup' || Site::current()->agents_send_markup ? null : new Violation('arguments', "$path/kind", 'not_allowed', 'This site does not take blocks of kind "markup" from an agent, and nothing was written. Build it with the blocks of list_blocks, or with a composite of them. When only a markup block can show it, tell the user: an administrator allows them in the admin panel, under Site, Identity, with "Agents may send markup blocks". No tool changes that, so do not try again before the user says that it is on.', 'markup');
    }

    /**
     * What to know about a block that a call puts in place: that visitors do not see it yet, and what they lose.
     *
     * @return list<Violation>
     */
    protected static function warningsOf(string $type, BlockRegistry $future, BlockRegistry $current): array
    {
        return [...self::held($type, $future), ...self::lost([$type], $future, $current)];
    }

    /**
     * Why visitors do not see a block, with the block as the file. Empty when they do.
     *
     * @return list<Violation>
     */
    protected static function held(string $type, BlockRegistry $registry): array
    {
        return array_map(fn (Violation $held): Violation => new Violation("$held->found/block.json", '', $held->rule, $held->message, $held->found), PageWarnings::held([(object) ['type' => $type, 'children' => []]], $registry));
    }

    /**
     * Where an administrator looks at a block and answers.
     */
    protected static function reviewUrl(string $type): string
    {
        return Site::url(route('admin.blocks.show', explode('/', $type), false));
    }

    /**
     * What visitors lose now, because a block that they see gets a new content that no administrator approved.
     *
     * @param  list<string>  $types  what the call puts in place. Ask before it does
     * @return list<Violation>
     */
    protected static function lost(array $types, BlockRegistry $future, BlockRegistry $current): array
    {
        return array_values(array_map(
            fn (string $type): Violation => new Violation("$type/block.json", '', 'approval', "Visitors see the block \"$type\" now, and its new content waits for an administrator: until it is approved they see ".($future->blocks[$type]->fallback === null ? 'nothing' : 'its fallback').' in its place, on every page that uses it. To keep the present one until then, do not replace it: send the new one under another type, and put it in the pages once it is approved.', $type),
            array_filter($types, fn (string $type): bool => ($future->blocks[$type] ?? null)?->isHeld() === true && ($current->blocks[$type] ?? null)?->isHeld() === false && self::isShown($type)),
        ));
    }

    /**
     * The log of the application is often as unwritable as what failed, and then the log of PHP is what is left.
     */
    public static function reportLost(Throwable $exception): void
    {
        rescue(fn () => report($exception), fn () => error_log($exception->getMessage()), report: false);
    }

    /**
     * @param  array<string, mixed>  $rules  one entry per argument the tool accepts
     * @param  array<string, string>  $messages
     * @return list<Violation> with "arguments" as the file
     */
    protected function check(Request $request, array $rules, array $messages = []): array
    {
        $violations = [];

        // A misspelt "dry_run" must not become a real write.
        foreach (array_keys(array_diff_key($request->all(), $rules)) as $name) {
            $violations[] = new Violation('arguments', SchemaValidator::pointer($name), 'argument', $rules === []
                ? 'Unknown argument. This tool takes none.'
                : 'Unknown argument. Accepted: '.implode(', ', array_keys($rules)).'.');
        }

        $errors = Validator::make($request->all(), $rules, ['in' => 'The :attribute must be one of :values.', ...$messages])->errors();

        // Laravel skips most rules on a blank string, so "" would pass as a boolean or as an id.
        foreach (array_intersect_key($request->all(), $rules) as $name => $value) {
            if (is_string($value) && trim($value) === '' && ! $errors->has($name)) {
                $errors->add($name, "The $name must not be blank.");
            }
        }

        return [...$violations, ...$this->argumentViolations($errors->messages())];
    }

    /**
     * @param  array<string, array<string>>  $errors  by the name of the argument
     * @return list<Violation>
     */
    private function argumentViolations(array $errors): array
    {
        $violations = [];

        foreach ($errors as $name => $messages) {
            foreach ($messages as $message) {
                $violations[] = new Violation('arguments', SchemaValidator::pointer($name), 'argument', $message);
            }
        }

        return $violations;
    }

    /**
     * Trim text as the middleware does for the admin panel. NUL stays, to be refused: trim() would drop it.
     *
     * @param  list<string>  $names
     */
    protected function trim(Request $request, array $names): void
    {
        foreach ($names as $name) {
            if (is_string($value = $request->get($name)) && ! str_contains($value, "\0")) {
                $value = Str::trim($value);
                $request->merge([$name => in_array($name, ['description', 'seo_title'], true) && $value === '' ? null : $value]);
            }
        }
    }

    /**
     * @param  list<Violation>  $violations
     */
    protected function refuse(array $violations): ResponseFactory
    {
        $result = ['ok' => false, 'violations' => self::brief($violations)];

        return Response::make(Response::error((string) json_encode($result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)))
            ->withStructuredContent($result);
    }

    /**
     * Violations without the whole of a large value, such as a block with all that is inside it.
     *
     * @param  list<Violation>  $violations
     * @return list<Violation>
     */
    protected static function brief(array $violations): array
    {
        return array_map(function (Violation $violation): Violation {
            $found = is_string($violation->found) ? $violation->found : (string) json_encode($violation->found, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

            return mb_strlen($found) <= self::MAX_FOUND
                ? $violation
                : new Violation($violation->file, $violation->path, $violation->rule, $violation->message, Str::limit($found, self::MAX_FOUND));
        }, $violations);
    }

    protected function refuseMissingPage(string $argument, int|string $value): ResponseFactory
    {
        return $this->refuse([
            new Violation('arguments', "/$argument", 'exists', "No page has this $argument. Call list_pages to see the pages.", $value),
        ]);
    }

    protected function refuseMissingDeletedPage(int $id): ResponseFactory
    {
        return $this->refuse([
            new Violation('arguments', '/id', 'exists', 'No deleted page has this id. Call list_deleted_pages to see them.', $id),
        ]);
    }

    protected function refuseMissingRevision(int $revision, string $tool): ResponseFactory
    {
        return $this->refuse([
            new Violation('arguments', '/restore', 'exists', "The history does not hold this revision. Call $tool to see what it holds.", $revision),
        ]);
    }

    /**
     * The two files of a block sent as JSON, or what cannot be written to them.
     *
     * @param  string  $path  a JSON Pointer to what holds "block" and "fixtures"
     * @return array<string, string>|Violation
     */
    protected function blockFiles(mixed $block, mixed $fixtures, string $path = ''): array|Violation
    {
        $files = [];

        foreach ([BlockLoader::MANIFEST => ['block', $block], BlockLoader::FIXTURES => ['fixtures', $fixtures]] as $file => [$name, $content]) {
            $json = json_encode($content, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

            if ($json === false) {
                return new Violation('arguments', "$path/$name", 'argument', "The $name cannot be stored as JSON. Remove numbers too large to represent, such as 1e999.");
            }

            $files[$file] = $json;
        }

        return $files;
    }

    /**
     * Give blocks what they miss and nobody has to choose: an id in a page, the version, and no children. They change in place and
     * before any check, so what is stored passes the same ones as ever.
     *
     * @param  mixed  $blocks  a list as it was sent, or one block by the name of what holds it
     * @param  string  $path  a JSON Pointer to it in the arguments
     * @param  bool  $inPage  not those of a composite, which have no id
     * @return list<array{path: string, added: array<string, mixed>}> for the answer
     */
    protected static function complete(mixed $blocks, string $path, bool $inPage = true): array
    {
        $filled = [];

        foreach (is_array($blocks) ? $blocks : [] as $index => $block) {
            if (! $block instanceof stdClass || BlockRegistry::isPlace($block)) {
                continue;
            }

            $at = $path.SchemaValidator::pointer($index);
            $added = array_diff_key([...$inPage ? ['id' => (string) Str::uuid()] : [], 'version' => 1, 'children' => []], (array) $block);

            foreach ($added as $name => $value) {
                $block->{$name} = $value;
            }

            array_push($filled, ...$added === [] ? [] : [['path' => $at, 'added' => $added]], ...self::complete($block->children, "$at/children", $inPage));
        }

        return $filled;
    }

    /**
     * The same for the definition of a composite and the blocks of its tree, and for a block with code and those of its fallback.
     *
     * @return list<array{path: string, added: array<string, mixed>}>
     */
    protected static function completeComposite(mixed $block, string $path): array
    {
        return [...self::complete(['block' => $block], $path, false), ...self::complete(['tree' => $block->tree ?? null, 'fallback' => $block->fallback ?? null], "$path/block", false)];
    }

    /**
     * A page that a tool wrote, for its answer. The revision is also at the top, where every tool that writes gives it.
     *
     * @return array{revision: int|null, page: array<string, mixed>}
     */
    protected function written(Page $page): array
    {
        $summary = $this->summary($page);

        return ['revision' => $summary['revision'], 'page' => $summary];
    }

    /**
     * @param  Site|null  $site  for a list, so that the settings are read once
     * @return array{id: int|null, path: string, title: string, language: string, layout: string, appearance: string, status: 'draft'|'published', revision: int|null, updated_at: string|null}
     */
    protected function summary(Page $page, ?Site $site = null): array
    {
        return [
            // Null in the dry run of a new page, as are the revision and updated_at.
            'id' => $page->getKey(),
            'path' => $page->path,
            'title' => $page->title,
            'language' => $page->language ?? ($site ?? Site::current())->language,
            'layout' => $page->layout,
            'appearance' => $page->appearance,
            'status' => $page->published_at === null ? 'draft' : 'published',
            'revision' => $page->getKey() === null ? null : $page->revision,
            'updated_at' => $page->updated_at?->toIso8601String(),
        ];
    }

    /**
     * An image of the library, as list_media gives it.
     *
     * @return array<string, mixed>
     */
    protected static function mediaEntry(Media $media): array
    {
        return [
            'id' => $media->id,
            'src' => $media->src(),
            'url' => $media->shareUrl(),
            'alt' => $media->alt,
            'creator' => $media->creator,
            'credit' => $media->credit,
            'digital_source_type' => $media->digital_source_type,
            'width' => $media->width,
            'height' => $media->height,
            'mime_type' => $media->mime_type,
        ];
    }

    /**
     * An entry of the history. Beside "revision", a "user" reads as who wrote that state, and is who replaced it: "replaced_by" says it in full.
     *
     * @return array<string, mixed>
     */
    protected static function revisionEntry(Revision $revision): array
    {
        $entry = Revision::row($revision);
        $who = $entry['user']['name'] ?? ($entry['local'] ? 'Local agent' : 'A deleted account');

        return [
            'revision' => $revision->revision,
            'replaced_by' => [
                'revision' => $revision->revision + 1,
                'who' => $entry['token'] === null ? $who : "$who, with the token \"{$entry['token']}\"",
                'change' => $entry['summary'],
            ],
            ...$entry,
        ];
    }

    protected function blocksSchema(JsonSchema $schema): ArrayType
    {
        return $schema->array()
            ->description('The blocks of the page, from top to bottom. An empty list is an empty page.')
            ->max(200)
            ->items($schema->object([
                'id' => $schema->string()->pattern('^[A-Za-z0-9_-]{1,64}$')
                    ->description('Unique in the whole list, at any depth. Keep it when you edit or move the block. Leave it out of a new block, which gets one.'),
                'type' => $schema->string()->required()
                    ->description('A type from list_blocks, such as "core/section".'),
                'version' => $schema->integer()->default(1)
                    ->description('The version list_blocks gives for that type.'),
                'props' => $schema->object()->required()
                    ->description('The props, valid against the schema get_block gives. Use {} for none.'),
                'children' => $schema->array()->max(200)->items($schema->object())
                    ->description('Blocks inside this one, with these same five fields, of the types its "children" accepts. Leave it out for none. In a markup block with several places, "slot" says in which one it goes.'),
                'slot' => $schema->string()->description('Only inside a markup block that has places with a name: which one the block goes in.'),
            ])->withoutAdditionalProperties());
    }

    /**
     * One page of a list, as every tool that lists what grows with the site answers.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query  sorted by something unique in the end
     * @param  Closure(TModel): array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function paginate(Request $request, Builder $query, string $name, Closure $row): array
    {
        $page = $query->paginate($request->get('per_page') ?? Listing::PER_PAGE, page: $request->get('page') ?? 1);

        return [
            $name => $page->getCollection()->map($row)->all(),
            'total' => $page->total(),
            'page' => $page->currentPage(),
            'next_page' => $page->hasMorePages() ? $page->currentPage() + 1 : null,
        ];
    }

    /**
     * @return array<string, IntegerType>
     */
    protected function pagingSchema(JsonSchema $schema): array
    {
        return [
            'page' => $schema->integer()->min(1)->max(Listing::MAX_PAGE)->default(1)
                ->description('Which page of the list, from 1. While "next_page" in the answer is not null there is more: call again with that number.'),
            'per_page' => $schema->integer()->min(1)->max(100)->default(Listing::PER_PAGE)
                ->description('How many entries a page holds. Send the same number for every page of one list.'),
        ];
    }

    /**
     * @return array<string, StringType>
     */
    protected function searchSchema(JsonSchema $schema, string $where): array
    {
        return ['search' => $schema->string()->max(255)
            ->description("Only the entries that hold this text in the $where, in any case. It is one text, not a list of words.")];
    }

    protected function revisionSchema(JsonSchema $schema, string $source, string $when = ''): IntegerType
    {
        return $schema->integer()
            ->description($when."The revision your change is based on: the one $source gave with the content you read. When it is no longer the current one, nothing is written and the violation has the rule \"conflict\": read again, apply your change to what you read, and send the new revision. Never send a revision whose content you have not read.");
    }

    protected function dryRunSchema(JsonSchema $schema): BooleanType
    {
        return $schema->boolean()->default(false)
            ->description('true checks the call and returns the result it would have, and writes nothing.');
    }
}
