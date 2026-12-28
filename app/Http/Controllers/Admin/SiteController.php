<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RevisionRequest;
use App\Http\Requests\Admin\SitePartRequest;
use App\Http\Requests\Admin\SiteRequest;
use App\Http\Requests\Admin\SiteTemplateRequest;
use App\Http\Requests\Admin\SiteTextsRequest;
use App\Installation\Checks;
use App\Listing;
use App\Models\Page;
use App\Models\Redirect;
use App\Models\Revision;
use App\RevisionConflict;
use App\Site;
use App\SiteFrame;
use App\StoredText;
use App\Theme;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Narvi\Core\Blocks\BlockRegistry;
use Narvi\Core\Blocks\Violation;
use Narvi\Core\Modules\Modules;
use Narvi\Core\Pages\PageValidator;
use stdClass;

class SiteController extends Controller
{
    public function edit(Request $request, SiteFrame $frame): Response
    {
        $site = Site::current();
        $texts = [];

        foreach (array_slice($site->allLanguages(), 1) as $language) {
            $translations = array_column($frame->texts($site->in($language)), 'translation');
            $texts[$language] = ['all' => count($translations), 'translated' => count(array_filter($translations, is_string(...)))];
        }

        return Inertia::render('admin/site', [
            'site' => [
                ...array_diff_key(get_object_vars($site), array_flip([...Site::BLOCKS, 'templates', 'texts', 'modules', 'dashboard'])),
                // Whether each has a header and a footer of its own.
                'languages' => (object) array_map(fn (stdClass $own): array => ['header' => isset($own->header), 'footer' => isset($own->footer)], (array) $site->languages),
            ],
            // How many texts of the header, of the footer and of the templates of the site each of them shows, and how many are translated.
            'texts' => (object) $texts,
            'redirects' => Listing::page($request, Redirect::shown()->with('page:id,path,title,published_at')->orderBy('path'), ['path'], fn (Redirect $redirect): array => [
                'id' => $redirect->id,
                'path' => $redirect->path,
                'page' => $redirect->page?->only(['id', 'path', 'title']),
                'published' => $redirect->page?->published_at !== null,
            ], 'redirects_'),
            'history' => Revision::listing($request, null),
            'crawlers' => Site::AI_CRAWLERS,
            'rendering' => Checks::renderingProblem(),
            'fonts' => Checks::fontsProblem($site),
            'themeOptions' => Theme::options(),
            'defaultTheme' => Theme::defaults(),
        ]);
    }

    public function update(SiteRequest $request): RedirectResponse
    {
        $site = Site::current();
        RevisionConflict::check('site', $request->integer('revision'), $site->revision);

        $values = $request->site();
        $pages = array_column($site->pagesNotReadableWith($values), 'found');

        // The editor stays open: what it sends next is based on this change, and not on one that came after it.
        Inertia::flash('revision', $site->save($values));
        Inertia::flash('toast', $pages === []
            ? ['type' => 'success', 'message' => __('Site saved.')]
            : ['type' => 'warning', 'message' => __('Site saved. These pages have colours of their own that no longer go with it, and are hard to read: :pages.', ['pages' => implode(', ', $pages)])]);

        return redirect()->route('admin.site.edit');
    }

    /**
     * Whether the settings, the header or the footer changed after the revision that an open editor holds, as JSON.
     */
    public function revision(Request $request): JsonResponse
    {
        return response()->json(Revision::newer(null, $request->integer('revision'), Site::current()->revision));
    }

    /**
     * The builder of the header or of the footer.
     *
     * @param  'header'|'footer'  $part
     */
    public function editPart(Request $request, string $part, BlockRegistry $registry, SiteFrame $frame): Response
    {
        $language = $this->languageOfPart($request);
        // A language without its own starts from what its pages show now.
        $site = Site::current()->in($language);

        return Inertia::render('admin/site-part', [
            'part' => ['name' => $part, 'language' => $language, 'blocks' => $frame->start($site, $part), 'revision' => $site->revision],
            'history' => Revision::listing($request, null),
            'catalogue' => $registry->catalogue(),
            'frame' => $frame->of($site, runs: true),
        ]);
    }

    public function updatePart(SitePartRequest $request, string $part): RedirectResponse
    {
        $site = Site::current();
        RevisionConflict::check('site', $request->integer('revision'), $site->revision);

        $language = $this->languageOfPart($request);
        $blocks = $request->blocks($part);

        // The builder stays open, as the screen of the settings does.
        Inertia::flash('revision', $site->save($language === null
            ? [$part => $blocks]
            : ['languages' => $site->withLanguages((object) [$language => (object) [$part => $blocks]])]));
        Inertia::flash('toast', ['type' => 'success', 'message' => $part === 'header' ? __('Header saved. Visitors see it now.') : __('Footer saved. Visitors see it now.')]);

        return redirect()->route('admin.site.part.edit', ['part' => $part, ...$language === null ? [] : ['language' => $language]]);
    }

    /**
     * The builder of a template of pages: see Modules::pageTemplate().
     */
    public function editTemplate(Request $request, string $module, string $name, BlockRegistry $registry, SiteFrame $frame, Modules $modules): Response
    {
        $template = $modules->templates()["$module/$name"] ?? abort(404);
        $site = Site::current();

        return Inertia::render('admin/site-part', [
            'part' => [
                'name' => 'template',
                'template' => [
                    'module' => $module,
                    'name' => $name,
                    'title' => __($template['title']),
                    'back' => ['href' => route($template['route'], absolute: false), 'title' => __($modules->navigation[$module][$template['route']]['title'] ?? $modules->included[$module]['title'] ?? $module)],
                    // The page that the blocks with a source are asked about.
                    'example' => rescue(fn (): ?Page => $template['example']())?->id,
                ],
                'language' => null,
                'blocks' => $frame->templateBlocks("$module/$name", $site),
                'revision' => $site->revision,
            ],
            'history' => Revision::listing($request, null),
            'catalogue' => $registry->catalogue(),
            'frame' => $frame->of($site, runs: true),
        ]);
    }

    public function updateTemplate(SiteTemplateRequest $request, string $module, string $name, Modules $modules): RedirectResponse
    {
        abort_unless(isset($modules->templates()["$module/$name"]), 404);

        $site = Site::current();
        RevisionConflict::check('site', $request->integer('revision'), $site->revision);

        // The builder stays open, as that of the header does.
        Inertia::flash('revision', $site->save(['templates' => $site->withTemplates((object) ["$module/$name" => $request->stored])]));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Template saved. Visitors see it now, on every page that uses it.')]);

        return redirect()->route('admin.site.template.edit', [$module, $name]);
    }

    /**
     * The texts of the header, of the footer and of the templates of the site in another language.
     */
    public function editTexts(Request $request, SiteFrame $frame): Response
    {
        $language = $this->languageOfPart($request) ?? abort(404);
        $site = Site::current();

        return Inertia::render('admin/site-texts', [
            'language' => $language,
            'main' => $site->language,
            'texts' => array_map(fn (array $text): array => [
                ...Arr::except($text, 'schemas'),
                'inline' => array_any($text['schemas'], fn (stdClass $schema): bool => ($schema->format ?? null) === 'inline'),
            ], $frame->texts($site->in($language))),
            'revision' => $site->revision,
        ]);
    }

    public function updateTexts(SiteTextsRequest $request): RedirectResponse
    {
        $language = $this->languageOfPart($request) ?? abort(404);
        $site = Site::current();
        RevisionConflict::check('site', $request->integer('revision'), $site->revision);

        $site->save(['texts' => $request->texts()]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Texts saved. Visitors see them now.')]);

        return redirect()->route('admin.site.texts.edit', ['language' => $language]);
    }

    /**
     * One of the other languages of the site, whose header or footer the address names. Null for those of the site.
     */
    private function languageOfPart(Request $request): ?string
    {
        $language = $request->query('language');
        abort_unless($language === null || (is_string($language) && property_exists(Site::current()->languages, $language)), 404);

        return $language;
    }

    /**
     * Bring back a state from the history. The state it replaces goes to the history.
     */
    public function restore(RevisionRequest $request, int $restore, PageValidator $validator): RedirectResponse
    {
        $site = Site::current();
        RevisionConflict::check('site', $request->integer('revision'), $site->revision);

        $values = Site::at($restore) ?? abort(404);

        if (($violations = Site::violations($values, $validator, restored: true)) !== []) {
            throw self::refusal($violations);
        }

        $changed = explode('/', Site::changedAfter($restore) ?? 'history');
        $pages = array_column($site->pagesNotReadableWith($values), 'found');

        Inertia::flash('toast', match (true) {
            $site->save($values, "restored revision $restore") === $site->revision => ['type' => 'info', 'message' => __('Nothing changed. The languages added since revision :revision, the modules and what agents may do stay as they are.', ['revision' => $restore])],
            $pages === [] => ['type' => 'success', 'message' => __('Revision :revision restored.', ['revision' => $restore])],
            default => ['type' => 'warning', 'message' => __('Revision :revision restored. These pages have colours of their own that no longer go with the site, and are hard to read: :pages.', ['revision' => $restore, 'pages' => implode(', ', $pages)])],
        });

        // Where the change was made that is undone now: the builder of a header, of a footer or of a template, their texts in another language, the dashboard, or
        // a section of the settings.
        if (in_array(end($changed), Site::BLOCKS, true)) {
            return redirect()->route('admin.site.part.edit', ['part' => end($changed), ...isset($changed[1]) ? ['language' => $changed[1]] : []]);
        }

        if ($changed[0] === 'texts' && property_exists(Site::current()->languages, $changed[1])) {
            return redirect()->route('admin.site.texts.edit', ['language' => $changed[1]]);
        }

        if ($changed[0] === 'dashboard') {
            return redirect()->route('dashboard');
        }

        $templates = array_keys(app(Modules::class)->templates());

        if ($changed[0] === 'templates' && count($templates) === 1) {
            return redirect()->route('admin.site.template.edit', explode('/', $templates[0]));
        }

        // Not in the address: the visit that follows an address with a "#" would ask again about what is not saved.
        Inertia::flash('section', $changed[0]);

        return redirect()->route('admin.site.edit');
    }

    /**
     * Check an unsaved theme, and derive from it what the editor needs to show it.
     */
    public function previewTheme(Request $request): JsonResponse
    {
        $theme = json_decode($request->getContent())->theme ?? null;

        if (($violations = Theme::violations($theme)) !== []) {
            throw self::refusal($violations);
        }

        return response()->json(['tokens' => Theme::tokens($theme)]);
    }

    /**
     * @param  list<Violation>  $violations
     */
    private static function refusal(array $violations): ValidationException
    {
        $errors = [];

        foreach ($violations as $violation) {
            $errors[$violation->file.$violation->path][] = StoredText::ofViolation($violation->message);
        }

        return ValidationException::withMessages($errors);
    }

    public function storeRedirect(Request $request): RedirectResponse
    {
        $redirect = $request->validate(Redirect::rules(), Redirect::messages());

        Redirect::add($redirect['path'], $redirect['target'] ?? null);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Redirect added.')]);

        return back(fallback: route('admin.site.edit'));
    }

    /**
     * Stop sending the visitors of a path to the page it leads to.
     */
    public function destroyRedirect(Redirect $redirect): RedirectResponse
    {
        // The one of a page in the trash is not shown, and comes back with the page.
        abort_unless(Redirect::shown()->whereKey($redirect->id)->exists(), 404);

        $redirect->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Redirect deleted.')]);

        return back(fallback: route('admin.site.edit'));
    }
}
