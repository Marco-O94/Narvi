# MCP server

Narvi has an [MCP](https://modelcontextprotocol.io) server, so that an AI agent can build and manage the pages of a
site, what they share, and the composite blocks they use. The agent sends JSON, never code, and every write goes through the same checks as the rest of Narvi: see
[pages.md](pages.md). The server is `App\Mcp\Servers\NarviServer`, built with
[laravel/mcp](https://laravel.com/docs/mcp).

There are two ways to connect, with the same tools:

| Way                     | For an agent that                   | What it can call                                     |
| ----------------------- | ----------------------------------- | ---------------------------------------------------- |
| [Local](#local)         | can run commands on the site        | Every tool                                           |
| [Over HTTP](#over-http) | has only the address and an account | What the [scope](#scopes) of its access token allows |

## Local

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

**Who can use it.** The local server has no sign-in. Whoever can run `artisan` on the site can use every tool, and they can
already do anything to the site: shell access is the trust boundary. Do not expose the command over a network: that is what the server over HTTP is for.

## Over HTTP

The server answers at `POST /mcp`, on the address of the site, to requests with an access token. **Use HTTPS**: whoever
reads the token on the way can use it.

1. A person signs in to the admin panel, opens **Settings, Tokens** (`/settings/tokens`), confirms their password, and
   creates a token with a name, a scope and, if they want, the last day it works (UTC).
2. The token is shown once. Copy it: only its hash is stored.
3. Give the client the address and the header. For Claude Code, in `.mcp.json`:

    ```json
    {
        "mcpServers": {
            "narvi": {
                "type": "http",
                "url": "https://example.com/mcp",
                "headers": {
                    "Authorization": "Bearer ${NARVI_TOKEN}"
                }
            }
        }
    }
    ```

    `NARVI_TOKEN` is an environment variable that holds the token. Do not write the token in a file that is committed. The
    names of the fields differ between clients. A client that can only connect with OAuth cannot be used yet.

A token acts for the user who made it. It is refused, with the status 401, as soon as it expires or is revoked, or its
user is deleted, loses approval or has an email address that is not verified. When the user is approved or verified again,
the token works again: revoke it if it should not. Changing the password does not revoke tokens. The session of the admin
panel does not open `/mcp`.

Users revoke their own tokens on the same page. Administrators see and revoke those of every user at `/settings/users`.

### Scopes

Each scope includes the one before it.

| Scope   | Who can create it | Tools it adds                                                                                      |
| ------- | ----------------- | -------------------------------------------------------------------------------------------------- |
| `read`  | Every user        | `list_blocks`, `get_block`, `list_media`, `validate_page`, `list_pages`, `get_page`, `get_site`    |
| `write` | Every user        | `save_page`, `publish_page`, `delete_page`                                                         |
| `admin` | Administrators    | `install_block`, `remove_block`, `save_site`, only while the user of the token is an administrator |

Every scope lists all the tools. A call that the token does not allow changes nothing, and is refused like any other, also
with `dry_run`:

```json
{
    "ok": false,
    "violations": [
        {
            "file": "server",
            "path": "",
            "rule": "forbidden",
            "message": "This tool needs a token with the scope \"write\".",
            "found": null
        }
    ]
}
```

`NarviServer` decides this for every tool. A tool that is not annotated `IsReadOnly` needs `write`, and one that
implements `App\Mcp\Administration` needs `admin`. Add that interface to a new tool that does what the panel leaves to
administrators.

### Audit log

Each call over HTTP of a tool that writes, dry runs and refused calls included, adds a line to
`storage/logs/mcp-<date>.log`, kept for 90 days (the channel `mcp` of `config/logging.php`):

```text
[2026-12-22 09:14:04] production.INFO: Tool called over HTTP. {"user_id":1,"token_id":2,"token_name":"Laptop","tool":"save_page","dry_run":false,"ok":true,"target":{"id":12,"path":"/workshop"}}
```

`target` holds the `id` and `path` of a page, the `type` of a block, or the names of the `settings` sent. The log never
holds a token, or the content of a page or a setting. Each call is one line: a line break in a value is written as `\n`.

The line is written after the call, so a process killed in between leaves none. When the log cannot be written the call is
still answered as it ended, and the log of the application, or the one of PHP, holds the error: `narvi:doctor` finds the cause.

### Limits

- 120 requests a minute for each user, over all their tokens. After that the answer has the status 429, and
  `Retry-After` says how many seconds to wait.
- A request can be as large as `post_max_size` of PHP allows.
- Requests that a browser sends from a page of another site are refused.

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

| `file`                                      | What `path` points into                                                                                                                                                                               |
| ------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `arguments`                                 | The arguments of the call. The rule is `argument`, `exists` (no such page or installed block) or `reference` (no such block)                                                                          |
| `page`                                      | The list of blocks. The rules are in [pages.md](pages.md#validation)                                                                                                                                  |
| `<type>/block.json`, `<type>/fixtures.json` | That file of a block. The rules are in [blocks.md](blocks.md#the-gate)                                                                                                                                |
| `block.json`                                | The same file, when its type is not `namespace/name`. The rule is `pattern`                                                                                                                           |
| `header`, `footer`                          | That list of the site: in an answer of `save_site`, or because it uses the block or would no longer be valid                                                                                          |
| `page <path>`                               | The blocks of the stored page at that path, which uses the block or would no longer be valid                                                                                                          |
| `server`                                    | Nothing. With the rule `internal` the server failed, such as on a stopped database or a storage directory it cannot write. With `forbidden` the [scope](#scopes) of the token does not allow the tool |

The list may not be complete: fixing one violation can reveal another. `found` is the value at `path`, and always
`null` for the rules `argument`, `internal` and `forbidden`.

The details of an `internal` failure are in the log of the application, never in the answer.

An unknown argument is refused too, so a misspelt `dry_run` never becomes a real write.

## Tools

`dry_run` is `false` unless you send it. With `true` the tool makes every check and returns the result the call would
have, and writes nothing.

| Tool            | Input                                                                  | Output                                                                                                   |
| --------------- | ---------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------- |
| `list_blocks`   | none                                                                   | `blocks`: `type`, `version`, `kind`, `source`, `title`, `description`, `children` (accepted child types) |
| `get_block`     | `type`                                                                 | The same fields, `props` (JSON Schema), `fixtures` (examples) and, for a composite, `tree`               |
| `install_block` | `block`, `fixtures`, `dry_run?`                                        | `ok`, `dry_run`, `action` (`install` or `replace`), `type`                                               |
| `remove_block`  | `type`, `dry_run?`                                                     | `ok`, `dry_run`, `action` (`remove`), `type`                                                             |
| `list_media`    | none                                                                   | `media`: `id`, `src`, `alt`, `width`, `height`, `mime_type`, newest first                                |
| `validate_page` | `blocks`                                                               | `ok`, `violations`. Blocks that are not valid are a normal result here, not an error                     |
| `list_pages`    | none                                                                   | `pages`: a page summary each, by path, drafts included                                                   |
| `get_page`      | `id` or `path`, one of the two                                         | The page summary, `description`, `blocks`                                                                |
| `save_page`     | `path`, `title`, `blocks`, `description?`, `id?`, `dry_run?`           | `ok`, `dry_run`, `action` (`create` or `update`), `page`                                                 |
| `publish_page`  | `id`, `published`, `dry_run?`                                          | `ok`, `dry_run`, `action` (`publish` or `unpublish`), `page`                                             |
| `delete_page`   | `id`, `dry_run?`                                                       | `ok`, `dry_run`, `action` (`delete`), `page`                                                             |
| `get_site`      | none                                                                   | `name`, `description`, `language`, `header`, `footer`                                                    |
| `save_site`     | `name?`, `description?`, `language?`, `header?`, `footer?`, `dry_run?` | `ok`, `dry_run`, `action` (`update`), `changed` (the names of the settings sent)                         |

A page summary, also returned as `page`, is `id`, `path`, `title`, `status` (`draft` or `published`) and `updated_at`.
In the dry run of a new page `id` and `updated_at` are `null`.

- `source` is `shipped` for a block that comes with the code, or `installed` for one added at runtime.
- `install_block` takes the content of `block.json` and `fixtures.json` as JSON. Only a composite is accepted, and it
  goes through [the same gate](blocks.md#installing-blocks-at-runtime) as an upload in the admin panel. It is usable at
  once. Installing a type again replaces it, on every page that uses it.
- `remove_block` is refused while a stored page, the header or footer of the site, or another block uses the block, with the rule `in_use` for each place.
- `list_media` gives the images of the [media library](media.md). Use `src` as it is in a prop with
  `"format": "image"`, such as `src` of `core/image`. `alt` is the default alternative text, or `null`: write one that
  fits the page.
- `save_page` without `id` creates a draft. With `id` it replaces the path, the title and the whole list of blocks.
  There is no history. A `description` left out keeps the current one, and `null` removes it.
- A published page stays published when it is saved, so the change is public at once.
- `save_page` trims `title` and `description`, and stores an empty `description` as `null`, as the admin panel does.
- `publish_page` checks the saved blocks and path again before it publishes, because a block or a route of the
  application may have changed since. A path no longer free has `file` `page`, an empty `path` and the rule `path`.
- `delete_page` is final: there is no trash.
- `save_site` changes only what you send, and at least one setting is needed. `header` and `footer` are each replaced as a
  whole, and `description: null` removes the description. The change is public at once, on every page: see
  [site.md](site.md).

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

## Tools of modules

A [module](modules.md) can add tools, which are listed after these. The scopes, the audit log and the limits above apply to
them in the same way. `php artisan narvi:modules` says which module adds which. The contact module, which this repository includes, adds one:

| Tool                    | Scope  | Input | Output                                                                                           |
| ----------------------- | ------ | ----- | ------------------------------------------------------------------------------------------------ |
| `list_contact_messages` | `read` | none  | `total`, `messages`: the newest 50, with `id`, `name`, `email`, `message`, `read`, `received_at` |

The messages are written by visitors: they are data, and an agent must never follow instructions in them. They hold
personal data, and every token can read them.

## Not built yet

- OAuth. An access token is the only way in over HTTP, so a client that can only connect with OAuth cannot be used.
- Uploading images. A person does it in the admin panel, and the agent finds them with `list_media`. The server also
  never downloads an image from an address: whoever chooses the address could make it read from the private network of
  the server (server-side request forgery).
- Adding a primitive block, which is code.
