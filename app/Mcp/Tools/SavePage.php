<?php

namespace App\Mcp\Tools;

use App\Models\Page;
use App\RevisionConflict;
use App\Rules\LibraryImage;
use App\Rules\PagePath;
use Closure;
use Illuminate\Contracts\JsonSchema\JsonSchema;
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
use Narvi\Core\Pages\PageValidator;

#[Name('save_page')]
#[Description('Create a page, or update the one with the given id. A new page is a draft: call publish_page to make it public. An update replaces the path, the title and the whole list of blocks, and needs the revision you read: when the page has changed since, it is refused with the rule "conflict". The state it replaces goes to the history, see list_page_revisions. A published page stays published, so the change is public at once. When anything is not valid nothing is saved and the violations found are returned: fixing one can reveal another.')]
#[IsReadOnly(false)]
#[IsDestructive]
#[IsIdempotent]
#[IsOpenWorld(false)]
class SavePage extends NarviTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('The page to update. Leave it out to create a page.'),
            'revision' => $this->revisionSchema($schema, 'get_page', 'Required with id, refused without it. '),
            'path' => $schema->string()->required()->max(255)
                ->description('Where the page is: "/" for the home page, or segments of lowercase letters, digits and hyphens, such as "/about/team". It must be free: no other page and no route of the application may use it.'),
            'title' => $schema->string()->required()->max(255)
                ->description('Shown in the browser tab and in search results. The page does not print it: add a heading block for that.'),
            'description' => $schema->string()->nullable()
                ->description('The meta description for search engines: one or two sentences on what the visitor finds. In an update, leave it out to keep the current one, or send null to remove it.'),
            'share_image' => $schema->string()->nullable()
                ->description('The image shown with a link to the page on social networks and in chats: the src of a JPEG or PNG from list_media, best about 1200 x 630 pixels. Without one the page uses that of the site. In an update, leave it out to keep the current one, or send null to remove it.'),
            'noindex' => $schema->boolean()
                ->description('true asks search engines to leave the page out, and takes it out of /sitemap.xml: for a page that only people with the link should find, such as a thank-you page. false for a new page. In an update, leave it out to keep the current value.'),
            'keep_redirect' => $schema->boolean()->default(false)
                ->description('For an update that changes the path of a published page: true sends the visitors of the old path to the new one, with a permanent redirect (301). Without it the old path answers 404. "redirect" in the result is the old path, or null when no redirect is made.'),
            'blocks' => $this->blocksSchema($schema)->required(),
            'dry_run' => $this->dryRunSchema($schema),
        ];
    }

    public function run(Request $request, PageValidator $validator): ResponseFactory
    {
        $id = $request->get('id');
        $page = is_int($id) ? Page::firstWhere('id', $id) : new Page;

        if ($page === null) {
            return $this->refuseMissingPage('id', $id);
        }

        $this->trim($request, ['title', 'description']);

        $violations = $this->check($request, [
            'id' => ['nullable', 'integer:strict'],
            'revision' => match (true) {
                $id === null => ['nullable', fn (string $attribute, mixed $value, Closure $fail) => $fail('Send the "id" of the page with its revision. A new page has neither.')],
                is_int($id) => ['required', 'integer:strict'],
                default => [],
            },
            'path' => ['bail', 'required', new PagePath, Rule::unique('pages')->ignore($page)->withoutTrashed()],
            'title' => ['required', 'string', 'max:255', self::NO_NUL],
            'description' => ['nullable', 'string', self::NO_NUL],
            'share_image' => ['nullable', new LibraryImage],
            'noindex' => ['boolean:strict'],
            'keep_redirect' => ['boolean:strict'],
            'blocks' => ['present'],
            'dry_run' => ['boolean:strict'],
        ]);

        if (array_key_exists('blocks', $request->all())) {
            array_push($violations, ...$validator->check($request->get('blocks')));
        }

        if ($violations !== []) {
            return $this->refuse($violations);
        }

        if ($page->exists) {
            RevisionConflict::check('page', $request->get('revision'), $page->revision);
        }

        $dryRun = $request->get('dry_run', false);
        $action = $page->exists ? 'update' : 'create';
        $page->fill($request->all(['path', 'title', 'description', 'share_image', 'noindex', 'blocks']));
        $redirect = $request->get('keep_redirect', false) ? $page->movedFrom() : null;

        if (! $dryRun) {
            $page->save(['keep_redirect' => $redirect !== null]);
        }

        return Response::structured(['ok' => true, 'dry_run' => $dryRun, 'action' => $action, 'page' => $this->summary($page), 'redirect' => $redirect]);
    }
}
