<?php

namespace App\Mcp\Tools;

use App\Mcp\Administration;
use App\PageWarnings;
use App\RevisionConflict;
use App\Site;
use App\SiteFrame;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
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

#[Name('save_site')]
#[Description('Change the name, the language, the header, the footer, the templates that go around the content of some pages, and what else the pages of the site share. Only the arguments you send change, but header, footer and each template are replaced as a whole. It needs the revision you read: when the site has changed since, it is refused with the rule "conflict". The state it replaces goes to the history, see list_site_revisions. There is no draft: visitors see the change at once, on every page. When anything is not valid nothing is saved and the violations found are returned: fixing one can reveal another. "filled" lists what blocks sent without an id, a version or children got, "wrapped" the ids of the core/section added around the blocks of a template that had none, and "warnings" the "texts" that translate nothing, and the blocks that an administrator has to approve before visitors see them.')]
#[IsReadOnly(false)]
#[IsDestructive]
#[IsIdempotent]
#[IsOpenWorld(false)]
class SaveSite extends NarviTool implements Administration
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'revision' => $this->revisionSchema($schema, 'get_site')->required(),
            'name' => $schema->string()->max(255)
                ->description('The name of the site. Browser tabs and search results show it after the title of each page.'),
            'description' => $schema->string()->nullable()->max(500)
                ->description('The meta description of the pages that have none of their own: one or two sentences for search engines. Send null to remove it.'),
            'language' => $schema->string()->max(35)
                ->description('The language the site is written in, by its tag of ISO 639-1: "en", "it". Some take a region or a script: "pt-BR", "en-GB", "zh-Hant". Any other is refused, and the answer lists those that exist.'),
            'share_image' => $schema->string()->nullable()
                ->description('The image shown with a link to a page that has none of its own, on social networks and in chats: the src of an image from list_media, best about 1200 x 630 pixels. Send null to remove it.'),
            'discourage_search' => $schema->boolean()
                ->description('true asks search engines to leave out every page, and empties /sitemap.xml: for a site that is not ready. Set it to false when the site goes public, but only if the user agrees.'),
            'icon' => $schema->string()->nullable()
                ->description('The icon of the site in browser tabs, in search results and on the home screen of a phone: the src of a square image of at least 180 x 180 pixels from list_media, best a PNG of 512 x 512. Send null to go back to the default one.'),
            'google_verification' => $schema->string()->nullable()->max(255)
                ->description('The code that proves to Google Search Console who owns the site. Only the value of "content" in the tag that Google gives, never the tag. Send null to remove it.'),
            'bing_verification' => $schema->string()->nullable()->max(255)
                ->description('The same for Bing Webmaster Tools: only the value of "content" in the "msvalidate.01" tag. Send null to remove it.'),
            'allow_ai_search' => $schema->boolean()
                ->description('false asks the crawlers of AI search ('.implode(', ', Site::AI_CRAWLERS['allow_ai_search']).') to stay out: the site is then less visible, or absent, in the answers of AI assistants, and its pages are not there as Markdown. It is true unless changed. Change it only if the user asks.'),
            'allow_ai_training' => $schema->boolean()
                ->description('false asks those that collect text to train AI models ('.implode(', ', Site::AI_CRAWLERS['allow_ai_training']).') to stay out. Search engines and AI search do not change. It is true unless changed. Change it only if the user asks.'),
            'header' => $this->blocksSchema($schema)
                ->description('The blocks above the content of every page, usually one core/section with a core/nav. An empty list removes the header.'),
            'footer' => $this->blocksSchema($schema)
                ->description('The blocks below the content of every page. An empty list removes the footer.'),
            'languages' => $schema->object()
                ->description('The other languages that pages can have, besides "language", by a tag of the same list. Only those you send change: {"en": {}} adds English, {"en": {"header": [...], "footer": [...]}} gives its pages a header and a footer of their own, null in place of one goes back to that of the site, and {"en": null} removes the language, which is refused while a page is in it.'),
            'templates' => $schema->object()
                ->description('What goes around the content of some pages, such as every article that has the template of the site: the title, who wrote it, its sources. By the name that get_site gives, the whole list of blocks: {"module/name": [...]}. It needs the block core/page-content once, at the top level: the content of each page goes there. The change shows at once on every page inside it. null goes back to the one that comes with the module. A saved template is the same in every language, so then send the "texts" of it that "untranslated" of get_site lists for the other ones: the words that you left as the module gave them are translated already.'),
            'texts' => $schema->object()
                ->description('The texts of the header, the footer and the saved templates of the site in the other languages. A template shows them in every other language. A language without a header or a footer of its own shows that of the site with these in place of its texts, and with each link to a page led to the version in that language, when it is public: the links need nothing here. By language, each text exactly as the header, the footer or the template holds it, with its translation: {"en": {"Chi siamo": "About us"}}. Only the texts you send change, and null in place of a translation takes it away. "untranslated" of get_site lists those that have none: leave out what is the same in every language, such as a name.'),
            'dry_run' => $this->dryRunSchema($schema),
        ];
    }

    public function run(Request $request, PageValidator $validator, SiteFrame $frame, BlockRegistry $registry): ResponseFactory
    {
        $forAPerson = array_intersect(Site::FOR_A_PERSON, array_keys($request->all()));

        if ($forAPerson !== []) {
            return $this->refuse(array_values(array_map(fn (string $name): Violation => new Violation('arguments', "/$name", 'person', "Only a person changes \"$name\", and nothing was written. Tell the user: an administrator finds it in the admin panel, under Site, Identity, AI agents. Leave it out to change the rest."), $forAPerson)));
        }

        $this->trim($request, ['name', 'description', 'language', 'google_verification', 'bing_verification']);

        $violations = $this->check($request, [
            'revision' => ['required', 'integer:strict'],
            ...array_map(fn (array $rules): array => ['sometimes', ...$rules], Arr::except(Site::rules(), Site::FOR_A_PERSON)),
            'header' => [],
            'footer' => [],
            'languages' => [],
            'templates' => [],
            'texts' => [],
            'dry_run' => ['boolean:strict'],
        ]);

        $values = $request->all();
        unset($values['revision'], $values['dry_run']);

        if ($values === []) {
            $violations[] = new Violation('arguments', '', 'argument', 'Send at least one of name, description, language, share_image, discourage_search, icon, google_verification, bing_verification, allow_ai_search, allow_ai_training, header, footer, languages, templates and texts.');
        }

        $site = Site::current();
        $filled = [...self::complete($values['header'] ?? null, '/header'), ...self::complete($values['footer'] ?? null, '/footer')];

        foreach ((array) ($values['languages'] ?? []) as $language => $own) {
            array_push($filled, ...self::complete($own->header ?? null, "/languages/$language/header"), ...self::complete($own->footer ?? null, "/languages/$language/footer"));
        }

        if (array_key_exists('languages', $values)) {
            $values['languages'] = $site->withLanguages($values['languages']);
        }

        $templates = (array) ($values['templates'] ?? []);

        foreach ($templates as $name => $blocks) {
            array_push($filled, ...self::complete($blocks, '/templates'.SchemaValidator::pointer($name)));
        }

        if (array_key_exists('templates', $values)) {
            $values['templates'] = $site->withTemplates($values['templates']);
        }

        $sent = $values['texts'] ?? null;

        if (array_key_exists('texts', $values)) {
            $values['texts'] = $site->withTexts($sent, $values['languages'] ?? null);
        }

        array_push($violations, ...Site::violations($values, $validator));

        if ($violations !== []) {
            return $this->refuse($violations);
        }

        $wrapped = [];

        // As a page is stored. The header and the footer stay as they are.
        foreach (array_keys(array_filter($templates)) as $name) {
            [$values['templates']->{$name}, $added, $refused] = $validator->inSections($values['templates']->{$name});
            array_push($wrapped, ...$added);
            array_push($violations, ...array_map(fn (Violation $violation): Violation => new Violation('templates', SchemaValidator::pointer($name).$violation->path, $violation->rule, $violation->message, $violation->found), $refused));
        }

        if ($violations !== []) {
            return $this->refuse($violations);
        }

        RevisionConflict::check('site', $request->get('revision'), $site->revision);

        $dryRun = $request->get('dry_run', false);
        $revision = $dryRun ? $site->revision : $site->save($values);

        return Response::structured(['ok' => true, 'dry_run' => $dryRun, 'action' => 'update', 'changed' => array_keys($values), 'revision' => $revision, 'filled' => $filled, 'wrapped' => $wrapped, 'warnings' => [...self::unused($sent, $site->with($values), $frame), ...PageWarnings::heldInSite($site->with($values), $registry)]]);
    }

    /**
     * The translations of what is no text of the header, of the footer or of a template, such as one with another capital letter: nobody would see them.
     *
     * @param  mixed  $sent  "texts" as the agent sent them, once checked
     * @param  Site  $site  after the change
     * @return list<Violation>
     */
    private static function unused(mixed $sent, Site $site, SiteFrame $frame): array
    {
        $unused = [];

        foreach ((array) $sent as $language => $own) {
            $language = (string) $language;
            $texts = array_column($frame->texts($site->in($language)), 'text', 'text');

            foreach (array_diff_key((array) $own, $texts) as $text => $translation) {
                if (trim((string) $translation) !== '') {
                    $unused[] = new Violation('texts', SchemaValidator::pointer($language).SchemaValidator::pointer($text), 'texts', "The header, the footer and the templates that the pages in \"$language\" show from the site do not hold the text \"$text\", so this translation is stored and nobody sees it. Send each text exactly as \"untranslated\" of get_site gives it, and take this one away with null.", $translation);
                }
            }
        }

        return $unused;
    }
}
