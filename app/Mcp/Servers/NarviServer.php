<?php

namespace App\Mcp\Servers;

use App\Installation\Checks;
use App\Mcp\Administration;
use App\Mcp\Tools\AddRedirect;
use App\Mcp\Tools\AddRedirects;
use App\Mcp\Tools\DeletePage;
use App\Mcp\Tools\DeleteRedirect;
use App\Mcp\Tools\DescribeMedia;
use App\Mcp\Tools\GetBlock;
use App\Mcp\Tools\GetDashboard;
use App\Mcp\Tools\GetPage;
use App\Mcp\Tools\GetSite;
use App\Mcp\Tools\GetTheme;
use App\Mcp\Tools\GetUpdates;
use App\Mcp\Tools\InstallBlock;
use App\Mcp\Tools\ListBlocks;
use App\Mcp\Tools\ListDeletedPages;
use App\Mcp\Tools\ListIntegrations;
use App\Mcp\Tools\ListMedia;
use App\Mcp\Tools\ListModules;
use App\Mcp\Tools\ListPageRevisions;
use App\Mcp\Tools\ListPages;
use App\Mcp\Tools\ListRedirects;
use App\Mcp\Tools\ListSiteRevisions;
use App\Mcp\Tools\NarviTool;
use App\Mcp\Tools\ProposeIntegration;
use App\Mcp\Tools\PublishPage;
use App\Mcp\Tools\PurgeDeletedPage;
use App\Mcp\Tools\RemoveBlock;
use App\Mcp\Tools\RestoreDeletedPage;
use App\Mcp\Tools\RestorePageRevision;
use App\Mcp\Tools\RestoreSiteRevision;
use App\Mcp\Tools\SaveDashboard;
use App\Mcp\Tools\SavePage;
use App\Mcp\Tools\SaveSite;
use App\Mcp\Tools\SaveTheme;
use App\Mcp\Tools\SubmitBlock;
use App\Mcp\Tools\TranslatePage;
use App\Mcp\Tools\UploadMedia;
use App\Mcp\Tools\ValidatePage;
use App\Mcp\UnrecordedCall;
use App\Models\User;
use App\Narvi;
use App\Site;
use Illuminate\Log\Logger;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;
use Laravel\Mcp\Server\Contracts\Transport;
use Laravel\Mcp\Server\ServerContext;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Transport\HttpTransport;
use Laravel\Mcp\Server\Transport\StdioTransport;
use Laravel\Mcp\Transport\JsonRpcRequest;
use Laravel\Mcp\Transport\JsonRpcResponse;
use Monolog\Handler\StreamHandler;
use Monolog\Logger as Monolog;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Blocks\Installer;
use Narvi\Core\Blocks\Violation;
use Narvi\Core\Modules\Modules;
use RuntimeException;
use Throwable;

#[Name('Narvi')]
#[Version(Narvi::VERSION)]
#[Instructions(<<<'MARKDOWN'
    Narvi is a CMS. A page is a list of blocks, and you build it with JSON. HTML and CSS go only in a block of kind "markup", and code only in a block sent with submit_block, each where the site allows it.

    To build a page:
    1. list_blocks: see which blocks are installed.
    2. get_block: read the props schema and the examples of each block you will use, several in one call with "types". Do not guess props.
    3. Draft the blocks. A ready-made block that fits comes first. Each one is {"id", "type", "version", "props", "children"}, with an id unique in the whole page. A new block may leave out its id, version and children: it gets them, and "filled" in the answer says which. In a prop with "format": "inline" write **bold**, *italic* and [text](/path).
    4. validate_page: fix every violation and repeat until ok is true. Correct the "warnings" too: they are allowed, and usually a mistake.
    5. save_page: a new page is saved as a draft, which visitors cannot see. A draft is saved even when it is unfinished: "publishable" says whether it can be published, and "violations" what is left to fix.
    6. publish_page: only when the user wants the page public.

    For a design of its own, on a page written from nothing, go in this order:
    1. save_theme: colours, fonts, corners, spacing and texture, for the whole site.
    2. Compose with the blocks there are. For what no ready-made block shows, use core/box, core/stack, core/grid, core/styled-text and core/badge inside a core/section. A photo behind a text is the "backgroundImage" of a core/section or a core/box.
    3. When such a part repeats or deserves a name, define it as a composite block, which is a JSON tree of other blocks, and send its definition in "composites" of the same save_page call that uses it. No separate install. validate_page takes them too.
    4. For a drawing or a layout that neither shows, and only while "agents_send_markup" in get_site is true, write a block of kind "markup": HTML, SVG and CSS from closed lists, sent with "composites" or install_block. A <button> in it opens a window or acts on another block of the page. Visitors see nothing in its place until an administrator approves it in the admin panel, and each new content waits again: tell the user, and say what the page is without it. No tool approves a block or changes that setting. While it is false, do without, and tell the user what is missing.
    5. Tabs, a window that opens over the page, a gallery, a carousel, a map, a countdown and icons are blocks: see list_blocks. For other behaviour, and only while "agents_send_code" in get_site is true, send a block with code with submit_block. It runs for visitors only once an administrator approves it in the admin panel: give the user its "review_url". Give it a "fallback", a tree of other blocks that says the same, with {"$bind": "children"} where the blocks inside go, and build the page so that it works with that. While the setting is false, do without, and tell the user what is missing.

    To rebuild a page that exists, such as an HTML file or a mockup, the aim is that it looks the same, and the order turns round. Read its CSS. Save the page with "layout": "blank" and "theme" with the colours, the fonts and the paper of the source, and write one markup block for each section with the sizes, the colours, the breakpoints and the overlaps of the source, and every text, link and image as a prop. Take a core block only where it looks the same, code only for what is computed or drawn over time, and add no decoration that the source does not have. Then compare the two at 1440, 820 and 390 pixels, section by section, and correct until only a written list of small differences is left. When you cannot see pages, ask the user to compare them. When "agents_send_markup" is false, say first that without it the page cannot look the same.

    To link to a part of a page, give a core/box around it an "anchor", such as "prices", and link to "/services#prices". An email address or a phone number is a core/styled-text with an "href" such as "mailto:info@example.com".

    When list_media has no image that fits, add one with upload_media. When you find none, do not leave a hole: make the page work without, with a coloured core/box, large figures or names set in the font of the titles, and ask the user for the images that are missing.

    Every page shows the header and the footer of the site around its blocks. get_site reads them, with the name, the description, the language and the share image of the site, and save_site changes only what you send. Set them once, and never repeat them in the blocks of a page. Only a page saved with "layout": "blank" shows neither, such as a landing page with one goal. In a header with more than two links set "fold" of core/nav to "phone".

    Some pages, such as the articles of a blog, can also be inside a template: the same title, signature and sources around the content of each. "templates" of get_site has them, and "template" of get_page says which one a page is inside. Send only the content of such a page, without what the template shows. Change the template once, with "templates" of save_site, and every page inside it changes.

    A site can have pages in more languages: get_site gives the "language" of the site and the others in "languages". Each version is a page of its own, at its own path, usually under the tag of its language, such as "/en/about", and tied to the others. To translate a page call translate_page with dry_run: true, which lists its texts, write each in the other language yourself, and call it again with them: it copies the blocks and saves a draft. Narvi translates nothing. When the new page needs other blocks, save it with save_page and "translation_of" instead. The header and the footer of the site are around the pages of every language: write their texts, and those of a saved template, in each with "texts" of save_site, and their links lead to the pages in that language by themselves. A language can also have its own. The block core/language-switch in a header leads visitors to the same page in the other languages: never write those links by hand.

    A block at the top of a page belongs in a section. save_page puts a core/section around one that is not, and gives its id in "wrapped": read the page again before you change it.

    The colours, the fonts, the corners, the spacing and the texture of every page come from the theme of the site. When a design is asked for, set the theme before you design blocks: get_theme gives the current one and what each choice means, and save_theme changes it, on every page at once. No block of Narvi takes a colour or a font of its own, and in a markup block use the variables of the theme. A page that is rebuilt from a design is the exception: it is saved with "layout": "blank" and a "theme" of its own through save_page, never with save_theme, which would change every other page, and its markup blocks can write the colours of the source.

    Before you call a site finished: give every published page a description of its own, set a share_image with save_site, and on the pages that deserve one of their own, turn discourage_search off if the user wants the site found, and check that /sitemap.xml lists what it should. When you change the path of a published page, send keep_redirect: true, or its old links stop working.

    For an image, use the src of one from list_media in a prop with "format": "image". upload_media adds one that the user gave you or named, or one from any public page where you saw it: never guess an address. Tell the user where each one came from, and who made it when the source says so: the rights are theirs to settle. When its "alt" is null, look at the picture at its "url", write what it shows with describe_media, and use the same words in the "alt" of the block. When you cannot see it, ask the user what it shows: never make it up.

    Write only what the user told you or what you read on the site. Never make up an author, a qualification, a review, a first-hand experience, a price, a number, a date, a source or a quotation: when a fact is missing, ask. Before you write a page, ask the user for what only they know: real cases, numbers, pictures, mistakes they made and what they learned.

    To change a page, read it with get_page, edit its blocks, keep their ids, and send the whole list back to save_page with the id and the revision of the page. A change to a published page is public at once. With "propose": true it is not: it waits next to the page, and a person compares the two and accepts or refuses it in the admin panel. Do so when the user wants to see a change first.

    When person_publishes in get_site is true, a person publishes on this site: a call that would change what visitors see is refused with the rule "person". Save drafts, propose changes of public pages, and tell the user what is left for them to do in the admin panel.

    People and other agents work on the same site. get_page, list_pages, get_site, get_theme and get_dashboard give a revision, which goes up with each change, and every write to a page or to the site carries the one it is based on. The rule "conflict" means that someone changed it since you read it, and nothing was written: read it again, apply your change to what you read, and send the new revision. Never send only a newer number: that would remove the other change.

    A list that grows with the site comes one page at a time: list_pages, list_media and the lists of revisions give "next_page", and while it is not null there is more. Use "search" in list_pages and list_media, and "view" in list_media, instead of reading everything.

    To undo a change, find it with list_page_revisions or list_site_revisions, and pass the revision of that entry to restore_page_revision or restore_site_revision.

    delete_page moves a page to the trash for 30 days: list_deleted_pages shows it and restore_deleted_page brings it back. purge_deleted_page removes it for good, so call it only when the user asks.

    install_block adds or replaces one composite or markup block without a page, such as one for the header or the footer. A block with code goes through submit_block. remove_block removes either again.

    get_updates says whether a newer release of Narvi is available. You cannot install one: tell the user, who does it in the admin panel, under Updates.

    list_modules says which optional functions come with the site and which are on. When the user asks for something that a module does and it is off, say so: an administrator turns it on in the admin panel, under Marketplace. You cannot.

    The dashboard of the admin panel is configuration too: get_dashboard gives its sections and the closed list of components that can be on it, and save_dashboard changes where they are, for everybody who uses the panel. Visitors never see it, so change it only when the user asks. You cannot add a component of your own.

    A refused call changes nothing and returns {"ok": false, "violations": [...]}: fix what each violation names and call again. Every tool that writes accepts dry_run: true, which checks everything and writes nothing.

    The rule "forbidden" means that the access token does not allow the tool: do not try again, tell the user which scope is missing.
    MARKDOWN)]
class NarviServer extends Server
{
    /** All the tools in one answer, those of every module included: with the 15 of the package, a client that does not ask for the next page misses some. */
    public int $defaultPaginationLength = 100;

    public int $maxPaginationLength = 100;

    protected array $tools = [
        ListBlocks::class,
        GetBlock::class,
        InstallBlock::class,
        SubmitBlock::class,
        RemoveBlock::class,
        ListMedia::class,
        DescribeMedia::class,
        UploadMedia::class,
        ValidatePage::class,
        ListPages::class,
        GetPage::class,
        SavePage::class,
        TranslatePage::class,
        PublishPage::class,
        DeletePage::class,
        ListDeletedPages::class,
        RestoreDeletedPage::class,
        PurgeDeletedPage::class,
        ListPageRevisions::class,
        RestorePageRevision::class,
        GetSite::class,
        SaveSite::class,
        GetTheme::class,
        SaveTheme::class,
        ListSiteRevisions::class,
        RestoreSiteRevision::class,
        ListRedirects::class,
        AddRedirect::class,
        AddRedirects::class,
        DeleteRedirect::class,
        GetUpdates::class,
        ListModules::class,
        GetDashboard::class,
        SaveDashboard::class,
    ];

    private string $rawMessage = '';

    private string $received = '';

    public function __construct(Transport $transport)
    {
        parent::__construct($transport);

        $modules = app(Modules::class);
        // Last, so that a tool of a module cannot take the name of one above. The checks below apply to all alike.
        $this->tools = [
            ...$this->tools,
            ...$modules->integrations === [] ? [] : [ListIntegrations::class, ProposeIntegration::class],
            ...array_merge([], ...array_values($modules->tools)),
        ];
    }

    /**
     * Every tool a client sees, those of the modules included, with what callOverHttp() asks for it.
     *
     * @return list<array{name: string, module: string|null, description: string, scope: string, writes: bool, dryRun: bool, installs: bool}>
     */
    public static function catalogue(): array
    {
        $modules = app(Modules::class)->tools;

        // Never started, so it reads and writes nothing.
        return array_values((new self(new StdioTransport))->createContext()->tools()->map(function (Tool $tool) use ($modules): array {
            $arguments = (array) ($tool->toArray()['inputSchema']['properties'] ?? []);

            return [
                'name' => $tool->name(),
                'module' => array_find_key($modules, fn (array $tools): bool => in_array($tool::class, $tools, true)),
                'description' => $tool->description(),
                'scope' => self::scope($tool),
                'writes' => self::writes($tool),
                'dryRun' => isset($arguments['dry_run']),
                'installs' => self::takesComposites($tool),
            ];
        })->all());
    }

    public static function writes(Tool $tool): bool
    {
        return ($tool->annotations()['readOnlyHint'] ?? false) !== true;
    }

    private static function scope(Tool $tool): string
    {
        return match (true) {
            $tool instanceof Administration => 'admin',
            self::writes($tool) => 'write',
            default => 'read',
        };
    }

    /** With "composites" the call also installs blocks, which needs the scope "admin". */
    private static function takesComposites(Tool $tool): bool
    {
        return $tool instanceof SavePage || $tool instanceof ValidatePage;
    }

    /**
     * The stdio transport of the package passes on whatever it could read, which for a long message is a part
     * of it. A message ends with a newline.
     */
    public function start(): void
    {
        parent::start();

        if ($this->transport instanceof StdioTransport) {
            $this->transport->onReceive(function (string $part): void {
                $this->received .= $part;

                if (str_ends_with($part, "\n")) {
                    $message = $this->received;
                    $this->received = '';
                    // Each message is a request of its own: what the code keeps with one, such as the connected services, is old in the next.
                    app()->instance('request', request()->duplicate(attributes: []));
                    $this->handle($message);
                    // Those of the framework wait for the end of this process, and a client often kills it.
                    app(DeferredCallbackCollection::class)->invoke();
                }
            });
        }
    }

    public function handle(string $rawMessage): void
    {
        $this->rawMessage = $rawMessage;

        // This process outlives a request: read the blocks again, or one added since the start is unknown.
        app()->forgetInstance(BlockRegistry::class);

        parent::handle($rawMessage);
    }

    /**
     * The package decodes objects as arrays, which turns the empty props {} into []. The checks need
     * blocks as they were sent.
     */
    protected function runMethodHandle(JsonRpcRequest $request, ServerContext $context): iterable|JsonRpcResponse
    {
        $arguments = json_decode($this->rawMessage)->params->arguments ?? null;

        foreach (['blocks', 'block', 'fixtures', 'composites', 'header', 'footer', 'languages', 'templates', 'texts', 'settings'] as $name) {
            if (isset($arguments->{$name})) {
                $request->params['arguments'][$name] = $arguments->{$name};
            }
        }

        if ($this->transport instanceof HttpTransport && $request->method === 'tools/call') {
            return $this->callOverHttp($request, $context);
        }

        return parent::runMethodHandle($request, $context);
    }

    /**
     * Over stdio whoever starts the server already has a shell on the site. Over HTTP the token decides, for every
     * tool at once: what is not marked read-only is a write.
     *
     * @return iterable<JsonRpcResponse>|JsonRpcResponse
     */
    private function callOverHttp(JsonRpcRequest $request, ServerContext $context): iterable|JsonRpcResponse
    {
        $tool = $context->tools()->first(fn (Tool $tool): bool => $tool->name() === $request->get('name'));

        if ($tool === null) {
            return parent::runMethodHandle($request, $context);
        }

        $write = self::writes($tool);
        $refusal = $this->refusal($tool, $request);

        if ($refusal === null && $write && ! self::isDryRun($request)) {
            if ($tool instanceof UploadMedia && is_string($url = $request->get('arguments')['url'] ?? null)) {
                // Before the transaction, which would stay open while the other site answers. The tool finds the answer with the request.
                UploadMedia::fetch($url);
            }

            return $this->callRecorded($tool, $request, $context);
        }

        $response = $refusal === null ? parent::runMethodHandle($request, $context) : $this->refuse($request, $refusal);

        if ($write) {
            try {
                $this->audit($tool, $request, $response);
            } catch (Throwable $exception) {
                // Nothing was written, so nothing goes unrecorded.
                NarviTool::reportLost($exception);
            }
        }

        return $response;
    }

    /**
     * A write that leaves no line in the audit log does not happen.
     *
     * The files of a block are not part of the transaction, so the Installer keeps what they replace until it is committed, and
     * puts it back when the log or the commit fails, such as on a disk that fills up after canAudit().
     *
     * @return iterable<JsonRpcResponse>|JsonRpcResponse
     */
    private function callRecorded(Tool $tool, JsonRpcRequest $request, ServerContext $context): iterable|JsonRpcResponse
    {
        if (! $this->canAudit()) {
            return $this->refuseUnrecorded($request, new RuntimeException('The audit log of the MCP server cannot be opened, or its disk is full.'));
        }

        try {
            return app(Installer::class)->together(function () use ($tool, $request, $context): iterable|JsonRpcResponse {
                DB::beginTransaction();

                try {
                    $response = parent::runMethodHandle($request, $context);

                    try {
                        $this->audit($tool, $request, $response);
                    } catch (Throwable $exception) {
                        throw new UnrecordedCall('The audit log could not be written.', previous: $exception);
                    }

                    DB::commit();
                } catch (Throwable $exception) {
                    DB::rollBack();

                    throw $exception;
                }

                return $response;
            });
        } catch (UnrecordedCall $exception) {
            // Only this one: when a file could not be put back, "nothing was changed" would not be true.
            return $this->refuseUnrecorded($request, $exception->getPrevious() ?? $exception);
        }
    }

    /**
     * Opens the file as Monolog will. What is not a file is only known to fail when it does.
     */
    private function canAudit(): bool
    {
        $channel = Log::channel('mcp');
        $logger = $channel instanceof Logger ? $channel->getLogger() : null;

        foreach ($logger instanceof Monolog ? $logger->getHandlers() : [] as $handler) {
            $file = $handler instanceof StreamHandler ? $handler->getUrl() : null;

            if ($file === null || str_contains($file, '://')) {
                continue;
            }

            $stream = rescue(function () use ($file) {
                File::ensureDirectoryExists(dirname($file));

                return fopen($file, 'a');
            }, false, report: false);

            if ($stream === false) {
                return false;
            }

            fclose($stream);

            // A file opens on a full disk too, and the line would only fail once the block has changed.
            if (Checks::diskIsFull(dirname($file))) {
                return false;
            }
        }

        return true;
    }

    private function refuseUnrecorded(JsonRpcRequest $request, Throwable $exception): JsonRpcResponse
    {
        NarviTool::reportLost($exception);

        return $this->refuse($request, self::violation('internal', 'The audit log cannot be written, so nothing was changed. The usual causes are a storage/logs directory that PHP cannot write and a full disk: "php artisan narvi:doctor" says more.'));
    }

    private static function isDryRun(JsonRpcRequest $request): bool
    {
        return ($request->get('arguments')['dry_run'] ?? false) === true;
    }

    /**
     * @param  array{ok: false, violations: list<Violation>}  $refusal
     */
    private function refuse(JsonRpcRequest $request, array $refusal): JsonRpcResponse
    {
        return JsonRpcResponse::result($request->id, [
            'content' => [['type' => 'text', 'text' => json_encode($refusal, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)]],
            'isError' => true,
            'structuredContent' => $refusal,
        ]);
    }

    /**
     * @return array{ok: false, violations: list<Violation>}
     */
    private static function violation(string $rule, string $message): array
    {
        return ['ok' => false, 'violations' => [new Violation('server', '', $rule, $message)]];
    }

    /**
     * @return array{ok: false, violations: list<Violation>}|null null when the token allows the tool
     */
    private function refusal(Tool $tool, JsonRpcRequest $request): ?array
    {
        $user = request()->user();
        $scope = self::scope($tool);
        $installs = self::takesComposites($tool) && ($request->get('arguments')['composites'] ?? []) !== [];

        if ($installs && ! ($user instanceof User && $user->tokenCan('admin') && $user->can('administer'))) {
            return self::violation('forbidden', "Sending \"composites\" installs blocks and needs a token of an administrator, with the scope \"admin\". Without them this tool needs \"$scope\".");
        }

        $message = match (true) {
            ! $user instanceof User || ! $user->tokenCan($scope) => "This tool needs a token with the scope \"$scope\".",
            $scope === 'admin' && $user->cannot('administer') => 'This tool needs a token of an administrator.',
            default => null,
        };

        return $message === null ? null : self::violation('forbidden', $message);
    }

    /**
     * Who called a tool that writes, and on what. Never the content: what a client sends may hold anything.
     */
    private function audit(Tool $tool, JsonRpcRequest $request, mixed $response): void
    {
        $token = request()->user()?->currentAccessToken();
        $arguments = $request->get('arguments');
        $result = $response instanceof JsonRpcResponse ? $response->content['result']['structuredContent'] ?? [] : [];

        $target = [
            'id' => $result['page']['id'] ?? $result['media']['id'] ?? $arguments['id'] ?? null,
            'path' => $result['page']['path'] ?? $arguments['path'] ?? null,
            'type' => $arguments['type'] ?? $arguments['block']->type ?? null,
            'integration' => $arguments['integration'] ?? null,
            // Only the names that exist: a refused call can hold any other.
            'settings' => match (true) {
                $tool instanceof SaveSite => implode(',', array_intersect([...array_keys(Site::rules()), ...Site::BLOCKS, 'languages', 'templates', 'texts'], array_keys((array) $arguments))),
                $tool instanceof SaveTheme => 'theme',
                $tool instanceof SaveDashboard => 'dashboard',
                default => null,
            },
        ];

        $composites = array_slice(is_array($arguments['composites'] ?? null) ? $arguments['composites'] : [], 0, 10);
        $types = array_values(array_filter(array_map(fn (mixed $composite): mixed => $composite->block->type ?? null, $composites), is_string(...)));

        Log::channel('mcp')->info('Tool called over HTTP.', [
            'user_id' => $token?->tokenable_id,
            'token_id' => $token?->id,
            'token_name' => $token?->name,
            'tool' => $tool->name(),
            'dry_run' => self::isDryRun($request),
            'ok' => $response instanceof JsonRpcResponse && ($response->content['result']['isError'] ?? true) === false,
            // A refused call can hold any value here, of any length.
            'target' => [
                ...array_map(
                    fn (int|string $value): int|string => is_int($value) ? $value : Str::limit($value, 255),
                    array_filter($target, fn (mixed $value): bool => is_int($value) || (is_string($value) && $value !== '')),
                ),
                ...($types === [] ? [] : ['composites' => array_map(fn (string $type): string => Str::limit($type, 100), $types)]),
            ],
        ]);
    }
}
