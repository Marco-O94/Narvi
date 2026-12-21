# Block contract

A block is a directory. `Narvi\Core\Blocks\BlockLoader::load($directory, $namespace)` is the only way in:
it returns a `BlockDefinition` or throws `InvalidBlock` with every violation found.

The loader is a trust boundary: an uploaded block goes through the same checks as a local one.
The directory may hold only the files below. Anything else, and any symlink, is refused.

```
blocks/core/heading/
├── block.json      manifest
├── fixtures.json   valid examples
└── index.tsx       React component (primitive blocks only)
```

The schemas are in `schemas/`: `block.json`, `props.json`, `fixtures.json`, `node.json`.

## Two kinds

| Kind        | What it is                      | Written by       | Needs a build |
| ----------- | ------------------------------- | ---------------- | ------------- |
| `primitive` | a React component               | a human or agent | yes           |
| `composite` | a tree of other blocks, as JSON | an agent         | no            |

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
- `type` is `namespace/name`, lowercase. `core` is reserved for Narvi's own blocks: pass the namespace
  a package is allowed to use as the second argument of `load()`.
- `version` is an integer, `1` for now. See [Version changes](#version-changes).
- `description` is what an agent reads to choose the block. 10 to 500 characters.
- `props` describes the block's props in a subset of JSON Schema, defined by `schemas/props.json`:
    - allowed keywords: `type`, `title`, `description`, `default`, `const`, `enum`, the numeric and
      string limits, `pattern`, `format`, `items`, `minItems`, `maxItems`, `uniqueItems`,
      `properties`, `required`, `additionalProperties`;
    - not allowed: `$ref`, `$id`, `$defs`, `allOf`/`anyOf`/`oneOf`/`not`, `patternProperties`,
      and any other keyword;
    - every object, nested ones included, declares `properties` and `"additionalProperties": false`;
    - every array declares `items` and `maxItems` (1000 at most);
    - every top-level prop needs a `description`, and prop names are camelCase;
    - a top-level prop cannot be named `key`, `ref` or `children`: React keeps those names;
    - a `default` must itself be valid. It documents the value a component falls back to;
      validation never writes it into the data.
- `children` lists the accepted child types. `[]` accepts none, `["*"]` accepts any.
- Style choices are enums in `props` (`"enum": ["sm", "md", "lg"]`). A block never takes CSS classes as data.

## fixtures.json

At least one example. Each is validated against `props`, so a fixture is also a test.

```json
[{ "name": "default", "props": { "text": "Hello", "level": 1 } }]
```

A fixture may have `children`: full block instances, each of a type the block accepts.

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
- Binding an optional prop that the instance omits removes the key from the rendered props.
- Every other key starting with `$` is reserved, at any depth of a tree's props.
- A composite accepts no children.

## Block instance

How a block is stored in a page. Every field is required, also when empty.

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

`path` is a JSON Pointer inside `file`.

## Slots

A block has one list of children. A block with several areas (a card with a header and a body)
models each area as its own child block and restricts `children` to those types:

```json
{ "type": "core/card", "children": ["core/card-header", "core/card-body"] }
```

## Creating a block

```sh
php artisan narvi:make:block core/quote --title="Quote" --description="A quotation and who said it."
php artisan narvi:make:block site/intro --kind=composite
php artisan narvi:make:block core/quote --json     # the same result, for an agent
```

It writes a small block that already passes `narvi:verify`: edit it from there. A composite starts as a
wrapper around the first valid primitive in the directory, with every prop bound, so create a primitive
first. `--directory` works on a directory other than `blocks/`.

An existing block is never overwritten. The JSON result is `{ "ok", "type", "directory", "files", "next" }`,
where `next` lists what to do now, or `{ "ok": false, "error" }` with exit code 1.

## Verifying blocks

```sh
php artisan narvi:verify            # every block under blocks/
php artisan narvi:verify --json     # the same report, for an agent
php artisan narvi:verify --no-execute
```

It exits with 1 when a block is not valid. The JSON report is
`{ "ok", "blocks", "violations", "skipped" }`, and each violation has the shape described above,
with `file` relative to the project.

Checks that only read files run first, on every block:

| Rule               | Meaning                                                                                                                               |
| ------------------ | ------------------------------------------------------------------------------------------------------------------------------------- |
| the contract rules | Everything in this document, per block.                                                                                               |
| `directory`        | `blocks/<namespace>/<name>/` must hold the block of type `<namespace>/<name>`.                                                        |
| `reference`        | A type used in a composite `tree` or in fixture `children` is not installed.                                                          |
| `version`          | An instance names a version other than the installed one.                                                                             |
| `children`         | A block is nested under a block that does not accept it, at any depth.                                                                |
| `cycle`            | A composite contains itself, directly or through other composites.                                                                    |
| `import`           | A component imports something other than `react`, `lucide-react`, `clsx`, `class-variance-authority`, `@/components/ui/*`, `@/lib/*`. |
| `forbidden`        | A component uses raw HTML, `eval`, network calls, dynamic imports or browser storage.                                                 |
| `size`             | Once composites are expanded, an instance is more than 5000 blocks or nests deeper than 64 levels.                                    |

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

`--no-execute` skips them. That is the mode for an uploaded package: nothing in it is ever run.

A component receives its props, plus `children` when the block accepts child blocks:

```tsx
import type { ReactNode } from 'react';

type Props = { text: string; level?: 1 | 2 | 3; children?: ReactNode };

export default function Heading({ text, level = 2 }: Props) {
    const Tag = `h${level}` as const;

    return <Tag>{text}</Tag>;
}
```

Known limits:

- Colour contrast is not checked: it needs a real browser.
- `types` proves the component accepts every value the schema allows. It does not prove the
  component uses every prop.
- Rendering stops after 180 seconds in total.
- The checks that run components need a POSIX system.
- The source rules match text. They catch mistakes, not a determined author: code still needs review.

## Version changes

An instance stores the version it was written for, and one version of a block is installed at a time.
A block that moves to a new version must ship a migration that rewrites stored instances of the
previous one. Old versions are not kept installed side by side.

The migration format is not part of contract 1 yet, so the loader accepts only `"version": 1`.
