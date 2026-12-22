# Pages

A page is a row of the `pages` table, model `App\Models\Page`. The public site shows it at its path.

| Field          | Type                | Meaning                                                                                                                                                                                         |
| -------------- | ------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `path`         | string, unique      | Where the page is. `/` is the home page. Unique outside the [trash](#the-trash). See [Paths](#paths)                                                                                            |
| `title`        | string, 255 at most | Shown in the browser tab, before the name of the site. It does not print a heading                                                                                                              |
| `description`  | text or null        | The meta description, or null for that of the [site](site.md). One or two sentences on what the visitor finds                                                                                   |
| `blocks`       | JSON list           | The content, without the [header and footer](site.md). See [Blocks](#blocks)                                                                                                                    |
| `share_image`  | string or null      | The image shown with a link to the page: an address of the [media library](media.md), or null for that of the site. JPEG or PNG, about 1200 × 630 pixels: some apps do not show the other types |
| `noindex`      | boolean             | Asks search engines to leave the page out, and takes it out of the [sitemap](site.md#search-engines-and-shared-links). Anyone with the link still sees it                                       |
| `published_at` | timestamp or null   | `null` means draft. See [Publishing](#publishing)                                                                                                                                               |
| `revision`     | integer             | Goes up by one with each change. See [Revisions and history](#revisions-and-history)                                                                                                            |
| `deleted_at`   | timestamp or null   | When the page went to [the trash](#the-trash)                                                                                                                                                   |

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

- Every field is required, also when empty: `"props": {}`, `"children": []`.
- `id` is 1 to 64 letters, digits, `-` or `_`, and unique in the whole page, at any depth. Keep the id of
  a block when you edit it or move it.
- Which blocks exist, the props they take and the children they accept: `/admin/blocks`, the MCP tool
  `list_blocks`, or `blocks/*/*/block.json` and `storage/app/blocks/*/*/block.json`.
- Store a composite as itself, never its tree. It is expanded each time the page is shown.
- An agent can send the composites that a page needs in the call that saves it: see [Composites with a page](mcp.md#composites-with-a-page). Such a page
  is checked by `Installer::install()`, with the same validator and the blocks as they will be.

## Validation

`Narvi\Core\Pages\PageValidator` is the single gate. Everything that writes `blocks`, or the [header or footer](site.md) of the site, calls it first and
stores nothing unless the answer is `[]`:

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
    "message": "The data should match one item from enum",
    "found": 9
}
```

| Rule                             | Meaning                                                                                                    |
| -------------------------------- | ---------------------------------------------------------------------------------------------------------- |
| the rules of `schemas/page.json` | The list is malformed, or longer than 200 blocks. When one fails, only these are reported                  |
| `storage`                        | The content holds a NUL character, or a number too large to represent. Reported alone                      |
| `unique`                         | Two blocks have the same `id`. Reported on the second one                                                  |
| `reference`                      | No block of that type is installed                                                                         |
| `version`                        | The instance names a version other than the installed one                                                  |
| `children`                       | The parent does not accept a child of that type                                                            |
| `size`                           | The page, once expanded, is more than 5000 blocks or 1 MB of props, or a block nests deeper than 64 levels |
| the rules of the block's `props` | A prop is missing, unknown or not valid                                                                    |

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
`/build`, is refused, and so are `/storage` and everything under it. `App\Rules\PagePath` checks all of this. It does not check that the path is free among the pages:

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
- An administrator also writes one by hand at `/admin/site`, and an agent with `add_redirect`: from a path to the path of a page. The first must be one that a page could
  take, with no page, drafts included, no route and no other redirect there. The second must be that of a page: not an address, a route or another redirect. In code: check with
  `Redirect::rules()`, then call `Redirect::add()`.
- Administrators see and delete them at `/admin/site`. Browsers ask again each time, so a redirect that is deleted or changes takes effect at once.

## Publishing

- `published_at` set: anyone can see the page. There is no scheduling: a date in the future publishes it now.
- Publishing checks the saved path and blocks again, with `Page::publicationViolations()`, and is refused with the
  violations when the page is no longer valid. A path that the application now uses has the rule `path`.
- `published_at` null: a draft. Its path answers 404.
- With no published page at `/`, the site shows a [placeholder](site.md#what-a-visitor-gets) there.

The public site checks the blocks again before showing them. A top-level block that is no longer valid, because
the block it uses was changed or removed, is logged as an error and left out, and the rest of the page is shown. So is one whose component fails in the
browser, with the error in the browser console only.

A new primitive block needs `npm run build` before a page that uses it can be shown. A composite does not.

## Revisions and history

Nobody overwrites a change they have not seen. A new page is at `revision` 1, and each change adds one. Every write, publishing and
deleting included, carries the revision it is based on. When the page has changed since, the write is refused as a
**conflict** and nothing is written:

- In the panel the editor says so and offers to reload. What was typed stays on screen until then.
- Over MCP the violation has the rule `conflict`: see [mcp.md](mcp.md#revisions-and-conflicts).

In code, compare the revision that the request was based on, then change the model:

```php
RevisionConflict::check('page', $request->integer('revision'), $page->revision);
$page->update($values);
```

`Page::save()`, `delete()`, `restore()` and `forceDelete()` lock the row and compare the revision again, so of two writers that read the same page only the
first one writes. They also keep the history. Never write to the table with a query: that skips both.

**History.** Each change stores the state before it, with who made the change (the user and, over HTTP MCP, the name of the access
token), when, and a summary such as `blocks changed` or `published`. A command and the local MCP server have no user. Saving
without changing anything adds nothing, also when the keys of the blocks come in another order. The last 50 states of each page are kept.

**Restoring** brings back a whole state: path, title, description, share image, blocks, and whether the page is public and hidden from search engines. So it can
publish or unpublish the page. It is a new change, with its own entry, so it can be undone too. The old state goes through the checks of
[publishing](#publishing), and is refused with the violations when a block it uses was removed or its path is taken.
An image that was deleted from the [media library](media.md) in the meantime does not come back: the history does not count as a use of it.

## The trash

Deleting a page, in the panel or with `delete_page`, moves it to the trash, at `/admin/pages/trash`. It is a change like the others: it carries the revision, adds one to it and stays in the history.

- **Nobody sees it**: its path and the redirects to it answer 404, and it is in no list, count or sitemap.
- **Its path is free** for a new page or a redirect.
- **Its images are not**: the [media library](media.md) does not delete an image that a page of the trash uses, because the page may come back. The blocks are free: one that only the trash uses can be
  removed or replaced.
- **Restoring** brings it back with its history, public or draft as it was, and with the redirects to it whose path nothing took. It goes through the checks of [publishing](#publishing): when another page
  or a route has its path, or a block is no longer valid, it is refused with the violations and stays in the trash. Any user who edits pages can do it.
- **Removing it for good**, with its history and its redirects, is for administrators only, in the panel and [over MCP](mcp.md#scopes).
- **After 30 days** it is removed for good, by a [scheduled task](install.md#requirements): `php artisan model:prune --model='App\Models\Page'`.

In code: `$page->delete()`, `$page->restore()` after `publicationViolations()`, `$page->forceDelete()`. `Page::query()` leaves the trash out, and `Page::onlyTrashed()` reads it.

## Editing pages in the admin panel

Any signed-in, verified and approved user edits pages at `/admin/pages`, 50 on each screen, searched by title or path. A new page is a draft: publish it from the
editor, once its changes are saved, or from the list. Unpublish it from the list. Saving a published page changes the public site at once.

The editor has three sections, with one Save for the first two: **Content**, the blocks, **Settings**, the title, the path and what search engines get, and **History**,
the last changes, each with a button that restores the state before it. A preview of what is open, saved or not, stays beside them.

The editor builds the form of a block from its `props` schema:

| Schema                                                          | Control                                                                 |
| --------------------------------------------------------------- | ----------------------------------------------------------------------- |
| `enum`, `const`                                                 | a select                                                                |
| `string` with `"format": "image"`                               | an input for the address, and a picker of the [media library](media.md) |
| `string` with another `format`, or a `maxLength` of 200 or less | a one-line input                                                        |
| any other `string`                                              | a text area                                                             |
| `boolean`                                                       | a checkbox                                                              |
| `integer`, `number`                                             | a number input                                                          |
| `object`                                                        | a group of fields, with Add and Remove when optional                    |
| `array`                                                         | a list of items, up to `maxItems`                                       |
| several types                                                   | the control of the first type listed other than `null`                  |

The label is `title`, or the prop name, and `description` is the help text. An optional prop left empty, or a
checkbox left at its default, is not stored. A list with a `default` starts from it, and is stored also when emptied.

The preview posts the unsaved blocks to `/admin/pages/preview`, which stores nothing. It answers with the expanded
tree, or with status 422 and the violations, the same way a refused save does: each key is `blocks` followed by the
path of the violation, such as `blocks/0/props/level`.

## Not built yet

- A redirect from the current path when restoring an old state changes it: [write it by hand](#redirects).
- Seeing the content of an old state, or what differs from the current one, before restoring it.
