# Pages

A page is a row of the `pages` table, model `App\Models\Page`. The public site shows it at its path.

| Field          | Type                | Meaning                                                                                                       |
| -------------- | ------------------- | ------------------------------------------------------------------------------------------------------------- |
| `path`         | string, unique      | Where the page is. `/` is the home page. See [Paths](#paths)                                                  |
| `title`        | string, 255 at most | Shown in the browser tab, before the name of the site. It does not print a heading                            |
| `description`  | text or null        | The meta description, or null for that of the [site](site.md). One or two sentences on what the visitor finds |
| `blocks`       | JSON list           | The content, without the [header and footer](site.md). See [Blocks](#blocks)                                  |
| `published_at` | timestamp or null   | `null` means draft. See [Publishing](#publishing)                                                             |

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
block you expect is reported as `reference`, read the log, or run `php artisan narvi:verify` for one in `blocks/`.

## Paths

`/`, or segments of lowercase letters, digits and hyphens: `/about`, `/about/team`. No trailing slash, dots,
underscores or uppercase letters, and 255 characters at most. A parent page does not have to exist.

A path that the application already answers, such as `/login`, or that is a file or directory in `public/`, such as
`/build`, is refused, and so are `/storage` and everything under it. `App\Rules\PagePath` checks all of this. It does not check that the path is free among the pages:

```php
'path' => ['required', new PagePath, Rule::unique('pages')->ignore($page)],
```

Pages are served by the fallback route, so an application route always wins. A route added later hides a page that
was already at its path.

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

## Editing pages in the admin panel

Any signed-in, verified and approved user edits pages at `/admin/pages`. A new page is a draft: publish it from the
list. Saving a published page changes the public site at once.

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
