---
name: narvi-verify-block
description: Run narvi:verify on Narvi blocks, read its JSON report and fix every violation. Use after creating or changing a block, or when narvi:verify fails.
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
- `--no-execute` skips the checks that run components. Blocks installed at runtime are checked the
  same way, by `install_block` and by the upload in the admin panel, not by this command. It does not prove that a block of this repository works.
- The execution checks need the Node dependencies (`npm install`) and a POSIX system.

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
            "message": "The data should match one item from enum",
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
  for `/` and `~0` for `~`. It is empty when the violation is about the whole file or about `index.tsx`.
- `rule` is the check that failed. Look it up below.
- `found` is the offending value, or `null`. For `required` and `additionalProperties` it is the whole object:
  the message names the property.

A block is verified only when `ok` is `true`, `skipped` is `[]` and `blocks` lists it. `ok` is also `true`
when no block was found, and when `--no-execute` skipped the execution checks.

## Fix in this order

Each stage runs only when the one before it passes, so new violations may appear after a fix. Run the
command again after each round.

1. **The files of each block**: `file` and `json` on `block.json` and `fixtures.json`, and the schema keywords.
2. **The rest of the manifest**: `namespace`, `bind`, patterns, defaults, other files. Then the fixtures
   against `props`, then `directory`.
3. **Blocks together, and component source**: `reference`, `version`, `children`, `cycle`, `size`, `import`,
   `forbidden`.
4. **Execution**: `types`, `render`, `a11y`. They run only when no block has any other violation, so a broken
   block hides them for all the others.

When several blocks fail, fix first the block that the others use.

## Rules

### Files and manifest

| Rule        | Meaning                                                                                                           | Fix                                                                                           |
| ----------- | ----------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------- |
| `file`      | A file is missing, unexpected, a symlink or larger than 262144 bytes                                              | Keep only `block.json`, `fixtures.json` and, for a primitive, `index.tsx`, as regular files   |
| `json`      | The file is not valid JSON, or nests deeper than 64 levels                                                        | Fix the syntax: comments and trailing commas are not JSON                                     |
| `namespace` | `type` is not in the namespace of its directory                                                                   | Make `type` and the directory agree                                                           |
| `directory` | `type` differs from `<namespace>/<name>`, a block is at the wrong depth, or the directory to check does not exist | Move the block to `<directory>/<namespace>/<name>/`, or correct `type`                        |
| `bind`      | A key starting with `$` in a tree's props is not a valid binding                                                  | Use exactly `{"$bind": "<declared prop>"}` as the value of a prop, never as the whole `props` |
| `unique`    | Two fixtures have the same name                                                                                   | Rename one                                                                                    |
| `schema`    | The validator could not use a schema. The message says why                                                        | Fix the `props` schema that the data is checked against                                       |

### JSON Schema keywords

The rule is the keyword that failed. In `block.json` outside `tree`, the contract refuses the manifest: compare
it with `schemas/block.json` and `schemas/props.json`. Under `/tree` in `block.json`, or under `props` in
`fixtures.json`, a value usually breaks the `props` schema of a block: correct the value, or change that schema
if the value should be allowed.

| Rule                                                                       | Meaning                                              | Fix                                                                                                                                               |
| -------------------------------------------------------------------------- | ---------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------- |
| `required`                                                                 | A property is missing                                | Add it. In a prop schema: `type`, a top-level `description`, `items` and `maxItems` on arrays, `properties` and `additionalProperties` on objects |
| `additionalProperties`                                                     | A property is not known there                        | Remove it. In a prop schema it is a keyword outside the subset                                                                                    |
| `properties`                                                               | A primitive has a `tree`                             | Remove `tree`, or make it a composite                                                                                                             |
| `type`                                                                     | The value has the wrong JSON type                    | Correct the value                                                                                                                                 |
| `const`                                                                    | The value must be exactly one value                  | `contract` is `1`, `additionalProperties` is `false`                                                                                              |
| `enum`                                                                     | The value is not one of those listed                 | Use a listed value. A `default` must be listed too                                                                                                |
| `not`                                                                      | A top-level prop is named `key`, `ref` or `children` | Rename it. Child blocks go in `children`, not in a prop                                                                                           |
| `pattern`                                                                  | A string has the wrong form, or a regex is not valid | Types are `namespace/name` in lowercase, prop names camelCase, fixture names lowercase with hyphens                                               |
| `format`                                                                   | A string does not match its `format`                 | Write a valid value for that format                                                                                                               |
| `minLength`, `maxLength`                                                   | Text too short or too long                           | `title` is 1 to 60 characters, a block's `description` 10 to 500                                                                                  |
| `minimum`, `maximum`, `exclusiveMinimum`, `exclusiveMaximum`, `multipleOf` | A number is out of its limits                        | Correct the number. `version` can only be `1`, and `maxItems` is 1000 at most                                                                     |
| `minItems`, `maxItems`, `uniqueItems`                                      | An array is too short, too long or has duplicates    | Correct the array. A composite must have `"children": []`, and `fixtures.json` holds 1 to 50 fixtures                                             |
| `maxProperties`                                                            | An object declares more than 50 props                | Group related props, or split the block                                                                                                           |

### Blocks together

A message that ends with `(with fixture "...")` names the fixture whose props were bound into the tree.
`and no optional props` means that the tree fails when an instance leaves the optional props out: make the
bound prop required in the composite.
`Once "..." is expanded` means that the props given to that composite are not valid for the blocks inside it.

| Rule        | Meaning                                                                                          | Fix                                                                                |
| ----------- | ------------------------------------------------------------------------------------------------ | ---------------------------------------------------------------------------------- |
| `reference` | A type in a `tree` or in fixture `children` is not installed                                     | Correct the type, or create that block                                             |
| `version`   | An instance names a version other than the installed one                                         | Use the installed version, `1` today                                               |
| `children`  | A block sits under a parent that does not accept it                                              | Move it, or add its type to the parent's `children` when the parent should hold it |
| `shipped`   | A composite of a module has the type of a block in `blocks/`                                     | Remove one of the two                                                              |
| `cycle`     | A composite contains itself, directly or through others                                          | Break the loop named in the message                                                |
| `size`      | Once expanded, an instance is over 5000 blocks or 1 MB of props, or nested deeper than 64 levels | Use fewer or flatter blocks                                                        |

### Component source

These rules match text, except inside comments.

| Rule        | Meaning                                                                                                                                                                                                               | Fix                                                                                                                                                                                                                                      |
| ----------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `import`    | A module other than `react`, `lucide-react`, `clsx`, `class-variance-authority`, `@/components/ui/*` or `@/lib/*`                                                                                                     | Use an allowed module, or write the markup. Relative imports are refused too                                                                                                                                                             |
| `forbidden` | Raw HTML (`dangerouslySetInnerHTML`, `innerHTML`), `eval`, network calls, a plain `<form>` or `<img>`, a `BlockForm` with an `action` that is not a plain path, `import()` or `require()`, browser storage or cookies | Remove it. Render elements and text, take data from props, import statically at the top of the file. Send a form with `<BlockForm action="/path">` from `@/lib/block-form`, and show an image with `BlockImage` from `@/lib/block-image` |

### Execution

| Rule      | Meaning                                                                                                                                                               | Fix                                                                                                                       |
| --------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------- |
| `tooling` | The Node dependencies are missing                                                                                                                                     | Run `npm install`                                                                                                         |
| `types`   | The component does not accept every value the schema allows, takes an undeclared prop, lacks `children` although the block accepts some, or is not the default export | Align the component's props with the schema: what is not `required` is optional, an enum is a union, a number is `number` |
| `render`  | The component does not load, a fixture throws when rendered, or rendering takes longer than 180 seconds                                                               | Fix the component. Handle every optional prop when it is missing                                                          |
| `a11y`    | A rendered fixture breaks an axe rule. The message links to it, and `found` is the HTML                                                                               | Fix the markup, or the fixture if its data is the cause. Never remove the fixture                                         |

A `render` violation on `verify.test.tsx` with "Respondable target must be a frame" means that a component renders an `<iframe>`
at once: show it only after a click, as `blocks/core/video/index.tsx` does.

Not covered: what appears only after a click is not checked, colour contrast is not checked, and `types` does not prove that the component uses every prop.
Check both yourself.
