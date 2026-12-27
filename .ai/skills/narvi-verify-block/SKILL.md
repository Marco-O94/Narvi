---
name: narvi-verify-block
description: 'Run narvi:verify on Narvi blocks, read its JSON report and fix every violation. Use after creating or changing a block, or when narvi:verify fails.'
license: MIT
metadata:
    author: narvi
---

# Verify Narvi blocks

`php artisan narvi:verify` is the single gate for blocks. **Never weaken it: fix the block, not the
verifier.** Do not edit `src/Blocks/`, `schemas/` or `resources/js/blocks/` to make a block pass, and do not
delete a fixture because it fails. If you think the gate is wrong, stop and report it.

## Run it

```sh
php artisan narvi:verify --json
```

- It checks every block under `blocks/`, and the composites of the installed modules. For a block under `blocks/<module>/`, fix
  the original in the module, then run `php artisan narvi:modules:publish`. To check another directory that holds
  `<namespace>/<name>/` blocks, pass it as the argument: `php artisan narvi:verify <directory> --json`.
- It exits with 1 when there is a violation.
- `--no-execute` skips the checks that run components: `types`, `render` and `a11y`. The rules on the component source still
  run, but they need Node: without it the report lists "Component source" in `skipped`. Blocks installed at runtime are checked the
  same way, by `install_block`, by `submit_block` for one with code and by the upload in the admin panel, not by this command. Of one with code the rules on the source, the build and each example also run in the browser of the administrator who reviews it, and `get_block` gives what they found in `checks` and `violations`, with the rules below, `build` and `render`. It does not prove that a block of this repository works.
- The rules on the component source need Node and its dependencies (`npm install`). The execution checks also need a POSIX system.

## Read the report

```json
{
    "ok": false,
    "blocks": ["blocks/acme/checklist"],
    "violations": [
        {
            "file": "blocks/acme/checklist/fixtures.json",
            "path": "/0/props/size",
            "rule": "enum",
            "message": "The value must be one of \"sm\", \"md\", \"lg\".",
            "found": "xl"
        }
    ],
    "skipped": [
        "Types, render and accessibility: fix the violations above first."
    ]
}
```

- `file` is relative to the project.
- `path` is a JSON Pointer inside `file`: `/0/props/size` is the `size` prop of the first fixture. `~1` stands
  for `/` and `~0` for `~`. It is empty when the violation is about the whole file, and
  `line:column` for the rules on the source of `index.tsx`.
- `rule` is the check that failed. Look it up below.
- `found` is the offending value, or `null`. For `required` and `additionalProperties` it is the whole object:
  the message names the property.

A block is verified only when `ok` is `true`, `skipped` is `[]` and `blocks` lists it. `ok` is also `true`
when no block was found, and when `--no-execute` skipped the execution checks.

## Fix in this order

Each stage runs only when the one before it passes, so new violations may appear after a fix. Run the
command again after each round.

1. **The files of each block**: `file` and `json` on `block.json` and `fixtures.json`, and the schema keywords.
2. **The rest of the manifest**: `namespace`, `bind`, the [markup and the style](#markup-and-style), patterns, defaults, other files. Then the fixtures
   against `props`, then `directory`.
3. **Blocks together, and component source**: `reference`, `version`, `children`, `cycle`, `size`, `action`, `import`,
   `syntax`, `global`, `member`, `element`, `prop`, `url`.
4. **Execution**: `types`, `render`, `a11y`. They run only when no block has any other violation, so a broken
   block hides them for all the others.

When several blocks fail, fix first the block that the others use.

## Rules

### Files and manifest

| Rule        | Meaning                                                                                                                                                                             | Fix                                                                                                                                                                                               |
| ----------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `file`      | A file is missing, unexpected, a symlink or larger than 262144 bytes                                                                                                                | Keep only `block.json`, `fixtures.json` and, for a primitive, `index.tsx`, as regular files                                                                                                       |
| `json`      | The file is not valid JSON, or nests deeper than 64 levels                                                                                                                          | Fix the syntax: comments and trailing commas are not JSON                                                                                                                                         |
| `namespace` | `type` is not in the namespace of its directory                                                                                                                                     | Make `type` and the directory agree                                                                                                                                                               |
| `role`      | A `role` does not suit the type of its prop, is there twice, or misses the prop it belongs to. An `action` has another shape than that of `core/button`, or is in an item of a list | See "The role of a prop" in `docs/blocks.md`. Copy the prop `action` of `core/button` as it is                                                                                                    |
| `directory` | `type` differs from `<namespace>/<name>`, a block is at the wrong depth, or the directory to check does not exist                                                                   | Move the block to `<directory>/<namespace>/<name>/`, or correct `type`                                                                                                                            |
| `bind`      | A key starting with `$` in a tree is not a valid binding                                                                                                                            | Use exactly `{"$bind": "<declared prop>"}` as the value of a prop, never as the whole `props`. Among `children` only `{"$bind": "children"}`, in the fallback of a block that takes blocks inside |
| `unique`    | Two fixtures have the same name, two blocks of the tree have the same `id`, or a fallback has two places for the blocks inside                                                      | Rename one. In a tree also change the `target` of the actions on it                                                                                                                               |
| `schema`    | The validator could not use a schema. The message says why                                                                                                                          | Fix the `props` schema that the data is checked against                                                                                                                                           |
| `data`      | A fixture has no `data` in a block with a source, or has some in another block, or a prop is named `data`                                                                           | Give each fixture what the source could answer, remove it, or rename the prop                                                                                                                     |

### Markup and style

Of a block of the kind `markup`. `path` is `/markup` or `/style`, and `found` is the part that is refused. The lists are in "Markup blocks" in `docs/blocks.md`. All that is wrong comes in one report: correct it together. The message says what to write in place of what is refused, and "Style" in that chapter says why it is.

| Rule        | Meaning                                                                                                                                                                                    | Fix                                                                                                                 |
| ----------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------- |
| `markup`    | It cannot be read, a browser would read another structure, or it has more than 1000 parts or 32 levels                                                                                     | Close each element where it ends, put values in quotes, write `<tbody>`, remove comments. Draw less                 |
| `element`   | An element that is not on the list, one of a drawing outside an `<svg>`, or any in a `<title>` or a `<desc>`                                                                               | Use one of the list. What does something is another block                                                           |
| `attribute` | An attribute or a value that is not on the list, an address that is written, or one that misses: `src` and `alt` of an `<img>`, `action` of a `<button>`, the `<summary>` of a `<details>` | Move a `style` to `style`. Make the address, the image or the action a prop                                         |
| `text`      | A word that is written in the markup                                                                                                                                                       | Declare a prop for it, and write `{{name}}`                                                                         |
| `prop`      | A prop is not declared, does not suit its place, or the markup never shows it                                                                                                              | The message says which schema that place needs                                                                      |
| `id`        | An id is there twice, or something refers to one that is not there                                                                                                                         | Correct the name                                                                                                    |
| `a11y`      | A drawing, a link or a button without a name, one of these or the slot inside `aria-hidden="true"`, or something that is pressed inside another                                            | `aria-hidden="true"` for a decoration, else `role="img"` with an `aria-label`. A text in what is pressed            |
| `slot`      | `children` and `<slot></slot>` do not agree, two slots have the same name, the slot is in an element such as `<p>`, or a block names a `slot` that the one around it does not have         | A slot in a `<div>` when `children` is not `[]`, and none otherwise. With more than one, a name for each            |
| `style`     | The style holds something that is not on the lists, is not finished, or would reach the blocks in the slot                                                                                 | Do what the message says, or leave it out. For colours use the variables of the theme, for an image `url({{name}})` |

### JSON Schema keywords

The rule is the keyword that failed. In `block.json` outside `tree`, the contract refuses the manifest: compare
it with `schemas/block.json` and `schemas/props.json`. Under `/tree` in `block.json`, or under `props` in
`fixtures.json`, a value usually breaks the `props` schema of a block: correct the value, or change that schema
if the value should be allowed.

| Rule                                                                       | Meaning                                                                                    | Fix                                                                                                                                               |
| -------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------- |
| `required`                                                                 | A property is missing                                                                      | Add it. In a prop schema: `type`, a top-level `description`, `items` and `maxItems` on arrays, `properties` and `additionalProperties` on objects |
| `additionalProperties`                                                     | A property is not known there                                                              | Remove it. In a prop schema it is a keyword outside the subset                                                                                    |
| `properties`                                                               | A block has a field of another kind: a primitive with a `tree`, a composite with a `style` | Remove the field, or change the `kind`                                                                                                            |
| `type`                                                                     | The value has the wrong JSON type                                                          | Correct the value                                                                                                                                 |
| `const`                                                                    | The value must be exactly one value                                                        | `contract` is `1`, `additionalProperties` is `false`                                                                                              |
| `enum`                                                                     | The value is not one of those listed                                                       | Use a listed value. A `default` must be listed too                                                                                                |
| `not`                                                                      | A top-level prop is named `key`, `ref` or `children`                                       | Rename it. Child blocks go in `children`, not in a prop                                                                                           |
| `pattern`                                                                  | A string has the wrong form, or a regex is not valid                                       | Types are `namespace/name` in lowercase, prop names camelCase, fixture names lowercase with hyphens                                               |
| `format`                                                                   | A string does not match its `format`                                                       | Write a valid value for that format                                                                                                               |
| `minLength`, `maxLength`                                                   | Text too short or too long                                                                 | `title` is 1 to 60 characters, a block's `description` 10 to 500                                                                                  |
| `minimum`, `maximum`, `exclusiveMinimum`, `exclusiveMaximum`, `multipleOf` | A number is out of its limits                                                              | Correct the number. `version` can only be `1`, and `maxItems` is 1000 at most                                                                     |
| `minItems`, `maxItems`, `uniqueItems`                                      | An array is too short, too long or has duplicates                                          | Correct the array. A composite must have `"children": []`, and `fixtures.json` holds 1 to 50 fixtures                                             |
| `maxProperties`                                                            | An object declares more than 50 props                                                      | Group related props, or split the block                                                                                                           |

### Blocks together

A message that ends with `(with fixture "...")` names the fixture whose props were bound into the tree.
`and no optional props` means that the tree fails when an instance leaves the optional props out: make the
bound prop required in the composite.
`Once "..." is expanded` means that the props given to that composite are not valid for the blocks inside it.

| Rule        | Meaning                                                                                                                                                                                    | Fix                                                                                                                  |
| ----------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | -------------------------------------------------------------------------------------------------------------------- |
| `reference` | A type in a `tree` or in fixture `children` is not installed                                                                                                                               | Correct the type, or create that block                                                                               |
| `version`   | An instance names a version other than the installed one                                                                                                                                   | Use the installed version, `1` today                                                                                 |
| `children`  | A block sits under a parent that does not accept it, or a fallback puts the blocks inside where not all of them are accepted                                                               | Move it, or add its type to the parent's `children` when the parent should hold it                                   |
| `shipped`   | A composite of a module has the type of a block in `blocks/`                                                                                                                               | Remove one of the two                                                                                                |
| `cycle`     | A composite contains itself, directly or through others                                                                                                                                    | Break the loop named in the message                                                                                  |
| `source`    | Neither an installed module nor the core answers the `data.source` of the block                                                                                                            | Correct the name, or register it in the module with `Modules::source()`                                              |
| `size`      | Once expanded, an instance is over 5000 blocks or 1 MB of props, or nested deeper than 64 levels                                                                                           | Use fewer or flatter blocks                                                                                          |
| `action`    | An `action` in the tree has a target that is not there or cannot do it, or an `index` of no tab or slide. Or a press does two things or nothing, or the image that is pressed has no `alt` | Give the target the `id` in the same tree, and a `do` of its `actions`. Keep `href` or `action`, and write the `alt` |

### Component source

`resources/js/blocks/source-rules.mjs` parses `index.tsx` and refuses what is not on its lists. It also compares the component with `block.json`. `path` is `line:column`. The lists are in
"Source rules" in `docs/blocks.md`.

| Rule      | Meaning                                                                                                                                                                                                                                                                                                                                        | Fix                                                                                                                                                                                                                                                            |
| --------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `import`  | A module or a name that is not on the list, a default or `* as` import, an export of another module, or a comment with `@jsx`                                                                                                                                                                                                                  | Use a listed name, or write the markup. For a type, use `import type`. Relative imports are refused too                                                                                                                                                        |
| `syntax`  | The file does not parse, or uses `import()`, a class, `this`, `async`, `declare`, `var`, a function declared inside another one, a comment such as `@ts-nocheck` or `@ts-ignore`, a computed name in an object, or a copy of an object that is not written in the file                                                                         | Import statically. Write plain functions and constants: `const submit = () => {}` inside a component. Fix the type instead of silencing it                                                                                                                     |
| `global`  | A name that the file does not declare and that is not a pure one such as `Math`: `window`, `document`, `fetch`, `localStorage`, `eval`, `setTimeout`                                                                                                                                                                                           | Remove it. A block takes data only from its props                                                                                                                                                                                                              |
| `member`  | `constructor`, `innerHTML`, `dangerouslySetInnerHTML`, `ownerDocument`, `then` and the like, `Array` or one of its functions used without calling it, `type` or `render` of a value that is not a constant object, a computed name such as `sizes[size]`, `own` on such a value or without calling it, or a change to an object or to a global | Render elements and text. Rename a prop called `type` or `render`. Write `own(sizes, size)`, with `own` from `@/lib/own`, on a constant object. Use `.at(index)` on an array, `(item) => Array.of(item)` for a callback, and state instead of a changed object |
| `element` | An element that is not allowed, such as `<script>`, `<form>` or `<img>`, a tag that does not come from a constant, or a component of the interface used other than as a tag                                                                                                                                                                    | `BlockForm` and `BlockImage` replace `<form>` and `<img>`. Choose a tag from a constant object                                                                                                                                                                 |
| `prop`    | A spread, a handler or a `ref` that cannot be followed or that reaches the element, `formAction`, `srcSet`, `srcDoc`, a `target` that is not `_blank`, `_self`, `_parent` or `_top`, or a `BlockForm` whose `action` is not a plain path                                                                                                       | Write props one by one. Write `onChange={(event) => setText(event.currentTarget.value)}` and `ref={(element) => element?.focus()}`. Write `<BlockForm action="/path">`                                                                                         |
| `url`     | An address (`href`, `src`, `poster`) that comes from a prop, an `<iframe>` whose site is not written in the code or that has no `src` on its own tag, or an address attribute not spelt as React does                                                                                                                                          | `href={safeUrl(href)}`, with `safeUrl` from `@/lib/safe-url`. For an `<iframe>`, ``src={`https://player.example.com/${id}`}``                                                                                                                                  |
| `role`    | The component uses `ActionButton`, and no prop of `block.json` has the role `action`                                                                                                                                                                                                                                                           | Copy the prop `action` of `core/button`, with its role, and pass that prop to `does`                                                                                                                                                                           |
| `action`  | `block.json` lists `actions` that nothing runs, or the component calls `useTarget` and `block.json` lists none, or with something else than one function                                                                                                                                                                                       | Call `useTarget((what) => …)`, or make `actions` list what it does                                                                                                                                                                                             |

### Execution

| Rule      | Meaning                                                                                                                                                               | Fix                                                                                                                       |
| --------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------- |
| `tooling` | Node or its dependencies are missing, or the source could not be parsed                                                                                               | Run `npm install`                                                                                                         |
| `types`   | The component does not accept every value the schema allows, takes an undeclared prop, lacks `children` although the block accepts some, or is not the default export | Align the component's props with the schema: what is not `required` is optional, an enum is a union, a number is `number` |
| `render`  | The component does not load, a fixture throws when rendered, or rendering takes longer than 180 seconds                                                               | Fix the component. Handle every optional prop when it is missing                                                          |
| `a11y`    | A rendered fixture breaks an axe rule. The message links to it, and `found` is the HTML                                                                               | Fix the markup, or the fixture if its data is the cause. Never remove the fixture                                         |

A `render` violation on `verify.test.tsx` with "Respondable target must be a frame" means that a component renders an `<iframe>`
at once: show it only after a click, as `blocks/core/video/index.tsx` and `blocks/core/map/index.tsx` do.

Not covered: what appears only after a click is not checked, colour contrast is not checked, and `types` does not prove that the component uses every prop.
Check both yourself.

The source rules are static analysis, not a sandbox. `ok` means that `index.tsx` holds only what is on the lists, and that every tag, handler
and spread was followed to a value written in the file, and every address to one or to `safeUrl`. It does not say what React, the packages, the browser or a value of type `any` do with it
when it runs, and it does not replace the review of a primitive. Say so when you hand one
over, and name what a reviewer must look at: changes outside `index.tsx`, the sites and the `action` written in the code, `url(...)` in classes,
styles and SVG attributes, what an `<iframe>` is allowed to do, the `pattern` of the props with addresses, and what the block asks a visitor for. "What this does not guarantee" in
`docs/blocks.md` has the list.
