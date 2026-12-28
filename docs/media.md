# Media library

The images that pages can use. Any signed-in, verified and approved user uploads, describes and deletes them at
`/admin/media`. Each one is a row of the `media` table, model `App\Models\Media`, and a file in
`storage/app/public/media/`, which the web server serves at `/storage/media/<file>`. That address is what a block stores.

## Setup

[`php artisan narvi:install`](install.md) links `public/storage` to `storage/app/public`. Without the link uploads work but images
are not shown, and the Media page and the picker say so.

- PHP must accept the files: raise `upload_max_filesize` (2 MB by default) and `post_max_size` (8 MB by default) to
  more than 10 MB. The Media page shows the limit in force, and [`narvi:doctor`](install.md#narvidoctor) warns about that of the command line, which can have a `php.ini` of its own.
- The web server must accept them too: nginx refuses more than 1 MB until `client_max_body_size` says otherwise, and the Media page cannot know it.
- Include `storage/app/public/` in the backups, and share it between the servers of the site.
- The web server must send the right `Content-Type` for each extension, `image/avif` included. Send
  `X-Content-Type-Options: nosniff` too.

## What is accepted

JPEG, PNG, WebP, GIF and AVIF, 10 MB at most and 8192 pixels at most on each side. The type is read from the content.
SVG is refused, because it can carry script, and so is an image that contains HTML or PHP.

The server chooses the name of the file, 40 random characters, and its extension, from the type it detected. The name
sent by the browser is stored only to be shown.

The file is kept exactly as it was uploaded, and served so at its address:

- Anyone who has the address can see it, also when no page uses it.
- It keeps its metadata. A photo from a phone may say where it was taken: remove that before the upload.
- `width` and `height` are those of the image as it is shown. For a photo that its metadata turns and that has no
  [smaller copies](#smaller-copies), because they could not be made, they are those of the stored pixels.

## Smaller copies

A page does not make visitors download the original. Each upload also gets copies in WebP, 480, 960, 1600 and 2560 pixels wide,
next to it as `<file>-<width>.webp`, and the browser takes the one that fits. The Media page and the picker show the smallest. `App\MediaVariants` makes them, with the GD
extension of PHP, or with Imagick for the types that GD cannot read.

- A copy is never wider than the image. One between 480 and 2560 pixels wide also gets a copy at its own width, and one of
  480 pixels or less gets none.
- At its own width a WebP or an AVIF is shown as it was uploaded, and not compressed a second time, so with the metadata that it had, unless its file is more than twice as heavy as a copy of high quality. That copy takes the place of a heavier one, and of a JPEG or a PNG, except a PNG that is no heavier than it. An image drawn as wide as the window stays sharp on a screen of double density up to 1280 pixels, so upload the photos of a
  full-width design at least 2560 pixels wide.
- They have no metadata, so no place and no camera. The orientation of a JPEG or a PNG is applied first. The colour
  profile goes too: a photo with colours outside sRGB, as recent phones take, looks slightly duller than the original.
- Animations are served as uploaded, and so are AVIF files that say how to turn them and the types that the server cannot
  read. Then `variants` of the row is `[]`, or null for what may work another time. Otherwise it lists the `width`, `path`
  and `bytes` of each copy.
- When the copies cannot be made the upload still succeeds, the reason goes to the log, and the site shows the original.
- The image at the top of a page, the first one inside its first block, is loaded at once and before the others, and the head of the page asks for it, so that it does not wait for JavaScript. It does not count in a closed tab or window, or
  after about ten lines of text, nor is it an image with the [role](blocks.md#the-role-of-a-prop) `none` in the `data` of a block, such as the small picture of an author: the server does not know the height of what comes before, so an image under a tall map or video may still count. Every other image is loaded
  when it is about to be seen. The browser chooses the copy of that first image by the width of the window and not by its place on the page:
  one that is small there may be a larger file than it needs, and one that is cropped a lot at the sides may look less sharp.
- Pages and blocks hold only the address of the original. See [Showing an image](blocks.md#showing-an-image).

The size in the header is checked before anything is decoded: over 8192 pixels on a side the image is refused. They are made
once the upload is answered, also that of an agent, by the same PHP process, so no queue worker is needed: about 0.4 seconds for a photo of 12 megapixels and 1 for the largest image on a
recent laptop, up to 5 with Imagick. Until then a page shows the original. With PHP-FPM, FrankenPHP and LiteSpeed the browser does not wait for them. With another way to run PHP it may,
and nothing else changes. A process killed in the middle leaves the image without copies: `narvi:media:variants` makes them.
For a large image GD may raise `memory_limit` for that process, up to about 430 MB. If the server does not allow it, the
image gets no copies.

```sh
php artisan narvi:media:variants         # the images that have no copies, or that miss one
php artisan narvi:media:variants --json  # the same, for an agent
```

Run it as the user of the web server: after an update from a version without them, or without the one for shared links, after enabling GD or Imagick, and after restoring a
backup without them. It also makes the missing copies of the [icon of the site](site.md#site-icon), which it does not count. It can run again at any time, changes only what is missing, and never deletes a copy that was there. The JSON is
`{ "ok", "generated", "unchanged", "failed" }`, with the `src` and the `error` of each failure. It exits with 1 when there is
one, and those images are shown as uploaded, or with the copies they still have.

### Image for shared links

Each upload also gets one JPEG, `<file>-share.jpg`, 1200 pixels wide at most, not cropped, without metadata but [how it was made](#how-an-image-was-made), and on white where the image is transparent. Social networks and chats get this one when the image is a
[share image](site.md#search-engines-and-shared-links), because the original may be too heavy or of a type that they do not show. It is made with the smaller copies, by the same code and under the same rules, so an animation has none and is
shared as uploaded. The column `share` holds its `path`, `width`, `height` and `bytes`: `[]` means that there will be none, null that nobody has tried.

## Finding an image

The Media page and the picker of the builder show 50 images at a time, newest first, and search the name of the file
and the alternative text. Describe an image to find it later. The Media page also shows only the images without an alternative
text, or only those made with AI, all of it or a part, with how many there are. Both mark these images, and the picker also uploads one and chooses it.

The Media page also sorts them, by age, name or size, and shows only those that are **not used anywhere**, which it counts only there, because it reads every page to know it.

## Where an image is used

The details of an image say it under **Used in**, with a link to what a person can open: each page, also a draft or one in the [trash](pages.md#the-trash), a [proposed version](pages.md#a-proposed-version), the header and the footer of each
language, the [templates of pages](site.md#templates-of-pages), the share image and the icon of the site, the tree or an example of a block, and what a module [says](modules.md#imagesmodule-uses), such as a product. `App\MediaUses` looks for the name of the file, so an absolute address and a smaller copy count too.

- A module that is off says nothing. The details and the view "Not used anywhere" name the modules that are off: look before you delete an image that one of them may need.
- An old state in the history of a page does not count. When it is restored, an image that was deleted is missing, and the checks of the page say so.

## Alternative text

`alt` is the default alternative text of an image, 1000 characters at most. The picker of the builder copies it to
the block when the block has none. Changing it later does not change the pages. An agent can write it where there is none: see [Agents](#agents).

## Credit

Who made an image, when, and how others may use it. All of it is optional and written on the Media page:

| Field         | Meaning                                                                    |
| ------------- | -------------------------------------------------------------------------- |
| `creator`     | The person who made it, such as the photographer                           |
| `credit`      | Another name to show, such as an agency                                    |
| `taken_on`    | The day it was made. Shown only next to a name                             |
| `license_url` | The page that says how others may use the image. It starts with `https://` |

`core/image` and `core/gallery` show it under the image when `showCredit` is on: "Anna Rossi / Studio Oak, 1 June 2025", with the day in the language of the site (as `2025-06-01` in the few that PHP Carbon does not have) and a link to the license. The same line is an `ImageObject` in the markup, as
[Google reads it](https://developers.google.com/search/docs/appearance/structured-data/image-license-metadata), with the address of the original. A page does not store the credit, so a change in the library changes every page. Visitors get the credit, also in the source of the page, only when a block with `showCredit` on uses the image. An image without
`creator` and `credit` prints nothing, and neither does one of another site.

## How an image was made

`digital_source_type` says it with a word of the [IPTC](https://cv.iptc.org/newscodes/digitalsourcetype/): `trainedAlgorithmicMedia` for an image made with AI, `compositeWithTrainedAlgorithmicMedia` for one made in part with it, `digitalCapture` for a photo, `digitalCreation` for a drawing.
An upload takes it from the file, where most AI tools write it (in XMP or in a C2PA manifest). A file that says nothing, or two different things, leaves it empty: **Narvi never guesses**, and a person chooses it on the Media page under **How it was made**. C2PA signatures are not checked.

The [image for shared links](#image-for-shared-links) carries the word in its XMP, because the sales channels get that copy and [Google asks for it](https://support.google.com/merchants/answer/14743464). A change writes it there at once. The smaller copies and the original do not get it: the original stays as it was uploaded.

## Deleting

An image is not deleted while [something uses it](#where-an-image-is-used). The answer names each use, with a link. On the Media page several are deleted at once: those that nothing uses go, and the others are named. Deleting is final, and
removes the smaller copies, the one for shared links and those of the [icon](site.md#site-icon) too.

### Files without an image

A database that was emptied, or restored from an older backup, leaves files in `storage/app/public/media/` that no row has. Nobody sees them in the panel, and they stay public at their address. `narvi:doctor` says how many there are.

```sh
php artisan narvi:media:orphans           # lists them, and deletes nothing
php artisan narvi:media:orphans --delete  # deletes for good those that nothing uses
```

A file that a page or anything else still shows is listed with what uses it, and always kept. The command asks every module, also one that is off. A file with the name of an image of the library, or of a copy of one, is never in the list. Neither is one of the last hour, because an upload may be going on.
With `--json` it prints `{ "ok", "files" }`, with the `path`, the `bytes`, `used_by` and `deleted` of each. It exits with 1 when a file could not be deleted. After you restored a database, look at the list first: a newer backup may still have the images.

## Agents

The `list_media` tool of the [MCP server](mcp.md) lists the images, in [pages](mcp.md#paging), searches them, and has the views and the orders of the Media page. `describe_media` writes the [alternative text](#alternative-text) of one, and nothing else. It replaces a text that is there only when the agent asks for that with `replace`:
it needs a token with the scope `write`, and the audit log says who called it. An agent cannot credit or delete an image.

`upload_media`, with the same scope, adds an image that the agent sends as base64, or whose public `https` address it gives. It goes through `App\MediaUpload` and the rules of `MediaUploadRequest`, as an upload in the panel does, so [what is accepted](#what-is-accepted) and the [copies](#smaller-copies) are the same. The library does not store the address, which can say who made the image: a person writes the [credit](#credit).

## Not built yet

- Smaller copies and credits in the previews of the builder, which load the original files.
- Removing the metadata of the original, or reading the credit from it.
- Credits in other blocks than `core/image` and `core/gallery`, such as `core/hero-with-image`.
- Cropping the image for shared links: that needs a person or a focal point.
- Files other than images, and folders.
- Showing visitors that an image was made with AI.
