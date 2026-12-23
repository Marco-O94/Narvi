# Site settings, theme, header and footer

What every page of the public site shares. It is stored in the `settings` table, one row per key, and read and written
through `App\Site`.

| Field               | Key in `settings`        | Meaning                                                                                                              | Default         |
| ------------------- | ------------------------ | -------------------------------------------------------------------------------------------------------------------- | --------------- |
| `name`              | `site.name`              | The name of the site, 255 characters at most                                                                         | `APP_NAME`      |
| `description`       | `site.description`       | The meta description of pages that have none, 500 characters at most, or null                                        | null            |
| `language`          | `site.language`          | The language of the content, as a BCP 47 tag: `en`, `it`, `pt-BR`                                                    | `APP_LOCALE`    |
| `share_image`       | `site.share_image`       | The image shown with a link to a page that has none of its own: an address of the [media library](media.md), or null | null            |
| `discourage_search` | `site.discourage_search` | Asks search engines to leave every page out: for a site that is not ready                                            | `false`         |
| `header`            | `site.header`            | A list of blocks, shown above the content of every page                                                              | an empty list   |
| `footer`            | `site.footer`            | A list of blocks, shown below the content of every page                                                              | an empty list   |
| `theme`             | `site.theme`             | The [look](#theme) of every public page: colours, fonts, corners and spacing                                         | [below](#theme) |

`site.revision` in the same table counts the changes, from 0: see [Revisions and history](#revisions-and-history).

There is no draft: a change is public at once, on every page.

## What a visitor gets

- The page is the header blocks in `<header>`, the blocks of the page in `<main>`, and the footer blocks in `<footer>`.
  An empty header or footer adds nothing, and a page with the [layout](pages.md#layout) `blank` has only `<main>`.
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

## Theme

The theme is the look of every block, chosen once for the site. A block has no colour or font of its own: a page that needs
another look needs another theme. It is data, never CSS: each choice is one of a list, or a colour of six digits.

| Field          | Values                                                                                                                             | Default              |
| -------------- | ---------------------------------------------------------------------------------------------------------------------------------- | -------------------- |
| `primary`      | `light` and `dark`, a colour each: what a visitor presses, and the text that stands out                                            | `#fd9401` in both    |
| `band`         | `light` and `dark`, a colour each: the background of the sections and the cards that use `primary`                                 | `#111f37`, `#1a2a47` |
| `neutral`      | `warm`, `cool` or `plain`: the backgrounds, texts and borders                                                                      | `warm`               |
| `font_heading` | The font of the titles, one of [the list](#fonts)                                                                                  | `instrument-sans`    |
| `font_body`    | The font of the rest, from the same list                                                                                           | `instrument-sans`    |
| `radius`       | `none`, `sm`, `md` or `lg`: the corners                                                                                            | `md`                 |
| `density`      | `compact`, `comfortable` or `spacious`: the space above and below in a section, in a card, and between blocks. Text keeps its size | `comfortable`        |

`schemas/theme.json` describes it. All seven fields are always stored. A theme that this version cannot show is logged, at most once an hour, and the default takes its place.

`App\Theme` derives everything else: the text on a button, the button under the pointer, a shade of the main colour that can be read as text, and all
that is inside a band. A band of about the colour of the button inverts the button. The result is a set of custom properties, which each public page holds in a `<style>` and which replace the defaults of `resources/css/app.css`. The default
theme adds nothing to the page. The panel keeps its own look, but its previews of blocks follow the theme.

### Contrast

A theme is refused, with the rule `contrast`, when a text would have a contrast under 4.5:1 or the border of a field under 3:1, as
[WCAG](https://www.w3.org/TR/WCAG22/#contrast-minimum) defines it. Any main colour passes, because what is derived from it adapts. A band of a middle tone does not: no text is
readable enough on it. The message gives the nearest shade that passes:

```json
{
    "file": "theme",
    "path": "/band/light",
    "rule": "contrast",
    "message": "Text on this colour, at the 80% strength of muted text, has a contrast of 3.5:1 and needs 4.5:1. The nearest shade that passes is #b92020.",
    "found": "#dc2626"
}
```

Two things are allowed, and `save_theme` names them in `warnings` with the rule `visibility`: a main colour so close to the background that a button hardly shows, although its text can be read, and one so close to
the band that buttons are inverted there. The panel does not say so: look at its preview, in light and in dark.

### Fonts

The site serves them itself, so a visitor asks nobody else for them, and a page declares only those of its theme. All are under the
[SIL Open Font License 1.1](https://openfontlicense.org).

| Sans serif                                                        | Serif                                            |
| ----------------------------------------------------------------- | ------------------------------------------------ |
| `instrument-sans`, `inter`, `figtree`, `manrope`, `space-grotesk` | `fraunces`, `source-serif-4`, `playfair-display` |

`npm run build` puts them in `public/build`. With a build older than the code, a page shows a font of the system in place of the missing one, and
the log says so, at most once an hour. Only `.woff2` files are built. Figures are all of the height of a capital letter, also in a font whose own go up and down. To add a font, add it to `vite.config.ts`, `schemas/theme.json` and `App\Theme`.

## Header and footer

Each is a list of [block instances](blocks.md#block-instance), checked by `PageValidator` with the same rules and limits
as [the blocks of a page](pages.md#validation). An `id` is unique in its own list only.

- Set them once, and do not repeat them in the blocks of a page. Only a page with the [layout](pages.md#layout) `blank` does not show them.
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

- **An agent** uses `get_site` and `save_site` of the [MCP server](mcp.md), and `get_theme` and `save_theme` for the theme. Only the keys sent change, and `header` and
  `footer` are each replaced as a whole.
- **`php artisan narvi:starter`** creates a first header and footer, with the pages they link to: see [install.md](install.md#narvistarter).
- **An administrator** uses `/admin/site`. It has seven sections: Identity, Theme, Header, Footer, Search and sharing, Redirects and
  History. Identity, Theme and Search and sharing are one form with one **Save**, whichever of them is open. The errors of a refused save are keyed by
  the setting and the path, such as `theme/band/light`, and the screen opens the first section that has one.
- **Header** and **Footer** open the [builder of a page](pages.md#editing-pages-in-the-admin-panel) on that list, at `/admin/site/header` and `/admin/site/footer`:
  see [In the builder](#in-the-builder).
- **Code** checks the text with `Site::rules()` and the lists and the theme with `Site::violations()`, compares the revision, then calls
  `Site::current()->save()` with only the keys to change.

### In the builder

The header and the footer are built like a page: the same library, drag, writing in place, settings, navigator, undo, keys, widths and preview. What differs follows from what they are:

- **There is no draft.** The button says **Save and publish**: visitors see the change at once, on every page. While something is left to fix it opens Checks and saves nothing, and the server refuses the same.
- A save sends one list and the revision, such as `{"header": [], "revision": 7}` to `PUT /admin/site/header`, and stores it as `save_site` does when it gets only that list. Nothing else changes, and a violation is keyed by the list and the path, such as `header/0/children/0/props/links`.
- A block outside a section stays there: only [a page](pages.md#blocks-outside-a-section) gets one around it. A block that is clicked in the library with nothing selected goes at the end of the last section, or of the
  `core/stack` that is all this section holds. When the list is empty, or a new block is put or dropped between two sections, it gets a section of its own.
  A block that is moved out of its section stands without one.
- The way to a second section is the plus that shows at the end of the last one, the Section of the library and the menu of a block. The space under the header is of the page.
- There is no Page tab: path, layout, publishing and search are of a page.
- The other one of the two is shown and locked, and a click leads to its builder. Between them is a note in the place of the page.
- **History** is that of the site. Restoring a state brings back all the settings, not only this list.
- `POST /admin/pages/check` with `"part": "header"` or `"footer"` checks the blocks without the section that a page would add.

`App\Rules\LanguageTag` checks that the tag is well formed, not that the language exists.

## Revisions and history

They work as [those of a page](pages.md#revisions-and-history): each write carries the revision it is based on, is refused as a conflict when the
site has changed since, and stores the state before it. The last 50 are kept. The eight settings share one revision, so a change
of the footer conflicts with one of the name.

An administrator restores a state under **History** in `/admin/site` or in the builder of the header or the footer, an agent with `restore_site_revision`. It brings back the eight settings together,
and is refused when a block of the old header or footer, or the old theme, is no longer valid. A state from before the themes existed brings back the default one. A share image that was deleted since is left out of the pages.
Redirects are not settings, and have no history.

`Site::save()` locks and compares the revision that `Site::current()` read. Never write the `site.*` keys another way.

## Not built

- More than one theme, a theme for one page, or fonts and neutral colours that are not in the lists.
- More than one language, or a header or footer that differs between pages.
- Words of the "Page not found" page in the language of the site: it is in English.
- Marking the link of the current page in `core/nav`: a block does not know the address of the page.
