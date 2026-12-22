# Working on Narvi

Narvi is an open source CMS for Laravel, assembled by AI from prefabricated blocks. A page is a tree
of blocks, and a JSON Schema describes the props of each block. It is early work:
the "Design" section of [README.md](README.md) says what is built and what is not.

**The principle: AI writes configuration, never code at runtime.** Code written by AI enters only
through this repository, behind review and `php artisan narvi:verify`.

## Stack

Laravel 13 on PHP 8.5, PostgreSQL, Inertia 3 with React 19 and Tailwind 4, built with vite-plus (`vp`).

## Commands

First run: `docker compose up -d --wait`, then `composer setup`. Its last step, `narvi:install`, asks for the first
administrator. Without a terminal it cannot ask, so it fails there: finish with
`php artisan narvi:install --json --email=... --name=... --password-stdin < <file with the password>`.

| Command                               | What it does                                                                                           |
| ------------------------------------- | ------------------------------------------------------------------------------------------------------ |
| `php artisan narvi:verify`            | Checks every block. Add `--json` for a machine-readable report                                         |
| `php artisan narvi:make:block <type>` | Creates a block that already passes `narvi:verify`: edit it from there                                 |
| `php artisan narvi:modules`           | Lists the modules, what each adds and what is wrong with them. Add `--json` for a report               |
| `php artisan narvi:modules:publish`   | Copies the primitive blocks and the pages of the modules to where the build sees them                  |
| `php artisan narvi:install`           | Checks the site, repairs what is missing, creates the first administrator                              |
| `php artisan narvi:starter`           | Creates a header, a footer and three draft pages. `--dry-run` only checks. Add `--json` for the result |
| `php artisan narvi:doctor`            | The same checks, read-only. Add `--json` for a report with a fix per failure                           |
| `php artisan narvi:media:variants`    | Makes the smaller copies of the uploaded images that miss them. Add `--json` for the result            |
| `composer test`                       | Pint, PHPStan, then the PHP tests. Needs PostgreSQL running                                            |
| `npm run check`                       | Formatting and lint of the frontend. `npm run check:fix` applies the fixes                             |
| `npm run types:check`                 | TypeScript                                                                                             |
| `npm test`                            | The frontend tests, `*.test.tsx` next to the code. They need no database                               |
| `npm run build`                       | Builds the assets                                                                                      |
| `php artisan test --filter=<Class>`   | One test class                                                                                         |

Before you call a change done, run the checks that cover it. `composer ci:check` is what CI runs:
`npm run check`, `npm run types:check`, `npm test` and `composer test`. Run
`narvi:verify` directly after any change to a block, to `src/Blocks/`, to `schemas/` or to `resources/js/blocks/`.

## Where things live

| Path                                                   | What it holds                                                                                                                                                                 |
| ------------------------------------------------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `docs/install.md`                                      | Installing, updating and diagnosing a site, caches, and server-side rendering                                                                                                 |
| `docs/pages.md`                                        | What a page holds, how it is validated, its path, its redirects, how it is published, its revisions and history, the trash. Read it before writing one                        |
| `docs/site.md`                                         | What every page shares: name, description, language, share image, header and footer, and what search engines get                                                              |
| `docs/mcp.md`                                          | The MCP server through which an agent manages pages, the site settings and composite blocks: how to connect it locally or over HTTP, tokens and scopes, its tools, an example |
| `docs/media.md`                                        | The media library: what is accepted, how it is stored and served, what is not built                                                                                           |
| `docs/modules.md`                                      | Modules: packages that add blocks, pages, tools and more. Read it before adding an optional feature                                                                           |
| `docs/blocks.md`                                       | The block contract. Read it before touching a block                                                                                                                           |
| `schemas/`                                             | JSON Schemas of the contract: `block.json`, `props.json`, `fixtures.json`, `node.json`, and `page.json` for page content                                                      |
| `src/Blocks/`                                          | Loader, registry, verifier, and the installer and package reader for blocks added at runtime, in the `Narvi\Core\Blocks` namespace                                            |
| `src/Modules/`                                         | `Modules`, the registry through which a module adds to Narvi, the publisher of its files, and the contract on new accounts                                                    |
| `modules/<name>/`                                      | The first-party modules, each a Composer package with its tests. `modules/contact` is the example to copy                                                                     |
| `src/Pages/`                                           | `PageValidator`, the single gate for page content, header and footer                                                                                                          |
| `app/Site.php`                                         | The site settings, header and footer: how to read, check and store them                                                                                                       |
| `app/StarterSite.php`, `resources/starter/`            | The starter site of `narvi:starter`, saved with the tools of the MCP server                                                                                                   |
| `app/RevisionConflict.php`, `app/Models/Revision.php`  | The check that refuses a write based on an old revision, and the history of pages and of the site                                                                             |
| `app/Listing.php`                                      | Search and pages of every list of the panel. The tools of the MCP server use `paginate()` of `NarviTool`                                                                      |
| `app/MediaVariants.php`                                | Makes the smaller copies of an uploaded image. `Media::images()` gives them to a page, and `BlockImage` shows them                                                            |
| `app/Models/Redirect.php`                              | The paths that lead to a page. `Page::save(['keep_redirect' => true])` makes one, and `Redirect::add()` one written by hand                                                   |
| `app/Rules/PagePath.php`                               | Which paths a page may take                                                                                                                                                   |
| `blocks/<namespace>/<name>/`                           | The blocks. `blocks/core/` holds Narvi's own                                                                                                                                  |
| `storage/app/blocks/`                                  | The composites installed at runtime. Not in the repository: only `Installer` writes there                                                                                     |
| `storage/app/public/media/`                            | The uploaded images and their smaller copies, served at `/storage/media/`. Not in the repository: only `MediaController` and `MediaVariants` write there                      |
| `resources/js/pages/modules/`, `blocks/<module>/`      | Copies made by `narvi:modules:publish`: edit the module, not these                                                                                                            |
| `resources/js/components/motion.tsx`                   | Every movement of the panel, off for who asked for less. Not for blocks, layouts or the public site                                                                           |
| `resources/js/pages/site/`                             | The public site. It uses no panel layout                                                                                                                                      |
| `app/Http/Controllers/Site/SearchEngineController.php` | `/sitemap.xml` and `/robots.txt`. The other tags are in `resources/views/app.blade.php`                                                                                       |
| `app/Http/PanelErrorPage.php`                          | The error pages of the panel, in production only                                                                                                                              |
| `routes/admin.php`                                     | The panel routes that manage content, under `/admin`                                                                                                                          |
| `resources/js/blocks/`                                 | React renderer of a block tree, the components of the build, the source rules and the test that `narvi:verify` runs                                                           |
| `app/Mcp/`, `routes/ai.php`                            | The MCP server and its tools. A tool for administrators implements `App\Mcp\Administration`                                                                                   |
| `app/Installation/`                                    | The checks shared by `narvi:install`, `narvi:doctor` and the dashboard                                                                                                        |
| `app/Console/Commands/`                                | The artisan commands                                                                                                                                                          |
| `resources/js/`                                        | The panel: `pages`, `layouts`, `components`, `hooks`, `lib`                                                                                                                   |
| `tests/Unit`, `tests/Feature`                          | The PHP tests                                                                                                                                                                 |

`resources/js/actions`, `resources/js/routes` and `resources/js/wayfinder` are generated: do not edit them.

## Blocks

Use the skills: [narvi-create-block](.claude/skills/narvi-create-block/SKILL.md) to create one,
[narvi-verify-block](.claude/skills/narvi-verify-block/SKILL.md) to check and fix one.

- Use a **composite** (a JSON tree of other blocks, no code) whenever existing blocks can express it.
  Use a **primitive** (a React component) only when new markup or behaviour is needed.
- A block directory holds `block.json`, `fixtures.json` and, for a primitive, `index.tsx`. Nothing else.
- The type is `<namespace>/<name>` and matches the directory. `core` is for the blocks shipped with Narvi,
  which live in this repository, a site's own blocks use the `site` namespace, and the name of a module is for its blocks.
- Only a composite can be installed at runtime, without a build. Every way in goes through
  `Narvi\Core\Blocks\Installer`: never write to `storage/app/blocks/` another way.
- `contract` and `version` are both `1`: no other value is accepted yet.
- `props` is a closed subset of JSON Schema: every object is closed, every array has `maxItems`,
  every top-level prop has a `description`, names are camelCase, and `key`, `ref` and `children` are taken.
- Style choices are enums. A block never takes CSS classes as data.
- A component renders its props: no raw HTML, network calls, dynamic imports or browser storage. It sends data only with
  `BlockForm` from `@/lib/block-form`, shows an image only with `BlockImage` from `@/lib/block-image`, and passes the address
  of a link through `safeUrl` from `@/lib/safe-url`. It reads a constant object by a prop with `own(sizes, size)` from
  `@/lib/own`, never `sizes[size]`. `narvi:verify` parses the source and refuses what is not on its lists:
  see "Source rules" in [docs/blocks.md](docs/blocks.md#source-rules).

[docs/blocks.md](docs/blocks.md) has the rest.

## Modules

An optional feature is a module, and never a change to the core: see [docs/modules.md](docs/modules.md). No file of the core
names a module, except `App\StarterSite`, which adds the contact form when its module is there. When a module needs something the core does not offer, add an extension point to `Narvi\Core\Modules\Modules`.

After you change a block or a page in `modules/`, run `php artisan narvi:modules:publish`: a test compares the copies.

## Conventions

- Everything in the repository is in English: code, comments, documentation, commit messages.
- PostgreSQL is the only supported database.
- PHPStan runs at level 7, Pint with the `laravel` preset, and the PHP tests run with Pest but are
  written as PHPUnit classes extending `Tests\TestCase`: follow that style.
- Comments explain a "why" that the code cannot show.
- Write the least code that solves the task: no option or abstraction that nobody asked for.

## Never

- Push, or write to a production repository or database.
- Weaken, skip or bypass `narvi:verify`. When it fails, fix the block, not the verifier.
- Add a feature that lets AI write or run code at runtime.
- Add AI or tool credit lines to code, commits or pull requests.
