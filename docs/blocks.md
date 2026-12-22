# Block contract

A block is a directory. `Narvi\Core\Blocks\BlockLoader::load($directory, $namespace)` is the only way in:
it returns a `BlockDefinition` or throws `InvalidBlock` with every violation found.

Blocks come from three places: `blocks/`, shipped with the code, the package of a [module](modules.md), for its composites,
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
- `type` is `namespace/name`, lowercase. `core` is reserved for Narvi's own blocks, and the name of
  an installed [module](modules.md) for the blocks of that module.
- `version` is an integer, `1` for now. See [Version changes](#version-changes).
- `description` is what an agent reads to choose the block. 10 to 500 characters.
- `props` describes the block's props in a subset of JSON Schema, defined by `schemas/props.json`:
    - allowed keywords: `type`, `title`, `description`, `default`, `const`, `enum`, the numeric and
      string limits, `pattern`, `format`, `items`, `minItems`, `maxItems`, `uniqueItems`,
      `properties`, `required`, `additionalProperties`;
    - not allowed: `$ref`, `$id`, `$defs`, `allOf`/`anyOf`/`oneOf`/`not`, `patternProperties`,
      and any other keyword;
    - `"format": "image"` marks a string that holds the address of an image, and the page editor shows a picker for it.
      It does not check the value: the block's own `pattern` does. An image chosen from the library also fills an empty
      string prop named `alt` in the same object. A component shows it with [`BlockImage`](#showing-an-image). The other formats are `date`, `time`, `date-time`, `email`, `uri`
      and `uuid`;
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

A block has one list of children. A block with several areas (a panel with a header and a body)
models each area as its own child block and restricts `children` to those types:

```json
{ "type": "site/panel", "children": ["site/panel-header", "site/panel-body"] }
```

## Creating a block

```sh
php artisan narvi:make:block site/timeline --title="Timeline" --description="Dated events, from first to last."
php artisan narvi:make:block site/intro --kind=composite
php artisan narvi:make:block site/timeline --json  # the same result, for an agent
```

It writes a small block that already passes `narvi:verify`: edit it from there. A composite starts as a
wrapper around the first valid primitive in the directory, one of `core` when there is one, with every prop bound, so create a primitive
first. `--directory` works on a directory other than `blocks/`, such as `modules/contact/blocks`. In `blocks/` the namespace
of an installed module is refused.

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

Checks that only read files run first, on every block:

| Rule               | Meaning                                                                                                                                                                                                                                                                        |
| ------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| the contract rules | Everything in this document, per block.                                                                                                                                                                                                                                        |
| `directory`        | `blocks/<namespace>/<name>/` must hold the block of type `<namespace>/<name>`.                                                                                                                                                                                                 |
| `shipped`          | A composite of a module has the type of a block in `blocks/`, which hides it.                                                                                                                                                                                                  |
| `reference`        | A type used in a composite `tree` or in fixture `children` is not installed.                                                                                                                                                                                                   |
| `version`          | An instance names a version other than the installed one.                                                                                                                                                                                                                      |
| `children`         | A block is nested under a block that does not accept it, at any depth.                                                                                                                                                                                                         |
| `cycle`            | A composite contains itself, directly or through other composites.                                                                                                                                                                                                             |
| `import`           | A component imports something other than `react`, `lucide-react`, `clsx`, `class-variance-authority`, `@/components/ui/*`, `@/lib/*`.                                                                                                                                          |
| `forbidden`        | A component uses raw HTML, `eval`, network calls, a `<form>` of its own, a `BlockForm` whose `action` is not a plain path of the site, an `<img>` of its own, dynamic imports or browser storage. See [Sending data](#sending-data) and [Showing an image](#showing-an-image). |
| `size`             | Once composites are expanded, an instance is more than 5000 blocks or 1 MB of props, or nests deeper than 64 levels.                                                                                                                                                           |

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

`--no-execute` skips them. A block installed at runtime is checked the same way: nothing in it is ever run.

A component receives its props, plus `children` when the block accepts child blocks:

```tsx
import type { ReactNode } from 'react';

type Props = { text: string; level?: 1 | 2 | 3; children?: ReactNode };

export default function Heading({ text, level = 2 }: Props) {
    const Tag = `h${level}` as const;

    return <Tag>{text}</Tag>;
}
```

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
  the page. Every image is loaded lazily.
- An address that is not exactly `/storage/media/<file>` of the library, such as one of another site, is used as it is. So are all of them in fixtures
  and in the previews of the panel.
- `frame` is the width of the frame divided by its height. Give it when the image is cropped to fill one: the browser then
  counts only the part that is shown.
- `className` must set the width when the image has to fill its place. Without one it takes its own size: keep `max-w-full h-auto`.

## Sending data

A block renders its props. It never loads data, and there is one way to send some: a form made with `BlockForm`, from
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
- `action` is a path of this site, written in the component. Never take it from a prop: whoever edits a page would choose
  where the data of visitors goes. `narvi:verify` accepts only the form above: `action` first, as plain text that starts with
  one `/`, then `className` if there is one, and no other attribute, spread or alias.
- The route belongs to a [module](modules.md), or to the site. It is public: it must validate every field, limit the rate
  with `throttle`, and answer with `back()`. `modules/contact/src/MessageController.php` is an example.
- `narvi:verify` still refuses `fetch` and every other network call, and also a plain `<form>` and `formAction`.
- In the previews of the admin panel a form sends nothing.

## Limits of the checks

- Colour contrast is not checked: it needs a real browser.
- `types` proves the component accepts every value the schema allows. It does not prove the
  component uses every prop.
- An `<iframe>` in the first render stops the accessibility check, which cannot look inside it. Show the frame only once the
  visitor asks for it, as `core/video` does, which also keeps the other site from tracking everyone. What appears after a click
  is not checked: test it in `resources/js/blocks/`, as `video.test.tsx` does.
- The checks that run components need a POSIX system.
- The source rules match text. They catch mistakes, not a determined author: code still needs review.

## Installing blocks at runtime

A composite is JSON, so a site can install one without a build and without touching the repository. A primitive is
code: it enters only through the repository.

There are two ways in, and both go through `Narvi\Core\Blocks\Installer`:

- the **Blocks** page of the admin panel, `/admin/blocks`, which takes a package. Every approved user sees the
  catalogue and downloads installed blocks. Only an administrator installs and removes, after confirming their password;
- the `install_block` and `remove_block` tools of the [MCP server](mcp.md).

An installed block is stored in `storage/app/blocks/<namespace>/<name>/`, outside the repository: include it in the
backups and share it between the servers of the site. The user of the web server and the one that runs `artisan` must
both be able to write there. Pages, the editor and the validator see it at the next request.

### The gate

The candidate is checked together with the blocks already there, with the rules of `narvi:verify --no-execute`. These
rules are added:

| Rule        | Meaning                                                                                                                       |
| ----------- | ----------------------------------------------------------------------------------------------------------------------------- |
| `kind`      | The block is not a composite.                                                                                                 |
| `namespace` | The block is in the `core` namespace, in that of an installed [module](modules.md), or not in the one of its directory.       |
| `shipped`   | A block of that type ships in `blocks/`. It cannot be replaced.                                                               |
| `pattern`   | The type is not `namespace/name`.                                                                                             |
| `in_use`    | On removal only: a stored page, drafts included, the header or footer of the site, or another block uses it. `path` is where. |
| `exists`    | On removal only: no block of that type was installed at runtime.                                                              |

`file` is `<namespace>/<name>/block.json` or `fixtures.json`, or only `block.json` when the type is not `namespace/name`. It is `page <path>` for a stored page, or
`header` or `footer` for those of the site.

- A package is installed whole or not at all.
- Installing a type that is already installed replaces it, and the pages that use it change at once. It is refused when
  another block, a stored page, or the header or footer of the site, that was valid would no longer be: the version is still `1`, so what is stored must
  keep working.
- Accessibility and rendering are not checked, because nothing is run. Look at the examples in the catalogue: it shows
  their previews up to 5000 blocks and 1 MB of props for the whole page, and the rest without one.
- If a later release of the code ships a block with the type of an installed one, the shipped one is used. If a module is
  added later, the blocks installed in its namespace are no longer used, and can be removed.

### Packages

A package is a `.zip` that holds, for each block, exactly `<namespace>/<name>/block.json` and
`<namespace>/<name>/fixtures.json`. Any other entry is refused, also one for a directory:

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
