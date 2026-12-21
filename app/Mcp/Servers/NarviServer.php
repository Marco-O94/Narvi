<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools\DeletePage;
use App\Mcp\Tools\GetBlock;
use App\Mcp\Tools\GetPage;
use App\Mcp\Tools\ListBlocks;
use App\Mcp\Tools\ListPages;
use App\Mcp\Tools\PublishPage;
use App\Mcp\Tools\SavePage;
use App\Mcp\Tools\ValidatePage;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;
use Laravel\Mcp\Server\ServerContext;
use Laravel\Mcp\Server\Transport\StdioTransport;
use Laravel\Mcp\Transport\JsonRpcRequest;
use Laravel\Mcp\Transport\JsonRpcResponse;
use Narvi\Core\Blocks\BlockRegistry;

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

    To change a page, read it with get_page, edit its blocks, keep their ids, and send the whole list back to save_page with the id of the page. A change to a published page is public at once.

    A refused call changes nothing and returns {"ok": false, "violations": [...]}: fix what each violation names and call again. save_page, publish_page and delete_page accept dry_run: true, which checks everything and writes nothing.
    MARKDOWN)]
class NarviServer extends Server
{
    protected array $tools = [
        ListBlocks::class,
        GetBlock::class,
        ValidatePage::class,
        ListPages::class,
        GetPage::class,
        SavePage::class,
        PublishPage::class,
        DeletePage::class,
    ];

    private string $rawMessage = '';

    private string $received = '';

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
     * The package decodes objects as arrays, which turns the empty props {} into []. PageValidator needs the
     * blocks as they were sent.
     */
    protected function runMethodHandle(JsonRpcRequest $request, ServerContext $context): iterable|JsonRpcResponse
    {
        $blocks = json_decode($this->rawMessage)->params->arguments->blocks ?? null;

        if ($blocks !== null) {
            $request->params['arguments']['blocks'] = $blocks;
        }

        return parent::runMethodHandle($request, $context);
    }
}
