# Site settings, header and footer

What every page of the public site shares. It is stored in the `settings` table, one row per key, and read and written
through `App\Site`.

| Field         | Key in `settings`  | Meaning                                                                       | Default       |
| ------------- | ------------------ | ----------------------------------------------------------------------------- | ------------- |
| `name`        | `site.name`        | The name of the site, 255 characters at most                                  | `APP_NAME`    |
| `description` | `site.description` | The meta description of pages that have none, 500 characters at most, or null | null          |
| `language`    | `site.language`    | The language of the content, as a BCP 47 tag: `en`, `it`, `pt-BR`             | `APP_LOCALE`  |
| `header`      | `site.header`      | A list of blocks, shown above the content of every page                       | an empty list |
| `footer`      | `site.footer`      | A list of blocks, shown below the content of every page                       | an empty list |

There is no draft and no history: a change is public at once, on every page.

## What a visitor gets

- The page is the header blocks in `<header>`, the blocks of the page in `<main>`, and the footer blocks in `<footer>`.
  An empty header or footer adds nothing.
- The title is `<page title> · <site name>`, or only the name on a home page whose title is the name of the site.
- The meta description is the one of the page, or that of the site. With neither, there is no tag.
- `<html lang>` is the language of the site. The admin panel and the sign-in pages stay in the language of the application.
- All of this is in the HTML that the server sends, so it needs no JavaScript. The blocks need it, unless [server-side
  rendering](install.md#server-side-rendering) is on.
- With no published page at `/`, a placeholder with the name of the site says that there is no home page yet. It shows
  neither the header nor the footer, and links to the admin panel only for a signed-in, approved user.

## Header and footer

Each is a list of [block instances](blocks.md#block-instance), checked by `PageValidator` with the same rules and limits
as [the blocks of a page](pages.md#validation). An `id` is unique in its own list only.

- Set them once, and do not repeat them in the blocks of a page.
- Put a `core/nav` in them for the links, inside a `core/section` that gives the margins. Give each `core/nav` a different
  `label`. For several groups of links side by side use a `core/columns`.
- Do not use a level 1 heading: that is the title of the page.
- A block that is no longer valid is logged and left out, as in a page. A block or an image used in the header or the
  footer cannot be removed from the site, as when a page uses it.

A header:

```json
[
    {
        "id": "top",
        "type": "core/section",
        "version": 1,
        "props": { "padding": "sm" },
        "children": [
            {
                "id": "main-nav",
                "type": "core/nav",
                "version": 1,
                "props": {
                    "label": "Main",
                    "links": [
                        { "label": "Home", "href": "/" },
                        { "label": "Contact", "href": "/contact" }
                    ]
                },
                "children": []
            }
        ]
    }
]
```

## Changing them

- **An agent** uses `get_site` and `save_site` of the [MCP server](mcp.md). Only the keys sent change, and `header` and
  `footer` are each replaced as a whole.
- **`php artisan narvi:starter`** creates a first header and footer, with the pages they link to: see [install.md](install.md#narvistarter).
- **An administrator** uses `/admin/site`, with the same block editor and preview as a page. The errors of a refused save
  are keyed by the list and the path, such as `header/0/children/0/props/links`.
- **Code** checks the text with `Site::rules()` and each list with `PageValidator`, then calls `Site::save()` with only
  the keys to change.

`App\Rules\LanguageTag` checks that the tag is well formed, not that the language exists.

## Not built

- More than one language, or a header or footer that differs between pages.
- Marking the link of the current page in `core/nav`: a block does not know the address of the page.
