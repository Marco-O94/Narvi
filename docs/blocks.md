# Block contract

A block is a directory. `Narvi\Core\Blocks\BlockLoader::load($directory, $namespace)` is the only way in:
it returns a `BlockDefinition` or throws `InvalidBlock` with every violation found.

Blocks come from three places: `blocks/`, shipped with the code, the package of a [module](modules.md), for its composites and its markup blocks,
and `storage/app/blocks/`, installed at runtime. See [Installing blocks at runtime](#installing-blocks-at-runtime).

The loader is a trust boundary: an uploaded block goes through the same checks as a local one.
The directory may hold only the files below. Anything else, and any symlink, is refused.

```
blocks/core/heading/
├── block.json      manifest
├── fixtures.json   valid examples
└── index.tsx       React component (primitive blocks only)
```

The schemas are in `schemas/`: `block.json`, `props.json`, `fixtures.json`, `node.json`.

## Three kinds

| Kind                       | What it is                                          | Written by       | Needs a build                                                               |
| -------------------------- | --------------------------------------------------- | ---------------- | --------------------------------------------------------------------------- |
| `primitive`                | a React component                                   | a human or agent | yes, or [in the browser of an administrator](#code-that-came-in-at-runtime) |
| `composite`                | a tree of other blocks, as JSON                     | an agent         | no                                                                          |
| [`markup`](#markup-blocks) | HTML, SVG and CSS from closed lists, without script | an agent         | no                                                                          |

## block.json

```json
{
    "contract": 1,
    "type": "core/heading",
    "version": 1,
    "kind": "primitive",
    "title": "Heading",
    "description": "A section title, from level 1 (page title) to level 6.",
    "props": {
        "type": "object",
        "additionalProperties": false,
        "required": ["text", "level"],
        "properties": {
            "text": {
                "type": "string",
                "minLength": 1,
                "description": "The title text."
            },
            "level": {
                "type": "integer",
                "minimum": 1,
                "maximum": 6,
                "description": "Heading level."
            }
        }
    },
    "children": []
}
```

- `contract` is the version of this document the block was written for. Today it is `1`.
- `type` is `namespace/name`, lowercase. `core` is reserved for Narvi's own blocks, and the name of
  an installed [module](modules.md) for the blocks of that module.
- `version` is an integer, `1` for now. See [Version changes](#version-changes).
- `description` is what an agent reads to choose the block. 10 to 500 characters.
- `props` describes the block's props in a subset of JSON Schema, defined by `schemas/props.json`:
    - allowed keywords: `type`, `title`, `description`, `default`, `const`, `enum`, the numeric and
      string limits, `pattern`, `format`, `role`, `items`, `minItems`, `maxItems`, `uniqueItems`,
      `properties`, `required`, `additionalProperties`;
    - not allowed: `$ref`, `$id`, `$defs`, `allOf`/`anyOf`/`oneOf`/`not`, `patternProperties`,
      and any other keyword;
    - `"format": "image"` marks a string that holds the address of an image, and the builder shows a picker for it.
      It does not check the value: the block's own `pattern` does. An image chosen from the library also fills an empty
      string prop named `alt` in the same object. A component shows it with [`BlockImage`](#showing-an-image). The other formats are `date`, `time`, `date-time`, `email`, `uri`
      and `uuid`;
    - `"format": "inline"` marks a string whose sentences may hold bold, italic and links, written as in [Text with bold, italic and links](#text-with-bold-italic-and-links).
      It checks the addresses of the links;
    - `"role": "heading"` and the like say what the prop is where nobody runs the component: see [The role of a prop](#the-role-of-a-prop);
    - every object, nested ones included, declares `properties` and `"additionalProperties": false`;
    - every array declares `items` and `maxItems` (1000 at most);
    - every top-level prop needs a `description`, and prop names are camelCase. **Its first sentence is the help that a person reads in the builder,
      under the field, or in a tooltip beside a choice and a checkbox**: what the prop is, short, without the values of an enum, which the builder shows in words, and with another prop
      called by its label there, such as Paging and not `paging`. The sentences after it are for agents, which get all of them;
    - a top-level prop cannot be named `key`, `ref` or `children`: React keeps those names;
    - a `default` must itself be valid. In a primitive it documents the value the component falls back to. In a composite the
      tree gets it when the instance omits the prop. Validation never writes it into the data.
- `children` lists the accepted child types. `[]` accepts none, `["*"]` accepts any.
- `actions` lists what a press on another block can make this one do, for a primitive: see [Actions between blocks](#actions-between-blocks).
- `data` is for a primitive that shows [what the site knows now](#blocks-with-live-data).
- `markup` and `style` are for a [markup block](#markup-blocks).
- `fallback` is for a primitive whose code came in at runtime: [what stands in for it](#the-fallback), also with the blocks inside it.
- Style choices are enums in `props` (`"enum": ["sm", "md", "lg"]`). A block never takes CSS classes as data. The builder shows the usual values
  in words for people, such as "Small", "Normal" and "Large", and makes words of any other: `with-seconds` is "With seconds".

## The role of a prop

A page is also there [as Markdown](site.md#pages-as-markdown), and PHP writes it without the component. `role`, next to `type`, says what the prop is there:

| Role      | Type                         | In the Markdown                                                                                                                                                                                                    |
| --------- | ---------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `heading` | string, or a list of strings | A title, of the level in the prop with the role `level`. When the object has such a prop and it is left out, an ordinary text. Without such a prop, level 3. A list holds the titles of the child blocks, one each |
| `level`   | integer                      | Nothing by itself                                                                                                                                                                                                  |
| `text`    | string, integer or number    | A paragraph                                                                                                                                                                                                        |
| `quote`   | string                       | A quotation                                                                                                                                                                                                        |
| `list`    | array of texts or of objects | One point for each item                                                                                                                                                                                            |
| `link`    | string, an address           | The link of the `label` of the same object, or of its `heading`. With neither, the address itself                                                                                                                  |
| `label`   | string                       | The words of the link                                                                                                                                                                                              |
| `image`   | string, an address           | An image                                                                                                                                                                                                           |
| `alt`     | string                       | The words of the image. When they are empty the image is a decoration, and is left out                                                                                                                             |
| `action`  | object                       | Nothing. It is what a press does to another block: see [Actions between blocks](#actions-between-blocks)                                                                                                           |
| `none`    | any                          | Nothing, such as the name of a button                                                                                                                                                                              |

```json
"links": {
    "type": "array",
    "role": "list",
    "maxItems": 12,
    "description": "The links, most important first.",
    "items": {
        "type": "object",
        "additionalProperties": false,
        "required": ["label", "href"],
        "properties": {
            "label": { "type": "string", "role": "label" },
            "href": { "type": "string", "role": "link" }
        }
    }
}
```

- It is optional. **As soon as one prop of a block has a role, the props without one are left out.** An object, or an array of objects, needs none: those of its props count.
- A block where no prop has one gives the texts that its schema describes, in their order: every string but style choices, addresses and defaults that the page does not hold, and the images. That has no titles and no links, so give the roles.
- `level`, `link`, `label`, `image` and `alt` are once in an object. `level` needs a `heading` next to it, `alt` an `image` and `label` a `link`. The items of a list have no role of their own, and a list with the role `heading` is a prop of the block itself. `narvi:verify` refuses the rest with the rule `role`.
- A text keeps its markers when its `format` is `inline`. In any other a star is a star.
- The roles in `data.schema` say it for the [answer of a source](#blocks-with-live-data). The props of such a block are the question, and are written only when they have a role.
- A composite needs none: it is written as the blocks it is made of.
- An integer prop named `level` of a block that writes a title is the level of that title, with or without a role: the checks of a page read it.
- The children come after the props.

## fixtures.json

At least one example. Each is validated against `props`, so a fixture is also a test.

```json
[{ "name": "default", "props": { "text": "Hello", "level": 1 } }]
```

A fixture of a block with a source also has `data`: see [Blocks with live data](#blocks-with-live-data).

A fixture may have `children`: full block instances, each of a type the block accepts.

The first fixture is the cover of the block in the catalogue of the panel. Put the example that shows the block best there, with
text that a real page could have, and the smallest and the longest ones after it.

## Blocks with live data

A primitive can show what a [module](modules.md) knows when the page is opened, such as the newest products of a category. Its `block.json` names
the function that answers and describes the answer:

```json
"data": {
    "source": "shop/products",
    "schema": {
        "type": "object",
        "additionalProperties": false,
        "required": ["products"],
        "properties": {
            "products": {
                "type": "array",
                "maxItems": 12,
                "description": "The products, newest first.",
                "items": {
                    "type": "object",
                    "additionalProperties": false,
                    "required": ["name", "image"],
                    "properties": {
                        "name": { "type": "string" },
                        "image": { "type": "string", "format": "image" }
                    }
                }
            }
        }
    }
}
```

- **The page stores the props, which are the question, and never the answer.** On each view the server asks the source, and the component gets the answer as the prop
  `data`, with the types of `schema`. No prop of the block can have that name.
- `source` is `<module>/<name>`, which the module adds with [`source()`](modules.md#sourcemodule-name-answer), or [`core/languages`](#the-change-of-language), the only one of the core. `narvi:verify` refuses any other with the rule `source`. `schema` is in the subset of `props`, and its `type` is `object`.
- Each fixture needs `data`: what the source could answer to its props. Give one with an empty list too. The catalogue and `narvi:verify` show the block with it, and never ask the source.
- When the source fails, is not registered or answers something else, visitors get the page without the block, and without a section that holds nothing else, and the log says why, at most once an hour. While the module of the source is off the log says nothing.
  An empty list is an answer: the component decides what to show. A source that answers `null` has nothing to show there: the same happens, and nothing is logged.
- A list in parts answers the number of the part as `page`, and takes it from `?page=2`. Search engines then get that address as the canonical one of the page. One such list for each page.
- An image of the answer with `"format": "image"` is shown with [`BlockImage`](#showing-an-image), which knows its smaller copies.
- The builder asks the source as the page does, for who edits it, with the props as they are stored: where one is not valid yet, it says that visitors do not see the block. `list_blocks` names the source and `get_block` gives `data` in full.
- A composite cannot have `data`. It can hold a primitive that has it and bind its props, so a new look around live data needs no code, and no new
  way in for code: only the primitive and the module decide what is asked.

The block in `tests/fixtures/modules/demo/` is a whole example.

### The change of language

`core/language-switch` shows the languages of the site, each a link to the page that the visitor is on. It is made for the header, and works in any place. Its only prop is `look`: `names` as in "Italiano / English", `codes` as in "IT / EN", or `menu`.
Nobody writes the links. The source `core/languages`, which is `App\LanguageLinks`, gives them on each view, by the first of these that there is:

1. The public version of the page in that language, by the [group of its translations](pages.md#languages). For a [page of a module](modules.md#a-public-page-of-the-module), what the module says with [`translations()`](modules.md#translationsmodule-pathin).
2. The public home page of that language, when it is tied to the one at `/`.
3. Nothing: the language is left out. When no other language is left, as on a site with one, visitors do not see the block.

- The builder of the header and of the footer shows every language of the site, also one with no public page: which of them a visitor finds depends on the page. Around a page the builder shows those of that page.
- The current language is there too, with `aria-current="true"`. Each link has `lang` and `hreflang`, and a code is read with the name of the language.
- A language has its own name, from `schemas/language-own-names.json`. The name of the group, for screen readers, is in the language of the page: it is `languages` in `lang/<language>/site.php`.
- There is no cookie, no storage in the browser and no redirect: the address alone decides the language.
- The menu is a `<details>`, which opens without JavaScript. It closes with Escape, when a link in it is pressed, and when the focus goes to something outside it.
- `noindex` does not count: it says what search engines may list, and not where a visitor goes.
- Another primitive can name the same source, for a look of its own, with the `data.schema` of this block.

## Composite blocks

A composite has a `tree` instead of a component. A prop value of `{"$bind": "name"}` takes the
value of the composite's own prop `name`.

```json
{
    "contract": 1,
    "type": "site/page-title",
    "version": 1,
    "kind": "composite",
    "title": "Page title",
    "description": "The main title of a page, always at level 1.",
    "props": {
        "type": "object",
        "additionalProperties": false,
        "required": ["text"],
        "properties": {
            "text": { "type": "string", "description": "The title text." }
        }
    },
    "children": [],
    "tree": {
        "type": "core/heading",
        "version": 1,
        "props": { "text": { "$bind": "text" }, "level": 1 },
        "children": []
    }
}
```

Rules:

- A binding is exactly `{"$bind": "<declared prop>"}` and replaces one whole value. There is no
  text interpolation.
- Binding an optional prop that the instance omits gives its `default`. Without a `default` the key is removed from the rendered props, and the child uses its own.
- A binding also works on a style choice, such as the `variant` of a button: declare a prop with the values of the child, or some of them.
- Every other key starting with `$` is reserved, at any depth of a tree's props.
- A composite accepts no children.
- A block of the tree has no `id`, unless an [action](#actions-between-blocks) of the same tree acts on it.

## Markup blocks

A markup block has a drawing or a layout that no other block can express, such as an illustration, a diagram or columns that overlap. It holds HTML, SVG and CSS from closed lists, and
no script. A part of it can be pressed, to open a window or to act on another block, but what then happens is always a block of the lists below, or a primitive.

```json
{
    "contract": 1,
    "type": "site/growth",
    "version": 1,
    "kind": "markup",
    "title": "Growth",
    "description": "A ring in the main colour of the site, with a few words under it.",
    "props": {
        "type": "object",
        "additionalProperties": false,
        "required": ["label"],
        "properties": {
            "label": {
                "type": "string",
                "role": "text",
                "description": "A few words under the ring."
            }
        }
    },
    "children": [],
    "markup": "<figure class=\"ring\"><svg viewBox=\"0 0 120 120\" aria-hidden=\"true\"><circle cx=\"60\" cy=\"60\" r=\"50\" /></svg><figcaption>{{label}}</figcaption></figure>",
    "style": ".ring { display: grid; justify-items: center } circle { fill: none; stroke: var(--primary); stroke-width: 8 }"
}
```

A whole one, with a gradient and a movement, is in `tests/fixtures/markup/site/growth-ring/`. `tests/fixtures/markup/site/photo-cover/` has a photo that is one button, a paper that repeats, a bar that stays and two places for blocks. `tests/fixtures/import/` is a whole page made of them.

`Narvi\Core\Blocks\MarkupFilter` is the one gate. `BlockLoader` calls it, so `narvi:verify`, `Installer` and every request that reads the blocks do. It parses the markup as a browser does and the style by the structure of CSS, keeps
what is on the lists, and **refuses the rest: nothing is left out in silence**, and every refusal of the markup and the style comes in one answer, with what is wrong in the rest of `block.json`. Only while `props`, `children` or another part that the markup needs cannot be read do they come after it. The page gets the result as a tree in JSON, and `resources/js/blocks/markup.tsx` makes elements of React from it, with the lists of the build. No text of HTML ever reaches the browser.

### Props in the markup

**A text that people read or hear is always a prop**, so the builder edits it and `translate_page` translates it. What is written in the markup has only spaces, digits, punctuation, signs of mathematics such as `+` and `→`, currencies, and other signs without a language, such as `★`, `✓`, `↗` and `©`.

| Where                                         | The prop                                                                                                                                                                                                                                                                                                                                                                   |
| --------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| A text: `<p>{{label}}</p>`                    | A string for people, or a number. No `enum`, no `pattern` from `^` to `$`. With `"format": "inline"` it can hold bold, italic and links, but not in an `<a>` or an `<svg>`                                                                                                                                                                                                 |
| `aria-label`, `alt`                           | A string for people, without a `format`. `alt=""` is for a decoration                                                                                                                                                                                                                                                                                                      |
| `href` of an `<a>`                            | A string with the `pattern` of `href` in `core/button`. It goes through `safeUrl`                                                                                                                                                                                                                                                                                          |
| `src` of an `<img>`                           | A string with the `format` and the `pattern` of `src` in `core/image`. Only an address of this site is shown, also when a page gives another: whoever saves the page can change it without an approval, and no visitor may then ask another site. A `default` is a path of this site. [`BlockImage`](#showing-an-image) shows it, and without an address there is no image |
| A background: `url({{paper}})` in the style   | The same. For `background`, `mask`, `border-image` and `shape-outside`, with any position, size and repetition. Only an image of the media library: any other address shows none                                                                                                                                                                                           |
| `href` of an `<image>` in an `<svg>`          | The same, and only an image of the media library                                                                                                                                                                                                                                                                                                                           |
| `action` of a `<button>`                      | The prop `action` of `core/button`, with its schema and its role, in `required`: see [Actions between blocks](#actions-between-blocks)                                                                                                                                                                                                                                     |
| `id`                                          | A string with the `pattern` of `anchor` in `core/box`: a link to `/page#prices` then [leads to this part](#a-link-to-a-part-of-it)                                                                                                                                                                                                                                         |
| `class`                                       | A string with an `enum`: its value is the class, so `.calm` in the style is for `"tone": "calm"`                                                                                                                                                                                                                                                                           |
| A number of a drawing, such as `r` or `width` | An `integer` or a `number`                                                                                                                                                                                                                                                                                                                                                 |

- In an attribute the prop is the whole value. A prop that the page leaves out gives its `default`, or nothing.
- Every prop of the block is in the markup. A list and an object are not for it: write the number of parts that the design needs, or let the page put blocks in the [slot](#the-blocks-inside-it).
- Give the props a [role](#the-role-of-a-prop), as in a primitive. An object has one `link`, so with two links give the role to the first.
- A text in an `<svg>` is changed in the settings of the block, and not in its place on the page.

### Elements and attributes

`schemas/markup.json` is the list, for the server and for the browser.

- **HTML**: `div`, `section`, `article`, `header`, `nav`, `main`, `aside`, `footer`, `address`, `figure`, `figcaption`, `h1` to `h6`, `p`, `blockquote`, `span`, `strong`, `em`, `b`, `i`, `small`, `mark`, `s`, `sub`, `sup`, `abbr`, `q`, `cite`, `code`, `time`, `br`, `wbr`, `hr`, lists, tables, `a`, `button`, `details`, `summary` and `img`.
- **SVG**: `svg`, `g`, the basic shapes and `path`, `text`, `tspan`, `textPath`, `title`, `desc`, `defs`, `linearGradient`, `radialGradient`, `stop`, `clipPath`, `mask`, `pattern`, `marker`, `image`, `symbol` and `use`. No filters: those of CSS do the same. A `use` repeats a shape of the same block that holds no other `use`, and counts with all that it repeats.
- **Attributes**: `class`, `id`, `lang` (such as `ja`), `role` (`img`, `presentation`, `none`, `group`, `list`, `listitem`), `aria-label`, `aria-labelledby`, `aria-describedby`, `aria-hidden="true"`, those of the shapes, `colspan`, `rowspan`, `scope`, `datetime` and `open` of `<details>`.
- **What is pressed**: `<a href="{{link}}">`, `<button action="{{open}}">` and `<details>`, which starts with its `<summary>` and opens without a script. Each has a text, or an image or an `aria-label` that says one, and none is inside another. A button has no look of its own, and its text is in the middle until `text-align` says otherwise: with a photo and a name in it, it is a card that is one press.
- **A menu**: a `<details>` with a `<nav>` in it. It closes with Escape, with a press elsewhere and when a link in it is pressed, as that of `core/nav`, and the style says at which width it is there and how it looks, open and closed. Any other `<details>` stays open.
- **The parts of a page**: a `<main>` in the markup takes the place of the one that Narvi puts around the content, so on a page with the layout `blank` a `<header>` and a `<footer>` beside it are those of the page. Write one `<main>` in a page.
- Never: script, frames, forms and their fields, `<style>`, the attribute `style`, `on…`, `target`, `srcset`, `data-…`, `xmlns`, the animations of SVG, and any address that is written. `#name` is an element of the same block, in `href` and in `url(#name)`.
- Each use of a block in a page has ids of its own, and what refers to them follows.
- Write what a browser would read: each element closed where it ends, `<tbody>` in a table, values in quotes, no comment.
- An `<svg>` that says nothing has `aria-hidden="true"`. One that says something has `role="img"` and an `aria-label`. One with none of these, nor a `<text>` or a `<title>`, is refused with the rule `a11y`. So is any `role="img"` without a name, a link without a text or an image that has one, and a link or a slot inside `aria-hidden="true"`.
- A `<title>` and a `<desc>` hold only text.

### Style

- **Rules**: `@media`, `@container`, `@supports`, `@starting-style` and `@keyframes`. `@container (width >= 42rem)` asks for the width of the page, [as every block does](#how-a-block-looks), until the block has a `container-type` of its own: then it, and the blocks in a slot inside, ask for the width of that element. A `container-name` is of the block alone.
- **Selectors**: elements, classes, ids, `*`, the combinators, `:hover`, `:focus-visible`, `:target` and the like, `:nth-child()` and its family, `:not()`, `:is()`, `:where()`, `:has()`, `:lang()`, `[open]`, `[aria-expanded="true"]` for a button whose window is open, `::before`, `::after`, `::marker`, `::first-letter`, `::first-line`, `::selection`, `::details-content` and `::-webkit-scrollbar`. No other attributes, no `:root`, `html` or `body`, and no rule inside another one: write the whole selector.
- **Properties**: those of layout, type, colour, shape, movement and scrolling that a design uses, also `mix-blend-mode`, `backdrop-filter`, `mask`, `scroll-snap-type`, `scroll-margin`, `aspect-ratio`, `counter-increment`, `will-change` and `-webkit-font-smoothing`. The site smooths letters with `antialiased`: a source that says nothing has `auto`, which is a little bolder on a Mac.
- **Values**: no `url()` but `url({{name}})` and `url(#name)`, no `attr()`, no backslash. `position` is `static`, `relative`, `absolute` or `sticky`, which stays in its block. A text in `content` has no words, as in the markup. A comment is dropped.
- **`!important`** is taken but for `animation`, `transition`, `scroll-behavior` and `all`: there it could go on moving after the visitor stopped the page.

What is refused, and why:

| Refused                                                                                                    | Why                                                                                                                 |
| ---------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------- |
| `url()` with an address, `image-set()`, `@import`, `@font-face`                                            | It would load a file, from anywhere. An image is a prop, and the fonts are those of the theme and of the device     |
| `position: fixed`, `::backdrop`                                                                            | It would leave the block and cover the page. A window is a `core/dialog`                                            |
| `:root`, `html`, `body`, variables of the theme                                                            | They are of the page. Put what is for the whole block in a class of its outermost element                           |
| `@layer`, `@property`, `@counter-style`, `view-transition-name`, `anchor-name`                             | The name holds in the whole page, where another block can have the same                                             |
| `direction`, `unicode-bidi`, `zoom`                                                                        | They would also change the blocks in a slot                                                                         |
| `attr()`, `field-sizing`, `:checked`, `::placeholder`                                                      | Nothing in the block is for them: it has no fields, and a value is written                                          |
| `touch-action` without `pan-y`                                                                             | A finger could not move the page past the block. `auto`, `manipulation` and `pan-up pan-down` are taken too         |
| `overscroll-behavior` that is not `auto` from top to bottom                                                | The wheel could not get past a part that scrolls. `overscroll-behavior-x`, which a row needs, is free               |
| `z-index` over 9 in a block with `mix-blend-mode`                                                          | Such a block [is no layer of its own](#what-it-cannot-reach), and could cover the menu of another                   |
| `text-decoration`, `text-box`, `::first-letter`, `::first-line`, `::selection` on an element around a slot | They would change the blocks in it. `text-decoration: none` is taken, and so are all on what does not hold the slot |

- The classes, the variables and the `@keyframes` of a block are its own: no class of the site reaches it, so Tailwind does nothing there.
- **Colours and fonts come from the variables of the [theme](site.md#theme)**, and then follow it, also in the dark theme and in a band: `--background`, `--foreground`, `--card`, `--card-foreground`, `--primary`, `--primary-hover`, `--primary-foreground`, `--highlight`, `--secondary`,
  `--secondary-foreground`, `--muted`, `--muted-foreground`, `--accent`, `--accent-foreground`, `--danger`, `--danger-soft`, `--success`, `--success-soft`, `--warning`, `--warning-soft`, `--border`, `--input`, `--ring`, `--corner-sm`, `--corner-md`, `--corner-lg`, `--density`,
  `--font-sans`, `--heading-font`, `--card-shadow`, `--raised-shadow` and `--texture`, the grain of the page, for a `background-image`. A block sets variables of other names only. For a text in the colour of the brand use `--highlight`: `--primary` cannot be read on a light background.
- A colour can also be written, such as `#fff` or `light-dark(#fff, #000)`. **Nobody checks its contrast**, and it does not follow the theme.

### What it cannot reach

- **Its style ends with it.** It is in `@scope`, from the block down to the slot. A Shadow DOM was left out: React cannot take over one that the server wrote, and the builder could not write texts in it.
- **It keeps to its place.** The element around it cuts off what is drawn outside, also with `absolute` and a high `z-index`, and is never wider than what holds it. The ring around a link at its very edge is cut off too: leave some space.
- **It is a layer of its own, unless it has a `mix-blend-mode`.** With one it mixes with what is under it, so a photo with a paper ground melts into the page or into the block around it, up to the first element around that is a layer, such as a `core/section` with a photo. It is still cut off.
- **Its movement stops with that of the page**, with [`core/motion-toggle`](#movement) and for who asked for less, whatever its style says. It then shows the end of each animation, also of one that would start later. In the builder and in an example it stands still. What follows the scroll of the page, with `animation-timeline: scroll()` or `view()`, then goes back to where it is without the movement. It also stays there in a browser that has no such movement, such as Safari before 26. One that goes on for more than five seconds needs a `core/motion-toggle` in the site.
- `@scope` needs Chrome 118, Safari 17.4 or Firefox 146. An older browser shows the content without its style.
- What it does not stop: a block can be ugly, very tall, slow to draw, have a link that says one thing and leads to another, or a button that says one thing and does another of what [an action can do](#actions-between-blocks). The pictures of its style load at once, also far down the page. Whoever approves it looks for these.

### The blocks inside it

With `"children": ["*"]`, or a list of types, the markup has a `<slot></slot>` where the blocks go: in a `div`, `section`, `article`, `header`, `nav`, `main`, `aside`, `footer`, `figure`, `blockquote`, `details`, `li`, `dd` or `td`.

For blocks in more than one place, give each slot a name, `<slot name="menu"></slot>`: lowercase letters, digits and hyphens, each once. One can stay without. A block of the page says where it goes with `slot`, beside its `type`:

```json
{
    "id": "nav",
    "slot": "menu",
    "type": "core/nav",
    "version": 1,
    "props": { "links": [] },
    "children": []
}
```

- A block without `slot` goes in the place without a name, or else in the first. A name that the markup does not have is refused, with the rule `slot`. In the builder it is **Place**, in the settings of the block, and a block that is moved goes where the one before it is.
- The style stops there, and so does what a text inherits: a block inside has the colour, the font and the size that it has anywhere else in the site. For a dark surface put the markup block in a `core/section` with the background `primary`, and do not paint one behind the slot.
- The blocks stand in the element around the slot: with `display: grid; gap: 1rem` there they have that space.

### A link to a part of it

`<section id="{{place}}">`, with a prop that has the `pattern` of `anchor` in `core/box`, gives that part a name of the page, and a link to `/services#prices` leads there. A written `id` does not: it is for the block alone.

- The page glides there after a press, and jumps for who asked for less movement or stopped the page, and without JavaScript. A page that opens or comes back is at its place at once.
- It stops under a bar of a markup block that stays at the top with `position: sticky`. For more space give the part a `scroll-margin-top`.
- Two parts with the same name, or a link to one that no block has, get the [warning](mcp.md#warnings) `anchor`.

### An image that fills a frame

- An `<img>` with `object-fit: cover` gets a copy as wide as the image is drawn, not as the frame. So does one that is stretched to a taller frame. Prefer it for a photo: it loads late, in the size that fits, and has an `alt`.
- An image of the style is for a pattern or a mask. It has the largest copy, in the size of the original, and loads at once, also on a phone and far down the page: a photo there is heavier than an `<img>`. CSS chooses between copies only by the density of the screen, which is the highest on a phone.
- The page preloads the largest `<img>` of its first block, and not one that repeats, one under 480 pixels or one of the style.
- That one is loaded once when the style writes the height of its frame, because the server reads it to ask for the copy that the browser will show: a `height` on the image, also a percentage of an element with a `height`, or a `min-height` when the image has `position: absolute`. It follows `var()`, `calc()` and `@media`, whose condition is one in brackets, such as `@media (max-width: 600px)`. A frame whose height also depends on a rule under `@media screen and (...)`, a condition with a comma, `@container` or `@supports`, or on more than 12 conditions, and one that only a grid, an `aspect-ratio` or its content makes tall is measured in the browser, which can then load a second, larger copy.

### The approval

A markup block that came in [at runtime](#installing-blocks-at-runtime), from an agent or as a package, is **`waiting`** until an administrator approves it on its page under **Blocks**. One in the repository, in `blocks/` or in a module, needs none: the
repository is its review.

- **Visitors get nothing of it.** The block, what it holds and its name are left out of the page, its Markdown, its structured data and what the server renders, also inside a composite, a header or a footer. A section that holds nothing else goes too.
- **A page that uses one can be saved and published.** The builder says that the block has to be approved, and the tools of the [MCP server](mcp.md#a-markup-block) return the warning `approval`. The builder does not offer the block to authors before.
- **Administrators are told**: Blocks in the menu counts those that wait, the dashboard names them under Needs attention, and a proposed version or a page that is published with one says so.
- **The page of the block** shows an administrator each example in a frame, which is a page of the public site with nothing of the panel, in its real width, drawn smaller where the panel has less room, from edge to edge, and with the look of the blank page that uses the block when there is only one. What a button acts on is not in the example, so there it does nothing. The page also shows the markup and the style as they were written, and who sent them and when. The frame has the origin of the panel, because the scripts of the build need it, so a `Content-Security-Policy` lets only those run in it, and no request or image of another address. **Approve** asks for the password, and is only for the content that was on the screen: when somebody replaces the block meanwhile, it is refused. **Refuse** does not, and works on an approved block too: it is the way to take one away from
  visitors at once. A refused block stays there and can still be approved, or removed when nothing uses it.
- **The approval is for the exact content** of `block.json` and `fixtures.json`, by its hash. Replaced by any other, the block waits again, and visitors lose it until the next answer: to change one that they see, install the new one under another type. The same content sent again keeps its answer. After a removal it waits when it comes back.
- The answers are in the table `block_reviews`, by `App\Models\BlockReview`, and the files in `storage/app/blocks/`. A file changed there by hand, or restored without the database, waits too. Two sites that share the files each have their own answers.

### Limits

| Limit               | Value                                                                 |
| ------------------- | --------------------------------------------------------------------- |
| `markup`            | 65536 characters                                                      |
| `style`             | 32768 characters                                                      |
| Elements and texts  | 1000                                                                  |
| Depth               | 32 levels                                                             |
| All that a page has | Each use counts with its whole drawing in the 1 MB of the rule `size` |

## Code that came in at runtime

A primitive in `storage/app/blocks/` has the same three files as one of the repository, and none of its rights. It comes with `submit_block` of the [MCP server](mcp.md#a-block-with-code) or in a [package](#packages), in the namespace `site`, and it never runs because it came in.

### From sent to seen

1. **It comes in.** `Installer` checks its contract and its fixtures, and its source too where the server has Node. What is refused is not stored. The rest is `waiting`, as [a markup block](#the-approval) is: the same count in the menu and on the dashboard, and the same answers, for the hash of its three files. Replaced by any other content, it waits again.
2. **An administrator opens its page** under **Blocks**. The browser runs the source rules, builds the block and draws each example in the frame. What it finds is stored with the review, so an agent reads it in `checks` and `violations` of `get_block`, and the page says it. A problem of the browser itself, such as an engine or a preview that does not load, is shown and not stored.
3. **They look.** The page has the examples in three widths, in light and in dark, the three files with what changed since the version approved before, the fallback, and who sent the block and when. Whoever is not an administrator reads that it waits, and gets no preview.
4. **Approve** asks for the password and sends the built file. The server refuses it when the stored result for that content is not "passed", when the block was replaced meanwhile, and when the file is missing or over 1 MB. It cannot know that the file was built from that source: it trusts the browser of an administrator who typed the password.
5. **Visitors get it**, from `/storage/blocks/<hash>.js`, on the pages that use it. The file is on the disk only while they do: a refusal, a replacement, a removal and the switch take it away at once, and a cleanup once a day that of a block whose directory somebody deleted by hand. The head of a page names it, so the browser gets it with the scripts of the page.

- **Refuse** needs no password, and takes an approved block from visitors at once.
- **An approved block can fail later**, such as after an update with stricter rules: the checks run again each time an administrator opens its page. Visitors keep it, because one browser that fails must take nothing from them. The page of the block says it, and the dashboard counts it under Needs attention, until somebody refuses it or sends it corrected.
- **The last 10 approved versions** are kept, each with its files, its built file, who approved it and when, in the table `block_versions`. **Go back to it** puts one in place of the block at once, with the password. It passes the gate as anything that comes in: a version that a stored page no longer fits is refused. The dialog shows what would change, and the browser asks the source rules again, which may be stricter since: a version that they refuse, or whose last checks failed, does not come back. That is an approval too, so the version is the newest one again, with the name of who went back. The versions go away when the block is removed.
- **"Run blocks with code"**, under Site, Identity, is on. Off, it stops all of them for every visitor at the next request, and their fallbacks stand there. The approvals stay. A page that is already open in a browser goes on until it is loaded again.
- **In the builder** a page that has a held block shows its fallback, or a note with its title, and its settings. Authors find it under Add once visitors get it, and from then on [the builder runs it too](#in-the-builder).

### How it runs

- **It is held.** `BlockLoader` gives it the review `waiting`, for the hash of its three files. It stays held until there is an approval for that hash **and** the address of a built file: `BlockRegistry::reviewed($answer, $built)`.
- **Only a public page and the builder name the file.** `BlockRegistry::expand(runs: true)` gives a block its `file`, and only the answers to visitors and the header and the footer in the builder ask for it. For the blocks of the page the builder has it from `BlockRegistry::catalogue()`, as `file`, and only of a block that is not held. The previews, also that of a proposed version, and the Markdown never have it.
- **Its source is checked** by the [source rules](#source-rules) when it comes in, where the server has Node and `node_modules`, and by the same module in the browser of the administrator on every site.
- **It is built in that browser**, by `buildSource()` of `resources/js/blocks/build-source.ts`, with the TypeScript compiler that the source rules read it with: what was checked and what runs are one reading of the text. The build refuses the names `exports`, `require` and `module`, and every export but `export default`, because the built code uses them. The file holds no React and no helper: `sent.tsx` gives it those of the page, from the closed list in `shared.ts`, so hooks, actions and movement work as in any block.
- **Its classes of Tailwind are built with it**, because the build of the site has only those of the repository. They hold in the block and stop at the blocks inside it. They also hold in the window, the sheet, the menu or the tooltip that the block opens from `@/components/ui`, although the page draws those at its end: `className` on `DialogContent` is its look, `overlayClassName` that of what covers the page, and `closeClassName` that of the button that closes. An older browser, without `@scope`, has only the classes of the site. Such a window can cover the whole page and hide the button that closes it: open it in the preview before you approve.
- **It is seen before the approval in a frame of no origin**, `CodePreview` in `resources/js/components/blocks/code-preview.tsx`: `sandbox="allow-scripts"` and a policy that allows no request. The code cannot read the panel, its cookies or its storage. Nothing is loaded there, so images are empty and the texts have the fonts of the system, and the screen says so. The frame tells the panel when it starts and which examples do not render.
- **It cannot be shown on the server.** With server-side rendering the page has the fallback until the browser has loaded the file.
- The types and the accessibility of such a block are not checked.

### In the builder

The builder shows a page as visitors get it, so it draws an approved block from the same file, with the same `sent.tsx` and `shared.ts`. The block is selected, moved and written in place as any other, with the blocks in it.

- **What it gets**: its own props, the blocks in it, and what the modules of `shared.ts` give it on a public page. The builder passes no callback, no prop of Inertia and nothing of the session. The one difference is that `BlockText` draws a text that can be written.
- **Its windows are open**, each where the block stands: a `DialogContent` or a `SheetContent` that is closed on the page is drawn there with its own look, for its texts and its blocks to be written. A window that the code leaves out until it opens, a menu and a tooltip are in the preview of the builder.
- **An error** leaves the fallback, or a note, and the rest of the builder. The next change of its values tries again. An endless loop is no error: it stops the tab, as it does on the public page.
- **The risk**: approved code runs in a page of the panel, where a person is signed in. It already runs on the public pages, which have the same origin and the same session, and what keeps it from both is the same: the [source rules](#source-rules) give it no network, no document and no storage. A hole in those rules would now also reach the builder. So an approval is for both, and "Run blocks with code" stops both.
- `vw` and the media queries for the width, in its style and in that of a markup block, are of the page and not of the window of the panel: see `page-width.ts`. Heights, such as `vh`, are of the window, and `vmin`, `vmax`, `orientation` and `aspect-ratio` too.
- Nothing moves by itself while the page is changed: a drawing shows the time 0. What is `fixed` stays in the page.

### The fallback

`fallback` in `block.json` is a tree of other blocks, with `{"$bind": "name"}` where a prop goes, as the `tree` of a [composite](#composite-blocks), and with the same checks. Visitors, search engines and who has no JavaScript get it while the code does not run: before the approval, after a refusal, until the file is loaded and
after an error. An error of one block never breaks the rest of the page.

- Without a fallback there is nothing in its place. Write one that says the same as the block, so that the page works with it. A decoration, such as petals in the wind, needs none.
- It stands where the block stands, so it cannot start with a `core/section`: the rule `section` refuses that. Make it about as tall as the block, or the page jumps when the code arrives.
- **The blocks inside.** When the block takes `children`, say where they go: `{"$bind": "children"}` among the `children` of a block of the fallback, once. The blocks that the page put inside stand there, beside what else is there, each as a block of its own, for visitors, search engines and the Markdown of the page.
  In a markup block with several places it takes a `slot` too: `{"$bind": "children", "slot": "body"}`. The block around the place has to accept all that this one accepts, and it has to have a place of that name: `narvi:verify` and every way in say so. Without a place visitors do not see the blocks inside until the code runs, and the
  [warning](mcp.md#warnings) `approval` names that.

    ```json
    "fallback": {
        "type": "core/grid",
        "version": 1,
        "props": { "columns": "thirds" },
        "children": [{ "$bind": "children" }]
    }
    ```

- The builder draws it in place of a block that is held or that fails. Without one it shows a note with the title of the block. The blocks that the page put inside stand in their place there, or under it when it has none, to be selected and written.
- It is not a review: the blocks in it are those that the site has, and a visitor sees them before anybody approved the code.
- A block of the repository can have one too. It is checked and never shown.

`tests/fixtures/sent/site/counter/` is a whole example.

## Layout blocks

Five primitives have no design of their own. A composite made of them can have nearly any design with no code, so a site gets a new one at
runtime, also [in the call that saves the page](mcp.md#composites-with-a-page). Every choice is a word of a closed list, and colours, fonts and corners follow the [theme](site.md#theme):

| Block              | What it does                                                                                                                                                                                                                                                                      |
| ------------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `core/box`         | A surface: background, also a [photo](#a-photo-behind-the-content), border, corners, shadow, padding, width, how many columns and rows of a grid it takes, and an anchor for links                                                                                                |
| `core/stack`       | Blocks one after the other, in a column or in a row: gap, alignment, which of them grow, and whether a row becomes a column on a small screen                                                                                                                                     |
| `core/grid`        | Blocks in columns: two to six equal ones, or two unequal ones, with other numbers on a tablet and on a phone                                                                                                                                                                      |
| `core/styled-text` | One short text with its own size, weight, tone, font and letter spacing. With a `level` it is a title, whose size does not depend on it. With an `href` it is a link. The size `5xl` grows with the width of the page, and `direction` writes a few characters from top to bottom |
| `core/badge`       | A word or two in a small pill                                                                                                                                                                                                                                                     |

- `core/section`, `core/columns` and `core/card` come first: use these five for what they cannot do, such as a wide and a narrow column, tiles,
  a price beside its period or a panel in the middle of the page.
- Put them inside a `core/section`, which alone sets the width of the page and the space at its sides.
- `core/box`, `core/stack` and `core/grid` hold any block, also each other. Their `gap` is the only space between the blocks inside: the margins that those
  blocks bring are removed.
- `columnSpan` and `rowSpan` of a `core/box` work only directly inside a `core/grid`. A composite whose tree starts with a `core/box` can stand there too, such as a price plan.
- `anchor` of a `core/box` names a place of the page: `/services#prices` leads to the box with the anchor `prices`.
- `href` of a `core/styled-text` makes it a link, also `mailto:` and `tel:`, which `core/button` and `core/nav` do not take. Its `action` [acts on another block](#actions-between-blocks) in place of leading somewhere.
- `tabletColumns` of a `core/grid` sets the columns between a phone and a large screen. Use 1 when a narrow column holds a panel or a list.
- For a narrow part that starts where the wide ones do, put a `core/box` with a `width` in a section of the usual width. The width `narrow` of a `core/section` is in the middle of the page.
- A `core/grid` counts its columns by the width of the page, not by the width of the box it is in. In a narrow box use a `core/stack`.
- A label above a title is a `core/styled-text` with size `sm`, weight `semibold`, tone `highlight` and spacing `wide`.

This is one tile of a grid, with a figure and a line below it:

```json
{
    "type": "core/box",
    "version": 1,
    "props": {
        "background": "primary",
        "rounded": "lg",
        "padding": "md",
        "gap": "xs",
        "columnSpan": "two"
    },
    "children": [
        {
            "type": "core/styled-text",
            "version": 1,
            "props": {
                "text": { "$bind": "figure" },
                "size": "3xl",
                "weight": "semibold",
                "font": "heading",
                "spacing": "tight"
            },
            "children": []
        },
        {
            "type": "core/text",
            "version": 1,
            "props": { "text": { "$bind": "label" }, "tone": "muted" },
            "children": []
        }
    ]
}
```

Three whole ones, a pricing table, an opening beside an image and a row of logos, are in `tests/fixtures/composites/site/`.

What they cannot do yet:

- **Tables**, such as a list of prices or opening times with columns. Use a row of `core/stack` for each line.
- **A tile that is one link, or one button.** Put a `core/button`, or a `core/styled-text` with an `href` or an `action`, inside it, or write the tile as a [markup block](#markup-blocks).
- **Another image in the dark theme.**
- **A part for each item of a list, or one that is left out when a prop is missing.** The tree of a composite is fixed. Write the number of items that the page needs, or a second composite.
- **A drawing, or parts that overlap.** That is a [markup block](#markup-blocks).
- **Behaviour** that [no block has](#blocks-with-behaviour), such as a cart. That is a primitive, which is code: it enters through the repository, or [at runtime, held until an administrator approves it](#code-that-came-in-at-runtime).

### The place of the content in a template

`core/page-content` says where the content of a page goes in a [template of the site](site.md#templates-of-pages). It has no props and no children. Only a template has it, once and at the top level, where it gets no section around it. In a page it is allowed and shows nothing to visitors.

### A photo behind the content

`core/section` and `core/box` take a `backgroundImage`. Text over it can be read because of the `overlay`, a veil between the two:

| `overlay`           | What it is                                                                                                            |
| ------------------- | --------------------------------------------------------------------------------------------------------------------- |
| `dark`, the default | 70% of black, with white text                                                                                         |
| `light`             | 70% of white, with dark text                                                                                          |
| `primary`           | 90% of the band colour of the [theme](site.md#theme), with its text                                                   |
| `none`              | No veil, and the text colour of `background`. Nothing says that a text can be read: put it in a box with a background |

- A veil takes the place of `background`, and changes the colours of everything inside it, as `band` does: cards, buttons and fields too. They are the classes `veil-*` of `resources/css/app.css`. `light` and `dark` are the same in both themes of the
  site, and every text on them has a contrast of 4.5:1 over a white and over a black photo. The brand colour as text would not, so `highlight` is there the colour of the text.
- With `primary` that also holds for the default band. A band of a middle shade, near the limit that the theme allows, can fall to about 3.5:1 for its small muted texts over a white photo.
- The photo is a decoration: it has no alternative text, screen readers skip it, and it is not in the Markdown of the page. One that says something is a `core/image`.
- It is loaded as every image: lazily, with its smaller copies, and at once when it is [at the top of the page](media.md#smaller-copies).
- `minHeight` gives the block a part of the height of the window, and `contentPosition` says where its content stands in it.

## Blocks with behaviour

| Block                | What it does                                                                                                                                                                                                 |
| -------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `core/tabs`          | One child block for each label, of which the visitor sees one. Children left over are shown under the last label, so none is lost. They are matched by position alone: move or remove a child with its label |
| `core/carousel`      | Each child block is a slide of a row that the browser scrolls. It never moves by itself                                                                                                                      |
| `core/dialog`        | A button that opens a window with its child blocks. Escape and a button close it, and the focus stays inside while it is open                                                                                |
| `core/gallery`       | Up to 24 images in equal columns, which can open larger in a window                                                                                                                                          |
| `core/icon`          | One icon of a closed list, from the package that the panel already uses. Without a `label` screen readers skip it                                                                                            |
| `core/map`           | An address, and a map of the place once the visitor asks for it                                                                                                                                              |
| `core/countdown`     | The time left until a date, and a sentence after it                                                                                                                                                          |
| `core/nav`           | Links to pages. With `fold` they go behind a menu button where the page is narrower than 42rem                                                                                                               |
| `core/motion-toggle` | A button that [stops and starts the movement](#movement) of the page                                                                                                                                         |
| `core/spacer`        | An empty space, for the one place where the `gap` of what holds the blocks is not enough                                                                                                                     |

- What is hidden, in a closed tab, a closed window or a later slide, stays in the HTML: search engines read it. Without JavaScript the first tab is open and the slides scroll.
- A `core/dialog` without a `label` has no button of its own, and takes no place in the page: an [action](#actions-between-blocks) of another block opens it.
- The builder draws a `core/dialog` open, under its button, with the look and the width of its window, so that its blocks are edited like any other. In its preview the button opens the window.
- The window of a `core/dialog` is outside the page, so the blocks in it follow the width of the window and not that of the page. In the preview of the builder it opens over the panel, no wider than on a page of the width that is chosen.
- The menu of a `core/nav` that folds is a `<details>`, as that of the [change of language](#the-change-of-language): it opens without JavaScript, and says whether it is open. Escape closes it, and so does a press on one of its links, which can lead to a part of the same page.
  The links are in the HTML twice, and the width of the page around the block shows one of the two. In the builder choose the phone to see the button.
- `hover` of a `core/image` makes it a little larger under the pointer. It is a decoration: nothing is said only there. It is [movement](#movement), as is `reveal` of a `core/section` and a `core/box`.
- The words that these blocks add, such as the name of a button, are optional props with an English default. Write them on a site in another language.
- The public site downloads the code of these blocks, except the spacer and the navigation, only for a page that has them: `resources/js/blocks/public-components.ts` names them.

### Actions between blocks

A press on one block can act on another one of the same page. `core/button`, `core/image` and `core/styled-text` take a prop `action`, and so does each `<button>` of a [markup block](#markup-blocks):

```json
{ "do": "open", "target": "size-guide" }
```

`target` is the `id` of a block, and `do` is one of a closed list:

| `do`                      | What it does                                                                                                                                                                                     | Blocks                          |
| ------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ------------------------------- |
| `open`, `close`, `toggle` | Opens a window, closes it, or does the one of the two that is left                                                                                                                               | `core/dialog`                   |
| `toggle`                  | Opens or closes the menu of a navigation, which has one only with `fold` and where the page is narrower than 42rem. Elsewhere the press does nothing                                             | `core/nav`                      |
| `show`, with an `index`   | Shows one tab or slide. The first is 1                                                                                                                                                           | `core/tabs` and `core/carousel` |
| `next`, `previous`        | Shows the one after or before. Tabs start again. A carousel moves by as many slides as it shows at once, as its own arrows do, and stops at the ends. With `loop` it moves by one and goes round | `core/tabs` and `core/carousel` |

- **One press can do up to four things, in order**, with `next`: `{"do": "close", "target": "tokyo", "next": [{"do": "open", "target": "route"}]}` closes the window that the button is in and opens another one. One Escape then leaves, and the focus goes back to what had opened the first. Each step is checked as the
  first. A block written before `next` existed copies the prop without it, and goes on working.
- **It is data, and no code.** `resources/js/blocks/actions.tsx` runs it, and knows only this list. There is no action to scroll, which a link to an [anchor](#layout-blocks) does, none to show or hide any other block, and none that takes what a visitor writes.
- `action` and `href` exclude each other, a `core/button` needs one of the two, and a `core/image` with an `action` needs an `alt`, which is the name of the button.
- The validator refuses, with the rule `action`, a target that is not there, one that cannot do it, and an `index` of no tab or slide. The header, the page and the footer each have their own ids: an action never leaves its own.
- What is pressed is a `<button>`. `aria-expanded` says whether what it opens is open, and `aria-controls` names tabs, slides and menus. The focus goes into a window and comes back to what opened it. `show` on tabs moves it to the chosen tab, and the page scrolls there. Everything else leaves it where it is, and a screen reader hears the new position, such as "2 / 5". The page does not scroll there: put the button near.
- A link that is pressed in a window closes every window that is open, also when one has opened the other: it can lead to a part of the same page.
- What a press does must be in view: a block in a window acts on tabs, slides and menus of the same window alone, and one on the page on those of the page. A [warning](mcp.md#warnings) says when it is not so. A window can be opened from anywhere.
- Without JavaScript an action does nothing. What a window or a tab holds is in the HTML all the same.
- In the builder a person chooses the block by what it says, and then what the press does. A press there selects, as on any block, and acts in the preview.

### Controls that take the look of a design

Each of these has one choice for a page that is drawn by its own blocks. For any other look write the block yourself, in [markup](#markup-blocks) or with code.

| Block                | Choice                                             | What a design gets                                                                                                                                                                                                                                                                                                                                                                                                                                                                                 |
| -------------------- | -------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `core/section`       | `width`: `bleed`                                   | Nothing: no width, no space, no veil. See [Blocks outside a section](pages.md#blocks-outside-a-section)                                                                                                                                                                                                                                                                                                                                                                                            |
| `core/dialog`        | `look`: `bare`, `backdrop`: `brand`                | A window with the background of the page and nothing else, whose blocks reach the edges: put one markup block in it, with the photo, the title and the buttons. `title` is then the name for screen readers, so the title that is seen has level 3. The colour behind it is that of the band. It is 448, 640 or 1024 pixels wide with `width`, at most nine tenths of the screen, and never taller than 85% of it. The button that closes is 3rem, on a phone 44 pixels, 14 pixels from the corner |
| `core/motion-toggle` | `look`: `icon`                                     | A round button of 3rem with the icon, or as wide as its place when that is narrower, down to 44 pixels. The labels are its name                                                                                                                                                                                                                                                                                                                                                                    |
| `core/nav`           | `menuLook`: `icon`, with `fold`                    | On a phone a round button of 3rem with three lines, and a menu under it as wide as what is around: the header, the section or the markup block. It folds only under 672 pixels: for another width or look write [the menu in the markup](#elements-and-attributes)                                                                                                                                                                                                                                 |
| `core/carousel`      | `arrows`: `none`, `loop`, `phone`: `whole`, `show` | A row without buttons, moved by those of a markup block with `next` and `previous`. It goes round, shows up to three slides and one whole slide on a phone, and always follows a swipe. In a browser without the event `scrollend` a swipe stops at the last slide                                                                                                                                                                                                                                 |

They all read `color` and the variables of the theme from what is around, so in a slot of a markup block they have the colours of the page.

**In a composite.** Bind an `action` as any other prop, with a prop that has the same schema: its target is then a block of the page. An action that is written in the tree acts on a block of the same tree, to which you give an `id`. That id holds in each
use of the composite alone, so a page can have the same card with its window many times. The `id` of the instance in the page leads to the first block of the tree: a composite that starts with a `core/dialog` can be opened too.

```json
{
    "type": "core/stack",
    "version": 1,
    "props": {},
    "children": [
        {
            "type": "core/image",
            "version": 1,
            "props": {
                "src": { "$bind": "photo" },
                "alt": { "$bind": "name" },
                "action": { "do": "open", "target": "more" }
            },
            "children": []
        },
        {
            "id": "more",
            "type": "core/dialog",
            "version": 1,
            "props": { "title": { "$bind": "name" } },
            "children": []
        }
    ]
}
```

**A new block that is pressed** copies the prop `action` of `core/button`, with `"role": "action"`, and draws `<ActionButton does={action}>` from `@/blocks/actions` in place of its link. The prop is of the block itself, and not of an item of a list. `narvi:verify` refuses an `ActionButton` in a block without such a prop.

**A new block that is a target** lists what it can do in `actions` of its `block.json`, and runs it with `useTarget`, from the same module:

```tsx
import { useTarget } from '@/blocks/actions';

const [open, setOpen] = useState(false);

useTarget((what) => setOpen(what === 'open' || (what === 'toggle' && !open)), {
    isOpen: open,
});
```

`isOpen` is for one that opens and closes, and `controls` is the `id` of an element that is always in the page. `useTarget` takes one function, and nothing else in its place: it gets the word of `do`, such as `next`, and the `index` of `show` as its second argument. The validator counts the texts of the list with the role `heading`, or else the children.
The tabs, the carousel, the window and the menu of `@/components/ui/` already do their part. `narvi:verify` refuses `actions` that no `useTarget` runs, a `useTarget` without `actions`, and one that does not get a function. Another word for `do` is a change of the engine, in `Narvi\Core\Blocks\Actions`, `actions.tsx` and `schemas/block.json`.

### Movement

`reveal` of a `core/section` and of a `core/box` lets the content appear when it first comes into view: `fade` makes it visible little by little, and `rise` also moves it up a little. Of a section only the content moves, and its background stays.

- **The HTML never hides anything.** The script hides a block once it knows that it is out of view, and only until it is in view. Without JavaScript, on paper and before the page has started everything is there. What is in view when the page opens stays as it is.
- It runs once, and moves nothing else: the block has its place from the start.
- In the builder nothing appears by itself while the page is changed. Look at it in the preview.
- A picture of the whole page that was not scrolled misses what waits below. Scroll first, or ask the browser for less movement.

`core/motion-toggle` is a button that stops and starts what appears, the zoom of an image, and every transition of the page. It starts paused for a visitor whose system asks for less movement, and who can start it there all the same.
The choice holds until the page is left: nothing is stored. The header, the page and the footer share it, so one button is enough. A site on which some movement goes on by itself for more than five seconds needs one ([WCAG 2.2.2](https://www.w3.org/WAI/WCAG22/Understanding/pause-stop-hide.html)). No core block does that by itself, but an animated GIF or WebP does wherever an image is shown: [the library](media.md) serves it as it was uploaded, and this button does not stop it. Do not use one that goes on for more than five seconds.

**A new block that moves** follows the same state, in `resources/js/blocks/movement.tsx`:

- **In CSS** write `moves:` in front of what moves, such as `moves:hover:scale-105`, and never `motion-safe:`. While the movement is stopped, `data-movement` of the `<html>` element also cuts every animation short, and gives every transition no time: none then sends `transitionend`, so nothing may wait for it.
- **What appears** is a `<Reveal effect={reveal} className="...">` from `@/blocks/movement`, in place of the `<div>` that holds the content.
- **What moves by itself**, such as slides that change, reads `const { isMoving } = useMovement()` from the same module, and stands still while it is `false`. It is also `false` in the builder and in an example.
- **A drawing that changes with the time** is a `<Canvas>` from `@/blocks/canvas`. It repeats `draw` while the page moves and the canvas is in view. Otherwise it shows one picture, so draw something whole at the time `0`:

```tsx
import { Canvas } from '@/blocks/canvas';

<Canvas
    className="aspect-video text-highlight"
    label={label}
    draw={(pen, { width, height, time, color }) => {
        pen.set({ fillStyle: color });
        pen.fillRect(0, 0, width * (1 - (time % 5) / 5), height);
    }}
/>;
```

`className` gives it its size, which a drawing does not have. `width` and `height` are in the pixels of the page, `time` is in seconds, and `color` is the colour of the text there, so that the drawing follows the theme. Each picture starts from an empty canvas.
`pen` has the methods of `CanvasRenderingContext2D` that draw shapes and texts, and `set`, because a block changes no object: `pen.set({ lineWidth: 2 })`, not `pen.lineWidth = 2`. It has no images and no way to the page. `label` says what the drawing shows. Without one it is a decoration. A movement of more than five seconds needs a `core/motion-toggle` in the site.

### The map

`core/map` shows the address, a button and a link. Only the button puts the page of OpenStreetMap that is made to be embedded in an `<iframe>`. The reasons:

- **The visitor chooses first.** Until then the browser asks nothing of anybody, so no other site learns who visits the page. `core/video` works in the same way.
- **No script of others runs in the page.** The map is a page of its own in a frame. Its address starts with a constant, and only the checked numbers are added to it.
- **No key and no account**, which Google Maps and most others need, so the block works on a new site.
- **The coordinates are required.** To find the point of an address the site would have to send it to another service. The address is a text for people.
- A picture of the map in place of the button was left out: its tiles are requests to the same site.

Without the map its place is an empty box, so no shape is higher than 512 pixels, however wide the block is.

The frame shows the attribution that OpenStreetMap asks for. A site that sends a `Content-Security-Policy` must allow `frame-src https://www.openstreetmap.org`.

## Block instance

How a block is stored in a page. Every field is required, also when empty. Only `slot` is left out, but in a [markup block with several places](#the-blocks-inside-it).

```json
{
    "id": "b1",
    "type": "core/heading",
    "version": 1,
    "props": { "text": "Hello", "level": 1 },
    "children": []
}
```

## Violations

Each one says where and why:

```json
{
    "file": "fixtures.json",
    "path": "/0/props/level",
    "rule": "maximum",
    "message": "Number must be lower than or equal to 6",
    "found": 9
}
```

`path` is a JSON Pointer inside `file`. For the [source rules](#source-rules) it is `line:column` in `index.tsx`.

## Text with bold, italic and links

A text is always one string. When its prop has `"format": "inline"`, a few markers have a meaning inside it, a small part of Markdown:

| Written             | Shown                                                               |
| ------------------- | ------------------------------------------------------------------- |
| `**bold**`          | **bold**                                                            |
| `*italic*`          | _italic_. `***both***`, and one inside the other, also work         |
| `[text](/services)` | a link. Its text may hold bold and italic, and never another link   |
| `\*`                | a star. A backslash does the same before `[`, `]`, `(`, `)` and `\` |

- **The address of a link** is a path of this site such as `/services` or `/about#team`, or starts with `https://`, `mailto:` or `tel:`, as in `core/styled-text`. No spaces of any kind
  and no parentheses: write `%20`, `%28` and `%29`. Any other address is a violation with the rule `format`, so a text such as `[note](see below)` is written `\[note](see below)`.
- An opening marker has no space after it and a closing one has none before it: `5 * 3 * 2` stays as it is. So does a marker without its pair, and a run of four or more stars.
- A pair can cross a line break, and never a blank line.
- **Nothing else has a meaning**: no underscores, titles, lists, code or images, and no HTML. `<b>` is shown as it is typed, and `save_page` [warns](mcp.md#warnings) about it.
- `maxLength` counts the markers and the addresses too.

The core blocks that take it: `core/text`, `core/list` (each item), `core/faq` (the answer), `core/quote` (the words), `core/image` and `core/gallery` (the captions), and the texts of `core/hero`, `core/hero-with-image`,
`core/call-to-action` and `core/feature-grid`. Titles, labels, buttons and `core/styled-text`, which has a weight and an `href` of its own, show every character as typed.

A component shows any text that people edit with `BlockText`, from `@/lib/block-text`:

```tsx
import { BlockText } from '@/lib/block-text';

<h3><BlockText at="title" value={title} /></h3>
<BlockText at="text" value={text} format="inline" paragraphs />
<li key={index}><BlockText at={`items/${index}`} value={item} format="inline" /></li>
```

- It returns React nodes and never reads HTML, and it adds no element of its own, but `strong`, `em` and `a` for the markers. With `paragraphs` a blank line starts a new `<p>`: space them
  with `[&_p+p]:mt-4`, and not with `space-y-4`, because in the page builder they have another element around them.
- `at` is where the value is in the props. The page builder uses it to write the text in place, so a list that holds texts uses the index as its key, or the text would lose the focus at each letter.
- Write `format="inline"` exactly where `block.json` does. In a composite, give the format to its own prop too when the tree binds it to such a text: `narvi:verify` checks the value in any case, but only the
  declaration tells an agent and the editor that the prop takes the markers.
- A link that did not pass the checks is shown as its text.

`Narvi\Core\Blocks\InlineText` checks the links and `resources/js/lib/inline.ts` reads the whole text. `tests/fixtures/inline.json` holds both to the same grammar.

## Slots

A block has one list of children. A block with several areas (a panel with a header and a body)
models each area as its own child block and restricts `children` to those types:

```json
{ "type": "site/panel", "children": ["site/panel-header", "site/panel-body"] }
```

## Creating a block

```sh
php artisan narvi:make:block site/timeline --title="Timeline" --description="Dated events, from first to last."
php artisan narvi:make:block site/intro --kind=composite
php artisan narvi:make:block site/drawing --kind=markup
php artisan narvi:make:block site/timeline --json  # the same result, for an agent
```

It writes a small block that already passes `narvi:verify`: edit it from there. A composite starts as a
wrapper around the first valid primitive in the directory, one of `core` when there is one, with every prop bound, so create a primitive
first. `--directory` works on a directory other than `blocks/`, such as `modules/contact/blocks`. In `blocks/` the namespace
of an installed module is refused. Outside the repository only a composite and a markup block pass `narvi:verify`: the types and the render of a primitive need the npm packages of the repository.

An existing block is never overwritten. The JSON result is `{ "ok", "type", "directory", "files", "next" }`,
where `next` lists what to do now, or `{ "ok": false, "error" }` with exit code 1.

## Verifying blocks

```sh
php artisan narvi:verify            # every block under blocks/, and the composites of the modules
php artisan narvi:verify --json     # the same report, for an agent
php artisan narvi:verify --no-execute
```

It exits with 1 when a block is not valid. The JSON report is
`{ "ok", "blocks", "violations", "skipped" }`, and each violation has the shape described above,
with `file` relative to the project.

Checks that only read files run first, on every block. The source rules parse `index.tsx`, so they need Node, but no build:

| Rule                                                           | Meaning                                                                                                                                                                        |
| -------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| the contract rules                                             | Everything in this document, per block.                                                                                                                                        |
| `directory`                                                    | `blocks/<namespace>/<name>/` must hold the block of type `<namespace>/<name>`.                                                                                                 |
| `shipped`                                                      | A composite of a module has the type of a block in `blocks/`, which hides it.                                                                                                  |
| `reference`                                                    | A type used in a composite `tree` or in fixture `children` is not installed.                                                                                                   |
| `version`                                                      | An instance names a version other than the installed one.                                                                                                                      |
| `children`                                                     | A block is nested under a block that does not accept it, at any depth.                                                                                                         |
| `cycle`                                                        | A composite contains itself, directly or through other composites.                                                                                                             |
| `section`                                                      | The fallback of a primitive starts with a `core/section`, which the page already puts around the block.                                                                        |
| the source rules                                               | A component uses something that is not on the lists of [Source rules](#source-rules): `import`, `syntax`, `global`, `member`, `element`, `prop`, `url`.                        |
| `size`                                                         | Once composites are expanded, an instance is more than 5000 blocks or 1 MB of props, or nests deeper than 64 levels.                                                           |
| `action`                                                       | A press has two things to do or none, or an [action](#actions-between-blocks) written in a tree acts on a block that the tree does not have or that cannot do it.              |
| `element`, `attribute`, `text`, `prop`, `id`, `slot`, `markup` | The `markup` of a [markup block](#markup-blocks) holds something that is not on its lists. `markup` is for one that a browser would read in another way, or that is too large. |
| `style`                                                        | The `style` of a markup block holds something that is not on its lists.                                                                                                        |
| `source`                                                       | No installed module answers the `data.source` of a block.                                                                                                                      |

A composite's tree is checked after its bindings are replaced by props: once per fixture, and once
more per fixture with every optional prop left out. Wherever a composite is used, in another tree
or in fixture children, it is expanded and checked again with the props given there.

Checks that run the components come last, only when everything above passed, and need Node:

| Rule     | Meaning                                                                                                                                                                               |
| -------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `types`  | The component does not accept the props its schema declares, takes a prop the schema lacks, has no `children` prop although the block accepts children, or is not the default export. |
| `render` | A fixture throws when rendered.                                                                                                                                                       |
| `a11y`   | A rendered fixture breaks an [axe](https://github.com/dequelabs/axe-core) rule.                                                                                                       |

Rules about an element's parent (a list item must be in a list) are not applied to the outermost
element of a block: its own fixture renders it alone. They apply when it is rendered inside a parent.

`--no-execute` skips `types`, `render` and `a11y`, so nothing in a block is run. Every other rule still applies. Where Node or its
dependencies are missing, the source rules cannot run either: with `--no-execute` the report then lists "Component source"
in `skipped` and the checks on the JSON files are made, and without it the report holds a `tooling` violation. A block
installed at runtime is checked like `--no-execute`, and a composite and a markup block never need Node. One with code gets the source rules too where the server has Node, and on every site in the [browser of the administrator](#from-sent-to-seen).

A component receives its props, plus `children` when the block accepts child blocks:

```tsx
import type { ReactNode } from 'react';

type Props = { text: string; level?: 1 | 2 | 3; children?: ReactNode };

export default function Heading({ text, level = 2 }: Props) {
    const Tag = `h${level}` as const;

    return <Tag>{text}</Tag>;
}
```

## How a block looks

- **It follows the width of the page around it, not of the window.** The public site and the previews of the panel set a
  [container](https://tailwindcss.com/docs/responsive-design#container-queries), and a preview can be narrower than the window. Use
  `@2xl:` (from 42rem) and `@5xl:` (from 64rem), never `sm:`, `md:` or `lg:`, and no `@container` in a block, but in a window that opens over the page, as in `core/dialog`.
- **It uses the colours of `resources/css/app.css` by name**, such as `bg-card`, `text-muted-foreground` or `border`, so it works in the
  light and in the dark theme. `bg-primary` is for what a visitor presses. It is not readable as text on a light background: for text in the brand colour use
  `text-highlight`. The theme of the site gives these names their values, so a block never holds a colour, a font or a radius of its own. `font-heading` is the font of the titles, which `h1` to `h6` already have.
- **The `primary` background of `core/section` and `core/card` is the class `band`**: the band colour of the [theme](site.md#theme), the navy of the brand by default. It can be dark or light. It gives
  the colours other values for everything inside it. A block that uses them by name needs nothing more there: a button in
  `bg-primary` stays visible, and a field or an error message stays readable.
- **For quieter text use `text-current/80`**, which follows the colour around it.
- **Corners are `rounded-md` for what is pressed or filled in, and `rounded-lg` for a surface**, such as a card or an image.
- **Padding and gaps of what holds other blocks follow the density of the theme**: `gap-[calc(--spacing(6)*var(--density))]`, not `gap-6`. The space at the sides of a section,
  the size of a text and the height of what is pressed do not.
- **The space between blocks comes from what holds them.** `core/section` and `core/card` set it. A block that must stand further from the
  one before adds `not-first:mt-*`, which `core/columns` removes from the blocks that it puts side by side.
- **The time comes from `useNow`**, from `@/lib/use-now`: milliseconds that are new at each second, with one timer for the page. It is `null` on the server and in the first render, so that both write the same
  HTML: draw something without the time then.
- **Movement is CSS**, a transition, a [`Reveal`](#movement) or a [`Canvas`](#movement), and is off for who asked for less movement or stopped it.

## One interface for people and agents

An agent that visits a site for somebody reads the HTML, the accessibility tree and screenshots. What helps it helps people too, so there is one interface for everybody. For a
block with states, such as a search, filters, a large menu or a cart:

- **Each state that matters has an address.** A search, a filter or a page of a list is in the URL, so it can be opened, sent and found again.
- **Each result is said in the text**, in a `role="status"` region: "12 products", "Added to the cart". A colour, an icon or a movement alone says nothing to who does not see it.
- **Nothing appears only on hover.** What a pointer shows, the keyboard and a press show too.
- **What leads somewhere is a link and what does something is a button**, each with a name in words. A field has a visible label.
- **The page does not move under who reads it**: leave the room for what comes later.

`resources/js/starter-site.test.ts` proves it on the starter site in Chrome, in CI: it finds the contact page from the menu and sends the form by role and name only, with JavaScript and without, uses the link to the
content, and runs axe on whole pages. Without `NARVI_BROWSER_URL` it is skipped. To run it, publish the pages of `narvi:starter`, turn on [server-side rendering](install.md#server-side-rendering), then
`NARVI_BROWSER_URL=http://127.0.0.1:8000 npx vp test run resources/js/starter-site.test.ts`. It sends messages, so never use the address of a real site. The form takes five a minute: a second run needs a minute of pause.

## Source rules

`resources/js/blocks/source-rules.mjs` parses each component with the TypeScript compiler and never runs it. It is one module, for Node and for a browser, with the same answer in both, which a test compares. It lists what a
component may use, and refuses the rest:

| Rule      | What is allowed                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                              |
| --------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `import`  | By name, at the top of the file: `Fragment`, `useEffect`, `useId`, `useMemo`, `useReducer` and `useState` of `react`, the icons of `lucide-react`, `clsx`, `class-variance-authority`, the components of `@/components/ui/` in the list `uiComponents`, which are all but the sidebar, `ActionButton` and `useTarget` of `@/blocks/actions`, `Canvas` of `@/blocks/canvas`, `Reveal` and `useMovement` of `@/blocks/movement`, `cn` of `@/lib/utils`, `BlockForm`, `BlockImage`, `ImageCredit`, `BlockText`, `ConsentBanner` and `ConsentButton` of `@/lib/consent`, `measure` of `@/lib/measure`, `own`, `safeUrl` and `useNow` of their modules in `@/lib/`. With `import type`, any type of these modules |
| `syntax`  | Functions, constants, conditions, loops and JSX. Variables are declared with `const` or `let`, never `var`, and a function at the top level of the file or as a constant: `const submit = () => {}`. No `import()`, classes, `this`, `async` or `declare`, and no comment that turns off the type check, such as `@ts-nocheck`. No computed names in an object, and only an object written in the file is copied into another                                                                                                                                                                                                                                                                                |
| `global`  | `Array`, `Boolean`, `Date`, `new Error(...)`, `Intl`, `Map`, `Math`, `Number`, `RegExp`, `Set`, `String`, the functions that parse numbers and encode addresses, `JSON.parse`, and `Object.keys`, `hasOwn`, `entries` and `values`. Everything else that the file does not declare is refused: `window`, `document`, `fetch`, `localStorage`, `eval`, timers                                                                                                                                                                                                                                                                                                                                                 |
| `member`  | Any name but those that lead to running code, to raw HTML or to the page, such as `constructor`, `innerHTML` and `ownerDocument`, and `then`, because React changes an object that has it. `Array` and its functions are only called, never passed on: `Array.from(list)`. `type` and `render` are read only from a constant object, so a component cannot read a prop with one of these names. No computed name, `sizes[size]`: call `own(sizes, size)`, only on a constant object of the file. A block changes its own variables, never an object                                                                                                                                                          |
| `element` | The HTML elements that show text, tables, lists, fields and media, the basic shapes of SVG, and `<iframe>`. No `script`, `style`, `object`, `embed`, `link`, `meta`, `base`, `form` or `img`. A tag in a variable must come from a constant. A component of the interface is used only as a tag                                                                                                                                                                                                                                                                                                                                                                                                              |
| `prop`    | No spread on an element, and on a component of the interface only of an object written in the file. A handler (`onClick`) is a function of the file, and takes from its event only `preventDefault`, `stopPropagation`, the key, `clientX`, `clientY` and `pointerType`, or the `value`, `checked` and `open` of the target. A `ref` only moves the focus. `target` is `_blank`, `_self`, `_parent` or `_top`, written in the code. `BlockForm` is written as in [Sending data](#sending-data)                                                                                                                                                                                                               |
| `url`     | In `href`, `src`, `poster` and the like: `safeUrl(...)`, or an address whose start is written in the code, up to the `/` after the site. For an `<iframe>` only the second, in a `src` on its own tag. The attribute is spelt as React does: `xlinkHref`, not `xlink:href`                                                                                                                                                                                                                                                                                                                                                                                                                                   |

`safeUrl`, from `@/lib/safe-url`, returns an address that starts with `https://` or with a single `/`, and `undefined` for any other.
Keep the `pattern` in the schema of the prop too: it tells who writes the page what is wrong. Copy it from `href` of `core/button`: it names the spaces of Unicode (`\\p{Z}` and `\ufeff`),
which `\s` holds in JavaScript and not in PHP. Without them the server takes a link that `safeUrl` does not show.

```tsx
import { safeUrl } from '@/lib/safe-url';

<a href={safeUrl(href)}>{label}</a>;
```

`BlockImage` takes any address, because an image never runs code. `core/video` writes the site of each player in the code, and
adds only the id of the video.

`own`, from `@/lib/own`, returns the property that the object itself holds, and `undefined` for any other name. `sizes[size]` would
give for a name such as `constructor` what every object inherits, and the type of a prop does not stop such a value when the
component runs. The rules check every value of the object as if it was the one chosen. Handle `undefined` before reading from the result
or using it as a tag:

```tsx
import { own } from '@/lib/own';

const tags = { ordered: 'ol', unordered: 'ul' } as const;

const Tag = own(tags, style) ?? 'ul';
```

What the rules follow is what is written in the file: constants, choices between them, constant objects, and functions with one
expression. When they cannot tell where a tag, a handler, an address or a spread comes from, they refuse it.

### What this does not guarantee

This is static analysis of code that enters through the repository. **It is not a sandbox**: once built, a component runs with the
same rights as the rest of the page.

What the rules do guarantee is about the text of one `index.tsx`: it holds only the syntax, the globals, the imports and the elements of the
table above, and none of the members and attributes that they refuse by name. Each tag, handler and spread was followed to a value that is
written in the file, and each address to one or to `safeUrl`. Every
evasion in `tests/fixtures/blocks/evasions.php` is refused. That the component is therefore harmless is a conclusion, and rests on
what the rules cannot see:

- **What others do with it.** React, Radix, the other packages and the browser receive the objects and the attributes that the rules accept. That
  `asChild` moves an attribute to another element, or that React writes to an object with `then`, is known only because somebody
  looked. An upgrade can add another case.
- **What a value is when it runs.** The rules follow names and texts. A type such as `any` can hide the rest from `tsc` too.
- **What is new.** Members, attributes and addresses that do harm are listed by name. A new one of the language, of React or of the
  browser is accepted until it is added. Imports, globals, elements and syntax are the other way round: only what is listed is accepted.
- **How the build reads the file.** The rules use the TypeScript compiler, and the build uses another one. Where the two are known to
  disagree on what a name stands for (`var`, and functions inside functions), the syntax is refused. Code that came in at runtime is built by the compiler of the rules itself.

So a primitive still needs a reviewer, who must look at:

- every change outside `index.tsx`: the rules trust `@/components/ui/*`, `@/lib/*`, the npm packages, and the rules themselves;
- the sites written in the code, above all of an `<iframe>`, which can show and track anything, and the `action` of a `BlockForm`
  with the route behind it;
- the windows that it opens: their classes, `overlayClassName` and `closeClassName`, can cover the whole page and hide the button that closes them;
- CSS: `className` and `style` can load a file from another site with `url(...)`, cover the page, or hide text. So can the attributes of SVG that
  take a `url(...)`, such as `fill`, `mask`, `filter` and `clipPath`, also with a text from a prop;
- the attributes of an `<iframe>` that say what it may do, such as `allow` and `sandbox`;
- the `pattern` of the props that hold addresses: `safeUrl` and `BlockImage` accept every `https://` site;
- what the block says and asks for: a field for a password passes every rule;
- code that never ends or is slow after a click: only the first render is run;
- what differs between the server and the browser, such as `Date` and `Math.random()`: with server-side rendering React reports it, and the
  rules do not.

## Showing an image

A component shows the value of a `"format": "image"` prop with `BlockImage`, from `@/lib/block-image`. `narvi:verify` refuses
a plain `<img>`:

```tsx
import { BlockImage } from '@/lib/block-image';

<BlockImage
    src={src}
    alt={alt}
    className="aspect-square w-full object-cover"
    frame={1}
/>;
```

- The props of the block stay as they were written: `src` is the address of the original. For a public page the server looks up, in one
  query, every image of the [media library](media.md#smaller-copies) among the props, and sends the size and the smaller copies of each in the
  `images` prop of the page. `BlockImage` reads them from a React context, so no component receives, declares or loads them.
- For an image with copies it writes `srcset` and `sizes`. For any image of the library it writes `width` and `height`, which keep its space on
  the page. Every image is loaded lazily, but the one [at the top of the page](media.md#smaller-copies).
- An address that is not exactly `/storage/media/<file>` of the library, such as one of another site, is used as it is. So are all of them in fixtures
  and in the previews of the panel.
- `frame` is the width of the frame divided by its height. Give it when the image is cropped to fill one: the browser then
  counts only the part that is shown.
- `className` must set the width when the image has to fill its place. Without one it takes its own size: keep `max-w-full h-auto`.
- `<ImageCredit src={src} />`, from the same module, shows [who made the image](media.md#credit) as the library says, and nothing when it does not say. Put it after the image, and not inside a button: it may hold a link.
  The server sends the credit only for the images in the props of a block whose own prop `showCredit` is `true`, so the block needs one of that name, with `false` as its `default`.
- `opened` is for an image that the visitor asked to see large, in a window: it loads at once, as wide as the window and never wider than the original. See `core/gallery`.

## Sending data

A block renders its props, and what [its source](#blocks-with-live-data) answers. It never loads data by itself, and there is one way to send some: a form made with `BlockForm`, from
`@/lib/block-form`. This is `contact/form`, shortened:

```tsx
import { BlockForm } from '@/lib/block-form';

<BlockForm action="/contact/messages" className="space-y-4">
    {({ processing, sent, errors }) => (
        <>
            <Label htmlFor={`${id}-name`}>{nameLabel}</Label>
            <Input id={`${id}-name`} name="name" required />
            {errors.name && <p role="alert">{errors.name}</p>}
            <Button disabled={processing}>{submitLabel}</Button>
            <p role="status">{sent && successMessage}</p>
        </>
    )}
</BlockForm>;
```

- It sends the named fields with `POST`, protected against requests forged by other sites, without reloading the page. The
  fields are emptied when the server accepts them, and kept when it does not.
- `errors` holds the first message of the server for each field it refused, and `sent` says that the last try was accepted.
- Without JavaScript the browser sends the form by itself, and the first render of the next page has the same `errors` and `sent`. For `sent` the route calls
  `Inertia::flash('sent', '<the action of the form>')`. The page opens at the form, because its address ends with the `id` of the form. Two forms of a page with a field of the same name would both show its error.
- `action` is a path of this site, written in the component. Never take it from a prop: whoever edits a page would choose
  where the data of visitors goes. `narvi:verify` accepts only the form above: `action` first, as plain text that starts with
  one `/`, and no spread.
- The route belongs to a [module](modules.md), or to the site. It is public: it must validate every field, limit the rate
  with `throttle`, and answer with `back()`. `modules/contact/src/MessageController.php` is an example.
- `narvi:verify` still refuses `fetch` and every other network call, and also a plain `<form>`, `formAction`, and `BlockForm` used
  other than as a tag.
- In the previews of the admin panel a form sends nothing.
- A form that the server accepted is [measured](modules.md#measurementmodule-adapter-script) as `form_sent`: the block does nothing for it. A route can name another event, or none: see [`measured`](modules.md#events-from-the-server).

## Measuring

A block says that something happened with `measure`, from `@/lib/measure`:

```tsx
import { measure } from '@/lib/measure';

<button
    onClick={() =>
        measure('cart_add', {
            sku,
            quantity: 1,
            value: 12900,
            currency: 'EUR',
        })
    }
/>;
```

| Event            | Fields                                  | Who says it                                                                                                 |
| ---------------- | --------------------------------------- | ----------------------------------------------------------------------------------------------------------- |
| `page_view`      | `path`                                  | The site, without the query                                                                                 |
| `contact_click`  | `kind`: `telephone`, `email`, `message` | The site, from the address of the link: `tel:`, `mailto:`, `sms:`, WhatsApp, Telegram, Messenger and Signal |
| `outbound_click` | `host`                                  | The site, for a link to another one that is none of the above                                               |
| `file_download`  | `file`, its path                        | The site, for a link to a file, by its extension or its `download` attribute                                |
| `form_sent`      | `form`, the `action`                    | `BlockForm`                                                                                                 |
| `product_view`   | `sku`, `value`, `currency`              | A block                                                                                                     |
| `cart_add`       | `sku`, `quantity`, `value`, `currency`  | `BlockForm`, when the route says so                                                                         |
| `checkout_start` | `items`, `value`, `currency`            | The checkout of the shop, and that of the bookings                                                          |
| `purchase`       | `order`, `items`, `value`, `currency`   | The server, or a block                                                                                      |

- `schemas/events.json` is the list, for TypeScript and for PHP: each event with its fields as a JSON Schema and an example. `value` is a whole number in the smallest unit of the currency, such as cents. Each of the `items` has `sku`, `quantity` and `value`.
- `shop/product` of the [shop module](modules.md#the-shop-module) sends `product_view` when it shows a whole product, once for each variant that a visitor opens, and `cart_add` when the server put the product in the cart. Its checkout sends `checkout_start`. The server sends `purchase` once an order is paid, and the page of the thanks says it with the same number.
- The [bookings module](modules.md#the-bookings-module) sends `product_view`, `checkout_start` and `purchase` from its own pages. Its blocks send nothing: they lead there.
- The list is closed. A field that is not in it is dropped, and an event with a wrong value or another name is not sent: in development the console says which one, never the value. A file whose name has a space, a plus or an at sign counts as a wrong value. A click with the middle button is not counted. **Never pass a name, an email address, a telephone number or the text of a message**, also not inside a code or a path.
- For a form and an order the server can [say it too](modules.md#an-event-that-the-server-confirms), and a tool counts both as one.
- It does nothing until a module [connects a tool](modules.md#measurementmodule-adapter-script) and the visitor [agrees](modules.md#the-measurement-module), and in the panel.

`ConsentBanner` and `ConsentButton`, from `@/lib/consent`, are for a block that asks for that agreement. `modules/measurement` has the two that a site needs.

## Limits of the checks

- Colour contrast is not checked: it needs a real browser. Only the pages of the starter site are, [in CI](#one-interface-for-people-and-agents).
- `types` proves the component accepts every value the schema allows. It does not prove the
  component uses every prop.
- An `<iframe>` in the first render stops the accessibility check, which cannot look inside it. Show the frame only once the
  visitor asks for it, as `core/video` and `core/map` do, which also keeps the other site from tracking everyone. What appears after a click
  is not checked: test it in `resources/js/blocks/`, as `video.test.tsx` does.
- The checks that run components need a POSIX system.
- The source rules are not a sandbox: see [What this does not guarantee](#what-this-does-not-guarantee).

## Installing blocks at runtime

A composite and a [markup block](#markup-blocks) are JSON, so a site can install one without a build and without touching the repository. A primitive is
code: it comes in too, and is [held until an administrator approves it](#code-that-came-in-at-runtime). A site with one of its own in `blocks/` [updates with git](updates.md#a-site-deployed-with-git).

There are three ways in, and all go through `Narvi\Core\Blocks\Installer`:

- the **Blocks** page of the admin panel, `/admin/blocks`, which takes a package. Every approved user sees the
  catalogue and downloads installed blocks. Each block has a page of its own, `/admin/blocks/<namespace>/<name>`, with
  its examples, its settings, the tree of a composite to read, and where it is used. Only an administrator installs and removes, after confirming their password, which
  is asked for before the window opens. A block that something uses cannot be removed. A markup block and a block with code then wait for [the approval](#the-approval);
- the `install_block` and `remove_block` tools of the [MCP server](mcp.md), which take a markup block only where [an administrator allows it](mcp.md#a-markup-block), and `submit_block`, for [one with code](mcp.md#a-block-with-code);
- `composites` of its tool `save_page`, which saves a page together with the blocks it needs: see [Composites with a page](mcp.md#composites-with-a-page).

An installed block is stored in `storage/app/blocks/<namespace>/<name>/`, outside the repository: include it in the
backups and share it between the servers of the site. It belongs to the checkout and not to the database: two sites that run from one checkout share these blocks, unless each has its own `LARAVEL_STORAGE_PATH`. The user of the web server and the one that runs `artisan` must
both be able to write there. Pages, the editor and the validator see it at the next request.

### The gate

The candidate is checked together with the blocks already there, with the rules of `narvi:verify --no-execute`. These
rules are added:

| Rule        | Meaning                                                                                                                                                         |
| ----------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `kind`      | The block is a primitive, and its `index.tsx` is missing: it came with a way in that is only for JSON.                                                          |
| `namespace` | The block is in the `core` namespace, in that of an installed [module](modules.md), or not in the one of its directory. Or it has code, and is not in `site`.   |
| `shipped`   | A block of that type ships in `blocks/`. It cannot be replaced.                                                                                                 |
| `pattern`   | The type is not `namespace/name`.                                                                                                                               |
| `installed` | In `composites` only: a different block of this type is installed, and the call does not ask to replace it.                                                     |
| `in_use`    | On removal only: a stored page, drafts included but not the trash, the header, the footer or a template of the site, or another block uses it. `path` is where. |
| `exists`    | On removal only: no block of that type was installed at runtime.                                                                                                |

`file` is `<namespace>/<name>/block.json`, `fixtures.json` or, of a block with code, `index.tsx`, where `path` is `line:column`, or only `block.json` when the type is not `namespace/name`. It is `page <path>` for a stored page, or
`header`, `footer` or `template <name>` for those of the site.

- A package is installed whole or not at all.
- Installing a type that is already installed replaces it, and the pages that use it change at once: with a markup block they show nothing in its place until it is approved again, and with a block with code its fallback. It is refused when
  another block, a stored page, or the header, the footer or a template of the site, that was valid would no longer be: the version is still `1`, so what is stored must
  keep working.
- Accessibility and rendering are not checked, because nothing is run. Look at the examples in the catalogue: it shows
  their previews up to 5000 blocks and 1 MB of props for the whole page, and the rest without one.
- If a later release of the code ships a block with the type of an installed one, the shipped one is used. If a module is
  added later, the blocks installed in its namespace are no longer used, and can be removed.
- The blocks of a [module that is off](modules.md#on-and-off) are not in the catalogue, also those that are published in `blocks/`. `narvi:verify` checks them all the same.

### Packages

A package is a `.zip` that holds, for each block, exactly `<namespace>/<name>/block.json` and
`<namespace>/<name>/fixtures.json`, and `<namespace>/<name>/index.tsx` for one with code. Any other entry is refused, also one for a directory:

```sh
zip -r -D blocks.zip site/intro site/hero   # -D leaves out the directories
```

| Limit                       | Value  |
| --------------------------- | ------ |
| The `.zip` itself           | 2 MB   |
| Blocks in one package       | 50     |
| One file, uncompressed      | 256 KB |
| All the files, uncompressed | 5 MB   |
| Compression of one file     | 100:1  |

`Narvi\Core\Blocks\BlockPackage` reads it: symbolic links, encrypted entries and entries that lie about their size are
refused, and nothing is extracted to the disk. The rules are `zip`, `entry` and `size`. PHP must also accept the upload:
see `upload_max_filesize` and `post_max_size`.

The catalogue downloads one installed block, or all of them, as a package that another site can install. A set over the
limits above can be downloaded, but must be split before it is uploaded.

## Version changes

An instance stores the version it was written for, and one version of a block is installed at a time.
A block that moves to a new version must ship a migration that rewrites stored instances of the
previous one. Old versions are not kept installed side by side.

The migration format is not part of contract 1 yet, so the loader accepts only `"version": 1`.
