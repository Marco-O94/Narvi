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

> Status: early scaffold. Nothing below the "Local development" section exists yet.

## Requirements

- PHP 8.5+
- PostgreSQL (pages are stored as JSONB; no other database is supported)
- Node.js, only to build assets or to enable server-side rendering

## Local development

```sh
docker compose up -d --wait   # PostgreSQL on 127.0.0.1:5434
composer setup                # install, .env, key, migrate, build assets
composer dev                  # app server, queue, logs, Vite
php artisan narvi:admin you@example.com   # make a registered user an administrator
composer test                 # lint, static analysis, tests
```

## Planned design

- **Modules** are Composer packages with a `module.json` manifest.
- **Pages** are a tree of blocks stored in one JSONB column; each block carries its `type` and `version`.
- **Primitive blocks** are React components with a schema and fixtures.
- **Composite blocks** are JSON compositions of primitives, created at runtime without a build.
- **AI access** goes through an MCP server; write tools support a dry run.
- **`php artisan narvi:verify`** is the single gate for blocks, locally and on upload.

## License

MIT
