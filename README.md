<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="public/images/logo-animated-on-dark.svg">
    <img src="public/images/logo-animated-on-light.svg" alt="Narvi" width="300">
  </picture>
</p>

<h1 align="center">Narvi</h1>

<p align="center">
  <strong>A Fair Source CMS for Laravel that an AI agent can build and operate.</strong>
</p>

<p align="center">
  <a href="https://github.com/Marco-O94/Narvi/actions/workflows/tests.yml"><img src="https://github.com/Marco-O94/Narvi/actions/workflows/tests.yml/badge.svg" alt="Tests"></a>
  <img src="https://img.shields.io/badge/PHP-8.5%2B-777BB4" alt="PHP 8.5+">
  <img src="https://img.shields.io/badge/Laravel-13-FF2D20" alt="Laravel 13">
  <img src="https://img.shields.io/badge/PostgreSQL-only-336791" alt="PostgreSQL only">
  <img src="https://img.shields.io/badge/license-FSL--1.1--MIT-f59e0b" alt="FSL-1.1-MIT licence">
</p>

<p align="center">
  <a href="#quick-start">Quick start</a> ·
  <a href="#how-it-works">How it works</a> ·
  <a href="#documentation">Documentation</a> ·
  <a href="#working-with-ai-agents">AI agents</a> ·
  <a href="#design">Design</a>
</p>

---

A site is assembled from blocks, each described by a JSON Schema, and modules add optional features.
The agent writes configuration, and every write is validated. Code that it sends runs only after a person approved it.

> **Status: early.** Blocks, block packages, pages, the visual builder, the site header and footer, the media library,
> modules and an MCP server, local and over HTTP, exist. See [Design](#design) for what does not yet.

## How it works

| Piece              | What it is                                                                                                                                                                                                                                                                                                                                                   |
| ------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| **Blocks**         | The parts of a page. A primitive is a React component with a schema and fixtures; a composite is a JSON tree of other blocks, and a markup block holds HTML, SVG and CSS from closed lists: both are installed at runtime without a build. An administrator approves each markup block before visitors see it, and so each primitive that came in at runtime |
| **Pages**          | A tree of blocks in one JSONB column, with drafts, history, a trash and redirects                                                                                                                                                                                                                                                                            |
| **Modules**        | Optional functions that come with every release, turned on or off in the panel under Marketplace. A contact form, what helps a site to be found, a shop, bookings                                                                                                                                                                                            |
| **Admin panel**    | Pages, media, blocks, site settings, users and access tokens, at `/admin`                                                                                                                                                                                                                                                                                    |
| **MCP server**     | How an agent reads and writes the site, locally or over HTTP with scoped tokens. Every write supports a dry run and is logged                                                                                                                                                                                                                                |
| **`narvi:verify`** | The single gate for blocks: schema, fixtures, rendering, accessibility and source rules                                                                                                                                                                                                                                                                      |

## Quick start

```sh
docker compose up -d --wait   # PostgreSQL on 127.0.0.1:5434
composer setup                # dependencies, .env, assets, then narvi:install, which asks for the first administrator
composer dev                  # app server, queue, logs, Vite
composer test                 # lint, static analysis, tests
```

Then sign in at `http://localhost:8000/admin`. When something does not work, `php artisan narvi:doctor` says what and how to fix it.

A server needs only PHP and PostgreSQL: unpack the archive of a [release](https://github.com/Marco-O94/Narvi/releases) and run `php artisan narvi:install`. [docs/install.md](docs/install.md) has the
steps, backups, server-side rendering and troubleshooting, and [docs/updates.md](docs/updates.md) the updates.

## Requirements

- PHP 8.5+
- The PHP extension GD or Imagick, to make smaller copies of the images
- PostgreSQL 16+ (pages are stored as JSONB; no other database is supported)
- Node.js 22.22.2+, or 24.15+ of version 24, only to build assets or to enable server-side rendering

## Documentation

| Document                                         | Covers                                                     |
| ------------------------------------------------ | ---------------------------------------------------------- |
| [docs/install.md](docs/install.md)               | Installing, backing up and diagnosing a site               |
| [docs/updates.md](docs/updates.md)               | Updating a site, automatic updates, and making a release   |
| [docs/blocks.md](docs/blocks.md)                 | The block contract and the source rules                    |
| [docs/pages.md](docs/pages.md)                   | Pages, paths, publishing, history, the trash and redirects |
| [docs/site.md](docs/site.md)                     | Site settings, header, footer and what search engines get  |
| [docs/media.md](docs/media.md)                   | The media library                                          |
| [docs/modules.md](docs/modules.md)               | Writing a module                                           |
| [docs/mcp.md](docs/mcp.md)                       | The MCP server: connecting, tokens, scopes and tools       |
| [docs/panel-language.md](docs/panel-language.md) | The language of the admin panel, and how to translate it   |

## Working with AI agents

[AGENTS.md](AGENTS.md) is the entry point for an AI agent working on this repository. Seven skills cover the work:

- [narvi-build-page](.ai/skills/narvi-build-page/SKILL.md): build or change a page through the MCP server.
- [narvi-import-page](.ai/skills/narvi-import-page/SKILL.md): rebuild a page that exists already, such as an HTML file, so that it looks the same, and list what is still different.
- [narvi-fill-catalogue](.ai/skills/narvi-fill-catalogue/SKILL.md): describe the products of the shop module and get them ready for the sales channels.
- [narvi-run-shop](.ai/skills/narvi-run-shop/SKILL.md): read the orders of the shop module, mark them as sent, and say what is missing before visitors can buy.
- [narvi-run-bookings](.ai/skills/narvi-run-bookings/SKILL.md): read the bookings of the bookings module, say what is free, and write the texts of what can be booked.
- [narvi-create-block](.ai/skills/narvi-create-block/SKILL.md): create a primitive, a composite or a markup block.
- [narvi-verify-block](.ai/skills/narvi-verify-block/SKILL.md): run `php artisan narvi:verify`, read its report and fix what it finds.

In the panel, **AI** (`/admin/ai`) shows how to connect an agent to the site and what it can do there.

## Design

Built: `narvi:install`, `narvi:doctor` and a [starter site](docs/install.md#narvistarter), primitive, composite and [markup blocks](docs/blocks.md#markup-blocks), twenty-two core blocks from [layout blocks](docs/blocks.md#layout-blocks) to ready-made sections, the block contract, `narvi:verify`, `narvi:make:block`,
[stored pages](docs/pages.md), the public site that shows them, the visual builder of the admin panel,
the [site settings, header and footer](docs/site.md), a [template](docs/site.md#templates-of-pages) around every article of a blog, a [theme](docs/site.md#theme) for the colours, fonts, corners, spacing and texture of every block,
a [sitemap, `robots.txt` and tags for search engines and shared links](docs/site.md#search-engines-and-shared-links), each page [as Markdown](docs/site.md#pages-as-markdown) with an `llms.txt`, [redirects](docs/pages.md#redirects) from the old path of a page or written by hand, a [trash](docs/pages.md#the-trash) for deleted pages,
[error pages](docs/install.md#error-pages) for visitors and for the panel,
a [history](docs/pages.md#revisions-and-history) of both with restore, and writes that never overwrite a change made in the meantime,
[pages](docs/mcp.md#paging) in the lists of the panel and of the MCP server that grow, with a search where there is much to find, a [cache](docs/install.md#caches) of the checked blocks,
[composite blocks, markup blocks and blocks with code installed at runtime](docs/blocks.md#installing-blocks-at-runtime) from the block catalogue of the
admin panel or by an agent, also [in the call that saves a page](docs/mcp.md#composites-with-a-page), [modules](docs/modules.md) with a contact form as the first one, [turned on and off](docs/modules.md#on-and-off) in the panel, the [media library](docs/media.md) for images, shown to visitors at the right size, and the [MCP server](docs/mcp.md), local
and over HTTP with access tokens, and [updates](docs/updates.md) from the panel, in the terminal or at night, from signed releases.
A [shop](docs/modules.md#the-shop-module) with a catalogue, sales channels, a cart, payments with Stripe, PayPal and Klarna, orders, refunds and mails, which opens to visitors once a person has set [what selling needs](docs/modules.md#before-you-sell).
[Bookings](docs/modules.md#the-bookings-module) for rooms, tables, tours and appointments, with prices, hours, deposits and a calendar in the panel, which open once [what they need](docs/modules.md#before-visitors-book) is set.
Not built yet: OAuth for the MCP server, caching public pages in a proxy or CDN.

- **Modules** are Composer packages that add blocks, panel pages, MCP tools and more through one registry.
- **Pages** are a tree of blocks stored in one JSONB column; each block carries its `type` and `version`.
- **Primitive blocks** are React components with a schema and fixtures. They come with the code, behind a review. One that an agent sends to a running site is held: it runs for visitors only once the checks passed and an administrator approved its source.
- **Composite blocks** are JSON compositions of primitives, created at runtime without a build.
- **Markup blocks** are HTML, SVG and CSS from closed lists, without script: the way to a design of its own, with buttons that act on other blocks and places for them. One that came in at runtime waits until an administrator approves it.
- **The theme** is data too: a few choices from lists, the colours, also those of the page and its text, and an image that repeats behind it, checked for contrast. Every block follows it, and a page without the header and the footer can have one of its own.
- **AI access** goes through an MCP server; write tools support a dry run. A new design is data: a theme, and composite and markup blocks sent with the page that uses them.
- **Updates** come only from archives that the project signed. The panel asks for one, and the command line installs it.
- **`php artisan narvi:verify`** is the single gate for blocks. A block installed at runtime passes the same checks,
  without the ones that run code.

## License

Narvi is [Fair Source](https://fair.io), under the [Functional Source License, Version 1.1, MIT Future License](LICENSE) (FSL-1.1-MIT) from version 0.2.0. You can read, use, change and share the code for any purpose except a product or service that competes with Narvi. Two years after its release, each version becomes available under the MIT licence.

Version 0.1.0 was released under the MIT licence and stays so.
