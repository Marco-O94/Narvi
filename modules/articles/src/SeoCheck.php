<?php

namespace Narvi\Articles;

use App\Models\Page;
use App\Site;
use App\SiteFrame;
use Narvi\Core\Blocks\Violation;
use stdClass;

/**
 * What the module adds to the check of the module "seo".
 */
final class SeoCheck
{
    /**
     * @param  object  $audit  a Narvi\Seo\Auditing. That module may not be installed
     */
    public function handle(object $audit): void
    {
        $articles = Article::public()->with(['page:id,path', 'author.page:id,path,language,translation_group,published_at', 'reviewer.page:id,path,language,translation_group,published_at', 'categories'])->get()->keyBy('page_id')->all();

        foreach ($articles as $article) {
            if ($article->author_id === null) {
                $audit->add(new Violation("page {$article->page->path}", '', 'author', __('Who wrote this article? It names no author, and people trust a text more when they know who answers for it. Choose a real person, or the organization when nobody signs. Never make one up.')), $article->page_id, isQuestion: true); // @phpstan-ignore method.notFound
            }
        }

        $lists = [];

        foreach ($audit->elsewhere as $path => $links) { // @phpstan-ignore property.notFound
            $question = PublicController::questionAt($path);

            if ($question !== null) {
                foreach ($links as ['page_id' => $page]) {
                    $lists[$page ?? 0][] = $question;
                }
            }
        }

        foreach ($this->links($articles, $lists) as $path) {
            $audit->linked($path); // @phpstan-ignore method.notFound
        }
    }

    /**
     * The paths that visitors reach through the blocks of the module and the pages of the categories, which no page stores. A page does not
     * count for itself.
     *
     * @param  array<int, Article>  $articles  the public ones, by the id of the page
     * @param  array<int, list<stdClass>>  $lists  those that a page links to, as the props of articles/list by its id. 0 for the header and the footer
     * @return list<string>
     */
    private function links(array $articles, array $lists): array
    {
        $site = Site::current();
        $frames = [];
        $templates = [];
        $answers = [];
        $paths = [];
        $links = [];

        foreach ($site->allLanguages() as $language) {
            $own = $site->in($language);
            $frames[$language] = Blocks::in([...$own->header, ...$own->footer]);
        }

        // Each author and each list is asked for once, whatever the number of pages that show it.
        $pathOf = function (?Author $author, string $language) use (&$paths): array {
            $own = $author === null ? [] : $paths[$author->id] ??= $author->paths();
            $path = $own[$language] ?? array_first($own);

            return $path === null ? [] : [$path => true];
        };
        $listed = function (stdClass $question, Page $page) use (&$answers): array {
            $count = ($question->paging ?? false) ? null : $question->count ?? 12;
            // One more, for the page that leaves itself out.
            $answer = $answers[json_encode($question)] ??= Blocks::asked($question, $question->language, null)->when($count !== null, fn ($query) => $query->limit($count + 1))
                ->with('page:id,path')->get()->mapWithKeys(fn (Article $article): array => [$article->page->path => true])->all();
            unset($answer[$page->path]);

            // With pages every one of them is in the list.
            return array_slice($answer, 0, $count, true);
        };

        foreach (Page::query()->whereNotNull('published_at')->select(['id', 'path', 'language', 'layout', 'blocks'])->lazyById() as $page) {
            $language = $page->language ?? $site->language;
            $hasFrame = $page->layout !== 'blank';
            $article = $articles[$page->id] ?? null;
            $questions = [...$lists[$page->id] ?? [], ...$hasFrame ? $lists[0] ?? [] : []];
            $reached = [];

            foreach ([...Blocks::in($page->blocks), ...$hasFrame && $article?->template === 'default' ? $templates[$language] ??= Blocks::in(array_merge(...array_values(app(SiteFrame::class)->template(Template::NAME, $site->in($language))))) : [], ...$hasFrame ? $frames[$language] ?? [] : []] as $block) {
                if ($block->type === 'articles/list') {
                    $questions[] = (object) [...(array) $block->props, 'language' => $block->props->language ?? $language];
                } elseif ($block->type === 'articles/author' || Blocks::shows($block, 'people')) {
                    $reached += $pathOf($article?->author, $language);
                }

                if (Blocks::shows($block, 'people')) {
                    $reached += $pathOf($article?->reviewer, $language);
                }

                if (Blocks::shows($block, 'categories')) {
                    // Each leads to the page of the category.
                    array_push($questions, ...$article?->categories->map(fn (Category $category): stdClass => (object) ['category' => $category->slug, 'language' => $language, 'paging' => true])->all() ?? []);
                }
            }

            foreach ($questions as $question) {
                $reached += $listed($question, $page);
            }

            unset($reached[$page->path]);
            $links += $reached;
        }

        return array_map(strval(...), array_keys($links));
    }
}
