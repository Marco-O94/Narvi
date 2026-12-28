<?php

namespace App\Mcp\Tools;

use App\Models\Page;
use App\Models\Proposal;
use App\PageWarnings;
use App\RevisionConflict;
use App\Rules\LibraryImage;
use App\Rules\PagePath;
use App\Site;
use App\SiteFrame;
use Closure;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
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
use Narvi\Core\Blocks\Installer;
use Narvi\Core\Blocks\Violation;
use Narvi\Core\Pages\PageValidator;
use stdClass;

#[Name('save_page')]
#[Description('Create a page, or change one. With an id it updates that page. A new page is a draft: call publish_page to make it public. Saved does not mean ready to publish: a draft is saved also when its blocks are unfinished, and then "publishable" is false and "violations" says what to fix before publish_page accepts it. A page that is already public is refused with any violation, and an update of it is public at once, unless you send "propose": then it waits for a person. An update replaces the path, the title and the whole list of blocks, and needs the revision you read: when the page has changed since, it is refused with the rule "conflict". The state it replaces goes to the history, see list_page_revisions. Blocks at the top of the page that are not sections get a core/section around them, and "wrapped" lists the ids of the added ones: read the page again before you change it. A block sent without an id, a version or children gets them, and "filled" lists each by its "path" in the arguments, with what was "added". A new design needs no separate install: send its new composite blocks in "composites", and the page and the blocks are saved together. When the call is refused, "ok" is false and nothing is saved. Fixing one violation can reveal another. "warnings", once there are no violations, lists what is allowed and likely a mistake, such as a link to an anchor that no block has.')]
#[IsReadOnly(false)]
#[IsDestructive]
#[IsIdempotent]
#[IsOpenWorld(false)]
class SavePage extends NarviTool
{
    use TakesComposites;

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('The page to update. Leave it out to create a page.'),
            'revision' => $this->revisionSchema($schema, 'get_page', 'Required with id, refused without it. '),
            'path' => $schema->string()->required()->max(255)
                ->description('Where the page is: "/" for the home page, or segments of lowercase letters, digits and hyphens, such as "/about/team". It must be free: no other page and no route of the application may use it. In another language than that of the site it usually starts with the tag of that language, such as "/en/about", and "/en" for its home page.'),
            'title' => $schema->string()->required()->max(255)
                ->description('The name of the page. The browser tab and search results show it before the name of the site, unless there is a seo_title. The page does not print it: add a heading block for that.'),
            'seo_title' => $schema->string()->nullable()->max(255)
                ->description('A title for search engines and shared links, used as it is: without the title of the page and the name of the site. Leave it out unless the title alone does not say what the visitor finds. About 60 characters are shown. In an update, leave it out to keep the current one, or send null to remove it.'),
            'description' => $schema->string()->nullable()
                ->description('The meta description for search engines: one or two sentences on what the visitor finds. In an update, leave it out to keep the current one, or send null to remove it.'),
            'share_image' => $schema->string()->nullable()
                ->description('The image shown with a link to the page on social networks and in chats: the src of an image from list_media, best about 1200 x 630 pixels. Without one the page uses that of the site. In an update, leave it out to keep the current one, or send null to remove it.'),
            'noindex' => $schema->boolean()
                ->description('true asks search engines to leave the page out, and takes it out of /sitemap.xml: for a page that only people with the link should find, such as a thank-you page. false for a new page. In an update, leave it out to keep the current value.'),
            'layout' => $schema->string()->enum(Page::LAYOUTS)
                ->description('"template" shows the header and the footer of the site around the blocks. "blank" shows neither: the page holds everything, such as a landing page with one goal. It has nothing to do with the "templates" of get_site, which go around the content of some pages and never around a "blank" one. A new page has "template". In an update, leave it out to keep the current one.'),
            'appearance' => $schema->string()->enum(Page::APPEARANCES)
                ->description('"auto" shows the page in light or dark colours, as the device of the visitor asks. "light" or "dark" always shows those colours: only for a page with the layout "blank" and a design of its own, because a page that differs from the rest of the site confuses. A new page has "auto". In an update, leave it out to keep the current one.'),
            'theme' => $schema->object()->nullable()
                ->description('Only with the layout "blank": the choices of save_theme that this page has in place of those of the site, such as {"background": {"light": "#fcf1e2", "dark": null}, "font_heading": "newsreader"}. They are checked together with the rest of the theme of the site, and refused in the same way. The rest of the site stays as it is. An update replaces all of them: leave it out to keep the current ones, or send null to have the theme of the site again.'),
            'language' => $schema->string()->max(35)
                ->description('The language the page is written in: that of the site, or one of the "languages" of get_site. A new page has that of the site. In an update, leave it out to keep the current one.'),
            'translation_of' => $schema->string()->nullable()->max(255)
                ->description('The path of the same page in another language, such as "/about" for "/en/about": the two become versions of each other, with all those already tied to that one. Search engines then show each visitor the right one. A group has one page for each language. Send "language" too. In an update, leave it out to keep the current group, or send null to leave it.'),
            'keep_redirect' => $schema->boolean()->default(false)
                ->description('For an update that changes the path of a published page: true sends the visitors of the old path to the new one, with a permanent redirect (301). Without it the old path answers 404. "redirect" in the result is the old path, or null when no redirect is made.'),
            'blocks' => $this->blocksSchema($schema)->required(),
            'composites' => $this->compositesSchema($schema),
            'propose' => $schema->boolean()->default(false)
                ->description('For an update of a published page: true leaves the page as it is, and stores what you send as a proposed version that a person accepts or refuses in the admin panel. A page has one: yours replaces the one that waits, so when get_page gives a "proposal" start from it.'),
            'dry_run' => $this->dryRunSchema($schema),
        ];
    }

    protected function changesPublicSite(Request $request): bool
    {
        $page = is_int($id = $request->get('id')) ? Page::firstWhere('id', $id) : null;
        $proposes = $request->get('propose') === true;

        return (! $proposes && $page?->published_at !== null)
            || $this->replacesShown($request, app(Installer::class), $proposes && $page !== null ? Proposal::owner($page->path) : null);
    }

    /**
     * The template that the page is inside once saved.
     *
     * @return array{before: list<stdClass>, after: list<stdClass>}
     */
    protected function around(Page $page): array
    {
        return app(SiteFrame::class)->around($page);
    }

    public function run(Request $request, PageValidator $validator, BlockRegistry $registry, Installer $installer): ResponseFactory
    {
        $id = $request->get('id');
        $page = is_int($id) ? Page::firstWhere('id', $id) : new Page;

        if ($page === null) {
            return $this->refuseMissingPage('id', $id);
        }

        $this->trim($request, ['title', 'seo_title', 'description']);
        $filled = [...self::complete($request->get('blocks'), '/blocks'), ...$this->completeComposites($request)];

        $violations = $this->check($request, [
            'id' => ['nullable', 'integer:strict'],
            'revision' => match (true) {
                $id === null => ['nullable', fn (string $attribute, mixed $value, Closure $fail) => $fail('Send the "id" of the page with its revision. A new page has neither.')],
                is_int($id) => ['required', 'integer:strict'],
                default => [],
            },
            'path' => ['bail', 'required', new PagePath, Rule::unique('pages')->ignore($page)->withoutTrashed()],
            ...self::PAGE_TEXTS,
            'share_image' => ['nullable', new LibraryImage],
            'noindex' => ['boolean:strict'],
            'layout' => ['sometimes', 'required', Rule::in(Page::LAYOUTS)],
            'appearance' => ['sometimes', 'required', Rule::in(Page::APPEARANCES)],
            'theme' => ['nullable', 'array'],
            'language' => ['sometimes', 'required', 'string'],
            'translation_of' => ['nullable', 'string', self::NO_NUL],
            'keep_redirect' => ['boolean:strict'],
            'blocks' => ['present'],
            'composites' => [],
            'propose' => ['boolean:strict', function (string $attribute, mixed $value, Closure $fail) use ($page): void {
                if ($value === true && $page->published_at === null) {
                    $fail('Only a published page takes a proposed version. Nobody sees a draft: save it.');
                }
            }],
            'dry_run' => ['boolean:strict'],
        ]);

        [$install, $composites, $refused] = $this->composites($request, $registry, $installer);
        array_push($violations, ...$refused);

        // With blocks to install, the Installer checks the page: only it knows them.
        if ($install === [] && $refused === [] && array_key_exists('blocks', $request->all())) {
            array_push($violations, ...$page->blockViolations($request->get('blocks'), $validator));
        }

        if ($violations !== []) {
            return $this->refuse($violations);
        }

        foreach ($page->placeInGroup(Arr::only($request->all(), ['language', 'translation_of'])) as $argument => $message) {
            $violations[] = new Violation('arguments', "/$argument", 'language', $message, $request->get($argument));
        }

        if ($violations !== []) {
            return $this->refuse($violations);
        }

        if ($page->exists) {
            RevisionConflict::check('page', $request->get('revision'), $page->revision);
        }

        $dryRun = $request->get('dry_run', false);
        $propose = $request->get('propose', false);
        $action = match (true) {
            $propose => 'propose',
            $page->exists => 'update',
            default => 'create',
        };
        $owner = $page->exists ? "page $page->path" : 'page';
        $proposed = Proposal::owner($page->path ?? '');
        $page->fill($request->all(['path', 'title', 'seo_title', 'description', 'share_image', 'noindex', 'layout', 'appearance']));

        if (array_key_exists('theme', $request->all())) {
            // The package gives objects as arrays, and an empty one has no choice in it.
            $page->theme = in_array($theme = $request->get('theme'), [null, []], true) ? null : json_decode((string) json_encode($theme));
        }

        if (($violations = $page->themeViolations()) !== []) {
            return $this->refuse($violations);
        }

        $redirect = $request->get('keep_redirect', false) ? $page->movedFrom() : null;
        // Before the save, after which nothing is a change.
        $ofPath = PageWarnings::ofPath($page);

        $blocks = $request->get('blocks');
        // In place of what is stored now. A proposal leaves the page as it is, and any other change outdates the one that waits.
        $pending = $propose ? [$proposed => $blocks] : [$owner => $blocks, $proposed => []];
        $wrapped = [];
        $unfinished = [];
        $warnings = [];
        // The blocks are filled only here: a value that is not checked yet may not even fit the model.
        $prepare = function (BlockRegistry $future) use ($blocks, $page, $install, $registry, &$wrapped, &$unfinished, &$warnings): array {
            $validator = new PageValidator($future);
            [$stored, $wrapped, $refused] = $validator->inSections($blocks, $page->layout === 'blank');

            if ($refused === []) {
                $page->fill(['blocks' => $stored]);
                // The blocks as they were sent, because the caller has to find the paths in them.
                $unfinished = $validator->check($blocks);
                $warnings = [...$unfinished === [] ? PageWarnings::for($blocks, $future, $page->path, $this->around($page)) : [], ...self::lost(array_keys($install), $future, $registry)];
            }

            return $refused;
        };
        $save = fn (): mixed => $propose ? Proposal::leave($page, $redirect !== null) : $page->save(['keep_redirect' => $redirect !== null]);

        if ($install !== []) {
            $commit = function (BlockRegistry $current) use ($request, $save, $installer): array {
                // Again, because someone may have installed a block of the same type since.
                [, , $refused] = $this->composites($request, $current, $installer);

                if ($refused === []) {
                    $save();
                }

                return $refused;
            };
            $violations = $installer->together(fn (): array => DB::transaction(
                fn (): array => $installer->install($install, $dryRun, $pending, $commit, $prepare, $page->published_at === null ? [$owner] : []),
            ));
        } else {
            $violations = $prepare($registry);

            if ($violations === [] && ! $dryRun) {
                $save();
            }
        }

        if ($violations !== []) {
            return $this->refuse($page->withWayOut($violations));
        }

        return Response::structured([
            'ok' => true,
            'dry_run' => $dryRun,
            'action' => $action,
            ...$this->written($page),
            // Where a person compares the two versions.
            ...$propose ? ['review_url' => Site::url(route('admin.pages.proposal.show', $page, false))] : [],
            'redirect' => $redirect,
            'composites' => $composites,
            'filled' => $filled,
            'wrapped' => $wrapped,
            'publishable' => $unfinished === [],
            'violations' => self::brief($unfinished),
            'warnings' => [...$ofPath, ...$warnings],
        ]);
    }
}
