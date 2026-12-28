# Working on Narvi

Narvi is a Fair Source CMS for Laravel (FSL-1.1-MIT, see [LICENSE](LICENSE)), assembled by AI from prefabricated blocks. A page is a tree
of blocks, and a JSON Schema describes the props of each block. It is early work:
the "Design" section of [README.md](README.md) says what is built and what is not.

**The principle: nothing that AI wrote runs unchecked, and no look is out of reach.** What an agent sends to a site is data that a fixed engine
of this repository reads. Code that executes, written by AI, runs for visitors only after the checks of `php artisan narvi:verify`
passed and a person approved it. Within that, an agent can rebuild a design so that a person finds it the same: a rule that stops a look
and protects nobody is wrong, and is changed here, behind review.

A page written from nothing is built with the first of these that is enough. A page that exists already, such as a mockup, is rebuilt with
those that give the same look, mostly one markup block for each section: see the skill [narvi-import-page](.ai/skills/narvi-import-page/SKILL.md) and its example in `tests/fixtures/import/`.

| What it sends | How it gets in | Built |
| --- | --- | --- |
| Pages, the theme of the site or of one blank page, with the page colour, the text colour and the paper of a design, the settings, composite blocks: JSON | The MCP server, checked on each write, live at once or as a draft | Yes |
| Behaviour: directives from a closed list, such as "close this window, then open that one" | The same, as props of blocks. An engine of the repository runs them | In part: the [actions between blocks](docs/blocks.md#actions-between-blocks), also from a `<button>` of a markup block |
| Markup and style of its own, without script: any layout, movement and overlap inside the block, images of the media library also in its style, buttons with those directives, named places for other blocks | Blocks of kind `markup` through the MCP server, with the scope `admin`, off until an administrator turns it on in the panel. Filtered, kept inside its block, and shown to visitors once an administrator approved exactly that content | Yes |
| A block with code | `submit_block` of the MCP server, with the scope `admin`, off until an administrator turns it on in the panel, or a package in the panel. Held where no visitor gets it: the source rules check it, and it runs for visitors once an administrator, who saw its source and its preview, approved exactly that content | Yes |
| Anything else | This repository, behind review and `narvi:verify` | Yes |

A text that people read is always a prop, never part of markup or code: the builder edits it and `translate_page` translates it.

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
| `php artisan narvi:modules`           | Lists the modules, which are on, what each adds and what is wrong with them. Add `--json` for a report               |
| `php artisan narvi:modules:turn <name> on` | Turns a module on or `off` for the site. It asks before it turns off one whose blocks are in use, and `--force` answers |
| `php artisan narvi:modules:publish`   | Copies the primitive blocks, the pages and the measurement scripts of the modules to where the build sees them                  |
| `php artisan narvi:install`           | Checks the site, repairs what is missing, creates the first administrator                              |
| `php artisan narvi:starter`           | Creates a header, a footer, three draft pages and those of the modules that are on. `--dry-run` only checks. Add `--json` for the result |
| `php artisan narvi:doctor`            | The same checks, read-only. Add `--json` for a report with a fix per failure                           |
| `php artisan narvi:update --check` | Looks for a new release. Without the option it installs it, only on a site from an archive: never on a checkout |
| `php artisan narvi:media:variants`    | Makes the smaller copies of the uploaded images that miss them. Add `--json` for the result            |
| `php artisan narvi:media:orphans`     | Lists the files of the media library that belong to no image. `--delete` deletes those that nothing uses. Add `--json` for the result |
| `php artisan narvi:redirects:import <file>` | Adds the redirects of an old site from a CSV file, all or none. `--dry-run` only checks. Add `--json` for the result |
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
| `docs/updates.md`                                      | Updating a site, automatic updates, recovery, and how a release is made. Read it before touching `app/Updates/` or `release/` |
| `docs/install.md`                                      | Installing and diagnosing a site, caches, and server-side rendering                                                                                                 |
| `docs/pages.md`                                        | What a page holds, how it is validated, its path, its redirects, its language and its translations, how it is published, its revisions and history, the trash. Read it before writing one                        |
| `docs/site.md`                                         | What every page shares: name, description, languages, share image, theme, header, footer and the templates of pages, and what search engines get                                                       |
| `docs/mcp.md`                                          | The MCP server through which an agent manages pages, the site settings, composite blocks, markup blocks and blocks with code: how to connect it locally or over HTTP, tokens and scopes, its tools, an example |
| `docs/media.md`                                        | The media library: what is accepted, how it is stored and served, what is not built                                                                                           |
| `docs/modules.md`                                      | Modules: packages that add blocks, pages, tools and more. Read it before adding an optional feature                                                                           |
| `docs/blocks.md`                                       | The block contract. Read it before touching a block                                                                                                                           |
| `schemas/`                                             | JSON Schemas of the contract: `block.json`, `props.json`, `fixtures.json`, `node.json`, `page.json` for page content, `theme.json` for the theme of the site, `events.json`, the closed list of what a public page can measure, `languages.json`, the closed list of the languages that a site can choose, `language-own-names.json`, what each calls itself, `currencies.json`, the currencies whose amounts do not have two decimals, and `markup.json`, the elements and the attributes of a markup block              |
| `src/Blocks/`                                          | Loader, registry, verifier, `MarkupFilter`, the one gate for the markup and the style of a block, and the installer and package reader for blocks added at runtime, in the `Narvi\Core\Blocks` namespace                                            |
| `src/Modules/`                                         | `Modules`, the registry through which a module adds to Narvi, the publisher of its files, and the contracts on new accounts, measurement, consent and integrations                                                    |
| `modules/<name>/`                                      | The first-party modules, each a Composer package with its tests. `modules/contact` is the example to copy, `modules/seo` helps to be found, and `modules/articles` makes a blog: who wrote a page and when, lists, categories, a feed and one template around every article. `modules/measurement` connects the tools for statistics and advertising, asks visitors for consent, and shows the results. `modules/shop` shows a catalogue: products with their variants and stock, prices with a history, a file of them for each sales channel, a cart, a checkout with delivery, VAT by country and discount codes, payments with Stripe and PayPal, orders with their refunds and mails, and customers, who are nobody of the panel. `modules/booking` takes bookings for rooms, tables, tours and appointments, with a calendar in the panel, pages where visitors book, blocks that lead there and tools that never say who booked. `modules/payments` is no module: it is what those that take money share, with one engine for payments and refunds                                                                     |
| `src/Mails/`                                           | `WaitingMail`, a mail of a module that waits in a table of its own until the schedule sends it                                                                                |
| `src/Pages/`                                           | `PageValidator`, the single gate for page content, header and footer, `Sections`, which puts a section around the blocks outside one, and `Markdown`, which writes the blocks as text by the `role` of their props                                      |
| `app/Site.php`                                         | The site settings, header, footer and the templates of pages, also the header and footer of each language: how to read, check and store them. `in()` gives the site in the language of a page, and `languageOf()` the language of a path                                                                                                       |
| `app/StructuredData.php`                               | What each public page tells search engines in the vocabulary of schema.org, and what the modules add to it                                                                    |
| `app/Theme.php`                                        | The theme of the site, and what a blank page has in its place: its choices, the colours derived from them and the contrast check. The defaults are also in `resources/css/app.css`                                    |
| `app/Dashboard.php`, `resources/js/components/dashboard/` | The dashboard of the panel: its closed list of components, the layout that administrators and agents change, and its one check |
| `app/SiteFrame.php`                                    | The header and the footer as they are shown around a page, on the public site and in the builder, and the template around the content of some pages. Who reads what a page shows, and not what it stores, asks `dress()` or `around()`                                                                              |
| `app/BlockTexts.php` | The texts and the links in blocks: which there are, and the same blocks in another language, for a header and a footer that all the languages share |
| `app/PublicPage.php` | What every public page has around its content. The pages of the site and those of the modules answer with it |
| `app/Sitemap.php` | The addresses that search engines should know, those of the modules included: for `/sitemap.xml` and for whoever else tells them |
| `app/LiveData.php` | Asks the sources of the modules what a block with `data` shows, on each view |
| `app/LanguageLinks.php` | `core/languages`, the source of the core: where the page is in each language of the site, for `core/language-switch`, the hint above the header and `hreflang` |
| `app/PublicFetch.php` | Reads an address that a person or an agent gave, such as the calendar of another site or an image, and never one inside the network of the server. A module that needs one uses this |
| `app/ModuleSwitch.php` | Turns a module on or off, and says which pages lose a block. `AppServiceProvider` registers the providers of those that are on |
| `app/Integrations.php`, `app/Models/Integration.php` | The services that the modules can connect, for the panel and the MCP server, and what is stored of each: settings, encrypted secrets, state. No tool reads or writes a secret |
| `app/PageWarnings.php`                                 | What is allowed in a page and likely a mistake, such as a link to an anchor that is not there: the `warnings` of the MCP tools. `read()` gives the links and headings                                                |
| `app/StarterSite.php`, `resources/starter/`            | The starter site of `narvi:starter`, saved with the tools of the MCP server                                                                                                   |
| `app/RevisionConflict.php`, `app/Models/Revision.php`  | The check that refuses a write based on an old revision, and the history of pages and of the site                                                                             |
| `app/Listing.php`                                      | Search and pages of every list of the panel. The tools of the MCP server use `paginate()` of `NarviTool`                                                                      |
| `app/MediaUpload.php` | Adds an image to the library, for the panel and for `upload_media` of the MCP server |
| `app/MediaVariants.php`                                | Makes the copies of an uploaded image: smaller ones, one for shared links and the icons. `Media::images()` gives the smaller ones to a page, and `BlockImage` shows them                                                            |
| `app/MediaUses.php`                                    | Where each image of the library is used, in the core and in the modules, for its details, for a refusal to delete it and for the list of those that nothing uses                                                                                       |
| `app/Models/Proposal.php`                              | The version of a public page that an agent proposes, until a person accepts or refuses it                                                                                     |
| `app/Models/BlockReview.php` | Who sent a markup block or a block with code at runtime and what an administrator said of it, tied to a hash of the content. Of one with code also what the checks found, and the address of its built file, in `storage/app/public/blocks/` while visitors get it: `App\Models\BlockVersion` keeps that file and the source of the last 10 approvals. `BlockRegistry::expand()` leaves out a block that `isHeld()`, for every reader at once, and only `BlockController` answers |
| `app/Models/Redirect.php`                              | The paths that lead to a page, or that are gone for good. `Page::save(['keep_redirect' => true])` makes one, and `Redirect::add()` one written by hand                                                   |
| `app/Rules/PagePath.php`                               | Which paths a page may take. `RedirectPath.php` is for the source of a redirect                                                                                                                                                   |
| `blocks/<namespace>/<name>/`                           | The blocks. `blocks/core/` holds Narvi's own                                                                                                                                  |
| `storage/app/blocks/`                                  | The composites, the markup blocks and the blocks with code installed at runtime. Not in the repository: only `Installer` writes there                                                                                     |
| `storage/app/public/media/`                            | The uploaded images and their smaller copies, served at `/storage/media/`. Not in the repository: only `MediaUpload` and `MediaVariants` write there                      |
| `resources/js/pages/modules/`, `resources/js/measurement/`, `blocks/<module>/`      | Copies made by `narvi:modules:publish`: edit the module, not these                                                                                                            |
| `resources/js/components/motion.tsx`                   | Every movement of the panel but those of the builder, off for who asked for less. Not for blocks, layouts or the public site                                                   |
| `resources/js/components/form.tsx`, `resources/js/hooks/use-form.ts` | The forms of the panel, whose errors go away when their field changes: never those of Inertia. `resources/js/lib/error-words.ts` says the errors of the server for people, and `resources/js/components/search-field.tsx` is every search |
| `resources/js/components/builder/`                     | The builder of the panel, for a page and for the header and the footer of the site: the drag, the text written in place. It changes their JSON and nothing else                |
| `resources/js/pages/site/`                             | The public site. It uses no panel layout                                                                                                                                      |
| `resources/js/lib/measure.ts` | Sends the events of a public page, and lets a tool load only once the visitor agreed. `measure-tool.ts` next to it helps the script of a tool, `consent.tsx` is how a block asks, and `app/Measurement.php` says which tools are connected, and confirms an event from the server with `visit()` and `confirm()` |
| `app/Http/Controllers/Site/SearchEngineController.php` | `/sitemap.xml`, `/robots.txt` and `/llms.txt`. The other tags are in `resources/views/app.blade.php`                                                                                       |
| `docs/panel-language.md`, `app/PanelLanguage.php`, `resources/js/lib/t.ts` | The language of the panel: how its texts are written with `t()` and `__()`, where their translations are, and the check. Read it before you write a text of the panel |
| `lang/<language>/site.php`                             | The words that Narvi itself shows on the public site, such as those of the page for an address that does not exist and the errors of a form. In code: `PublicPage::words()`                                                            |
| `app/Http/PanelErrorPage.php`                          | The error pages of the panel, in production only                                                                                                                              |
| `routes/admin.php`                                     | The panel routes that manage content, under `/admin`                                                                                                                          |
| `resources/js/blocks/`                                 | React renderer of a block tree, `markup.tsx`, which draws a markup block, the actions between blocks, the components of the build, the source rules and the test that `narvi:verify` runs. Of a block whose code came in at runtime: `build-source.ts` builds it in a browser, `sent.tsx` loads it on a public page with the modules of `shared.ts`, and `preview-runtime.tsx` is what runs in its isolated frame. `page-width.ts` and `in-place.tsx` make the builder show it, and a markup block, at the width of the page, with its windows open                                                           |
| `app/Mcp/`, `routes/ai.php`                            | The MCP server and its tools. A tool for administrators implements `App\Mcp\Administration`, and one that writes where visitors do not see says so in `changesPublicSite()`                                                                                   |
| `app/Narvi.php` | The version, and where the site and its assets are, with git or from an archive. It uses no framework |
| `app/Updates/` | The updates: the signature and the index, the checks, the steps and the way back. Only `Updater` writes to `releases/` and `current` |
| `release/` | The scripts that build, sign and rehearse a release, run by `.github/workflows/release.yml` |
| `app/Installation/`                                    | The checks shared by `narvi:install`, `narvi:doctor` and the dashboard                                                                                                        |
| `app/Console/Commands/`                                | The artisan commands                                                                                                                                                          |
| `resources/js/`                                        | The panel: `pages`, `layouts`, `components`, `hooks`, `lib`                                                                                                                   |
| `tests/Unit`, `tests/Feature`                          | The PHP tests                                                                                                                                                                 |
| `tests/fixtures/import/` | A whole page with a design of its own, as an agent sends it: the worked example of the skill `narvi-import-page`, and a test. Its pictures are drawn for it |

`resources/js/actions`, `resources/js/routes` and `resources/js/wayfinder` are generated: do not edit them.

## Blocks

Use the skills: [narvi-create-block](.ai/skills/narvi-create-block/SKILL.md) to create one,
[narvi-verify-block](.ai/skills/narvi-verify-block/SKILL.md) to check and fix one.

- Use a **composite** (a JSON tree of other blocks, no code) whenever existing blocks can express it.
  Use a **markup** block (HTML, SVG and CSS from closed lists, no script) for a drawing or a layout that they cannot express, also one with parts that are pressed or places for other blocks, and a **primitive** (a React component) only when behaviour is needed. A design that has to look like a given one is markup blocks from the start.
- A block directory holds `block.json`, `fixtures.json` and, for a primitive, `index.tsx`. Nothing else.
- The type is `<namespace>/<name>` and matches the directory. `core` is for the blocks shipped with Narvi,
  which live in this repository, a site's own blocks use the `site` namespace, and the name of a module is for its blocks.
- A composite, a markup block and, in the namespace `site`, a block with code can come in at runtime, without a build. The last two wait for an administrator. Every way in goes through
  `Narvi\Core\Blocks\Installer`: never write to `storage/app/blocks/` another way.
- `contract` and `version` are both `1`: no other value is accepted yet.
- `props` is a closed subset of JSON Schema: every object is closed, every array has `maxItems`,
  every top-level prop has a `description`, names are camelCase, and `key`, `ref` and `children` are taken.
- `role` says what a prop is in the [Markdown of a page](docs/blocks.md#the-role-of-a-prop), such as `heading`, `text` or `link`. Give one to each prop of a primitive that holds content.
- Style choices are enums. A block never takes CSS classes as data. Colours, fonts and corners come from the theme of the site, or from that of a page with the layout `blank`, which can hold the page and text colour of a design. A markup block or a block with code of the site can also write its own.
- A component renders its props: no raw HTML, network calls, dynamic imports or browser storage. It sends data only with
  `BlockForm` from `@/lib/block-form`, shows an image only with `BlockImage` from `@/lib/block-image`, and passes the address
  of a link through `safeUrl` from `@/lib/safe-url`. It shows a text that people edit with `BlockText` from `@/lib/block-text`. It reads a constant object by a prop with `own(sizes, size)` from
  `@/lib/own`, never `sizes[size]`. `narvi:verify` parses the source and refuses what is not on its lists:
  see "Source rules" in [docs/blocks.md](docs/blocks.md#source-rules).

[docs/blocks.md](docs/blocks.md) has the rest.

## Modules

An optional feature is a module, and never a change to the core: see [docs/modules.md](docs/modules.md). No file of the core
names a module, except `App\StarterSite`, which adds the contact form when its module is there. When a module needs something the core does not offer, add an extension point to `Narvi\Core\Modules\Modules`.

The provider of a module that is off is never registered, and its migrations always run: put all that a module does in its provider. What the panel says about a module is in its `composer.json`: after a change there, raise its `version` and run `composer update narvi/<name>`.

After you change a block or a page in `modules/`, run `php artisan narvi:modules:publish`: a test compares the copies.

## Conventions

- Everything in the repository is in English: code, comments, documentation, commit messages.
- PostgreSQL is the only supported database.
- PHPStan runs at level 7, Pint with the `laravel` preset, and the PHP tests run with Pest but are
  written as PHPUnit classes extending `Tests\TestCase`: follow that style.
- Comments explain a "why" that the code cannot show.
- Write the least code that solves the task: no option or abstraction that nobody asked for.

## Releases

- Each change that a site notices is one line without markup at the top of `CHANGELOG.md`, because the panel shows it as plain text.
- **A migration leaves the previous release working**: add in one release, remove in the next. It never sets `$withinTransaction = false`: an update runs all of them in one transaction. It creates no type, function or sequence of its own: going back would leave them.
- `release/skeleton/artisan` and `release/skeleton/public/index.php` are on the sites for good. No update replaces them, so every release must work under the first ones.
- An old release writes the files in `releases/.update/` and `storage/updates/` that a new one reads. What an update believes is in the first, because the web server may write in the second. Add fields to them, never rename or remove one.

## Laravel Boost

[Laravel Boost](https://laravel.com/docs/boost) is a development dependency: `php artisan boost:install` sets it up for your
agent, and `php artisan boost:update` refreshes its guidelines and skills. Its guidelines follow this file, and its skills
cover Laravel, tests, Inertia, Tailwind, Fortify, Socialite, Wayfinder and MCP: use them.

- Where a Boost guideline and this file differ, this file wins. In particular the PHP tests are PHPUnit classes, so do not
  create them with `--pest`.
- The skills of Narvi live in `.ai/skills/`, where Boost reads the skills of a project and copies them to each agent.
  Edit them there, then run `php artisan boost:update`. `narvi-build-page`, `narvi-import-page`, `narvi-fill-catalogue`, `narvi-run-shop` and `narvi-run-bookings` are for an
  agent that works on a site through the MCP server: a tool that changes needs them changed too.
- `CLAUDE.md` only imports this file. `boost:update` writes its guidelines there too: put the one line back.

## Never

- Push, or write to a production repository or database.
- Weaken, skip or bypass `narvi:verify`. When it fails, fix the block, not the verifier.
- Let code that AI wrote run for visitors before the checks passed and an administrator approved it. No tool of the MCP server approves a block or turns one on.
- Run code that AI wrote on the server. In the panel, code that waits for approval runs only in the preview frame, which is isolated from it. Code that an administrator approved, and that visitors get now, also runs in the builder, and gets its own props and the blocks in it, and nothing of the panel.
- Give a tool of the MCP server a way to approve a markup block, or to change a setting of `Site::FOR_A_PERSON`.
- Accept markup or style from an agent that can run script, send a form, load from an address outside the site, also when a prop gives it, or cover what is outside its block. What it draws inside its block, and what a button of it does from the closed list, is free.
- Put a text that people read inside markup or code, where the builder and the translation do not reach it.
- Let anything but a release signed by the project replace the code of Narvi: no setting, variable, option or tool for another address or key, or to skip the signature.
- Run an update against this checkout, or make a release key, a tag or a release, unless the owner asks.
- Add AI or tool credit lines to code, commits or pull requests.

===

<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.5. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain — don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.

=== tests rules ===

# Test Enforcement

- Add or update tests for behavior and logic changes when a test provides meaningful regression coverage.
- Pure copy, styling, and layout-only changes do not require new or updated tests.
- When test coverage applies, run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

=== inertia-laravel/core rules ===

# Inertia

- Inertia creates fully client-side rendered SPAs without modern SPA complexity, leveraging existing server-side patterns.
- Components live in `resources/js/pages` (unless specified in `vite.config.js`). Use `Inertia::render()` for server-side routing instead of Blade views.
- ALWAYS use `search-docs` tool for version-specific Inertia documentation and updated code examples.
- IMPORTANT: Activate `inertia-react-development` when working with Inertia client-side patterns.

# Inertia v3

- Use all Inertia features from v1, v2, and v3. Check the documentation before making changes to ensure the correct approach.
- New v3 features: standalone HTTP requests (`useHttp` hook), optimistic updates with automatic rollback, layout props (`useLayoutProps` hook), instant visits, simplified SSR via `@inertiajs/vite` plugin, custom exception handling for error pages.
- Carried over from v2: deferred props, infinite scroll, merging props, polling, prefetching, once props, flash data.
- When using deferred props, add an empty state with a pulsing or animated skeleton.
- Axios has been removed. Use the built-in XHR client with interceptors, or install Axios separately if needed.
- `Inertia::lazy()` / `LazyProp` has been removed. Use `Inertia::optional()` instead.
- Prop types (`Inertia::optional()`, `Inertia::defer()`, `Inertia::merge()`) work inside nested arrays with dot-notation paths.
- SSR works automatically in Vite dev mode with `@inertiajs/vite` - no separate Node.js server needed during development.
- Event renames: `invalid` is now `httpException`, `exception` is now `networkError`.
- `router.cancel()` replaced by `router.cancelAll()`.
- The `future` configuration namespace has been removed - all v2 future options are now always enabled.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

=== laravel/v13 rules ===

# Laravel 13

- Use `search-docs` for version-specific Laravel documentation and code examples before changes that depend on Laravel APIs or behavior.
- This project uses the streamlined Laravel 11+ structure: register middleware, exceptions, and routing in `bootstrap/app.php` and service providers in `bootstrap/providers.php`. There is no `app/Http/Kernel.php` or `app/Console/Kernel.php`, and commands in `app/Console/Commands/` auto-register.

## Database

- When modifying a column, the migration must include all of the attributes that were previously defined on the column. Otherwise, they will be dropped and lost.

- Laravel allows limiting eagerly loaded records natively, without external packages: `$query->latest()->limit(10);`.

### Models

- Casts can and likely should be set in a `casts()` method on a model rather than the `$casts` property. Follow existing conventions from other models.

=== wayfinder/core rules ===

# Laravel Wayfinder

Use Wayfinder to generate TypeScript functions for Laravel routes. Import from `@/actions/` (controllers) or `@/routes/` (named routes).

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== pest/core rules ===

# Pest

- This project uses Pest. Create tests with `php artisan make:test --pest {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.
- Do not delete tests or test files without approval. They are part of the application.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `php artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/pest` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

=== inertia-react/core rules ===

# Inertia + React

- IMPORTANT: Activate `inertia-react-development` when working with Inertia React client-side patterns.

</laravel-boost-guidelines>
