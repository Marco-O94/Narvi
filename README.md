<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="public/images/logo-on-dark.png">
    <img src="public/images/logo-on-light.png" alt="Narvi" width="280">
  </picture>
</p>

# Narvi

An open source CMS for Laravel that an AI agent can build and operate.
A site is assembled from modules and blocks, each described by a JSON Schema.
The agent writes configuration, never code, and every write is validated.

> Status: early. Blocks, block packages, pages, the page editor, the site header and footer, the media library and a local MCP server exist; see "Design" for what does not yet.

## Requirements

- PHP 8.5+
- PostgreSQL (pages are stored as JSONB; no other database is supported)
- Node.js, only to build assets or to enable server-side rendering

## Working with AI agents

[AGENTS.md](AGENTS.md) is the entry point for an AI agent working on this repository. [docs/pages.md](docs/pages.md)
describes pages, [docs/site.md](docs/site.md) the settings, header and footer they share, [docs/media.md](docs/media.md) images, [docs/mcp.md](docs/mcp.md) the MCP server that manages them and installs composite blocks, and three skills cover the work:

- [narvi-build-page](.claude/skills/narvi-build-page/SKILL.md): build or change a page through the MCP server.
- [narvi-create-block](.claude/skills/narvi-create-block/SKILL.md): create a primitive or a composite block.
- [narvi-verify-block](.claude/skills/narvi-verify-block/SKILL.md): run `php artisan narvi:verify`, read its report and fix what it finds.

## Local development

```sh
docker compose up -d --wait   # PostgreSQL on 127.0.0.1:5434
composer setup                # install, .env, key, migrate, link the uploads, build assets
composer dev                  # app server, queue, logs, Vite
php artisan narvi:admin you@example.com   # make a registered user an administrator
composer test                 # lint, static analysis, tests
```

## Design

Built: primitive and composite blocks, the block contract, `narvi:verify`, `narvi:make:block`,
[stored pages](docs/pages.md), the public site that shows them, the page editor of the admin panel,
the [site settings, header and footer](docs/site.md),
[composite blocks installed at runtime](docs/blocks.md#installing-blocks-at-runtime) from the block catalogue of the
admin panel or by an agent, the [media library](docs/media.md) for images, and the local [MCP server](docs/mcp.md).
Not built yet: modules, MCP over HTTP, resizing images.

- **Modules** are Composer packages with a `module.json` manifest.
- **Pages** are a tree of blocks stored in one JSONB column; each block carries its `type` and `version`.
- **Primitive blocks** are React components with a schema and fixtures.
- **Composite blocks** are JSON compositions of primitives, created at runtime without a build.
- **AI access** goes through an MCP server; write tools support a dry run.
- **`php artisan narvi:verify`** is the single gate for blocks. A block installed at runtime passes the same checks,
  without the ones that run code.

## License

MIT
