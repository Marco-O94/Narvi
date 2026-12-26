<?php

namespace App\Mcp\Tools;

use App\Listing;
use App\Models\Media;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list_media')]
#[Description('List the images uploaded to the site, newest first unless "sort" says otherwise: id, src, url, alt, creator, credit, digital_source_type, width, height and mime_type. Answers with one page of the list: call again with "next_page" as "page" until it is null. "search" finds an image by the name of its file or its alternative text, and "view" keeps only a part of them. Use src as it is in a prop with "format": "image", such as "src" of core/image. url is only for looking at the picture: the whole address of a copy that is not too large. alt is the default alternative text, or null when nobody wrote one: look at the picture and write it with describe_media. creator and credit say who made the image, or null: with either, "showCredit" of core/image and core/gallery prints them. digital_source_type is how the picture was made, in the words of the IPTC: "trainedAlgorithmicMedia" is with generative AI, and null means that nobody said. Images are uploaded, credited and deleted in the admin panel only.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class ListMedia extends NarviTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            ...$this->searchSchema($schema, 'name of the file or the alternative text'),
            'view' => $schema->string()->enum(Media::VIEWS)->default('all')
                ->description('"without-alt": those without an alternative text. "ai": those made with AI, all of it or a part. "unused": those that no page, draft, header, footer, setting, block or module uses. A module that is off does not say what it uses.'),
            'sort' => $schema->string()->enum(Media::SORTS)->default('newest')
                ->description('"name" is the one of the file, and "size" starts with the largest file.'),
            ...$this->pagingSchema($schema),
        ];
    }

    public function run(Request $request): ResponseFactory
    {
        if (($violations = $this->check($request, [
            ...self::SEARCH,
            'view' => ['nullable', 'string', Rule::in(Media::VIEWS)],
            'sort' => ['nullable', 'string', Rule::in(Media::SORTS)],
            ...self::PAGING,
        ], [
            'view.in' => 'The view must be one of: '.implode(', ', Media::VIEWS).'.',
            'sort.in' => 'The sort must be one of: '.implode(', ', Media::SORTS).'.',
        ])) !== []) {
            return $this->refuse($violations);
        }

        $media = Listing::search(Media::listed($request->get('view') ?? 'all', $request->get('sort') ?? 'newest'), $request->get('search') ?? '', ['name', 'alt']);

        return Response::structured($this->paginate($request, $media, 'media', fn (Media $media): array => [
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
        ]));
    }
}
