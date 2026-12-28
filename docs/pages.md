# Pages

A page is a row of the `pages` table, model `App\Models\Page`. The public site shows it at its path.

| Field               | Type                | Meaning                                                                                                                                                                                              |
| ------------------- | ------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `path`              | string, unique      | Where the page is. `/` is the home page. Unique outside the [trash](#the-trash). See [Paths](#paths)                                                                                                 |
| `title`             | string, 255 at most | The name of the page. The browser tab shows it before the name of the site, unless there is a `seo_title`. It does not print a heading                                                               |
| `seo_title`         | string or null      | The title for search engines and shared links, 255 at most, used as it is. See [Title for search engines](#title-for-search-engines)                                                                 |
| `description`       | text or null        | The meta description, or null for that of the [site](site.md). One or two sentences on what the visitor finds                                                                                        |
| `blocks`            | JSON list           | The content, without the [header and footer](site.md). See [Blocks](#blocks)                                                                                                                         |
| `layout`            | string              | What is around the blocks: `template` (the default), the [header and footer](site.md) of the site, or `blank`, nothing. See [Layout](#layout)                                                        |
| `theme`             | object or null      | What it has in place of the theme of the site, only with the layout `blank`. See [A look of its own](#a-look-of-its-own)                                                                             |
| `appearance`        | string              | Its colours: `auto` (the default), as the device of the visitor asks, or always `light` or `dark`. See [Appearance](#appearance)                                                                     |
| `share_image`       | string or null      | The image shown with a link to the page: an address of the [media library](media.md), or null for that of the site. About 1200 × 630 pixels. Apps get a [JPEG copy](media.md#image-for-shared-links) |
| `noindex`           | boolean             | Asks search engines to leave the page out, and takes it out of the [sitemap](site.md#search-engines-and-shared-links). Anyone with the link still sees it                                            |
| `language`          | string or null      | One of the other [languages](#languages) of the site, or null for that of the site                                                                                                                   |
| `translation_group` | string or null      | Ties the versions of a page in different [languages](#languages). Null until the page is tied to another one: its `id` names the group                                                               |
| `published_at`      | timestamp or null   | `null` means draft. See [Publishing](#publishing)                                                                                                                                                    |
| `revision`          | integer             | Goes up by one with each change. See [Revisions and history](#revisions-and-history)                                                                                                                 |
| `deleted_at`        | timestamp or null   | When the page went to [the trash](#the-trash)                                                                                                                                                        |

## Title for search engines

Without a `seo_title` the public site shows `<title> · <site name>` in the browser tab and in search results, and only the title with a shared link. With one, it takes the place of all of them, without the name of the site.
The `title` stays the name of the page in the panel and in the tools.

Search engines cut a title by its width, at about 60 characters, and may choose another text of the page. So the Page tab only counts the characters, and nothing is refused but a title over 255. The same tab shows a preview of the search result and of a shared link.

## Layout

- `template`: visitors see the header and the footer of the site around the blocks. Every page has it unless you choose the other one, those saved before the choice existed included.
- `blank`: visitors see only the blocks, so the page holds everything it needs, also the name of the site and a way back. For a landing page with one goal.

Inside the header and the footer, some pages also have a [template of the site](site.md#templates-of-pages) around their blocks, such as [the articles](modules.md#the-template) that choose it. It is not stored in the page, and a `blank` page never shows it. The value `template` above has nothing to do with it.

The titles, the search tags and the sitemap are the same for both, and so is the theme, unless a blank page has [its own](#a-look-of-its-own). The page that says "not found" always has the header and the footer.

In the panel it is a field of the page, and over MCP the argument `layout` of `save_page`.

## Appearance

- `auto`: the page is light or dark, as the device of the visitor asks. Every page has it unless you choose another one.
- `light` and `dark`: the page always has those colours of the [theme](site.md#theme), for every visitor. The server already sends it so, and nothing flashes.

Fix it only for a page with the layout `blank` and a design of its own, such as a landing page with photos chosen for one of the two. A page that differs from the rest of the site confuses.

In the panel it is **Colours**, in the Page tab under Layout, and over MCP the argument `appearance` of `save_page`. The builder then shows the page in those colours.

### A look of its own

A page with the layout `blank` can have choices of the [theme](site.md#theme) in place of those of the site, and the rest of the site stays as it is:

```json
{
    "background": { "light": "#fcf1e2", "dark": null },
    "text": { "light": "#191412", "dark": null },
    "font_heading": "newsreader"
}
```

Any field of the theme can be there. Together with those of the site they must make a theme that passes the same checks, contrast included, when the page is saved, published and restored. When the theme of the site changes later the page follows it
in all the rest, and nobody checks the two again until the page is saved. A page with the header and the footer of the site cannot have one: the rule is `layout`.

Over MCP it is the argument `theme` of `save_page`, whole each time, and `null` takes it away. In the panel the Page tab has the page colour, the text colour and the image behind the page, under Layout, and lists the other choices that an agent made, each to be taken away. With the header and the footer of the site back, they stay in the open builder until the page is saved.

## Languages

A site has one language, and an administrator can [add others](site.md#languages). Then each page is in one of them, and the versions of a page in different languages are pages of their own, tied in a **group**.

- **Each version is a whole page**: its own path, title, blocks, history, redirects, trash and proposed version. Nothing is copied from one to the other later, and one can be public while another is a draft.
- **A group has one page for each language.** A second one is refused, also from the history and from the trash. The database refuses it too.
- **The addresses are in order by language.** The usual path of a page in the language of the site starts at the root, and in any other language under its tag: `/chi-siamo` and `/en/about`, with `/en` for the home page. A tag such as `pt-BR` is written `/pt-br`.
- **That is only proposed.** The panel fills it in, an agent reads it in a [warning](mcp.md#warnings), and any other free path is saved and works the same: the language of a page is the one it has, and never that of its path. No page is moved by itself.
- **The first page does not change** when it is translated. Its `translation_group` stays null, and that of the others is its `id`: ask `$page->group()`, and never compare the column.
- Everything around the blocks follows the language of the page: see [site.md](site.md#languages). The published versions that search engines may list name each other in the head and in `/sitemap.xml`, each with all the others and itself. With one version there is nothing to name.

In the panel, on a site with more than one language:

- The Page tab has the **language**, **This page in another language**, which takes the path of any version of an existing group, and the other languages with a link to each version. **Translate** makes the missing one: a draft with a copy of the saved page, ready to be written in the other language. Its links still lead to
  the pages of the first one. It is at the usual path of its language. When that path is taken, nothing is made and the panel says so: no number is added.
- When you choose the language of a page, also of a new one, its path becomes the usual one of that language, and you can change it before you save. A public page then offers to [redirect the old path](#changing-the-path). A path that you wrote since you opened the page stays: **Use this path** takes the usual one.
  Unlike Translate, the builder does not look whether another page is there: saving is then refused, and you write another path.
- The list of pages shows each page once, with its version in each language beside it.

Over MCP `translate_page` makes the missing version from its [translated texts](mcp.md#more-than-one-language), and `language` and `translation_of` of `save_page` tie pages. Narvi translates nothing by itself: a person or an agent writes the text.

In code: `$page->language = 'en'`, `$page->tie($other)` or `tie(null)`, then `languageViolations()` and `save()`. `versions($site)` gives the others, drafts included, `alternates($site)` what search engines get, and `usualPath()` the path to propose.

## Blocks

`blocks` is a list of [block instances](blocks.md#block-instance). An empty list is valid.

```json
[
    {
        "id": "intro",
        "type": "core/section",
        "version": 1,
        "props": { "width": "narrow" },
        "children": [
            {
                "id": "intro-title",
                "type": "core/heading",
                "version": 1,
                "props": { "text": "Our team", "level": 1 },
                "children": []
            }
        ]
    }
]
```

- Every field is required, also when empty: `"props": {}`, `"children": []`. The tools of the [MCP server](mcp.md#what-a-block-may-leave-out) fill in `id`, `version` and `children` when they are missing.
- `id` is 1 to 64 letters, digits, `-` or `_`, and unique in the whole page, at any depth. Keep the id of
  a block when you edit it or move it.
- Which blocks exist, the props they take and the children they accept: `/admin/blocks`, the MCP tool
  `list_blocks`, or `blocks/*/*/block.json` and `storage/app/blocks/*/*/block.json`.
- An [`action`](blocks.md#actions-between-blocks), such as that of a button which opens a window, names another block of the page by its `id`: write both ids yourself.
- Store a composite as itself, never its tree. It is expanded each time the page is shown.
- An agent can send the composites that a page needs in the call that saves it: see [Composites with a page](mcp.md#composites-with-a-page). Such a page
  is checked by `Installer::install()`, with the same validator and the blocks as they will be.

### Blocks outside a section

Only a section sets the width of the page and the space at its sides. So a page is always stored with one around each block at its top level:

- Blocks that follow each other and are not sections go together into one new `core/section`, with no props. Its `id` is `section-` and the id of the first of them, with a number at the end when that one is taken.
- On a page with the layout `blank` a markup block or a block of the namespace `site` with code gets a `core/section` with `"width": "bleed"`: it stands from edge to edge, and the section adds nothing. The blocks of Narvi and of the modules next to it get the usual one, apart.
- A composite whose tree starts with a section, such as `core/hero`, is one already. A block that is not installed is left alone.
- Both the panel and `save_page` do it, whose answer lists the new ids in `wrapped`. Doing it twice changes nothing.
- The header and the footer are never changed, and neither is a state brought back from the history. A page stored before this rule changes the next time somebody saves it.

What a section adds when nobody says otherwise: a content at most 72rem wide, 1.25 to 2rem at its sides, 3.5 to 5rem above and below, 1.25rem between the blocks, all but the width by the density of the theme, and over a `backgroundImage` a dark veil of 70%.
`"width": "bleed"` turns off all of it at once. `"full"` only takes the limit off the width.

In code: `[$blocks, $wrapped, $violations] = $validator->inSections($blocks, $isBlank)`, once the blocks are checked. `$violations` is empty unless the section makes the page too deep.

## Validation

`Narvi\Core\Pages\PageValidator` is the single gate, with two answers for a page:

| Method       | Says                                                                                                                                         | Needed by                                                                               |
| ------------ | -------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------- |
| `check()`    | Everything that is wrong. `[]` means that visitors can see the blocks                                                                        | A public page, publishing one, and the [header or footer](site.md) of the site          |
| `storable()` | Only what would stop the blocks from being opened again: the rules of `schemas/page.json`, `storage`, `unique` and `size` in the table below | A draft, which can be saved unfinished: a prop missing, a wrong value, an unknown block |

Whoever writes the blocks of a page calls `$page->blockViolations($blocks, $validator)`, which picks one of the two by whether the page is public, and stores nothing unless the answer is `[]`. To save a public page is to publish it, so it is refused with
any violation, and with one more with the rule `published`, which says the way out: fix them, or make the page a draft first.

A [template](site.md#templates-of-pages) has `checkTemplate()`, which is `check()` and one rule more, `template`: it needs `core/page-content` once, at the top level.

```php
$violations = app(PageValidator::class)->check($blocks); // list<Violation>
```

`$blocks` must be decoded with objects as `stdClass`: `json_decode($json)`, not `json_decode($json, true)`,
which turns `{}` into `[]`. In a controller decode `$request->getContent()`: `$request->input()` gives arrays, and
the framework has already trimmed their strings and replaced the empty ones, such as the `alt` of a decorative
image, with `null`.

Each violation has the shape that `narvi:verify` reports. `file` is always `page`, and `path` is a JSON Pointer
into the list of blocks:

```json
{
    "file": "page",
    "path": "/0/children/0/props/level",
    "rule": "enum",
    "message": "The value must be one of 1, 2, 3, 4, 5, 6.",
    "found": 9
}
```

| Rule                             | Meaning                                                                                                                                                               |
| -------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| the rules of `schemas/page.json` | The list is malformed, or longer than 200 blocks. When one fails, only these are reported                                                                             |
| `storage`                        | The content holds a NUL character, or a number too large to represent. Reported alone                                                                                 |
| `unique`                         | Two blocks have the same `id`. Reported on the second one                                                                                                             |
| `reference`                      | No block of that type is installed                                                                                                                                    |
| `version`                        | The instance names a version other than the installed one                                                                                                             |
| `children`                       | The parent does not accept a child of that type                                                                                                                       |
| `size`                           | The page, once expanded, is more than 5000 blocks or 1 MB of props, or a block nests deeper than 64 levels                                                            |
| the rules of the block's `props` | A prop is missing, unknown or not valid. `format` on a text is a link whose address is not accepted                                                                   |
| `action`                         | A press on a block does [something to another one](blocks.md#actions-between-blocks) that is not in the list, or that it cannot do. Looked for once the rest is right |
| `published`                      | Never alone: the page is public, so it is not saved with the other violations                                                                                         |

The 5000 blocks and the 1 MB (1,048,576 bytes of JSON) are counted from the top of the page: each top-level block that
goes over a limit is reported. A text counts each time the tree of a composite repeats it.

Fixing one violation can reveal another, so check again after a fix. A violation on the path of a composite may come from the tree it expands to: the message says where.

`Narvi\Core\Blocks\BlockRegistry` holds the blocks, shipped, of modules and installed at runtime: `app(BlockRegistry::class)->blocks`, a list of
`BlockDefinition` by type. A block directory that is not valid is logged and left out: when a
block you expect is reported as `reference`, read the log, or run `php artisan narvi:verify` for one in `blocks/`. The
blocks are [cached](install.md#caches), so the log has the error once after each change, and not once for each request.

## Paths

`/`, or segments of lowercase letters, digits and hyphens: `/about`, `/about/team`. No trailing slash, dots,
underscores or uppercase letters, and 255 characters at most. A parent page does not have to exist.

A path that the application already answers, such as `/login`, or that is a file or directory in `public/`, such as
`/build`, is refused, and so are `/storage` and everything under it. `App\Rules\PagePath` checks all of this. A module can leave the addresses of its routes free [while it has nothing there](modules.md#sharedroutesmodule-names-istaken). It does not check that the path is free among the pages:

```php
'path' => ['required', new PagePath, Rule::unique('pages')->ignore($page)->withoutTrashed()],
```

Pages are served by the fallback route, so an application route always wins. A route added later hides a page that
was already at its path.

### Changing the path

When the path of a published page changes, its old address can send visitors to the new one, with a permanent redirect (301) that keeps the query string. In the
panel the box under the path is checked, and an agent asks for it with `keep_redirect`. Without it the old path answers 404. In code: `$page->save(['keep_redirect' => true])`.

### Redirects

- A redirect, model `App\Models\Redirect`, stores the page and not an address. So it never leaves the site, never leads to another redirect, and
  follows the page when it moves again. While the page is in [the trash](#the-trash) it answers 404 and is not listed, and it goes when the page is removed for good.
- A page or a route always wins. Publishing a page at the old path deletes the redirect, and so does moving the page back.
- While its page is a draft the redirect answers 404.
- An administrator also writes one by hand at `/admin/site`, and an agent with `add_redirect`: from [any path of an old site](#from-an-old-site) to the path of a page. At the first there must be no page, drafts
  included, no route, no file and no other redirect. The second must be that of a page: not an address, a route or another redirect. In code: check with
  `Redirect::rules()`, then call `Redirect::add()`.
- **Gone for good.** In place of a target, `gone` says that a page was removed on purpose and that nothing replaces it. Its path then answers with the status 410 and a page that says so. It is a row without a page,
  and like the others it goes when a page is published at its path.
- Administrators see and delete them at `/admin/site`. Browsers ask again each time, so a redirect that is deleted or changes takes effect at once.

### From an old site

The source of a redirect is wider than the path of a page, because another system chose it: `/chi_siamo.html`, `/Servizi/Trekking`, `/caff%C3%A8`. `App\Rules\RedirectPath` accepts what starts with one `/`, is UTF-8 without control
characters and has 255 characters at most once decoded. `Redirect::form()` gives the one form that is stored and looked up: decoded once, without a slash at the end, with its capital letters, which count.

- The query is not part of the path: it is passed on to the page. The exception is `/?p=12`, `/?page_id=12` and `/?cat=12`, with which WordPress names a page. These come before the page at `/`, and the query that chose the redirect is not passed on.
- `/index.php/about` is stored as `/about`: that is what reaches Narvi. A space at the end counts only when it is written as `%20`.
- An old address that ends in `.php` may need [a line in nginx](install.md#install).

Many at once come from a CSV file, or from an agent with `add_redirects`, 500 at most in a call. All of them are added, or none when one is wrong, with a violation for each bad row:

```csv
from,to
/chi_siamo.html,/about
/Servizi/Trekking,/trekking
/offerta-2019.html,410
```

```sh
php artisan narvi:redirects:import old-site.csv --dry-run --json  # checks every row and writes nothing
php artisan narvi:redirects:import old-site.csv
```

The first row names the columns. `410` in `to` means gone for good. The columns may also be separated by `;`, as Excel does in some languages. The JSON is `{ "ok", "dry_run", "added" }`, or `violations` with the `path` `/<row>/<column>`,
where the row is the one that a spreadsheet shows when no row above it is split over several lines. The command exits with 1 when something is wrong. A row for a redirect that exists already is wrong too: take it out of the file.

## Publishing

- `published_at` set: anyone can see the page. There is no scheduling: a date in the future publishes it now.
- **A draft can be saved unfinished, and is published only without violations.** Publishing checks the saved path and blocks, with `Page::publicationViolations()`, and is refused with the
  violations it finds: what is unfinished, or a block that was changed since. A path that the application now uses has the rule `path`.
- `published_at` null: a draft. Its path answers 404.
- With no published page at `/`, the site shows a [placeholder](site.md#what-a-visitor-gets) there.

The public site checks the blocks again before showing them. A top-level block that is no longer valid, because
the block it uses was changed, is logged as an error and left out, and the rest of the page is shown. When a block inside it is gone, only that one is left out, unless nothing else is in there. The
same happens to the blocks of a [module that is off](modules.md#on-and-off), without the line in the log. So is one whose component fails in the
browser, with the error in the browser console only.

A new primitive block needs `npm run build` before a page that uses it can be shown. A composite and a markup block do not.

## Revisions and history

Nobody overwrites a change they have not seen. A new page is at `revision` 1, and each change adds one. Every write, publishing and
deleting included, carries the revision it is based on. When the page has changed since, the write is refused as a
**conflict** and nothing is written:

- In the panel the editor says so and offers to reload. What was typed stays on screen until then. Copy the blocks that you want to keep first: they can be pasted after the reload. A page, or the site, that the Back button brings back is loaded again, so a change of your own is never such a conflict.
- Over MCP the violation has the rule `conflict`: see [mcp.md](mcp.md#revisions-and-conflicts).

In code, compare the revision that the request was based on, then change the model:

```php
RevisionConflict::check('page', $request->integer('revision'), $page->revision);
$page->update($values);
```

`Page::save()`, `delete()`, `restore()` and `forceDelete()` lock the row and compare the revision again, so of two writers that read the same page only the
first one writes. They also keep the history. Never write to the table with a query: that skips both.

**History.** Each change stores the state before it, with who made the change (the user and, over HTTP MCP, the name of the access
token), when, and a summary such as `blocks changed` or `published`. The summary is stored with the names of the fields, such as `noindex changed`, and `Revision::inWords()` says them for people, in the panel and in the tools: `hiding from search engines changed`. A command and the local MCP server have no user: the panel calls them
"Local agent", and `is_local` tells them from a person whose account was deleted. Saving
without changing anything adds nothing, also when the keys of the blocks come in another order. The last 50 states of each page are kept.

**Restoring** brings back a whole state: path, titles, description, share image, layout, appearance, theme, language, group, blocks, and whether the page is public and hidden from search engines. So it can
publish or unpublish the page. It is a new change, with its own entry, so it can be undone too. An old state that was public goes through the checks of
[publishing](#publishing), and is refused with the violations when a block it uses was removed. One of a draft may be unfinished, as any draft. Both are refused when the path is taken. A state from before the site had languages says nothing of them, so the page keeps its language and its group.
An image that was deleted from the [media library](media.md) in the meantime does not come back: the history does not count as a use of it.

## A proposed version

An agent can leave a change of a public page next to it, with `"propose": true` of [`save_page`](mcp.md#a-person-publishes), and a person decides. Visitors see nothing of it until then, and the page keeps its revision and its history.

- It is a row of `proposals`, model `App\Models\Proposal`: all the fields of the page but whether it is public, the revision it is based on, whether to keep a redirect, and who left it. It is checked as a public page is, with the same violations.
- **A page has one.** A newer one takes its place, with another id, so nobody accepts what they did not read. A draft takes none: nobody sees it.
- The dashboard, the list of pages and the builder lead to `/admin/pages/<id>/proposal`. It lists every field and every prop that differs, also those that a page does not show, such as the address of a link, with the name of each block and its place, such as "Heading in column 2 of 3", and shows the two pages side by side.
- **Accept and publish** puts it in the place of the page, for everyone, after the checks of [publishing](#publishing). It is a change of the person who accepts, and the summary in the history names the token that proposed it. **Refuse** deletes it. Any user who edits pages can do both.
- When the page has changed since, it cannot be accepted: that would undo the other change. The agent reads the page again and proposes a new one.
- Until it is answered or outdated, an image or a block that it uses cannot be deleted, and a block cannot be replaced by one that its content does not fit. Where [a person publishes](mcp.md#a-person-publishes), an agent replaces no block that it uses at all, except with a newer version of the same page.

In code: fill the page, check it, then `Proposal::leave($page, $keepRedirect)`. To accept: `$page->fill((array) $proposal->content)`, `publicationViolations()`, `$proposal->accept($page)`.

## The trash

Deleting a page, in the panel or with `delete_page`, moves it to the trash, at `/admin/pages/trash`. It is a change like the others: it carries the revision, adds one to it and stays in the history.

- **Nobody sees it**: its path and the redirects to it answer 404, and it is in no list, count or sitemap.
- **Its path is free** for a new page or a redirect.
- **Its images are not**: the [media library](media.md) does not delete an image that a page of the trash uses, because the page may come back. The blocks are free: one that only the trash uses can be
  removed or replaced.
- **Restoring** brings it back with its history, public or draft as it was, and with the redirects to it whose path nothing took. When another page
  or a route has its path, or it was public and no longer passes the checks of [publishing](#publishing), it is refused with the violations and stays in the trash. Any user who edits pages can do it.
- **Removing it for good**, with its history and its redirects, is for administrators only, in the panel and [over MCP](mcp.md#scopes).
- **After 30 days** it is removed for good, by a [scheduled task](install.md#requirements): `php artisan model:prune --model='App\Models\Page'`.

In code: `$page->delete()`, `$page->restore()` after `stateViolations()`, `$page->forceDelete()`. `Page::query()` leaves the trash out, and `Page::onlyTrashed()` reads it.

## Editing pages in the admin panel

Any signed-in, verified and approved user edits pages at `/admin/pages`, 50 on each screen, searched by title or path, all of them or only those to check, published, in draft or without a language. A page opens in the **builder**: the page itself, with the
theme of the site, and a panel beside it. The builder writes the same JSON as an agent does [over MCP](mcp.md), and the same rules check it. Nothing can be made only in one of the two.

- **Add**: drag a block from the panel onto the page, or click it to add it after the selected block, at the end of a selected section or another container, in a column of a selected grid that has them, or with nothing selected at the end of the page. A block that is dropped between the sections gets
  [a section of its own](#blocks-outside-a-section). Its search shows first the blocks with the text in their name, then those with its words, whole, in their description.
- **Change**: click a block to select it. Its props are in the panel, under Content and Style: Style holds the choices (`enum`) that can be left out. Click a selected text to write in it where it is,
  or a selected image to choose another or to upload one. An item of a list, in the panel, is dragged by its grip, and the arrows beside it move it up and down. The labels of `core/tabs` take their contents with them: a label that moves, goes or is new moves, removes or adds a child block. Bold, italic and links are the ones of [`"format": "inline"`](blocks.md), and nothing else that is pasted stays.
- **Move**: drag a block, or use the arrows of its bar and of the panel, or **Move to** in its menu, which lists every place that takes it. On a touch screen, drag the handle of the bar. Escape cancels.
  A block dropped between two columns goes into the nearest one. One that is clicked, or moved to a grid with columns, goes into the first that is empty, or into the last, and a paste goes into the selected one. In the navigator it can still go beside them, and the words under it say so. When a section loses its last block to a move and has no choices of its own, it goes too: the message says so and has Undo.
- **The menu of a block** opens with the right button, with the three dots of its bar, or with Shift+F10. It duplicates, copies, cuts, pastes and deletes, on this page or on the next one that opens in the same browser tab.
  **Copy the style** takes the choices under Style, and another block takes those that it has too.
- **The plus** between two sections adds one there: one to three columns, a ready-made section, or a block from the library. Columns are a `core/grid` of boxes.
- **The line between two columns** of a selected `core/grid` moves to the widths that its `columns` prop allows: a third, two fifths, half, three fifths and two thirds.
- **The navigator** is the page as a list, with what has something to fix. Its rows are dragged like the blocks.
- **Ready-made blocks** (composites) are one block: their texts are written in place, and nothing goes inside them.
  **Turn into separate blocks** in the menu replaces one with the blocks it is made of, on this page only.
- **Header and footer** are shown and locked. A click leads an administrator to the [builder of that one](site.md#in-the-builder), and asks first about what is not saved. A [blank page](#layout) has none. The [template](site.md#templates-of-pages) of a page is shown and locked in the same way, above and below its blocks.
- **Page** in the panel holds the title, the path, the layout, the colours, the share image and what search engines get, in groups: the first, **General**, is open. A [module](modules.md#pagetabmodule-component-props-last) can add a part of its own, which it saves apart from the page.
- **Checks** lists what stops the page from being saved, such as a path that is taken, what stops it from being published, and what is likely a mistake, such as a section or a column with nothing in it. It follows what is on screen, saved or not. A click goes to the field.
  It says what to do, such as "Write the text of the button", where the tools of the MCP server name the rule. The error of a field that changes goes away at once, and comes back if the new value is wrong too.
- **Undo** goes back up to 30 changes, one by one or from the list beside it, until you leave the page. **History** lists the saved ones, 20 at a time, each with who made it and a button that restores the state before it. It can show only those of some days, in the time zone of the browser, or of one person, one token or the local agent.
- The widths and the light or dark colours in the top bar, and the zoom at the bottom, only change how you look at the page. No setting depends on the device.
- **Preview** shows the page without the builder. Its links and forms do nothing.
- **Reduce motion**, in the menu of the zoom, stops the movements of the panel in this browser tab. The setting of the system does the same.
- **Ask an agent** takes what you want in your own words, and gives the sentence to copy for an agent that is connected [over MCP](mcp.md). It runs no model.

**When somebody else changes the page** while it is open, or an agent does, a notice says who and when, with a button to reload. The builder asks every 15 seconds and when you come back to its window, and never reloads by itself:
what you have not saved stays on screen to be copied, but it can no longer be saved. The builder of the header, of the footer and of a template, and the settings of the site, do the same.

**Save draft** keeps a page that is not finished. **Publish** saves and then publishes. While something is left to fix it opens Checks and publishes nothing. Unpublish a page from its status in the top bar, or from the list.
Saving a published page changes the public site at once.

Everything can be done with the keyboard. On the page and in the navigator the arrows select a block, Enter writes in it, Escape goes to what is around it, Delete removes it, and Alt with the arrows moves it.
Ctrl or Cmd with D duplicates, with C, X and V copies, cuts and pastes, with Z and Shift+Z undoes and redoes, with S saves: inside the fields that a module saves apart from the page, those. With K it goes to the search of the blocks, while that is on screen. The question mark, or the button with a keyboard in the top bar, lists all the keys.

The panel builds the form of a block from its `props` schema:

| Schema                                                          | Control                                                                                    |
| --------------------------------------------------------------- | ------------------------------------------------------------------------------------------ |
| `enum`, `const`                                                 | a select                                                                                   |
| `string` with `"format": "image"`                               | an input for the address, and a picker of the [media library](media.md)                    |
| a name that ends in `href`, such as `buttonHref`                | an input for the address, and a picker of the pages of the site and of the anchors on each |
| `string` with another `format`, or a `maxLength` of 200 or less | a one-line input. `"format": "inline"` alone does not make it one                          |
| any other `string`                                              | a text area                                                                                |
| `boolean`                                                       | a checkbox                                                                                 |
| `integer`, `number`                                             | a number input                                                                             |
| `object`                                                        | a group of fields, with Add and Remove when optional                                       |
| `array`                                                         | a list of items, up to `maxItems`                                                          |
| several types                                                   | the control of the first type listed other than `null`                                     |

The label is `title`, or the prop name, and the help text is the first sentence of `description`: the rest is for agents. The usual values of an `enum`
are shown in words, such as "Small" for `sm` and "Left" for `start`, and a value that is left out shows as its default. An optional prop left empty, or
a value equal to its default, is not stored. A list with a `default` starts from it, and is stored also when emptied.

The builder draws the page in the browser: `resources/js/components/builder/expand.ts` expands composites as `BlockRegistry::expand()` does, and `tests/fixtures/expand.json` holds the two together.
The [header, the footer and the templates](site.md#in-the-builder) of the site are edited with the same builder: `resources/js/components/builder/root.ts` says whose blocks are open.

`POST /admin/pages/check` takes the `path` and the `blocks` as they are on screen and answers `{"violations": [], "warnings": []}`, as `validate_page` does over MCP. It stores nothing. The builder asks it shortly after each change.
With `fields`, any of `title`, `seo_title`, `path`, `description` and `share_image`, and the `id` of the page when it has one, the answer also has `fields`: why a save would refuse each of these, by name.

`GET /admin/pages/{id}/revision` and `GET /admin/site/revision` take the `revision` that an editor holds, and answer `{"revision": 5, "change": null}`: the current one, or null for a page that is gone. When it is newer than the one held,
`change` is the last entry of the history. Asking does not count as using the session, so a screen that nobody uses still signs out.

Leaving with changes that are not saved asks first, also with Back and Forward. Two cases do not ask: Back and Forward in Safari, and in Firefox when Back or Forward opened the screen. There the browser does not say reliably
how far it goes. Closing or reloading the tab shows the question of the browser itself.

## Not built yet

- Saying which versions are older than the page they translate, or comparing the two side by side.
- Taking the links of a page to the versions in the other language when it is translated.
- A redirect from the current path when restoring an old state changes it: [write it by hand](#redirects).
- A redirect from any other query, such as `/index.php?id=12`, to another site, or from every path that starts the same way.
- Changing a proposed version in the builder before accepting it, accepting a part of it, or telling the agent why it was refused.
- Seeing the content of an old state, or what differs from the current one, before restoring it.
