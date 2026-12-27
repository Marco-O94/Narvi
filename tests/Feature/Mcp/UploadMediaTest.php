<?php

namespace Tests\Feature\Mcp;

use App\Http\Requests\Admin\MediaUploadRequest;
use App\Http\Requests\Settings\TokenRequest;
use App\Mcp\Servers\NarviServer;
use App\Mcp\Tools\ListMedia;
use App\Mcp\Tools\UploadMedia;
use App\Models\Media;
use App\Models\User;
use App\PublicFetch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Mcp\Server\Transport\StdioTransport;
use Monolog\Handler\ProcessHandler;
use Monolog\Handler\TestHandler;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UploadMediaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    public function test_an_image_sent_as_base64_is_in_the_library_as_one_of_the_panel(): void
    {
        $user = User::factory()->create();
        $answer = $this->send($user, 'write', ['data' => base64_encode(self::image()), 'filename' => 'chair.html', 'alt' => ' An oak chair '])
            ->assertJsonPath('result.structuredContent.ok', true)->json('result.structuredContent');

        $media = Media::sole();
        $this->assertSame(['chair.html', 'image/png', 'An oak chair', $user->id], [$media->name, $media->mime_type, $media->alt, $media->uploaded_by]);
        $this->assertMatchesRegularExpression('~^media/[A-Za-z0-9]{40}\.png$~D', $media->path);
        $this->assertSame(self::image(), Storage::disk('public')->get($media->path));
        // The copies are made once the answer is sent, as after an upload in the panel.
        $this->assertNotNull($media->share);
        Storage::disk('public')->assertExists($media->share['path']);

        $handler = Log::channel('mcp')->getLogger()->getHandlers()[0];
        $this->assertInstanceOf(TestHandler::class, $handler);
        $this->assertSame(['id' => $media->id], $handler->getRecords()[0]->context['target']);

        $this->assertSame($media->src(), $answer['media']['src']);
        NarviServer::tool(ListMedia::class)->assertStructuredContentPath('media.0', [...$answer['media'], 'url' => $media->shareUrl()]);
    }

    public function test_an_image_is_read_from_an_address_before_the_transaction_of_the_write(): void
    {
        $level = DB::transactionLevel();
        $this->app->instance(PublicFetch::class, new PublicFetch(function () use ($level): array {
            $this->assertSame($level, DB::transactionLevel());

            return ['93.184.216.34'];
        }));
        Http::fake(['https://example.com/*' => Http::response(self::image())]);

        $this->send(User::factory()->create(), 'write', ['url' => 'https://example.com/pictures/oak%20chair.png?w=900'])->assertJsonPath('result.structuredContent.ok', true);

        $this->assertSame('oak chair.png', Media::sole()->name);
        Http::assertSentCount(1);
    }

    public function test_a_dry_run_stores_nothing(): void
    {
        NarviServer::tool(UploadMedia::class, ['data' => base64_encode(self::image()), 'filename' => 'chair.png', 'dry_run' => true])->assertOk()
            ->assertStructuredContentPaths(['ok' => true, 'dry_run' => true, 'media.id' => null, 'media.src' => null, 'media.url' => null, 'media.width' => 3, 'media.mime_type' => 'image/png']);

        $this->assertNothingStored();
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    #[DataProvider('refused')]
    public function test_what_the_library_does_not_take_is_refused(array $arguments, string $path, string $says): void
    {
        $this->app->instance(PublicFetch::class, new PublicFetch(fn (string $host): array => [$host === 'inside.example.com' ? '10.0.0.5' : '93.184.216.34']));
        Http::fake(['https://example.com/large.png' => Http::response(str_repeat('a', MediaUploadRequest::MAX_KILOBYTES * 1024 + 1)), 'https://example.com/page' => Http::response('<p>Hello</p>'), '*' => Http::response('', 404)]);

        foreach ([[], ['dry_run' => true]] as $dryRun) {
            request()->attributes->remove(UploadMedia::class);
            NarviServer::tool(UploadMedia::class, [...$arguments, ...$dryRun])->assertHasErrors([$says])->assertStructuredContentPaths([
                'violations.0.file' => 'arguments', 'violations.0.path' => $path, 'violations.0.rule' => 'argument', 'violations.0.found' => null,
            ]);
        }

        $this->assertNothingStored();
    }

    /**
     * @return array<string, array{array<string, mixed>, string, string}>
     */
    public static function refused(): array
    {
        $image = base64_encode(self::image());

        return [
            'neither' => [[], '/data', 'Send one of the two'],
            'both' => [['data' => $image, 'url' => 'https://example.com/a.png'], '/data', 'Send one of the two'],
            'no filename' => [['data' => $image], '/filename', 'Send the name of the file'],
            'a filename that is only a directory' => [['data' => $image, 'filename' => 'photos/'], '/filename', 'Send the name of the file'],
            'not base64' => [['data' => "data:image/png;base64,$image", 'filename' => 'a.png'], '/data', 'not base64'],
            'text with the name of an image' => [['data' => base64_encode('Hello'), 'filename' => 'a.png'], '/data', 'must be a JPEG'],
            'markup in an image' => [['data' => base64_encode(self::image().'<script>'), 'filename' => 'a.png'], '/data', 'HTML or code'],
            'too large' => [['data' => base64_encode(str_pad(self::image(), MediaUploadRequest::MAX_KILOBYTES * 1024 + 1, "\0")), 'filename' => 'a.png'], '/data', '10 MB at most'],
            'too large to be decoded' => [['data' => str_repeat('!', MediaUploadRequest::MAX_KILOBYTES * 1024 * 3 / 2), 'filename' => 'a.png'], '/data', '10 MB at most'],
            'too large at an address' => [['url' => 'https://example.com/large.png'], '/url', 'It is larger than what is read. An image can be 10 MB at most.'],
            'a page at an address' => [['url' => 'https://example.com/page'], '/url', 'must be a JPEG'],
            'an address that does not answer' => [['url' => 'https://example.com/gone.png'], '/url', 'error 404'],
            'an address inside the network' => [['url' => 'https://inside.example.com/a.png'], '/url', 'not on the public internet'],
            'an address without https' => [['url' => 'http://example.com/a.png'], '/url', 'begins with https://'],
        ];
    }

    public function test_the_scope_read_does_not_upload(): void
    {
        Http::fake();
        $this->send(User::factory()->create(), 'read', ['url' => 'https://example.com/a.png'])->assertJsonPath('result.structuredContent.violations.0.rule', 'forbidden');

        Http::assertNothingSent();
        $this->assertNothingStored();
    }

    public function test_an_upload_that_the_audit_log_cannot_hold_leaves_no_file(): void
    {
        config(['logging.channels.mcp' => ['driver' => 'monolog', 'handler' => ProcessHandler::class, 'handler_with' => ['command' => 'echo full >&2']]]);
        Log::forgetChannel('mcp');

        $this->send(User::factory()->create(), 'write', ['data' => base64_encode(self::image()), 'filename' => 'chair.png'])
            ->assertJsonPath('result.structuredContent.violations.0.rule', 'internal');

        $this->assertNothingStored();
    }

    public function test_the_local_server_makes_the_copies_after_its_answer(): void
    {
        $transport = new class extends StdioTransport
        {
            public ?Media $answered = null;

            public function send(string $message): void
            {
                $this->answered = Media::query()->first();
            }

            public function receive(string $message): void
            {
                ($this->handler)($message);
            }
        };
        (new NarviServer($transport))->start();
        $transport->receive(json_encode(self::message(['data' => base64_encode(self::image()), 'filename' => 'chair.png']))."\n");

        $this->assertNotNull($transport->answered);
        $this->assertNull($transport->answered->share);
        $this->assertNotNull(Media::sole()->share);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function send(User $user, string $scope, array $arguments): TestResponse
    {
        return $this->postJson('/mcp', self::message($arguments), ['Authorization' => 'Bearer '.$user->createToken('Agent', TokenRequest::SCOPES[$scope])->plainTextToken])->assertOk();
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private static function message(array $arguments): array
    {
        return ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'upload_media', 'arguments' => (object) $arguments]];
    }

    private function assertNothingStored(): void
    {
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertDatabaseEmpty('media');
    }

    private static function image(): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2).'/fixtures/images/small.png');
    }
}
