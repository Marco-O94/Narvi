# Site settings, theme, header, footer and templates

What every page of the public site shares. It is stored in the `settings` table, one row per key, and read and written
through `App\Site`.

| Field                 | Key in `settings`          | Meaning                                                                                                                                                                     | Default         |
| --------------------- | -------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------- |
| `name`                | `site.name`                | The name of the site, 255 characters at most                                                                                                                                | `APP_NAME`      |
| `description`         | `site.description`         | The meta description of pages that have none, 500 characters at most, or null                                                                                               | null            |
| `language`            | `site.language`            | The language of the content, by a tag of the [closed list](#languages): `en`, `it`, `pt-BR`                                                                                 | `APP_LOCALE`    |
| `languages`           | `site.languages`           | The other [languages](#languages) that pages can have, by tag, each with its own `header` and `footer` when it has them                                                     | none            |
| `texts`               | `site.texts`               | The [translations](#one-header-for-all-the-languages) of the texts of `header`, `footer` and `templates`, by language and by text                                           | none            |
| `share_image`         | `site.share_image`         | The image shown with a link to a page that has none of its own: an address of the [media library](media.md), or null                                                        | null            |
| `discourage_search`   | `site.discourage_search`   | Asks search engines to leave every page out: for a site that is not ready                                                                                                   | `false`         |
| `icon`                | `site.icon`                | The [icon](#site-icon) of the site: a square image of the media library, 180 pixels or more on a side, or null                                                              | null            |
| `google_verification` | `site.google_verification` | The [code](#who-owns-the-site) that proves to Google who owns the site, or null                                                                                             | null            |
| `bing_verification`   | `site.bing_verification`   | The same for Bing                                                                                                                                                           | null            |
| `allow_ai_search`     | `site.allow_ai_search`     | Lets the crawlers of AI search read the site: see [AI crawlers](#ai-crawlers)                                                                                               | `true`          |
| `allow_ai_training`   | `site.allow_ai_training`   | Lets the crawlers that collect text to train AI models read the site                                                                                                        | `true`          |
| `person_publishes`    | `site.person_publishes`    | Refuses every call of the MCP server that would change what visitors see: see [mcp.md](mcp.md#a-person-publishes)                                                           | `false`         |
| `agents_send_markup`  | `site.agents_send_markup`  | Lets the tools of the MCP server take [markup blocks](mcp.md#a-markup-block), each of which waits for an administrator                                                      | `false`         |
| `agents_send_code`    | `site.agents_send_code`    | The same for [blocks with code](mcp.md#a-block-with-code)                                                                                                                   | `false`         |
| `runs_code_blocks`    | `site.runs_code_blocks`    | Gives visitors the [blocks with code](blocks.md#code-that-came-in-at-runtime) that came in at runtime and that an administrator approved. Without it they get the fallbacks | `true`          |
| `header`              | `site.header`              | A list of blocks, shown above the content of every page, unless its language has its own                                                                                    | an empty list   |
| `footer`              | `site.footer`              | A list of blocks, shown below the content of every page, unless its language has its own                                                                                    | an empty list   |
| `templates`           | `site.templates`           | What goes [around the content of some pages](#templates-of-pages), such as every article: the blocks of each template that was saved, by its name                           | none            |
| `theme`               | `site.theme`               | The [look](#theme) of every public page: colours, fonts, corners, spacing and texture                                                                                       | [below](#theme) |

`site.revision` in the same table counts the changes, from 0: see [Revisions and history](#revisions-and-history).

There is no draft: a change is public at once, on every page.

## What a visitor gets

- The page is the header blocks in `<header>`, the blocks of the page in `<main>`, with those of its [template](#templates-of-pages) around them when it has one, and the footer blocks in `<footer>`.
  An empty header or footer adds nothing, and a page with the [layout](pages.md#layout) `blank` has only `<main>`.
- When there is a header, the first link of the page leads to `<main>`. It shows when the keyboard reaches it. Its words are in the language of the page, as those of a [page that does not exist](#addresses-without-a-page).
- The title is the page's [title for search engines](pages.md#title-for-search-engines), or `<page title> · <site name>`, or only the name on a home page whose title is the name of the site.
- The meta description is the one of the page, or that of the site. With neither, there is no tag.
- `<html lang>` is the [language](#languages) of the page. The admin panel and the sign-in pages have [their own](panel-language.md), which each person chooses.
- All of this is in the HTML that the server sends, so it needs no JavaScript. The blocks need it, unless [server-side
  rendering](install.md#server-side-rendering) is on.
- With no published page at `/`, a placeholder with the name of the site says that there is no home page yet. It shows
  neither the header nor the footer, and links to the admin panel only for a signed-in, approved user.

## Languages

`language` is that of the site. `languages` holds the others, for a site that says the same in more than one, and a [page](pages.md#languages) is in one of them or in that of the site.

```json
{
    "language": "it",
    "languages": { "en": { "header": [], "footer": [] }, "de": {} }
}
```

- **A closed list.** A language is one of `schemas/languages.json`: the tags of ISO 639-1, and the common ones with a region or a script, such as `pt-BR`, `en-GB` and `zh-Hant`, each with its name. The panel gives them to choose from, searched by name or by tag. `App\Rules\LanguageTag` refuses any other, in the panel and in `save_site`, and the message lists those that exist. A tag that a site has from before the list keeps working and is shown as it is, also when an old state brings it back.
- **One header and one footer, or one for each.** A language without a `header` or a `footer` shows that of the site, [in that language](#one-header-for-all-the-languages). One that has its own shows that, and an empty list shows none.
- **Addresses in order.** The pages in the language of the site are at the root, and those in another one usually under its tag: `/chi-siamo` and `/en/about`, with `/en` for its home page. The panel and the MCP server propose it, and nothing forces it: see [pages.md](pages.md#languages).
- **What Narvi says itself** follows the language of the page: `<html lang>`, the words of `lang/<language>/site.php`, `inLanguage` in the structured data, `Content-Language` of its Markdown, and the errors of the contact form. `/llms.txt` lists the pages of each language under a title of its own, such as "Pages in English". `og:locale` is there on a site with more than one language, for a tag that names a country, such as `pt-BR`.
- **The description of the site is in its language**, so a page in another one has a description only when it has its own.
- **Changing it.** The block [`core/language-switch`](blocks.md#the-change-of-language) in the header leads to the same page in each other language, or else to its home page. Put it in the header of the site and in that of each language that has its own. Nothing in it is written by hand, so the same block is right in all of them.
- **hreflang.** The published versions of a page that search engines may list name all of them, in the head and in `/sitemap.xml`. `x-default`, for a visitor of any other language, is the version in the language of the site, or the oldest one without it. A page of a module names those that [the module knows](modules.md#translationsmodule-pathin), in the head only.
- **A hint to visitors.** When the browser of a visitor prefers another language that the page is in, a line above the header says so: "This page is also in Italiano", with a link to it and a button that closes it. The page always comes in the language of its address, the same for everybody: the browser decides once it has loaded, from `navigator.languages`, so it needs JavaScript. Nothing is stored until the visitor closes the line, and then only that, until the tab is closed. A page with the [layout](pages.md#layout) `blank` does not have it. The words are `also_in` of `lang/<language>/site.php`, and `resources/js/blocks/language-hint.tsx` shows them.
- **An address without a page** answers in the language of the public pages that share the longest start of its path: `/en/nothing` in English when a page in English is at `/en` or under it. Otherwise in that of the site. The button of that page leads to the home page of the language, when it is tied to the one at `/` and public.
- **A language that a page uses cannot be removed**, nor become that of the site: change or delete those pages first. Restoring an old state of the settings keeps the languages that came after it. A page in the trash is not counted: when its language became that of the site, it comes back as one in the language of the site.

An administrator adds them under Identity in `/admin/site`, where each has a link to the builder of its header and of its footer. The builder starts from what the pages of that language show now, and the first save gives the language its own. A composite that holds a translated text or a link to a page itself, and not in its props, is there as the blocks it is made of, so that all of them can be changed. Under the name of a language is how many texts of the header and of the footer are translated, with a link to them. An agent uses `languages` and `texts` of `save_site`.

In code, `Site::current()->in($page->language)` is the site as a page in that language shows it: its `language`, `header` and `footer`. Never save that object. Its `borrowed()` names those that are of the site: `App\SiteFrame` gives them in the language. `languageOf('/en/x')` gives the language of a path, `Site::home('en')` the path of the public home page in a language, `allLanguages()` all of them, and `lists()` every header and footer.

### One header for all the languages

The header and the footer are built once, in the language of the site, and `texts` holds what they say in the others:

```json
{ "en": { "Chi siamo": "About us", "Contatti": "Contact" } }
```

- **A text by itself.** The key is the text exactly as the block has it, so the translation follows it when the block moves, and is used wherever that text is in the header, the footer or a [template](#templates-of-pages). When somebody changes the text, it shows as it is until it is translated again.
- **What counts as a text** is what visitors can read or hear: also the label of a navigation, an alternative text, what a composite holds itself, and the words that a block writes when a prop is left out, such as "Show the map". Not an address, a choice from a list, an anchor or a code. A block with [live data](blocks.md#blocks-with-live-data) answers in the language of the page already.
- **A text without a translation** shows as the site has it: right for a name or a telephone number. The panel counts them, and `untranslated` of `get_site` lists them.
- **A key that is no text there**, such as `chi siamo` for `Chi siamo`, is stored for when that text comes, and shows nowhere. `save_site` names it in its [`warnings`](mcp.md#warnings).
- **The links need nothing.** On each view, one to the path of a page leads to the public version in the language of the page around it, with its `?` and its `#`, and one to a [page of a module](modules.md#translationsmodule-pathin) where the module says. So does a link inside a text. One without a version stays as it is, and so does one to a [redirect](pages.md#redirects) or written with `https://`.
- **Each translation is checked** as the prop that holds the text, such as for its length, when it is written. One that no longer fits, because its text is now in another block, stays.
- The language of the site is never changed by it, and neither is a list that a language has of its own: also what a composite holds itself is there as the composite has it.
- It is a setting like the others, so it has their revision and their history. A language that was added since a state of the history keeps its translations when that state comes back.

An administrator writes them at `/admin/site/texts?language=en`, which **Other languages** in Identity leads to. An empty field is a text without a translation. `App\BlockTexts` reads and writes the texts and the links of blocks.

## Search engines and shared links

The text of the pages reaches a reader without JavaScript only with [server-side rendering](install.md#server-side-rendering). When it is off or does not answer, the Site page says so next to
**Hide the whole site from search engines**.

What follows is made by the server, so it works without JavaScript and without server-side rendering. Every address in it
starts with [`APP_URL`](install.md#environment): when that is wrong, engines are sent to the wrong site.

| Where          | What                                                                                                                                                                                                                                                                                                                                                                                                                                                                   |
| -------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `/sitemap.xml` | The published pages, without those with `noindex`, with the time of the last change, then the addresses that [modules](modules.md#sitemapmodule-addresses) add. 50000 at most, the pages changed last first. A page with versions in other [languages](#languages) names them all                                                                                                                                                                                      |
| `/robots.txt`  | Keeps engines out of the panel and the sign-in pages, and names the sitemap unless `discourage_search` is on. A route answers, so a file `public/robots.txt` would hide it: do not add one                                                                                                                                                                                                                                                                             |
| the head       | The versions in other [languages](#languages), as `hreflang`, also of the pages of a module                                                                                                                                                                                                                                                                                                                                                                            |
| the head       | The canonical address, the Open Graph tags and the Twitter card: title, description, site name, language, address and image. `og:type` is `website` unless a [module](modules.md#headmodule-head) says otherwise. For `?page=2` of a [list in parts](blocks.md#blocks-with-live-data) the address has it too. The image is the [JPEG copy](media.md#image-for-shared-links) of that of the page, or of the site, and its alternative text is that of the media library |
| the head       | [Structured data](#structured-data) in the vocabulary of schema.org                                                                                                                                                                                                                                                                                                                                                                                                    |

With `discourage_search` on, every page has `noindex`, also as the header `X-Robots-Tag`, and the sitemap is empty.
`/robots.txt` still lets engines read the pages: one that may not open a page never sees its `noindex`, and can list the address anyway.
It is a request, not a lock: anyone with the address still sees the site.

### Structured data

`App\StructuredData` puts one `<script type="application/ld+json">` in the head of each public page. It is made from the data above, so nobody writes it by hand and it cannot say what the page does not.

| Node             | On                                                         | Says                                                                           | `@id`                  |
| ---------------- | ---------------------------------------------------------- | ------------------------------------------------------------------------------ | ---------------------- |
| `WebSite`        | the home page                                              | Name, address, language                                                        | `<APP_URL>/#website`   |
| `WebPage`        | every page                                                 | Title (that of a shared link), description, address, language, the share image | `<address>#webpage`    |
| `BreadcrumbList` | a page under a public one. The home page is above them all | Titles and addresses, from the home page to this one                           | `<address>#breadcrumb` |

- A parent in the path that is missing, a draft, `noindex` or in another language is left out.
- A page with `noindex`, a site with `discourage_search` and a page that does not exist have none of it.
- There is no date: `updated_at` also changes when somebody only moves a block.
- A [module](modules.md#structureddatamodule-data) adds its own nodes. The [search engines module](modules.md#business-facts) says who runs the site, and the questions and answers of a page. The [articles module](modules.md#the-articles-module) says who wrote a page and on which days.

### AI crawlers

Some companies use one crawler for each purpose, so there is a choice for each. Both are on unless changed. `Google-Extended` and `Applebot-Extended` are only names in this file: Googlebot and Applebot read the site as before, for their search engines.

| Setting             | Crawlers                                                                                                   | When it is off                                  |
| ------------------- | ---------------------------------------------------------------------------------------------------------- | ----------------------------------------------- |
| `allow_ai_search`   | `OAI-SearchBot`, `Claude-SearchBot`, `PerplexityBot`                                                       | The site is less visible, or absent, in answers |
| `allow_ai_training` | `GPTBot`, `ClaudeBot`, `Google-Extended`, `CCBot`, `Applebot-Extended`, `Bytespider`, `meta-externalagent` | The content is not used for future models       |

With `allow_ai_search` off the site also has no [pages as Markdown](#pages-as-markdown).

What is off becomes a group of `/robots.txt` that closes the whole site to those names. The others have no group of their own, so they follow the one for everybody, which
keeps them out of the panel. What opens a page because a person asked for it, such as `ChatGPT-User`, is left alone. This too is a request: a crawler may ignore it. The names, with the pages of the companies, are in `Site::AI_CRAWLERS`, and the panel shows them.

### Pages as Markdown

`/about.md` answers with the public page `/about` as Markdown, and `/index.md` with the home page. `/llms.txt` lists them, with the title and the description of each, in the form of [llmstxt.org](https://llmstxt.org).
They are for the AI services and the agents that read a site without a browser. Google [does not use them](https://developers.google.com/search/docs/fundamentals/ai-optimization-guide), and no measured benefit elsewhere is known.

- The answer holds the content, with its [template](#templates-of-pages), and not the header and the footer. When no block is a title of level 1, the title of the page comes first.
- It has `X-Robots-Tag: noindex` and names the page as the canonical address in the header `Link`, so it does not compete with the page. `/llms.txt` has the `noindex` too.
- Each block says [what its props are](blocks.md#the-role-of-a-prop). One that does not gives its texts one after the other. A form, the frame of a map or of a video and the credit of an image are left out.
- A block with [live data](blocks.md#blocks-with-live-data) gives what it shows at that moment.
- **The pages of a module are not there**: `/shop/chair.md` answers 404, unless the module [answers it](modules.md#a-public-page-of-the-module). Those that it does, with a `title` in its [sitemap](modules.md#sitemapmodule-addresses), are in `/llms.txt` under the name of the module.
- A draft and a page with `noindex` have none. With `discourage_search` on or `allow_ai_search` off, no page has one and `/llms.txt` answers 404. The crawlers for training follow `/robots.txt`, which closes these addresses with the rest.
- A [redirect](pages.md#redirects) from an address such as `/about.md` wins. The Markdown of a page at `/index` is not there, because its address is that of the home page.
- A route answers for `/llms.txt`, so a file in `public/` would hide it: do not add one.

`Narvi\Core\Pages\Markdown` writes it.

### Site icon

`icon` is what browser tabs, search results and the home screen of a phone show for the public site. A save makes two PNG copies of it, of 48 and 180 pixels, next to the image as
`<file>-icon-<side>.png`. When they cannot be made the reason goes to the log and the page names the image itself, as it does for an animation. [`narvi:media:variants`](media.md#smaller-copies) makes those that are missing.
Without an icon the site shows `public/favicon.ico` and `public/apple-touch-icon.png`, and so does the panel, always.

### Who owns the site

Google Search Console and Bing Webmaster Tools give a tag to put in the page. `google_verification` and `bing_verification` take only its code, what is between the quotes of `content`: letters, digits, `-`, `_`
and `=`, 255 at most. A whole tag is refused. Every public page then has the tag, also the placeholder of a site without a home page.

## Addresses without a page

A path with no published page answers with the [redirect](pages.md#redirects) left there, if any, or with the status 404 and a page that says so,
between the header and the footer of the site. Its words are in the [language](#languages) of the pages near it when `lang/<language>/site.php` exists, which today is so for `en` and `it`: `it-CH`
uses that of `it`. Otherwise they are in English, and marked as such. Search engines are told to leave it out. When a redirect says that the page is [gone for good](pages.md#redirects), the status is 410 and the words say that the page was removed. A draft gives the same answer as nothing at all.

A 404 of the public site sends the event `App\Events\AddressNotFound`: see [modules.md](modules.md#a-missing-address). The search engines module [lists them](modules.md#missing-addresses).

Under `/admin` and `/settings`, and on the sign-in pages, an error has a page of the panel instead: see [install.md](install.md#error-pages).

## Theme

The theme is the look of every block, chosen once for the site. No block of Narvi has a colour or a font of its own. A page without the header and the footer of the site can have
[a theme of its own](pages.md#a-look-of-its-own). A [markup block](blocks.md#markup-blocks) reads the variables of the theme, and can write a colour that does not follow it. It is data, never CSS: each choice is one of a list, or a colour of six digits.

| Field           | Values                                                                                                                                                  | Default              |
| --------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------- |
| `primary`       | `light` and `dark`, a colour each: what a visitor presses, and the text that stands out                                                                 | `#fd9401` in both    |
| `band`          | `light` and `dark`, a colour each: the background of the sections and the cards that use `primary`                                                      | `#111f37`, `#1a2a47` |
| `neutral`       | `warm`, `cool` or `plain`: the backgrounds, texts and borders                                                                                           | `warm`               |
| `background`    | `light` and `dark`, a colour or `null` each: the page of a design that has its own. `null` leaves it to `neutral`                                       | `null` in both       |
| `text`          | The same for the texts                                                                                                                                  | `null` in both       |
| `font_heading`  | The font of the titles, one of [the list](#fonts)                                                                                                       | `instrument-sans`    |
| `font_body`     | The font of the rest, from the same list                                                                                                                | `instrument-sans`    |
| `radius`        | `none`, `sm`, `md` or `lg`: the corners                                                                                                                 | `md`                 |
| `density`       | `compact`, `comfortable` or `spacious`: the space above and below in a section, in a card, and between blocks. Text keeps its size                      | `comfortable`        |
| `texture`       | `none`, or `paper`: a fine grain behind the pages. A section with a background covers it                                                                | `none`               |
| `texture_image` | `light` and `dark`, the `src` of an image of the [library](media.md) or `null` each: it repeats at its own size behind the pages, in place of `texture` | `null` in both       |

`schemas/theme.json` describes it. A field that says nothing (`background`, `text`, `texture` and `texture_image` with their defaults) is not stored, and a theme from before it existed is read with that default. A theme that this version cannot show is logged, at most once an hour, and the default takes its place.

`App\Theme` derives everything else: the text on a button, the button under the pointer, a shade of the main colour that can be read as text, and all
that is inside a band. A band of about the colour of the button inverts the button. The result is a set of custom properties, which each public page holds in a `<style>` and which replace the defaults of `resources/css/app.css`. The default
theme adds nothing to the page. The panel keeps its own look, but its previews of blocks follow the theme.

### The colours of a design

A design that comes with its own paper and ink has them in `background` and `text`, and everything else follows: cards, menus, muted texts, borders, the frames of the fields and the texts of errors are
derived from the two. Each mode is apart, so a site can keep the usual dark theme, or have the same light page in both modes. What decides whether light or dark shades are derived is the colour itself, and not the name of the mode.

The image of `texture_image` is drawn dot for dot, from its [copy](media.md) where there is a lighter one, repeats in both directions and lies under every block without a background. Windows with the look `bare` and the menu of a navigation with the look `icon` have it too, and a markup block can draw it with `background-image: var(--texture)`.

### Contrast

A theme is refused, with the rule `contrast`, when a text would have a contrast under 4.5:1 or the border of a field under 3:1, as
[WCAG](https://www.w3.org/TR/WCAG22/#contrast-minimum) defines it. Any main colour passes, because what is derived from it adapts. A band or a page of a middle tone does not: no text is
readable enough on it. Of a `text` and a `background` that do not go together, the message is about the `text`. The message gives the nearest shade that passes, and the panel has a button that takes it:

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

A page with a [theme of its own](pages.md) takes the rest from that of the site, so a change here can make its text hard to read. It is saved all the same, or one page would hold back the whole site: `save_theme` names those pages in `warnings` with the rule `page`, and the panel after the save. Visitors see them so until somebody saves them with other colours.

The grain of `paper` is darker than the background in the light theme and lighter in the dark one. On average it stays between the background and the colour of `muted`, on which every text is checked, so it lowers no contrast below the limit.

A `texture_image` is measured: Narvi averages it in 16 by 16 parts, and refuses it, with the same rule, when a text would have less than 4.5:1 on any of them. A light paper is thus refused in the dark theme: leave it out there. Small dark marks
in an even paper pass, because only the averages count. An image that cannot be read, such as an animated one or one whose file is gone, is refused with the rule `image`.

### Fonts

The site serves them itself, so a visitor asks nobody else for them, and a page declares only those of its theme. All are under the
[SIL Open Font License 1.1](https://openfontlicense.org).

| Sans serif                                                                                                                   | Serif                                                                                                            | Monospace        |
| ---------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------- | ---------------- |
| `instrument-sans`, `inter`, `figtree`, `manrope`, `space-grotesk`, `dm-sans`, `plus-jakarta-sans`, `outfit`, `ibm-plex-sans` | `fraunces`, `source-serif-4`, `playfair-display`, `newsreader`, `lora`, `cormorant-garamond`, `dm-serif-display` | `jetbrains-mono` |

Each has the weights 400, 500 and 600, but `dm-serif-display`, which has only 400: titles in it are not bold. `App\Theme` says when each fits, and `get_theme` gives it in `options`.

`npm run build` puts them in `public/build`. With a build older than the code, a page shows a font of the system in place of the missing one, and
the log says so, at most once an hour. `narvi:doctor`, the dashboard, the theme in the panel and the `warnings` of `save_theme` say so too, with the rule or the name `fonts`. On a development machine that happens when the server of
`npm run dev` started before a font was added, or lost `public/fonts-manifest.dev.json`: stop it and start it again. Only `.woff2` files are built. Figures are all of the height of a capital letter, also in a font whose own go up and down. To add a font, add it to `vite.config.ts`, `schemas/theme.json` and `App\Theme`.

## Header and footer

Each is a list of [block instances](blocks.md#block-instance), checked by `PageValidator` with the same rules and limits
as [the blocks of a page](pages.md#validation). An `id` is unique in its own list only.

- Set them once, and do not repeat them in the blocks of a page. Only a page with the [layout](pages.md#layout) `blank` does not show them.
- Put a `core/nav` in them for the links, inside a `core/section` that gives the margins. Give each `core/nav` a different
  `label`. For several groups of links side by side use a `core/columns`.
- With more than two links set `fold` of the `core/nav` to `phone`: on a phone they go behind a menu button, whose text is `menuLabel`. Write it on a site with more than one language, so that it is among the texts to translate.
- On a site with more than one [language](#languages) write them once, [translate the texts](#one-header-for-all-the-languages), and add a `core/language-switch`, such as beside the links in a `core/stack` with the direction `row`.
- Do not use a level 1 heading: that is the title of the page.
- A block that is no longer valid is logged and left out, as in a page, and one of a [module](modules.md#on-and-off) that is off is left out. A block or an image used in the header or the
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

## Templates of pages

A template is a list of blocks that goes around the content of some pages, inside the header and the footer. It is built once, and a change shows at once on every page that is inside it. A module says [which templates there are and which pages are inside](modules.md#pagetemplatemodule-name-title-route-blocks-wears-example). Today there is one, `articles/article`, for [the articles](modules.md#the-template).

- **The place of the content** is the block `core/page-content`: once, at the top level, and not inside another block, also not inside a composite. What stands before it shows above the blocks of the page, and what stands after it below them. Without it the rule is `template`.
- **Until somebody saves one**, the pages have the template that comes with the module, in their own language.
- **A saved one is the same in every language**, with its texts [translated](#one-header-for-all-the-languages) by `texts`, also in a language with a header of its own. The words that are still those of the module show as the module writes them in the language of the page. Any other text shows as the site has it until it is translated, so look at `untranslated` after a save.
- **A page with the [layout](pages.md#layout) `blank` never shows it**, whatever the module says: the page holds everything.
- It is not a [`layout`](pages.md#layout), one value of which is also called `template`: that is about the header and the footer.
- Its blocks are checked like those of a page, with the same limits. The template and the page are two lists, each with its own ids: an [action](blocks.md#actions-between-blocks) never goes from one to the other.
- Visitors, `/about.md`, the [structured data](#structured-data) and the SEO check get the page with its template. The content is stored without it, so its history, its date and its [proposed version](pages.md#a-proposed-version) do not change with the template.
- While its module is off the template is around no page. It stays stored, and comes back with the module.

In code, `App\SiteFrame` puts it around a page: `around($page)` gives what stands before and after, `dress($page)` all the blocks, and `templateOf($page)` the name.

## Changing them

- **An agent** uses `get_site` and `save_site` of the [MCP server](mcp.md), and `get_theme` and `save_theme` for the theme. Only the keys sent change, and `header` and
  `footer` are each replaced as a whole, and so is each template that `templates` names. `null` there goes back to the one of the module.
- **`php artisan narvi:starter`** creates a first header and footer, with the pages they link to: see [install.md](install.md#narvistarter).
- **An administrator** uses `/admin/site`. It has seven sections: Identity, Theme, Header, Footer, Search and sharing, Redirects and
  History. They stay in sight, in a column or on a small window in a row, and each has an address: `/admin/site#identity`, `#theme`, `#search`, `#redirects` and `#history`, while `#header` and `#footer` lead to their builder. The icon and **Only a person changes what visitors see** are under Identity, and the AI crawlers and the verification codes under Search and sharing. Identity, Theme and Search and sharing are one form with one **Save**, whichever of them is open. The errors of a refused save are keyed by
  the setting and the path, such as `theme/band/light`, and the screen opens the first section that has one.
- **Header** and **Footer** open the [builder of a page](pages.md#editing-pages-in-the-admin-panel) on that list, at `/admin/site/header` and `/admin/site/footer`:
  see [In the builder](#in-the-builder).
- **A template** opens in the same builder, for administrators, at `/admin/site/templates/<module>/<name>`: from the menu of its module, or with a click on it around a page.
- **Code** checks the text with `Site::rules()` and the lists and the theme with `Site::violations()`, compares the revision, then calls
  `Site::current()->save()` with only the keys to change.

### In the builder

The header and the footer are built like a page: the same library, drag, writing in place, settings, navigator, undo, keys, widths and preview. What differs follows from what they are:

- **There is no draft.** The button says **Save and publish**: visitors see the change at once, on every page. While something is left to fix it opens Checks and saves nothing, and the server refuses the same.
- The header and the footer of another [language](#languages) are at `/admin/site/header?language=en`. Their list goes into `languages`, and the rest is the same.
- A save sends one list and the revision, such as `{"header": [], "revision": 7}` to `PUT /admin/site/header`, and stores it as `save_site` does when it gets only that list. Nothing else changes, and a violation is keyed by the list and the path, such as `header/0/children/0/props/links`.
- A block outside a section stays there: only [a page](pages.md#blocks-outside-a-section) gets one around it. A block that is clicked in the library with nothing selected goes at the end of the last section, or of the
  `core/stack` that is all this section holds. When the list is empty, or a new block is put or dropped between two sections, it gets a section of its own.
  A block that is moved out of its section stands without one.
- The way to a second section is the plus that shows at the end of the last one, the Section of the library and the menu of a block. The space under the header is of the page.
- There is no Page tab: path, layout, publishing and search are of a page.
- The other one of the two is shown and locked, and a click leads to its builder. Between them is a note in the place of the page.
- **History** is that of the site. Restoring a state brings back all the settings, not only this list.
- `POST /admin/pages/check` with `"part": "header"` or `"footer"` checks the blocks without the section that a page would add.

A [template](#templates-of-pages) has no draft and no Page tab either, and is built like the content of a page: a block outside a section gets one. The header and the footer are shown around it, locked. The place of the content is a block that can be moved at the top level, and only this builder has it in the library. While it is missing, Checks says so and nothing is saved. The blocks that show something of a page show it of an example that the module chooses.

## Revisions and history

They work as [those of a page](pages.md#revisions-and-history): each write carries the revision it is based on, is refused as a conflict when the
site has changed since, and stores the state before it. The last 50 are kept. All the settings share one revision, so a change
of the footer conflicts with one of the name.

An administrator restores a state under **History** in `/admin/site` or in the builder of the header, the footer or a template, an agent with `restore_site_revision`. It brings back all the settings together, with the [dashboard](#the-dashboard-of-the-panel),
and is refused when a block of the old header, footer or template, or the old theme, is no longer valid. A template whose module is off comes back as it was stored. A state from before the templates, the theme, the dashboard, the icon, the codes or the choices for AI crawlers existed brings back their defaults. `person_publishes`, `agents_send_markup`, `agents_send_code`, `runs_code_blocks` and which [modules](modules.md#on-and-off) are on are never brought back, in either direction: only their checkboxes and the Marketplace change them. A language added since stays, because pages can be in it. A share image or an icon that was deleted since is left out of the pages.
After it the panel opens where the change was that it undid, as `Site::changedAfter()` says: Theme for the theme, the builder of a header, a footer or the template for theirs, the translations for those, the dashboard for its layout, Identity for the name. Of a change that did more than one thing, it is the first of them. A change that only added a language or only set `person_publishes`, `agents_send_markup`, `agents_send_code` or `runs_code_blocks` leaves nothing to bring back: the panel says so, and opens Identity.
Redirects are not settings, and have no history.

`Site::save()` locks and compares the revision that `Site::current()` read. Never write the `site.*` keys another way.

## The dashboard of the panel

What `/admin` shows, and where, is a setting too, `site.dashboard`: **one layout for everybody who uses the panel**, and visitors never see it. An administrator changes it with **Customise** on the dashboard, an agent with `get_dashboard` and `save_dashboard`. It is data, and never code:

```json
[
    { "columns": [["core/needs-attention", "core/setup"]] },
    { "columns": [["core/recent-pages"], ["shop/orders"]], "wide": true }
]
```

- **Sections** from top to bottom, 1 to 12, each with 1, 2 or 3 columns. With `wide` the first of two columns is twice as wide as the other. In a window under 1280 pixels the columns are one below the other.
- **Components from a closed list**, by name, each once: those of the core in `App\Dashboard`, and the [lists of the modules](modules.md#dashboardlistmodule-name-title-description-route-rows-gate--null) that are on. A component has no settings. Everything else is refused with its reason: an unknown name, a new one of a module that is off, markup, an address.
- A list whose module is turned off shows nothing and keeps its place, which **Customise** and `get_dashboard` show, until somebody takes it away or the module is on again.
- A component with nothing to show to a person is not there, such as **Set up your site** once all is done, or what only administrators see. The others take its room.
- An administrator closes **Set up your site**, and the warning about [rendering](install.md#server-side-rendering), with a button on them. That takes them off the layout for everybody, as **Customise** does, which brings them back. It is a change of the layout like the others: the site keeps it, and no longer follows that of its release.
- A site with `APP_ENV=local` starts without that warning. It is there once an administrator places it.
- Until somebody changes it, and after **Reset to the default**, nothing is stored, and the site follows the layout of its release: `Dashboard::default()`, with the counters of **At a glance** in a row at the top.
- In the panel components are dragged by their grip, also from and to the list of those that are not on the dashboard. With the keyboard, the arrows of each one take it through every place, from one column to the next. Nothing changes before **Save**.

`Dashboard::violations()` is the only check, for the panel and the tools. `resources/js/components/dashboard/components.tsx` shows the components of the core: one more needs its name in both files.

## Not built

- A dashboard for each person, settings of its components, and a component written by a module: a module gives the rows of a list.
- More than one theme, a theme for one page beyond its [appearance](pages.md#appearance), or fonts and neutral colours that are not in the lists.
- A template for each language or with a draft, a place for the content inside a column, and a choice between several templates for the same pages.
- A header or footer that differs between pages of the same language, and a name, a share image or a description of the site for each language.
- `hreflang` towards another site, for the second and later parts of a list, and in `/sitemap.xml` for the pages of a module: their head has it.
- Sending visitors to a language by that of their browser: they get the page at the address they open, and at most [a hint](#languages).
- Words of the "Page not found" page, of the link to the content, of the change of language and of the hint about it in languages other than English and Italian. A file in `lang/` adds one.
- An icon for dark mode, a web app manifest, and `/favicon.ico` itself: a program that asks for that address and does not read the page gets the file of the repository.
- Verification codes of other services than Google and Bing.
- In the Markdown of a page: the address of a video, the order of a numbered list, a mention of a form, and the pages of the modules.
- A tag in a page that leads to its Markdown, and a choice to turn the Markdown off alone.
- A tool that measures the visits: a module [can add one](modules.md#measurementmodule-adapter-script), which an administrator [connects](modules.md#integrationmodule-name-adapter) and [visitors agree to](modules.md#the-measurement-module). Without it the pages make no request for that.
- Marking the link of the current page in `core/nav`: a block does not know the address of the page.
