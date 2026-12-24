<?php

namespace App\Mcp\Tools;

use App\Listing;
use App\Models\Media;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list_media')]
#[Description('List the images uploaded to the site, newest first: id, src, alt, creator, credit, digital_source_type, width, height and mime_type. Answers with one page of the list: call again with "next_page" as "page" until it is null. "search" finds an image by the name of its file or its alternative text. Use src as it is in a prop with "format": "image", such as "src" of core/image. alt is the default alternative text, or null when nobody wrote one. creator and credit say who made the image, or null: with either, "showCredit" of core/image and core/gallery prints them. digital_source_type is how the picture was made, in the words of the IPTC: "trainedAlgorithmicMedia" is with generative AI, and null means that nobody said. Images are uploaded, described and credited in the admin panel only.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class ListMedia extends NarviTool
{
    public function schema(JsonSchema $schema): array
    {
        return [...$this->searchSchema($schema, 'name of the file or the alternative text'), ...$this->pagingSchema($schema)];
    }

    public function run(Request $request): ResponseFactory
    {
        if (($violations = $this->check($request, [...self::SEARCH, ...self::PAGING])) !== []) {
            return $this->refuse($violations);
        }

        $media = Listing::search(Media::query()->latest('id'), $request->get('search') ?? '', ['name', 'alt']);

        return Response::structured($this->paginate($request, $media, 'media', fn (Media $media): array => [
            'id' => $media->id,
            'src' => $media->src(),
            'alt' => $media->alt,
            'creator' => $media->creator,
            'credit' => $media->credit,
            'digital_source_type' => $media->digital_source_type,
            'width' => $media->width,
            'height' => $media->height,
            'mime_type' => $media->mime_type,
        ]));
    }
}
