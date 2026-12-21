<?php

namespace App\Mcp\Servers;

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

    Every page shows the header and the footer of the site around its blocks. get_site reads them, with the name, the description and the language of the site, and save_site changes only what you send. Set them once, and never repeat them in the blocks of a page.

    For an image, use the src of one from list_media in a prop with "format": "image". You cannot upload one: ask the user to do it in the admin panel, under Media.

    To change a page, read it with get_page, edit its blocks, keep their ids, and send the whole list back to save_page with the id of the page. A change to a published page is public at once.

    When the same group of blocks is needed again and again, install_block adds it as one composite block: a JSON tree of blocks that are already installed. It cannot add new markup or behaviour. remove_block removes it again.

    A refused call changes nothing and returns {"ok": false, "violations": [...]}: fix what each violation names and call again. install_block, remove_block, save_page, publish_page, delete_page and save_site accept dry_run: true, which checks everything and writes nothing.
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

        return parent::runMethodHandle($request, $context);
    }
}
