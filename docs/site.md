# Site settings, header and footer

What every page of the public site shares. It is stored in the `settings` table, one row per key, and read and written
through `App\Site`.

| Field               | Key in `settings`        | Meaning                                                                                                              | Default       |
| ------------------- | ------------------------ | -------------------------------------------------------------------------------------------------------------------- | ------------- |
| `name`              | `site.name`              | The name of the site, 255 characters at most                                                                         | `APP_NAME`    |
| `description`       | `site.description`       | The meta description of pages that have none, 500 characters at most, or null                                        | null          |
| `language`          | `site.language`          | The language of the content, as a BCP 47 tag: `en`, `it`, `pt-BR`                                                    | `APP_LOCALE`  |
| `share_image`       | `site.share_image`       | The image shown with a link to a page that has none of its own: an address of the [media library](media.md), or null | null          |
| `discourage_search` | `site.discourage_search` | Asks search engines to leave every page out: for a site that is not ready                                            | `false`       |
| `header`            | `site.header`            | A list of blocks, shown above the content of every page                                                              | an empty list |
| `footer`            | `site.footer`            | A list of blocks, shown below the content of every page                                                              | an empty list |

`site.revision` in the same table counts the changes, from 0: see [Revisions and history](#revisions-and-history).

There is no draft: a change is public at once, on every page.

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

## Search engines and shared links

All of it is made by the server, so it works without JavaScript and without server-side rendering. Every address in it
starts with [`APP_URL`](install.md#environment): when that is wrong, engines are sent to the wrong site.

| Where          | What                                                                                                                                                                                                                    |
| -------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `/sitemap.xml` | The published pages, without those with `noindex`, with the time of the last change. 50000 at most, the ones changed last                                                                                               |
| `/robots.txt`  | Keeps engines out of the panel and the sign-in pages, and names the sitemap unless `discourage_search` is on. A route answers, so a file `public/robots.txt` would hide it: do not add one                              |
| the head       | The canonical address, the Open Graph tags and the Twitter card: title, description, site name, address and image. The image is that of the page, or of the site, and its alternative text is that of the media library |

With `discourage_search` on, every page has `noindex`, also as the header `X-Robots-Tag`, and the sitemap is empty.
`/robots.txt` still lets engines read the pages: one that may not open a page never sees its `noindex`, and can list the address anyway.
It is a request, not a lock: anyone with the address still sees the site.

## Addresses without a page

A path with no published page answers with the [redirect](pages.md#redirects) left there, if any, or with the status 404 and a page that says so,
between the header and the footer of the site. Search engines are told to leave it out. A draft gives the same answer as nothing at all.

Under `/admin` and `/settings`, and on the sign-in pages, an error has a page of the panel instead: see [install.md](install.md#error-pages).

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
- **An administrator** uses `/admin/site`. It has six sections: Identity, Header, Footer, Search and sharing, Redirects and
  History. The first four are one form with one **Save**, whichever of them is open. Header and Footer use the same block editor
  and preview as a page. The errors of a refused save are keyed by the list and the path, such as
  `header/0/children/0/props/links`, and the screen opens the first section that has one.
- **Code** checks the text with `Site::rules()` and the lists with `Site::violations()`, compares the revision, then calls
  `Site::current()->save()` with only the keys to change.

`App\Rules\LanguageTag` checks that the tag is well formed, not that the language exists.

## Revisions and history

They work as [those of a page](pages.md#revisions-and-history): each write carries the revision it is based on, is refused as a conflict when the
site has changed since, and stores the state before it. The last 50 are kept. The seven settings share one revision, so a change
of the footer conflicts with one of the name.

An administrator restores a state under **History** in `/admin/site`, an agent with `restore_site_revision`. It brings back the seven settings together,
and is refused when a block of the old header or footer is no longer valid. A share image that was deleted since is left out of the pages.
Redirects are not settings, and have no history.

`Site::save()` locks and compares the revision that `Site::current()` read. Never write the `site.*` keys another way.

## Not built

- More than one language, or a header or footer that differs between pages.
- Words of the "Page not found" page in the language of the site: it is in English.
- Marking the link of the current page in `core/nav`: a block does not know the address of the page.
