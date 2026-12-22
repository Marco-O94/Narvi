<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="public/images/logo-on-dark.png">
    <img src="public/images/logo-on-light.png" alt="Narvi" width="280">
  </picture>
</p>

# Narvi

An open source CMS for Laravel that an AI agent can build and operate.
A site is assembled from blocks, each described by a JSON Schema, and modules add optional features.
The agent writes configuration, never code, and every write is validated.

> Status: early. Blocks, block packages, pages, the page editor, the site header and footer, the media library, modules and an MCP server, local and over HTTP, exist; see "Design" for what does not yet.

## Requirements

- PHP 8.5+
- The PHP extension GD or Imagick, to make smaller copies of the images
- PostgreSQL (pages are stored as JSONB; no other database is supported)
- Node.js 22.22.2+, or 24.15+ of version 24, only to build assets or to enable server-side rendering

## Installing a site

`php artisan narvi:install` takes a checkout to a working site. [docs/install.md](docs/install.md) has the requirements,
the steps on a server, updates, server-side rendering and troubleshooting.

## Working with AI agents

[AGENTS.md](AGENTS.md) is the entry point for an AI agent working on this repository. [docs/pages.md](docs/pages.md)
describes pages, [docs/modules.md](docs/modules.md) modules, [docs/site.md](docs/site.md) the settings, header and footer they share, [docs/media.md](docs/media.md) images, [docs/mcp.md](docs/mcp.md) the MCP server that manages them and installs composite blocks, and three skills cover the work:

- [narvi-build-page](.claude/skills/narvi-build-page/SKILL.md): build or change a page through the MCP server.
- [narvi-create-block](.claude/skills/narvi-create-block/SKILL.md): create a primitive or a composite block.
- [narvi-verify-block](.claude/skills/narvi-verify-block/SKILL.md): run `php artisan narvi:verify`, read its report and fix what it finds.

## Local development

```sh
docker compose up -d --wait   # PostgreSQL on 127.0.0.1:5434
composer setup                # dependencies, .env, assets, then narvi:install, which asks for the first administrator
composer dev                  # app server, queue, logs, Vite
composer test                 # lint, static analysis, tests
```

Then sign in at `http://localhost:8000/admin`. When something does not work, `php artisan narvi:doctor` says what and how to fix it.

## Design

Built: `narvi:install`, `narvi:doctor` and a [starter site](docs/install.md#narvistarter), primitive and composite blocks, seventeen core blocks from headings to ready-made sections, the block contract, `narvi:verify`, `narvi:make:block`,
[stored pages](docs/pages.md), the public site that shows them, the page editor of the admin panel,
the [site settings, header and footer](docs/site.md),
a [sitemap, `robots.txt` and tags for search engines and shared links](docs/site.md#search-engines-and-shared-links), [redirects](docs/pages.md#redirects) from the old path of a page or written by hand, a [trash](docs/pages.md#the-trash) for deleted pages,
[error pages](docs/install.md#error-pages) for visitors and for the panel,
a [history](docs/pages.md#revisions-and-history) of both with restore, and writes that never overwrite a change made in the meantime,
[pages](docs/mcp.md#paging) in the lists of the panel and of the MCP server that grow, with a search where there is much to find, a [cache](docs/install.md#caches) of the checked blocks,
[composite blocks installed at runtime](docs/blocks.md#installing-blocks-at-runtime) from the block catalogue of the
admin panel or by an agent, [modules](docs/modules.md) with a contact form as the first one, the [media library](docs/media.md) for images, shown to visitors at the right size, and the [MCP server](docs/mcp.md), local
and over HTTP with access tokens.
Not built yet: an e-commerce module, OAuth for the MCP server, caching public pages in a proxy or CDN.

- **Modules** are Composer packages that add blocks, panel pages, MCP tools and more through one registry.
- **Pages** are a tree of blocks stored in one JSONB column; each block carries its `type` and `version`.
- **Primitive blocks** are React components with a schema and fixtures.
- **Composite blocks** are JSON compositions of primitives, created at runtime without a build.
- **AI access** goes through an MCP server; write tools support a dry run.
- **`php artisan narvi:verify`** is the single gate for blocks. A block installed at runtime passes the same checks,
  without the ones that run code.

## License

MIT
