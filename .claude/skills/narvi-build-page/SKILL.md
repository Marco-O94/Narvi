---
name: narvi-build-page
description: Build, change, publish or delete a page of a Narvi site, or its shared header, footer and settings, through the tools of its MCP server. Use when asked to create or edit a page, its content, or the header, footer, name or language of a Narvi site.
---

# Build a Narvi page

A page is a list of blocks, written as JSON. You never write HTML, CSS or code. Use the tools of the `narvi` MCP
server. If you do not have them, connect it in one of two ways, as [docs/mcp.md](../../../docs/mcp.md) says:

- **Local**, when you can run commands on the site: the client starts `php artisan mcp:start narvi`. Every tool works.
- **Over HTTP**, when you only have the address: `https://<site>/mcp` with an access token, which the user creates in the
  admin panel, under Settings, Tokens. The scope `read` only reads and validates, `write` also saves, publishes and deletes
  pages, and `admin` also changes the header, the footer, the settings and the blocks. Never write the token in a file that
  is committed, in a page or in your answers.

**Do not write to the
database another way: that skips the checks.**

## Build a page

1. **See what exists.** Call `list_pages`, so that you do not build a page twice, `get_site` and `list_blocks`.
   Drafts that tell you what to write come from `narvi:starter`: change them instead of adding pages.
2. **Read the blocks you need** with `get_block`. `props` is the JSON Schema: follow the descriptions in it, they say
   when to use each value. `fixtures` are valid examples. Do not guess a prop.
3. **Draft the blocks**, from top to bottom. Each one has these five fields, also when empty:

    ```json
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
            }
        ]
    }
    ```

    - `id` is unique in the whole page, at any depth: letters, digits, `-` and `_`.
    - Limits: 200 blocks in one list, 64 levels, and 5000 blocks and 1 MB of props in the page once its composites are expanded.
    - `version` is the one `list_blocks` gives.
    - Use a child only where the parent accepts its type: see `children` in `list_blocks`.
    - The `title` of a page is not printed on it. Add one `core/heading` with level 1, unless a
      hero opens the page: it has one.
    - For an image call `list_media` and use the `src` of one that fits, also in any other prop with
      `"format": "image"`. Write an `alt` for the page: the one in the library is only a default. You cannot upload an
      image: if none fits, ask the user to add it in the admin panel, under Media.
    - Do not repeat the header or the footer of the site: every page already shows them. See
      [below](#the-header-and-the-footer).
    - Start from the ready-made sections: `core/hero` or `core/hero-with-image`, `core/feature-grid` and `core/call-to-action`. They
      are sections already, so put them at the top level of the page. Use single blocks for the rest.
    - For blocks side by side use a `core/columns` inside a `core/section`, with a `core/card` for each group.
    - Write real content. If you miss a fact, such as a price or an address, ask: do not invent it.

4. **Call `validate_page`** and fix every violation, until `ok` is `true`.
5. **Call `save_page`** with `path`, `title`, `description` and `blocks`. The page is saved as a draft. Keep the `id`
   in the result.
6. **Call `publish_page`** with that `id` and `published: true`, only if the user wants the page public.

Say what you built, its path, and whether it is a draft or public. Links and image addresses are not checked: name
the ones that point to something you have not seen.

## The header and the footer

They belong to the site, not to a page: set them **once** with `save_site`, and every page shows them. The rules are in
[docs/site.md](../../../docs/site.md).

1. Call `get_site`. If `header` and `footer` do what the user wants, leave them. On a new site also check `name`,
   `description` and `language`: ask the user when you do not know them.
2. Draft each as a list of blocks, as for a page: usually one `core/section` with a `core/nav`. Give each `core/nav` a
   different `label`, and use no level 1 heading. Link only to published pages.
3. Call `save_site` with only what changes and `dry_run: true`, and fix every violation. There is no draft: without
   `dry_run` visitors see the change at once, on every page. `header` and `footer` are each replaced as a whole.

When you publish a page that visitors should find, ask whether to add it to the navigation of the header.

## Change a page

1. Read it with `get_page`.
2. Edit its `blocks`. Keep the `id` of every block you keep.
3. Send the **whole** list to `save_page` with the `id` of the page. What you leave out is deleted, and there is no
   history.

If the page is published, visitors see the change at once. Check it first with `dry_run: true`.

## Delete a page

Deleting is final. Call `delete_page` with `dry_run: true`, check that the result names the page the user means, then
call it again without `dry_run`. To only hide a page, call `publish_page` with `published: false`.

## Read violations

A refused call changes nothing and returns `"ok": false` with a list:

```json
{
    "file": "page",
    "path": "/1/children/1/props",
    "rule": "required",
    "message": "The required properties (href) are missing",
    "found": { "label": "Book a visit", "link": "/contact" }
}
```

- `file` is `page` for the blocks of a page, `header` or `footer` for those of the site, `arguments` for the other arguments of the call, such as `/title`, or `server`
  when the server itself failed or the access token does not allow the tool.
- `path` is where the problem is. Count from 0: `/1/children/1/props` is the props of the second child of the second
  block.
- `found` is the value there, and always `null` for the rule `argument`. Here the prop `link` does not exist: it is called `href`.

| Rule                  | What to do                                                                                                                                              |
| --------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `reference`           | The block is not installed. Pick one from `list_blocks`                                                                                                 |
| `version`             | Use the version from `list_blocks`                                                                                                                      |
| `children`            | The parent does not accept that block. Move it: `core/section` accepts any block                                                                        |
| `unique`              | Two blocks have the same `id`. Change the second one                                                                                                    |
| `size`                | Over 5000 blocks or 1 MB of props once expanded, or over 64 levels. Use fewer or flatter blocks, or shorter text                                        |
| `maxItems`, on a list | Over 200 blocks in one list. Group them in sections                                                                                                     |
| `storage`             | Remove NUL characters and numbers too large to represent                                                                                                |
| `exists`              | No page has that `id` or `path`. Call `list_pages`                                                                                                      |
| `argument`            | Follow the message. For a path already used, ask the user: do not overwrite another page                                                                |
| `path`                | The application now uses the path of the page. Ask the user for another, then save                                                                      |
| `forbidden`           | The access token does not allow the tool. Do not try again: tell the user which scope the message names                                                 |
| `internal`            | Not your data. Tell the user to check the log of the application, the database and that `storage/` can be written                                       |
| any other, on `props` | Compare the value with the schema from `get_block`                                                                                                      |
| any other, on a block | `required`, `additionalProperties`, `type` or `pattern`: a block has exactly the five fields above, and its `id` is 1 to 64 letters, digits, `-` or `_` |

Fix all of them, then validate again: fixing one can reveal another. If no installed block can show what the user
wants, say so. A group of
existing blocks that repeats can become one block: see the `narvi-create-block` skill. Do not force it into a block made for something else.
