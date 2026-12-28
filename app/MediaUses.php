<?php

namespace App;

use App\Models\Media;
use App\Models\Page;
use Illuminate\Support\Facades\Gate;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Modules\Modules;

/**
 * Where the images of the library are used: in the pages, also those in the trash, which can come back, in the versions that wait for a person, in the header,
 * the footer, the templates and the settings of the site, in the trees and the examples of the blocks, and in what the modules say with images().
 *
 * shortcut: each question reads all of it, some milliseconds for each hundred pages. Store the images of each page when a site makes that slow
 *
 * @phpstan-type Used array{name: string, href: string|null, says: string}
 */
final readonly class MediaUses
{
    public function __construct(private BlockRegistry $registry, private Modules $modules) {}

    /**
     * @return array<string, list<Used>> by the name of the file without its extension
     */
    public function all(): array
    {
        $uses = [];

        foreach ($this->things() as $thing) {
            foreach (self::files($thing['holds']) as $file) {
                $uses[$file][] = ['name' => $thing['name'], 'href' => $thing['href'], 'says' => $thing['says'] ?? __('The :name uses this image.', ['name' => $thing['name']])];
            }
        }

        return $uses;
    }

    /**
     * @return list<Used>
     */
    public function of(Media $media): array
    {
        return $this->all()[pathinfo($media->path, PATHINFO_FILENAME)] ?? [];
    }

    /**
     * @return array<int> the ids of the images that nothing uses
     */
    public function unused(): array
    {
        $uses = $this->all();

        return Media::query()->get(['id', 'path'])->reject(fn (Media $media): bool => isset($uses[pathinfo($media->path, PATHINFO_FILENAME)]))->pluck('id')->all();
    }

    /**
     * The names of the files whose address is somewhere in this. The random name is what counts, so an absolute address and a smaller copy count too, and any
     * character may be percent-encoded: the browser asks for the same file.
     *
     * @return list<string>
     */
    private static function files(mixed $content): array
    {
        preg_match_all('~/([\w-]+)\.\w~', rawurldecode(is_string($content) ? $content : (string) json_encode($content)), $found);

        return array_values(array_unique([...$found[1], ...array_map(MediaVariants::original(...), $found[1])]));
    }

    /**
     * Everything that can hold an image, with the address of the screen that changes it.
     *
     * @return iterable<array{name: string, href: string|null, holds: mixed, says?: string}>
     */
    private function things(): iterable
    {
        $named = fn (Page $page, string $name, string $route): array => $page->trashed()
            ? ['name' => __(':name, in the trash', ['name' => $name]), 'href' => null, 'says' => __('The :name, in the trash, uses this image.', ['name' => $name])]
            : ['name' => $name, 'href' => route($route, $page, absolute: false)];

        foreach (Page::withTrashed()->orderBy('path')->select(['id', 'title', 'path', 'share_image', 'deleted_at'])->selectRaw("concat(blocks::text, ' ', theme::text) as holds")->cursor() as $page) {
            yield [...$named($page, __('page ":title" (:path)', $page->only(['title', 'path'])), 'admin.pages.edit'), 'holds' => "$page->share_image {$page->getAttribute('holds')}"];
        }

        foreach (Page::withTrashed()->has('proposal')->with('proposal')->orderBy('path')->get(['id', 'title', 'path', 'deleted_at']) as $page) {
            yield [...$named($page, __('proposed version of ":title" (:path)', $page->only(['title', 'path'])), 'admin.pages.proposal.show'), 'holds' => $page->proposal?->content];
        }

        $site = Site::current();

        foreach ($site->lists() as $list => $blocks) {
            yield [...Site::place($list), 'holds' => $blocks];
        }

        $settings = fn (string $section): ?string => Gate::allows('administer') ? route('admin.site.edit', absolute: false)."#$section" : null;
        yield ['name' => __('site, for links to its pages'), 'href' => $settings('search'), 'holds' => $site->share_image, 'says' => __('The site uses this image for links to its pages.')];
        yield ['name' => __('site, as its icon'), 'href' => $settings('identity'), 'holds' => $site->icon, 'says' => __('The site uses this image as its icon.')];

        yield ['name' => __('site, behind its pages'), 'href' => $settings('theme'), 'holds' => $site->theme->texture_image, 'says' => __('The theme of the site repeats this image behind the pages.')];

        foreach ($this->registry->blocks as $block) {
            yield ['name' => __('block ":type"', ['type' => $block->type]), 'href' => route('admin.blocks.show', explode('/', $block->type), absolute: false), 'holds' => [$block->inner(), $block->fixtures]];
        }

        foreach ($this->modules->images as $uses) {
            yield from $uses();
        }
    }
}
