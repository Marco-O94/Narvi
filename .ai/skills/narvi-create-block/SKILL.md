---
name: narvi-create-block
description: 'Create a new Narvi block, primitive (React component), composite (JSON tree of other blocks) or markup (HTML, SVG and CSS without script), from the choice of kind to a passing narvi:verify. Use when asked to add, build or scaffold a block.'
license: MIT
metadata:
    author: narvi
---

# Create a Narvi block

The contract is in `docs/blocks.md`, and the schemas in `schemas/` enforce it. Read `docs/blocks.md` first.

## 1. Look at what exists

Read `title`, `description` and `props` in every `blocks/*/*/block.json`. Start with
`blocks/core/`.
If a block already does the job, stop and use it. On a running site also call `list_blocks` of the `narvi` MCP server:
it includes the blocks installed at runtime.

## 2. Choose the kind

- **composite** whenever existing blocks can express it: it is JSON, with no code and no build.
- **markup** for a drawing or a layout that no block has, such as an illustration or parts that overlap: HTML, SVG and CSS from closed lists, with no code and no build. A part of it can be a link, a button that acts on another block, or a `<details>`. Never for other behaviour.
- **primitive** only when behaviour or a drawing over time is needed. It is code: it needs this repository, a review and a build, or on a running site the approval of an administrator: see [Send one with code](#send-one-with-code-to-a-running-site).

A design that has to look like a given page is markup, section by section: see the `narvi-import-page` skill. Most others that no block has are not new markup: build them as a composite of `core/box`, `core/stack`, `core/grid`, `core/styled-text` and `core/badge`, inside
a `core/section`. See "Layout blocks" in `docs/blocks.md` for what each one does and what they cannot do, and `tests/fixtures/composites/site/` for a pricing table, an opening beside an image and a row of logos.

**A composite for one site does not need the repository.** Write its `block.json` and `fixtures.json` as steps 4 to 6
say. When you build a page that uses it, send it in `composites` of `save_page`, in the same call: see "Design something new" in the `narvi-build-page` skill.

Use the MCP tool `install_block` only for a block without a page: one for the header or the footer, one that people will use later from the builder, or a change to a block that several
pages use already (`block` and `fixtures` are the content of the two files):

1. Call it with `dry_run: true` and fix every violation. It makes the checks of `narvi:verify` that run no code.
2. Call it without `dry_run`. Pages can use a composite at once.

A markup block on a running site is refused with the rule `not_allowed` until an administrator turns on "Agents may send markup blocks" in the panel, under Site, Identity. It then waits: visitors see nothing in its place until an administrator approves it at the `review_url` of the answer, and each new content waits again.
No tool does either: tell the user. To change one that visitors see, install the new one under another type. In the repository it needs no approval.

### Send one with code to a running site

1. Look at `agents_send_code` in `get_site`. While it is `false`, `submit_block` is refused with the rule `not_allowed`: tell the user that an administrator turns on "Agents may send blocks with code" in the panel, under Site, Identity. No tool does.
2. Write the three files as steps 4 to 6 say, with a type in `site`. Add a `fallback` to `block.json`: a tree of other blocks, as the `tree` of a composite, that says the same without the behaviour. A decoration needs none. When `children` is not `[]`, put `{"$bind": "children"}` once among the `children` of the block of the fallback that should hold what a page puts inside yours, with `"slot": "name"` for a place of a markup block: without it visitors do not see those blocks until the approval. Visitors have it until the approval, without JavaScript and after an error. Start it with a `core/stack` or a `core/box`, never with a `core/section`, and make it about as tall as the block, so that the page does not jump.
3. Call `submit_block` with `block`, `fixtures`, `code`, which is the text of `index.tsx`, and `dry_run: true`. Fix every violation, then call it without `dry_run`.
4. Give the user the `review_url`. An administrator sees the source and the preview there, and approves or refuses it.
5. When `source_checked` was `false`, or the user says that the checks did not pass, read `checks` and `violations` of `get_block`, correct the files and send all three again.

Never replace one that visitors see: they lose it until the new content is approved. Send the new one under another type.

### Whatever you send

Skip steps 3 and 7. The type cannot be in `core` or in the namespace of a module, or be one that ships in `blocks/`, and every block in the tree must be
installed already. To change the block, install the same type again: that is refused when a stored page, or the
header or footer of the site, would no longer be valid. `remove_block` removes it, unless it is in use. Use the repository when the block should ship with the code.

A composite accepts no children. A block that must hold arbitrary child blocks is a markup block with a `<slot></slot>`, or with several that have names, or a primitive.

## 3. Generate it

```sh
php artisan narvi:make:block acme/checklist --kind=primitive --title="Checklist" --description="A titled list of short points, each with a check mark." --json
```

```
php artisan narvi:make:block <type> [--kind=primitive|composite|markup] [--title=] [--description=] [--directory=blocks] [--json]
```

- It creates `<directory>/<namespace>/<name>/` with `block.json`, `fixtures.json` and, for a primitive,
  `index.tsx`. The result already passes `narvi:verify`.
- `--json` prints `{"ok", "type", "directory", "files", "next"}`, or `{"ok": false, "error"}` with exit code 1.
- A composite starts as a wrapper around an existing primitive in the directory, so there must be one. Replace its
  `props`, its `tree` and its fixture: the wrapper only shows the shape.
- It refuses to overwrite an existing block.
- `<type>` is `namespace/name`, each part matching `[a-z][a-z0-9-]*`. Use `core` for a block shipped with
  Narvi itself, in this repository, and `site` for a block that belongs to one site. The name of a module is for its
  blocks: create one with `--directory=modules/<module>/blocks`, then run `php artisan narvi:modules:publish`.
- Keep the directory of a primitive inside the repository: elsewhere it does not pass `narvi:verify`, whose types and render need the npm packages of the repository.

Replace the generated content in the steps below. Add no other file: the directory may not hold any.

## 4. Design the props

`props` accepts a subset of JSON Schema, defined in `schemas/props.json`.

- Every schema has a `type`. Every top-level prop also has a `description`.
- Write descriptions for the agent that will fill the prop: what goes in it and when to use each value. Of each, the first
  sentence is also the help under the field in the builder: make it short and for a person, without the values of an enum,
  and call another prop by its label there, such as Paging and not `paging`.
  The block's own `description` (10 to 500 characters) is how an agent chooses the block.
- Style choices are enums with a meaning (`"enum": ["sm", "md", "lg"]`), never CSS classes or raw CSS values.
- Every object, nested ones included, has `properties` and `"additionalProperties": false`.
- Every array has `items` and `maxItems`, 1000 at most. Choose the largest number that still looks right.
- A `default` in a composite reaches its tree when the page omits the prop. In a primitive the component must fall back to the same value itself.
- For the address of an image use `"format": "image"`, so that the builder shows the picker of the media library.
  Copy the `pattern` of `src` in `blocks/core/image/block.json`: the format does not check the value. Name the
  alternative text next to it `alt`: the picker fills it. In a composite, set the format on its own prop too.
- For a text whose sentences may hold bold, italic and links use `"format": "inline"`, and `BlockText` with `format="inline"` in the component. In a composite, set it on the prop that the tree binds to such a text, such as the `text` of
  `core/text`: nothing checks that you did, but without it nobody knows that the prop takes the markers. See "Text with bold, italic and links" in `docs/blocks.md`.
- In a primitive give a `role` to each prop that holds content: `heading` with `level`, `text`, `quote`, `list`, `link` with `label`, `image` with `alt`. The page is also there as Markdown, for readers that do not run the component. As soon as one
  prop has a role, those without one are left out; `none` says so for a block that has nothing to read. See "The role of a prop" in `docs/blocks.md`. A composite needs none.
- Names are camelCase, at most 50 per object. `key`, `ref` and `children` cannot be top-level props, nor `data` in a block with a source.
- List in `required` only what the block cannot render without. For the rest, declare a valid `default`
  and use the same value in the component: validation never writes the default into the data.
- `$ref`, `$defs`, `allOf`, `anyOf`, `oneOf`, `not` and `patternProperties` are refused.

A primitive that shows what a module knows now, such as its products, names a source in `data`: see "Blocks with live data" in `docs/blocks.md`. Its props are the
question, the component gets the answer as the prop `data`, and each fixture needs a `data` too. The module registers the source, or `narvi:verify` refuses the block. The core has one source, `core/languages`: this page in the other languages of the site.

`children` lists the child types the block accepts: `[]` for none, `["*"]` for any. For a block with
several areas, make each area its own child block and accept only those types.

Keep `contract` and `version` at `1`.

## 5. Write the fixtures

`fixtures.json` holds 1 to 50 examples, each with a unique lowercase `name`, `props` and, optionally, `children`.
The first one is the cover of the block in the catalogue: make it the example that shows the block best.
Each one is validated, rendered and audited for accessibility, so cover:

- a realistic default;
- only the required props;
- every enum value that changes the markup;
- the longest text and the fullest array you allow. For a composite this matters most: its tree is
  checked only with the values in its fixtures.

A fixture child is a full instance: `id`, `type`, `version`, `props` and `children`, all required.

## 6. Write the content

### Primitive example

`blocks/acme/checklist/block.json`

```json
{
    "contract": 1,
    "type": "acme/checklist",
    "version": 1,
    "kind": "primitive",
    "title": "Checklist",
    "description": "A titled list of short points, each with a check mark. Use it for features or inclusions, not for ordered steps.",
    "props": {
        "type": "object",
        "additionalProperties": false,
        "required": ["title", "items"],
        "properties": {
            "title": {
                "type": "string",
                "role": "heading",
                "minLength": 1,
                "maxLength": 80,
                "description": "Heading above the list, without final punctuation."
            },
            "items": {
                "type": "array",
                "role": "list",
                "minItems": 1,
                "maxItems": 12,
                "uniqueItems": true,
                "items": { "type": "string", "minLength": 1, "maxLength": 120 },
                "description": "The points, one short phrase each."
            },
            "size": {
                "type": "string",
                "enum": ["sm", "md"],
                "default": "md",
                "description": "Text size. Use sm in narrow areas."
            }
        }
    },
    "children": []
}
```

`blocks/acme/checklist/fixtures.json`

```json
[
    {
        "name": "default",
        "props": {
            "title": "What you get",
            "items": ["Free delivery", "Two-year warranty"]
        }
    },
    {
        "name": "small",
        "props": { "title": "Included", "items": ["Setup"], "size": "sm" }
    }
]
```

`blocks/acme/checklist/index.tsx`

```tsx
import { Check } from 'lucide-react';
import { cn } from '@/lib/utils';

type Props = { title: string; items: string[]; size?: 'sm' | 'md' };

export default function Checklist({ title, items, size = 'md' }: Props) {
    return (
        <section className={cn(size === 'sm' ? 'text-sm' : 'text-base')}>
            <h2 className="font-semibold">{title}</h2>
            <ul className="mt-2 space-y-1">
                {items.map((item) => (
                    <li key={item} className="flex gap-2">
                        <Check aria-hidden="true" className="size-4 shrink-0" />
                        {item}
                    </li>
                ))}
            </ul>
        </section>
    );
}
```

- The component is the default export, and its props match the schema: a prop missing from `required` is
  optional (`?`), and an enum is a union of its values. It takes no prop that the schema lacks.
- Add `children?: ReactNode` and render it only when `children` in `block.json` is not `[]`. To place each block inside by itself read it as an array: `Array.isArray(children) ? children : [children]`. `Children` of `react` is refused.
- Import by name, and only what "Source rules" in `docs/blocks.md` lists: six exports of `react`, `lucide-react`, `clsx`,
  `class-variance-authority`, `@/components/ui/*`, and `cn`, `BlockForm`, `BlockImage`, `BlockText`, `ConsentBanner`, `ConsentButton`, `measure`, `own`, `safeUrl` and `useNow` from `@/lib/`, `ActionButton` and `useTarget` from `@/blocks/actions`, `Canvas` from `@/blocks/canvas`, and `Reveal` and `useMovement` from `@/blocks/movement`.
- Pass an address from a prop through `safeUrl` from `@/lib/safe-url`: `<a href={safeUrl(href)}>`. Copy the `pattern` of `href` in `blocks/core/button/block.json`,
  or the server accepts addresses that `safeUrl` does not show.
- A press that acts on another block is `<ActionButton does={action}>`, with the prop `action` of `core/button`, and never a handler of your own. A block that opens, closes or moves lists its `actions` in `block.json` and runs them with `useTarget`, which takes one function that gets the word: `useTarget((what) => setFirst(what === 'next' ? first + 1 : first - 1))`. One that opens also says whether it is open: `useTarget((what) => setOpen(what === 'open' || (what === 'toggle' && !open)), { isOpen: open })`. A finger that moves across is `onPointerDown` and `onPointerUp` with `clientX` and `pointerType` of the event, and the class `touch-pan-y`: see "Actions between blocks" in `docs/blocks.md`.
- What moves follows the one state of the page: `moves:` in front of a class, `<Reveal>` for what appears, `<Canvas draw={...}>` for a drawing that changes with the time, and `isMoving` of `useMovement` for what else moves by itself. See "Movement" in `docs/blocks.md`.
- A name that only screen readers get, or the text of a button, is a prop too, optional and with an English `default`: the page can be in any language.
- Something of another site, such as a map, loads only after the visitor asks for it: see "The map" in `docs/blocks.md`.
- Do not name a prop `type` or `render`: `narvi:verify` does not let a component read them.
- No raw HTML, `eval`, network calls, dynamic imports, browser storage, `window`, `document` or timers. A block that must send a form uses `BlockForm`
  from `@/lib/block-form`: see "Sending data" in `docs/blocks.md`. One that needs the time uses `useNow` from `@/lib/use-now`, which gives `null` on the server.
- Show an image with `<BlockImage src={src} alt={alt} className=... />` from `@/lib/block-image`, never with `<img>`. When it is
  cropped to a frame, also give `frame`, the width divided by the height: see "Showing an image" in `docs/blocks.md`.
  `<ImageCredit src={src} />` from the same module shows who made it, as the media library says, when the prop `showCredit` of the block is `true`.
- Show a text from a prop with `<BlockText at="title" value={title} />` from `@/lib/block-text`, where `at` is its place in the props, such as `items/2/answer`: people then write it in place in the page builder. In a list of texts use the index as the `key`.
- Padding and gaps of a block that holds others follow the theme: `gap-[calc(--spacing(6)*var(--density))]`, not `gap-6`.
- For a wider page use `@2xl:` and `@5xl:`, never `sm:`, `md:` or `lg:`: a block follows the page around it, not the window. Use the
  colours by name, such as `bg-card`, never a fixed one: see "How a block looks" in `docs/blocks.md`.
- Class names live in the component. Map an enum value to classes there, with a constant object read by `own` from `@/lib/own`:
  `own(sizes, size)`, never `sizes[size]`. It gives `undefined` for a name the object does not hold: handle that before using the
  result as a tag or reading from it, as `blocks/core/video/index.tsx` does.

### Composite example

It has a `tree` and no `index.tsx`. This one uses only core blocks, so `install_block` accepts it on a running site:

```json
{
    "block": {
        "contract": 1,
        "type": "site/intro",
        "version": 1,
        "kind": "composite",
        "title": "Intro",
        "description": "The opening of a page: its main title and one sentence below it.",
        "props": {
            "type": "object",
            "additionalProperties": false,
            "required": ["title", "lead"],
            "properties": {
                "title": {
                    "type": "string",
                    "minLength": 1,
                    "maxLength": 80,
                    "description": "The main title of the page."
                },
                "lead": {
                    "type": "string",
                    "format": "inline",
                    "minLength": 1,
                    "maxLength": 200,
                    "description": "One sentence that says what the page is about."
                }
            }
        },
        "children": [],
        "tree": {
            "type": "core/section",
            "version": 1,
            "props": { "width": "narrow" },
            "children": [
                {
                    "type": "core/heading",
                    "version": 1,
                    "props": { "text": { "$bind": "title" }, "level": 1 },
                    "children": []
                },
                {
                    "type": "core/text",
                    "version": 1,
                    "props": { "text": { "$bind": "lead" }, "size": "lg" },
                    "children": []
                }
            ]
        }
    },
    "fixtures": [
        {
            "name": "default",
            "props": {
                "title": "Handmade furniture",
                "lead": "Tables, chairs and shelves that last."
            }
        }
    ],
    "dry_run": true
}
```

The next one fixes the title and the size of the checklist above. It needs that primitive, so it belongs in the
repository: `install_block` refuses it on a site that does not ship `acme/checklist`.

`blocks/acme/package-contents/block.json`

```json
{
    "contract": 1,
    "type": "acme/package-contents",
    "version": 1,
    "kind": "composite",
    "title": "Package contents",
    "description": "What is in the box, always under the same title. Use it on product pages.",
    "props": {
        "type": "object",
        "additionalProperties": false,
        "required": ["items"],
        "properties": {
            "items": {
                "type": "array",
                "minItems": 1,
                "maxItems": 12,
                "uniqueItems": true,
                "items": { "type": "string", "minLength": 1, "maxLength": 120 },
                "description": "The objects in the box, one per item."
            }
        }
    },
    "children": [],
    "tree": {
        "type": "acme/checklist",
        "version": 1,
        "props": {
            "title": "In the box",
            "items": { "$bind": "items" },
            "size": "sm"
        },
        "children": []
    }
}
```

`blocks/acme/package-contents/fixtures.json`

```json
[{ "name": "default", "props": { "items": ["Lamp", "Power cable"] } }]
```

- `{"$bind": "items"}` replaces one whole value with the composite's own prop. There is no text
  interpolation, and every other key starting with `$` is reserved.
- Give a bound prop limits at least as strict as those of the prop it feeds.
- The tree is fixed: a node cannot be left out depending on a prop. A variant with and without a child
  block is two composites.
- An optional prop that the instance omits gives its `default` to the tree. Without one the key is removed, so when the target
  requires it, make it required in the composite too.
- Every node of the tree has `type`, `version`, `props` and `children`, and no `id`, unless an `action` written in the same tree acts on that block: see "Actions between blocks" in `docs/blocks.md`.

### Markup example

It has `markup` and `style` in `block.json`, and no `index.tsx`:

```json
{
    "contract": 1,
    "type": "site/share",
    "version": 1,
    "kind": "markup",
    "title": "Share",
    "description": "A bar filled up to a percentage, with a few words above it.",
    "props": {
        "type": "object",
        "additionalProperties": false,
        "required": ["label", "percent"],
        "properties": {
            "label": {
                "type": "string",
                "role": "text",
                "minLength": 1,
                "maxLength": 80,
                "description": "What the bar shows."
            },
            "percent": {
                "type": "integer",
                "role": "text",
                "minimum": 0,
                "maximum": 100,
                "description": "How much of the bar is full, from 0 to 100."
            }
        }
    },
    "children": [],
    "markup": "<div class=\"share\"><p>{{label}}: {{percent}}%</p><svg viewBox=\"0 0 100 4\" aria-hidden=\"true\"><rect class=\"track\" width=\"100\" height=\"4\" rx=\"2\" /><rect class=\"full\" width=\"{{percent}}\" height=\"4\" rx=\"2\" /></svg></div>",
    "style": ".share { display: grid; gap: 0.5rem; color: var(--foreground) } .track { fill: var(--muted) } .full { fill: var(--primary) }"
}
```

- A text that people read is a prop, `{{label}}`: a word that is written in the markup is refused, and digits and signs such as `→`, `★` and `©` are not. An address is a prop too, with the `pattern` of `href` in `core/button`, and an image is a prop as `src` of `core/image`, with its `format` and its `pattern`. A `default` for it is a path of the site.
- A choice of look is an `enum` in `class="{{tone}}"`, with a class of that name in the style.
- Colours, fonts and corners are the variables of the theme, such as `var(--primary)`. Nobody checks the contrast of a colour that you write.
- A drawing that says nothing has `aria-hidden="true"`, and any other a name: `role="img"` with an `aria-label` that is a prop. A link, a button and a `<summary>` have a text, or an image with one, and none is inside another.
- Every element is closed, `<tbody>` is written, and `<slot></slot>` is where the blocks of the page go when `children` is not `[]`: write `["*"]`, or the types. For several places write `<slot name="menu"></slot>`, and give each block of the page its `"slot": "menu"`.
- A press is `<button action="{{open}}">`, with a copy of the prop `action` of `core/button` that is in `required`. A card that is one press is such a button around its photo and its name. `[aria-expanded="true"]` in the style is for the time that its window is open. A `<details>` with a `<nav>` in it is a menu: it closes with Escape, a press elsewhere and a press on a link.
- An image that repeats or masks is a prop too: `background: url({{paper}}) 0 0 / 480px repeat`. A photo is an `<img>` with `object-fit: cover`. With `mix-blend-mode: multiply` it melts into what is under the block.
- The name of a part for the links to it is `<section id="{{anchor}}">`, with the `pattern` of `anchor` in `core/box`. A written `id` is for the block alone.
- Use `header`, `nav`, `main`, `aside` and `footer` for the parts of a page, and `lang="ja"` for words in another language. One `<main>` in a page.
- `@container (width >= 42rem)` is for a wider page. No `position: fixed`, no `:root`, no rule inside another one, and no `!important` for what moves. `position: sticky` stays in the block.
- The violations of the markup and the style come in one answer, with those of the rest of `block.json` when its `props` and `children` can be read: correct them together. `tests/fixtures/markup/site/photo-cover/` shows most of this in one block, and `tests/fixtures/import/` a whole page made of such blocks.
- What moves stops with the page by itself. "Markup blocks" in `docs/blocks.md` has the lists, the variables and the limits.

## 7. Verify

Follow the `narvi-verify-block` skill until `php artisan narvi:verify --json` reports `"ok": true` and an
empty `skipped`. For a primitive, also run `npm run check` and `npm run types:check`.

## Common violations

| Rule                                                                    | Usual cause                                                                                                | Fix                                                                    |
| ----------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------- |
| `required`                                                              | A prop without `description`, or an array without `maxItems`                                               | Add what the message names                                             |
| `additionalProperties`                                                  | A keyword outside the subset, or a fixture prop the schema lacks                                           | Remove it, or declare the prop                                         |
| `file`                                                                  | An extra file in the directory, or `index.tsx` in a composite                                              | Remove it                                                              |
| `bind`                                                                  | `$bind` names an undeclared prop, or has other keys beside it                                              | Use exactly `{"$bind": "<declared prop>"}`                             |
| `role`                                                                  | A `role` that does not suit the type, or an `alt`, a `level` or a `label` without its image, title or link | Give the role to the right prop, or add the other one                  |
| `reference`                                                             | The tree or a fixture child uses a type that is not installed                                              | Use an installed type, or create that block first                      |
| `import`                                                                | A component imports a package outside the allowed list                                                     | Use an allowed module or plain markup                                  |
| `url`                                                                   | An address from a prop in `href` or `src`                                                                  | Pass it through `safeUrl`                                              |
| `member`                                                                | A computed name, `sizes[size]`                                                                             | `own(sizes, size)`, with `own` from `@/lib/own`                        |
| `types`                                                                 | The component's props are narrower than the schema                                                         | For fixed numbers use `"enum": [1, 2, 3]`, not `minimum` and `maximum` |
| `a11y`                                                                  | An image without `alt`, a button, a link or a drawing without a name                                       | Fix the markup. If the text must come from data, add a prop for it     |
| `element`, `attribute`, `text`, `prop`, `id`, `slot`, `markup`, `style` | Something in a markup block that is not on its lists: `path` is `/markup` or `/style`                      | Read the message, and `found`: see "Markup blocks" in `docs/blocks.md` |
| `size`                                                                  | Too many blocks or too much text once the tree is expanded                                                 | Use fewer blocks, or bind a long prop fewer times                      |

`install_block`, `submit_block`, `remove_block` and `composites` of `save_page` add these:

| Rule        | Usual cause                                                                                   | Fix                                                                              |
| ----------- | --------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------- |
| `kind`      | A primitive without its `index.tsx`, or another kind sent with `submit_block`                 | Send all three files with `submit_block`, or the other kind with `install_block` |
| `namespace` | The type is in `core` or in the namespace of a module, or a block with code is outside `site` | Use `site`                                                                       |
| `shipped`   | A block of that type ships in `blocks/`                                                       | Choose another type                                                              |
| `pattern`   | The type is not `namespace/name` in lowercase                                                 | Fix the type                                                                     |
| `installed` | `composites` holds a type that is already installed with another content                      | Choose another type, or send `replace: true` to change it on every page          |
| `in_use`    | A page, the header, the footer or another block uses it                                       | Take it out of every place named, then remove it                                 |
| `exists`    | No block of that type was installed at runtime                                                | Check `source` in `list_blocks`                                                  |
