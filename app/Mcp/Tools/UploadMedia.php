<?php

namespace App\Mcp\Tools;

use App\FetchRefused;
use App\Http\Requests\Admin\MediaUploadRequest;
use App\MediaUpload;
use App\Models\Media;
use App\PublicFetch;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Narvi\Core\Blocks\Violation;
use RuntimeException;

#[Name('upload_media')]
#[Description('Add an image to the library: the answer is the same entry that list_media gives, so use its "src" at once in a prop with "format": "image". Send exactly one of the two: "data", the file as base64 with its "filename", or "url", an https address that the server reads. A JPEG, PNG, WebP, GIF or AVIF of 10 MB at most, and 8192 pixels at most on each side: the type is read from the content, and SVG is refused. Upload a picture that the user gave you or named, or one from any public page where you saw it: never guess an address. Tell the user where it came from, and who made it when the source says so: the rights are theirs to settle. Search with list_media first, because the same image sent twice is there twice. The file is public at its address at once, with its metadata, such as the place where a photo was taken.')]
#[IsReadOnly(false)]
#[IsDestructive(false)]
#[IsIdempotent(false)]
#[IsOpenWorld]
class UploadMedia extends NarviTool
{
    public function description(): string
    {
        return parent::description().sprintf(' On this server "data" takes an image of %s MB at most, and the web server in front of it may accept less: send a larger one with "url".', floor(self::maxDataBytes() / 1024 ** 2 * 10) / 10);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'data' => $schema->string()->min(1)
                ->description('The bytes of the image as base64, without "data:image/png;base64," before them. Not with "url".'),
            'filename' => $schema->string()->min(1)->max(255)
                ->description('The name of the file, such as "workshop.jpg". Required with "data", and only there. People find the image by it, and it says nothing about the type.'),
            'url' => $schema->string()->min(1)->max(2000)
                ->description('The address of the image itself and not of a page that shows it. It begins with https:// and is on the public internet. Not with "data".'),
            'alt' => $schema->string()->min(1)->max(Media::MAX_ALT)
                ->description('The default alternative text: one or two sentences in the language of the site on what the picture shows, without "image of". Only when you have seen the picture or the user told you what it shows. Otherwise leave it out: describe_media adds it later.'),
            'dry_run' => $this->dryRunSchema($schema),
        ];
    }

    protected function changesPublicSite(Request $request): bool
    {
        // No page shows it yet.
        return false;
    }

    public function run(Request $request, MediaUpload $upload): ResponseFactory
    {
        $this->trim($request, ['filename', 'alt']);

        $noName = 'Send the name of the file with "data", such as "workshop.jpg".';
        $either = 'Send one of the two: "data" with a "filename", or "url".';
        $violations = $this->check($request, [
            'data' => ['bail', 'required_without:url', 'missing_with:url', 'string'],
            'filename' => ['bail', 'required_with:data', 'missing_with:url', 'string', 'max:255', 'not_regex:~[/\\\\]$~D', self::NO_NUL],
            'url' => ['string', 'max:2000'],
            'alt' => ['string', 'max:'.Media::MAX_ALT, self::NO_NUL],
            'dry_run' => ['boolean:strict'],
        ], [
            'data.required_without' => $either,
            'data.missing_with' => $either,
            'filename.required_with' => $noName,
            // Only what follows the last slash is the name.
            'filename.not_regex' => $noName,
            'filename.missing_with' => 'Send "filename" only with "data".',
        ]);

        if ($violations !== []) {
            return $this->refuse($violations);
        }

        $url = $request->get('url');
        $argument = $url === null ? 'data' : 'url';

        $rules = new MediaUploadRequest;

        // Before it is decoded. Base64 is a third longer than the file, and its line breaks take less than 5%.
        if ($url === null && strlen($request->get('data')) > MediaUploadRequest::MAX_KILOBYTES * 1024 * 4 / 3 * 1.05) {
            return $this->refuseImage($argument, $rules->messages()['file.max']);
        }

        $bytes = $url === null ? base64_decode($request->get('data'), true) : self::fetch($url);

        if ($bytes instanceof FetchRefused) {
            return $this->refuseImage($argument, "The address was not read. {$bytes->getMessage()}".($bytes->getCode() === FetchRefused::TOO_LARGE ? ' An image can be 10 MB at most.' : ''));
        }

        if ($bytes === false) {
            return $this->refuseImage($argument, 'This is not base64. Send only the bytes of the file as base64, without "data:image/png;base64," before them.');
        }

        // PHP deletes it when this method ends.
        $temporary = tmpfile();
        $path = $temporary === false ? '' : stream_get_meta_data($temporary)['uri'] ?? '';

        if ($path === '' || file_put_contents($path, $bytes) !== strlen($bytes)) {
            throw new RuntimeException('The temporary directory of PHP cannot be written, or its disk is full.');
        }

        $file = new UploadedFile($path, $request->get('filename') ?? self::nameIn($url), test: true);
        $errors = Validator::make(['file' => $file], $rules->rules(), $rules->messages())->errors();

        if ($errors->isNotEmpty()) {
            return $this->refuseImage($argument, $errors->first());
        }

        $dryRun = $request->get('dry_run', false);

        try {
            $media = $upload->store($file, request()->user()?->id, $request->get('alt'), $dryRun);
        } catch (ValidationException $exception) {
            return $this->refuse([new Violation('server', '', 'internal', $exception->getMessage())]);
        }

        return Response::structured([
            'ok' => true,
            'dry_run' => $dryRun,
            // Nothing is at the address of an image that is not stored.
            'media' => [...self::mediaEntry($media), ...$dryRun ? ['src' => null, 'url' => null] : []],
        ]);
    }

    /**
     * What the address answers, or why it was not read. It is read once for each call: over HTTP the server asks before the transaction.
     */
    public static function fetch(string $url): string|FetchRefused
    {
        $kept = request()->attributes;

        if (! $kept->has(self::class)) {
            try {
                $kept->set(self::class, app(PublicFetch::class)->read($url, MediaUploadRequest::MAX_KILOBYTES * 1024));
            } catch (FetchRefused $refused) {
                $kept->set(self::class, $refused);
            }
        }

        return $kept->get(self::class);
    }

    private function refuseImage(string $argument, string $message): ResponseFactory
    {
        return $this->refuse([new Violation('arguments', "/$argument", 'argument', $message)]);
    }

    private static function nameIn(string $url): string
    {
        return basename(strtr(rawurldecode((string) parse_url($url, PHP_URL_PATH)), '\\', '/')) ?: (string) parse_url($url, PHP_URL_HOST);
    }

    /**
     * Base64 is a third longer than the file, and over HTTP the whole message must fit in what PHP accepts: 16 KB are for the rest of it.
     */
    private static function maxDataBytes(): int
    {
        $post = app()->runningInConsole() ? 0 : ini_parse_quantity((string) ini_get('post_max_size'));
        $largest = MediaUploadRequest::MAX_KILOBYTES * 1024;

        return $post > 0 ? max(0, min($largest, intdiv($post - 16 * 1024, 4) * 3)) : $largest;
    }
}
