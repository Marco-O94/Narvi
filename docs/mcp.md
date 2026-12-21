# MCP server

Narvi has an [MCP](https://modelcontextprotocol.io) server, so that an AI agent can build and manage the pages of a
site. The agent sends JSON, never code, and every write goes through the same checks as the rest of Narvi: see
[pages.md](pages.md). The server is `App\Mcp\Servers\NarviServer`, built with
[laravel/mcp](https://laravel.com/docs/mcp).

## Connect a client

The client starts the server itself and talks to it over standard input and output:

```json
{
    "mcpServers": {
        "narvi": {
            "command": "php",
            "args": ["artisan", "mcp:start", "narvi"]
        }
    }
}
```

The command must run in the root of the site. If your client starts it elsewhere, write the full path of `artisan`.
The site needs its database migrated.

To see that it starts, run `php artisan mcp:start narvi`: it prints nothing and waits for messages. Stop it with
Ctrl+C. Each message is one line that ends with a newline, of any length. After you change the PHP code, restart the server from the client. New and changed blocks need no restart.

**Who can use it.** The server has no sign-in. Whoever can run `artisan` on the site can use every tool, and they can
already do anything to the site: shell access is the trust boundary. Do not expose the command over a network.

## Results

Every tool returns structured JSON, and the same JSON as text for clients that read only text.

A call that is refused changes nothing. It is marked as an error (`isError`) and says what to fix:

```json
{
    "ok": false,
    "violations": [
        {
            "file": "arguments",
            "path": "/path",
            "rule": "argument",
            "message": "The path is already used by the application.",
            "found": null
        }
    ]
}
```

| `file`      | What `path` points into                                                                                   |
| ----------- | --------------------------------------------------------------------------------------------------------- |
| `arguments` | The arguments of the call. The rule is `argument`, `exists` (no such page) or `reference` (no such block) |
| `page`      | The list of blocks. The rules are in [pages.md](pages.md#validation)                                      |
| `server`    | Nothing: the call failed for a reason of the server, such as a stopped database. The rule is `internal`   |

The list may not be complete: fixing one violation can reveal another. `found` is the value at `path`, and always
`null` for the rules `argument` and `internal`.

The details of an `internal` failure are in the log of the application, never in the answer.

An unknown argument is refused too, so a misspelt `dry_run` never becomes a real write.

## Tools

`dry_run` is `false` unless you send it. With `true` the tool makes every check and returns the result the call would
have, and writes nothing.

| Tool            | Input                                                        | Output                                                                                         |
| --------------- | ------------------------------------------------------------ | ---------------------------------------------------------------------------------------------- |
| `list_blocks`   | none                                                         | `blocks`: `type`, `version`, `kind`, `title`, `description`, `children` (accepted child types) |
| `get_block`     | `type`                                                       | The same fields, `props` (JSON Schema), `fixtures` (examples) and, for a composite, `tree`     |
| `validate_page` | `blocks`                                                     | `ok`, `violations`. Blocks that are not valid are a normal result here, not an error           |
| `list_pages`    | none                                                         | `pages`: a page summary each, by path, drafts included                                         |
| `get_page`      | `id` or `path`, one of the two                               | The page summary, `description`, `blocks`                                                      |
| `save_page`     | `path`, `title`, `blocks`, `description?`, `id?`, `dry_run?` | `ok`, `dry_run`, `action` (`create` or `update`), `page`                                       |
| `publish_page`  | `id`, `published`, `dry_run?`                                | `ok`, `dry_run`, `action` (`publish` or `unpublish`), `page`                                   |
| `delete_page`   | `id`, `dry_run?`                                             | `ok`, `dry_run`, `action` (`delete`), `page`                                                   |

A page summary, also returned as `page`, is `id`, `path`, `title`, `status` (`draft` or `published`) and `updated_at`.
In the dry run of a new page `id` and `updated_at` are `null`.

- `save_page` without `id` creates a draft. With `id` it replaces the path, the title and the whole list of blocks.
  There is no history. A `description` left out keeps the current one, and `null` removes it.
- A published page stays published when it is saved, so the change is public at once.
- `save_page` trims `title` and `description`, and stores an empty `description` as `null`, as the admin panel does.
- `publish_page` checks the saved blocks and path again before it publishes, because a block or a route of the
  application may have changed since. A path no longer free has `file` `page`, an empty `path` and the rule `path`.
- `delete_page` is final: there is no trash.

## Example

A small page made of core blocks. `list_blocks` and `get_block` come first: they give the types, versions and props
used here.

Arguments of `validate_page`, with a mistake in the button:

```json
{
    "blocks": [
        {
            "id": "visit-action",
            "type": "core/button",
            "version": 1,
            "props": { "label": "Book a visit", "link": "/contact" },
            "children": []
        }
    ]
}
```

Result:

```json
{
    "ok": false,
    "violations": [
        {
            "file": "page",
            "path": "/0/props",
            "rule": "required",
            "message": "The required properties (href) are missing",
            "found": { "label": "Book a visit", "link": "/contact" }
        }
    ]
}
```

The prop is called `href`. Arguments of `save_page`, with the whole page:

```json
{
    "path": "/workshop",
    "title": "Our workshop",
    "description": "Handmade tables, chairs and shelves. Book a visit to the workshop.",
    "blocks": [
        {
            "id": "intro",
            "type": "core/section",
            "version": 1,
            "props": { "width": "narrow", "padding": "lg" },
            "children": [
                {
                    "id": "intro-title",
                    "type": "core/heading",
                    "version": 1,
                    "props": { "text": "Handmade furniture", "level": 1 },
                    "children": []
                },
                {
                    "id": "intro-lead",
                    "type": "core/text",
                    "version": 1,
                    "props": {
                        "text": "Tables, chairs and shelves that last.",
                        "size": "lg",
                        "tone": "muted"
                    },
                    "children": []
                }
            ]
        },
        {
            "id": "visit",
            "type": "core/section",
            "version": 1,
            "props": { "background": "muted" },
            "children": [
                {
                    "id": "visit-title",
                    "type": "core/heading",
                    "version": 1,
                    "props": {
                        "text": "Come and see the workshop",
                        "level": 2
                    },
                    "children": []
                },
                {
                    "id": "visit-action",
                    "type": "core/button",
                    "version": 1,
                    "props": { "label": "Book a visit", "href": "/contact" },
                    "children": []
                }
            ]
        }
    ]
}
```

Result:

```json
{
    "ok": true,
    "dry_run": false,
    "action": "create",
    "page": {
        "id": 12,
        "path": "/workshop",
        "title": "Our workshop",
        "status": "draft",
        "updated_at": "2026-12-21T22:39:19+00:00"
    }
}
```

Then `publish_page` with `{ "id": 12, "published": true }` makes it public at `/workshop`.

## Not built yet

- A web (HTTP) server. It needs token authentication, which does not exist yet, so the server is local only.
- Tools for anything other than blocks and pages: the agent cannot upload images, or create a block.
