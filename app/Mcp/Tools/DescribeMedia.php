<?php

namespace App\Mcp\Tools;

use App\Models\Media;
use Illuminate\Contracts\JsonSchema\JsonSchema;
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

#[Name('describe_media')]
#[Description('Write the default alternative text of an image of the library: what it shows, for people who cannot see it. Look at the picture first, at its "url" in list_media, and never guess from the name of the file. It changes nothing else of the image. Blocks that already show the image keep their own "alt": change those with save_page. "previous_alt" in the answer is the text that it replaces, which is kept nowhere else.')]
#[IsReadOnly(false)]
#[IsDestructive]
#[IsIdempotent]
#[IsOpenWorld(false)]
class DescribeMedia extends NarviTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required()
                ->description('The id of the image, from list_media.'),
            'alt' => $schema->string()->min(1)->max(Media::MAX_ALT)->required()
                ->description('One or two sentences in the language of the site, without "image of". Say what matters in the picture, and the words that can be read in it.'),
            'dry_run' => $this->dryRunSchema($schema),
        ];
    }

    protected function changesPublicSite(Request $request): bool
    {
        // The builder copies it into a block that a person adds later. No page reads it.
        return false;
    }

    public function run(Request $request): ResponseFactory
    {
        $this->trim($request, ['alt']);

        $violations = $this->check($request, [
            'id' => ['required', 'integer:strict'],
            'alt' => ['required', 'string', 'max:'.Media::MAX_ALT, self::NO_NUL],
            'dry_run' => ['boolean:strict'],
        ]);

        if ($violations !== []) {
            return $this->refuse($violations);
        }

        $media = Media::query()->firstWhere('id', $request->get('id'));

        if ($media === null) {
            return $this->refuse([new Violation('arguments', '/id', 'exists', 'No image has this id. Call list_media to see the images.', $request->get('id'))]);
        }

        $previous = $media->alt;
        $media->alt = $request->get('alt');

        if (! ($dryRun = $request->get('dry_run', false))) {
            $media->save();
        }

        return Response::structured([
            'ok' => true,
            'dry_run' => $dryRun,
            'media' => ['id' => $media->id, 'src' => $media->src(), 'alt' => $media->alt],
            'previous_alt' => $previous,
        ]);
    }
}
