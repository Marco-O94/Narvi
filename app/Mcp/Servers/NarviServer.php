<?php

namespace App\Mcp\Servers;

use App\Mcp\Administration;
use App\Mcp\Tools\DeletePage;
use App\Mcp\Tools\GetBlock;
use App\Mcp\Tools\GetPage;
use App\Mcp\Tools\GetSite;
use App\Mcp\Tools\InstallBlock;
use App\Mcp\Tools\ListBlocks;
use App\Mcp\Tools\ListMedia;
use App\Mcp\Tools\ListPages;
use App\Mcp\Tools\PublishPage;
use App\Mcp\Tools\RemoveBlock;
use App\Mcp\Tools\SavePage;
use App\Mcp\Tools\SaveSite;
use App\Mcp\Tools\ValidatePage;
use App\Models\User;
use App\Site;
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
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Blocks\Violation;
use Narvi\Core\Modules\Modules;
use Throwable;

#[Name('Narvi')]
#[Version('0.1.0')]
#[Instructions(<<<'MARKDOWN'
    Narvi is a CMS. A page is a list of blocks, and you build it with JSON only: never HTML, CSS or code.

    To build a page:
    1. list_blocks: see which blocks are installed.
    2. get_block: read the props schema and the examples of each block you will use. Do not guess props.
    3. Draft the blocks. Each one is {"id", "type", "version", "props", "children"}, all required, with an id unique in the whole page.
    4. validate_page: fix every violation and repeat until ok is true.
    5. save_page: a new page is saved as a draft, which visitors cannot see.
    6. publish_page: only when the user wants the page public.

    Every page shows the header and the footer of the site around its blocks. get_site reads them, with the name, the description and the language of the site, and save_site changes only what you send. Set them once, and never repeat them in the blocks of a page.

    For an image, use the src of one from list_media in a prop with "format": "image". You cannot upload one: ask the user to do it in the admin panel, under Media.

    To change a page, read it with get_page, edit its blocks, keep their ids, and send the whole list back to save_page with the id of the page. A change to a published page is public at once.

    When the same group of blocks is needed again and again, install_block adds it as one composite block: a JSON tree of blocks that are already installed. It cannot add new markup or behaviour. remove_block removes it again.

    A refused call changes nothing and returns {"ok": false, "violations": [...]}: fix what each violation names and call again. install_block, remove_block, save_page, publish_page, delete_page and save_site accept dry_run: true, which checks everything and writes nothing.

    The rule "forbidden" means that the access token does not allow the tool: do not try again, tell the user which scope is missing.
    MARKDOWN)]
class NarviServer extends Server
{
    protected array $tools = [
        ListBlocks::class,
        GetBlock::class,
        InstallBlock::class,
        RemoveBlock::class,
        ListMedia::class,
        ValidatePage::class,
        ListPages::class,
        GetPage::class,
        SavePage::class,
        PublishPage::class,
        DeletePage::class,
        GetSite::class,
        SaveSite::class,
    ];

    private string $rawMessage = '';

    private string $received = '';

    public function __construct(Transport $transport)
    {
        parent::__construct($transport);

        // Last, so that a tool of a module cannot take the name of one above. The checks below apply to all alike.
        $this->tools = [...$this->tools, ...array_merge([], ...array_values(app(Modules::class)->tools))];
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
                    $this->handle($message);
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

        foreach (['blocks', 'block', 'fixtures', 'header', 'footer'] as $name) {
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

        $write = ($tool->annotations()['readOnlyHint'] ?? false) !== true;
        $refusal = $this->refusal($tool, $write);
        $response = $refusal === null ? parent::runMethodHandle($request, $context) : JsonRpcResponse::result($request->id, [
            'content' => [['type' => 'text', 'text' => json_encode($refusal, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)]],
            'isError' => true,
            'structuredContent' => $refusal,
        ]);

        if ($write) {
            try {
                $this->audit($tool, $request, $response);
            } catch (Throwable $exception) {
                // The tool has done its work: an error here would make the client send the write again. The log of the
                // application is often as unwritable as this one, and then the log of PHP is what is left.
                rescue(fn () => report($exception), fn () => error_log($exception->getMessage()), report: false);
            }
        }

        return $response;
    }

    /**
     * @return array{ok: false, violations: list<Violation>}|null null when the token allows the tool
     */
    private function refusal(Tool $tool, bool $write): ?array
    {
        $user = request()->user();
        $scope = match (true) {
            $tool instanceof Administration => 'admin',
            $write => 'write',
            default => 'read',
        };

        $message = match (true) {
            ! $user instanceof User || ! $user->tokenCan($scope) => "This tool needs a token with the scope \"$scope\".",
            $scope === 'admin' && $user->cannot('administer') => 'This tool needs a token of an administrator.',
            default => null,
        };

        return $message === null ? null : ['ok' => false, 'violations' => [new Violation('server', '', 'forbidden', $message)]];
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
            'id' => $result['page']['id'] ?? $arguments['id'] ?? null,
            'path' => $result['page']['path'] ?? $arguments['path'] ?? null,
            'type' => $arguments['type'] ?? $arguments['block']->type ?? null,
            // Only the names that exist: a refused call can hold any other.
            'settings' => $tool instanceof SaveSite
                ? implode(',', array_intersect([...array_keys(Site::rules()), ...Site::BLOCKS], array_keys((array) $arguments)))
                : null,
        ];

        Log::channel('mcp')->info('Tool called over HTTP.', [
            'user_id' => $token?->tokenable_id,
            'token_id' => $token?->id,
            'token_name' => $token?->name,
            'tool' => $tool->name(),
            'dry_run' => ($arguments['dry_run'] ?? false) === true,
            'ok' => $response instanceof JsonRpcResponse && ($response->content['result']['isError'] ?? true) === false,
            // A refused call can hold any value here, of any length.
            'target' => array_map(
                fn (int|string $value): int|string => is_int($value) ? $value : Str::limit($value, 255),
                array_filter($target, fn (mixed $value): bool => is_int($value) || (is_string($value) && $value !== '')),
            ),
        ]);
    }
}
