# Media library

The images that pages can use. Any signed-in, verified and approved user uploads, describes and deletes them at
`/admin/media`. Each one is a row of the `media` table, model `App\Models\Media`, and a file in
`storage/app/public/media/`, which the web server serves at `/storage/media/<file>`. That address is what a block stores.

## Setup

```sh
php artisan storage:link
```

It links `public/storage` to `storage/app/public`. `composer setup` runs it. Without the link uploads work but images
are not shown, and the Media page and the picker say so.

- PHP must accept the files: raise `upload_max_filesize` (2 MB by default) and `post_max_size` (8 MB by default) to
  more than 10 MB. The Media page shows the limit in force.
- Include `storage/app/public/` in the backups, and share it between the servers of the site.
- The web server must send the right `Content-Type` for each extension, `image/avif` included. Send
  `X-Content-Type-Options: nosniff` too.

## What is accepted

JPEG, PNG, WebP, GIF and AVIF, 10 MB at most and 8192 pixels at most on each side. The type is read from the content.
SVG is refused, because it can carry script, and so is an image that contains HTML or PHP.

The server chooses the name of the file, 40 random characters, and its extension, from the type it detected. The name
sent by the browser is stored only to be shown.

A file is served exactly as it was uploaded:

- Anyone who has the address can see it, also when no page uses it.
- It keeps its metadata. A photo from a phone may say where it was taken: remove that before the upload.
- `width` and `height` are those of the stored pixels. A photo that its metadata rotates is shown with the two swapped.

## Alternative text

`alt` is the default alternative text of an image, 1000 characters at most. The picker of the page editor copies it to
the block when the block has none. Changing it later does not change the pages.

## Deleting

An image is not deleted while a stored page, drafts included, the header or footer of the site, or the tree or an example of a block uses its file. The answer
names each of them. Deleting is final.

## Agents

The `list_media` tool of the [MCP server](mcp.md) lists the images. An agent cannot upload one.

## Not built yet

- Resizing, thumbnails and removal of metadata: the library and the site load the original files, so upload images at
  the size they are shown.
- Files other than images, folders and search.
