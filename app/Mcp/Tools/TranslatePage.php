<?php

namespace App\Mcp\Tools;

use App\BlockTexts;
use App\Models\Page;
use App\PageWarnings;
use App\Rules\PagePath;
use App\Site;
use App\SiteFrame;
use Closure;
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
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Blocks\SchemaValidator;
use Narvi\Core\Blocks\Violation;
use Narvi\Core\Pages\PageValidator;
use stdClass;

#[Name('translate_page')]
#[Description('Start the version of a page in another language of the site, by sending only its texts: the blocks, the images, the layout and the design are copied. You write the translation, Narvi translates nothing. First call it with "dry_run": true and no texts: "untranslated" lists the texts of the blocks, "original" has the title, the seo_title and the description, and "page" has the path that the new page takes. Then call it with "texts", "title", "description" and, when the original has one, "seo_title". The new page is a draft, tied to the original, which does not change: publish_page makes it public. "untranslated" then lists the texts that were copied as they are. The draft is saved also when a translation does not fit its block, such as one that is too long: then "publishable" is false and "violations" says what to fix in the blocks of the new page. Read it with get_page and correct it with save_page and its id, not with a second call. "warnings" names what is likely a mistake. Links lead by themselves to the public version of their page in the new language, and a composite block whose own tree holds a text or a link that changes is replaced by the blocks it is made of. What a module keeps about the page, such as the author of an article, is copied too. A page that has a version in that language already is refused: change that version with save_page and its id.')]
#[IsReadOnly(false)]
#[IsDestructive(false)]
#[IsIdempotent(false)]
#[IsOpenWorld(false)]
class TranslatePage extends NarviTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required()->description('The page to translate, in any of its languages.'),
            'language' => $schema->string()->required()->max(35)
                ->description('The language of the new page: that of the site, or one of the "languages" of get_site.'),
            'texts' => $schema->object()
                ->description('Each text of the blocks exactly as "untranslated" gives it, with its translation: {"Chi siamo": "About us"}. For what is the same in both languages, such as a name, send it as it is or leave it out.'),
            'title' => $schema->string()->max(255)->description('The title in the new language. Left out, it is that of the original.'),
            'seo_title' => $schema->string()->nullable()->max(255)
                ->description('The title for search engines in the new language. Left out, it is that of the original. null for none.'),
            'description' => $schema->string()->nullable()
                ->description('The meta description in the new language. Left out, it is that of the original. null for none.'),
            'path' => $schema->string()->max(255)
                ->description('Where the new page is. Left out, it is the path of the original under the tag of the language, such as "/en/chi-siamo". Send one with the words of the new language, such as "/en/about".'),
            'dry_run' => $this->dryRunSchema($schema),
        ];
    }

    /** The new page is a draft, and the original stays as it is. */
    protected function changesPublicSite(Request $request): bool
    {
        return false;
    }

    public function run(Request $request, PageValidator $validator, BlockRegistry $registry, BlockTexts $blockTexts, SiteFrame $frame): ResponseFactory
    {
        $this->trim($request, ['title', 'seo_title', 'description']);

        $violations = $this->check($request, [
            'id' => ['required', 'integer:strict'],
            'language' => ['required', 'string'],
            'texts' => [function (string $attribute, mixed $value, Closure $fail): void {
                if (! $value instanceof stdClass || array_any((array) $value, fn (mixed $text): bool => ! is_string($text))) {
                    $fail('The texts must be an object with the translation of each text by that text, such as {"Chi siamo": "About us"}.');
                }
            }],
            ...self::PAGE_TEXTS,
            'title' => ['sometimes', ...self::PAGE_TEXTS['title']],
            'path' => ['sometimes', 'required', new PagePath],
            'dry_run' => ['boolean:strict'],
        ]);

        if ($violations !== []) {
            return $this->refuse($violations);
        }

        $page = Page::firstWhere('id', $request->get('id'));

        if ($page === null) {
            return $this->refuseMissingPage('id', $request->get('id'));
        }

        $language = $request->get('language');
        // A blank translation is none.
        $sent = array_filter((array) $request->get('texts'), fn (string $text): bool => trim($text) !== '');
        $copy = $page->translation($language);
        // The language first: the links are looked for in it, and one that is there already has the usual path too.
        $violations = $copy->languageViolations();

        if ($violations === []) {
            $copy->fill([
                ...$request->all(['path', 'title', 'seo_title', 'description']),
                'blocks' => $blockTexts->start($page->blocks, (object) $sent, $language),
            ]);
            $violations = $copy->stateViolations($validator);
        }

        if ($violations !== []) {
            return $this->refuse(array_map(fn (Violation $violation): Violation => self::ofArgument($violation, $page, $language), $violations));
        }

        $dryRun = $request->get('dry_run', false);
        $unfinished = $validator->check($copy->blocks);
        $texts = $blockTexts->in($page->blocks);
        // Before the save, after which nothing is a change.
        $warnings = [...PageWarnings::ofPath($copy), ...$unfinished === [] ? PageWarnings::for($copy->blocks, $registry, $copy->path, $frame->around($copy)) : []];

        foreach (array_diff_key($sent, $texts) as $text => $translation) {
            $warnings[] = new Violation('arguments', '/texts'.SchemaValidator::pointer($text), 'texts', 'The blocks of the page do not hold this text, so its translation is not used. Send each text exactly as "untranslated" gives it.', $translation);
        }

        if (! $dryRun) {
            $copy->save();
        }

        return Response::structured([
            'ok' => true,
            'dry_run' => $dryRun,
            'action' => 'create',
            ...$this->written($copy),
            'original' => $page->only(['id', 'path', 'title', 'seo_title', 'description']),
            // PHP makes a number of a text such as "24".
            'untranslated' => array_map(strval(...), array_keys(array_diff_key($texts, $sent))),
            'publishable' => $unfinished === [],
            'violations' => self::brief($unfinished),
            'warnings' => $warnings,
        ]);
    }

    /**
     * What is wrong with the path or the language of the new page, as a violation in the arguments.
     */
    private static function ofArgument(Violation $violation, Page $page, string $language): Violation
    {
        if ($violation->path !== '' || ! in_array($violation->rule, ['path', 'language'], true)) {
            return $violation;
        }

        $version = $violation->rule === 'language' ? array_find($page->versions(Site::current()), fn (array $version): bool => $version['language'] === $language) : null;

        return new Violation('arguments', "/$violation->rule", $violation->rule, $violation->message.($version === null ? '' : " To change that version, call save_page with its id, {$version['id']}."), $violation->found);
    }
}
