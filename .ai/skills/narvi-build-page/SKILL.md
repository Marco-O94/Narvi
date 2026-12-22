---
name: narvi-build-page
description: 'Build, change, publish or delete a page of a Narvi site, or its shared header, footer and settings, through the tools of its MCP server. Use when asked to create or edit a page, its content, or the header, footer, name or language of a Narvi site.'
license: MIT
metadata:
    author: narvi
---

# Build a Narvi page

A page is a list of blocks, written as JSON. You never write HTML, CSS or code. Use the tools of the `narvi` MCP
server. If you do not have them, connect it in one of two ways, as [docs/mcp.md](../../../docs/mcp.md) says:

- **Local**, when you can run commands on the site: the client starts `php artisan mcp:start narvi`. Every tool works.
- **Over HTTP**, when you only have the address: `https://<site>/mcp` with an access token, which the user creates in the
  admin panel, under Your account, Tokens. The scope `read` only reads and validates, `write` also saves, publishes, deletes and restores
  pages, and `admin` also changes the header, the footer, the settings, the blocks and the redirects. Never write the token in a file that
  is committed, in a page or in your answers.

**Do not write to the
database another way: that skips the checks.**

## Build a page

1. **See what exists.** Call `list_pages`, so that you do not build a page twice, `get_site` and `list_blocks`.
   `list_pages` and `list_media` give 50 entries at a time: while `next_page` is not null there is more. Use `search` to find one.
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
5. **Call `save_page`** with `path`, `title`, `description` and `blocks`. Write a `description` for every page: one or two
   sentences on what the visitor finds. Add a `share_image` from `list_media` when one shows this page better than that of the site. The page is saved as a draft. Keep the `id`
   and the `revision` in the result.
6. **Call `publish_page`** with that `id`, that `revision` and `published: true`, only if the user wants the page public.

Say what you built, its path, and whether it is a draft or public. Links and image addresses are not checked: name
the ones that point to something you have not seen.

## The header and the footer

They belong to the site, not to a page: set them **once** with `save_site`, and every page shows them. The rules are in
[docs/site.md](../../../docs/site.md).

1. Call `get_site`. If `header` and `footer` do what the user wants, leave them. On a new site also check `name`,
   `description` and `language`: ask the user when you do not know them.
2. Draft each as a list of blocks, as for a page: usually one `core/section` with a `core/nav`. Give each `core/nav` a
   different `label`, and use no level 1 heading. Link only to published pages.
3. Call `save_site` with only what changes, the `revision` from `get_site` and `dry_run: true`, and fix every violation. There is no draft: without
   `dry_run` visitors see the change at once, on every page. `header` and `footer` are each replaced as a whole.

When you publish a page that visitors should find, ask whether to add it to the navigation of the header.

## Finish a site

Before you say that a site is ready, go through the pages of `list_pages` and `get_site`:

1. Every published page has a `description` of its own, and the site has one for the rest.
2. The site has a `share_image`, a JPEG or a PNG of about 1200 x 630 pixels from `list_media`. If none fits, ask the user to upload one.
3. `noindex` is `true` only on pages that visitors should not find with a search, such as a thank-you page.
4. `discourage_search` is `false`, if the user wants the site to be found. Ask first: from then on search engines may list it.
5. `https://<site>/sitemap.xml` lists the pages it should, with the right domain. If the domain is wrong, tell the user to fix
   `APP_URL` in `.env`. If you cannot open addresses, ask the user to look.

## Change a page

1. Read it with `get_page`, and keep its `revision`.
2. Edit its `blocks`. Keep the `id` of every block you keep.
3. Send the **whole** list to `save_page` with the `id` and the `revision` of the page. What you leave out is deleted.

To change the `path` of a published page, also send `keep_redirect: true`, unless the user wants the old address to stop working. The answer gives the old path in
`redirect`.

If the page is published, visitors see the change at once. Check it first with `dry_run: true`.

### When it is refused with `conflict`

Someone changed the page, or the site, after you read it. Nothing was written.

1. Read it again with `get_page` or `get_site`.
2. Apply your change again to what you just read. If it touches what the other person changed, ask the user.
3. Send it with the new `revision`.

Never send your old content with a newer number: that deletes the work of someone else.

## Undo a change

1. Call `list_page_revisions` with the `id` of the page, or `list_site_revisions`. In each entry `summary`, `user` and `replaced_at` describe a change, and
   `revision` is the state before it.
2. Call `restore_page_revision` or `restore_site_revision` with that number as `restore`, the current one as `revision` and `dry_run: true`. For a page, check
   `path`, `title` and `status` in the result: a restore can also publish or unpublish it.
3. Later changes are undone too: tell the user which ones, then call it again without `dry_run`.

## Delete a page

`delete_page` moves the page to the trash, and its path is free for another. After 30 days it is gone for good. Call it with the `revision` of the page and `dry_run: true`, check that the result names the page the user means, then
call it again without `dry_run`. To only hide a page, call `publish_page` with `published: false`.

To bring one back, find it with `list_deleted_pages` and call `restore_deleted_page` with its `id`, its `revision` and `dry_run: true`, then without. A page whose `status` is
`published` is public again at once. If another page has its path, ask the user which of the two should have it. Call `purge_deleted_page` only when the user asks for that page to be gone for good.

## Redirect a path

To send the visitors of an address that no longer exists to a page, call `add_redirect` with `path` and `target`, the path of a page of the site. It needs the scope `admin`. `list_redirects` shows them and `delete_redirect`
removes one. For a page that you move, use `keep_redirect` instead.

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
  A `conflict` has the file `page` or `site` and an empty `path`.
- `path` is where the problem is. Count from 0: `/1/children/1/props` is the props of the second child of the second
  block.
- `found` is the value there, and always `null` for the rule `argument`. Here the prop `link` does not exist: it is called `href`.

| Rule                  | What to do                                                                                                                                               |
| --------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `reference`           | The block is not installed. Pick one from `list_blocks`                                                                                                  |
| `version`             | Use the version from `list_blocks`                                                                                                                       |
| `children`            | The parent does not accept that block. Move it: `core/section` accepts any block                                                                         |
| `unique`              | Two blocks have the same `id`. Change the second one                                                                                                     |
| `size`                | Over 5000 blocks or 1 MB of props once expanded, or over 64 levels. Use fewer or flatter blocks, or shorter text                                         |
| `maxItems`, on a list | Over 200 blocks in one list. Group them in sections                                                                                                      |
| `storage`             | Remove NUL characters and numbers too large to represent                                                                                                 |
| `exists`              | No page has that `id` or `path`: call `list_pages`, or `list_deleted_pages` for one in the trash. For `/restore`, call the tool that lists the revisions |
| `conflict`            | Changed by someone since you read it. [Read again, apply your change again, retry](#when-it-is-refused-with-conflict)                                    |
| `argument`            | Follow the message. For a path already used, ask the user: do not overwrite another page                                                                 |
| `path`                | The application now uses the path of the page. Ask the user for another, then save                                                                       |
| `forbidden`           | The access token does not allow the tool. Do not try again: tell the user which scope the message names                                                  |
| `internal`            | Not your data. Tell the user to check the log of the application, the database and that `storage/`, with the audit log, can be written                   |
| any other, on `props` | Compare the value with the schema from `get_block`                                                                                                       |
| any other, on a block | `required`, `additionalProperties`, `type` or `pattern`: a block has exactly the five fields above, and its `id` is 1 to 64 letters, digits, `-` or `_`  |

Fix all of them, then validate again: fixing one can reveal another. If no installed block can show what the user
wants, say so. A group of
existing blocks that repeats can become one block: see the `narvi-create-block` skill. Do not force it into a block made for something else.
