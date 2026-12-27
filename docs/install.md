# Installing Narvi

One copy of Narvi on one server is a whole site: the public pages, the admin panel and the API of the panel.
There is no front end to deploy on its own. For a machine to develop on, start from the [README](../README.md#quick-start).

## Requirements

- PHP 8.5 or later, for the web server and for the command line, with the `ext-*` extensions listed in
  [composer.json](../composer.json). `zip` is there for block packages and updates, and `sodium` checks the signature of an update.
- One of the PHP extensions `gd` and `imagick`, with support for JPEG, PNG and WebP, for the
  [smaller copies](media.md#smaller-copies) of the images. Composer does not ask for it, because a site works without: visitors
  then download the originals, and `narvi:install` and `narvi:doctor` report the check `images` as failed.
- PostgreSQL 16 or later. No other database works. Its program `pg_dump`, at least as new as the server, copies the database before an update that changes it.
- Only for a site [deployed with git](#with-git): Composer.
- Also only with git: Node.js 22.22.2 or later (of version 24, 24.15 or later), on the machine that builds the assets, runs `narvi:verify` or the tests, and on the server only for
  [server-side rendering](#server-side-rendering).
- A web server whose root is `public/`. Never serve the directory above it: it holds `.env`.
- HTTPS, if agents connect with [access tokens](mcp.md#over-http): a token sent over plain HTTP can be read and used by
  others. It is also what keeps passwords and sessions safe on a public site.

No queue worker is needed. Run `php artisan schedule:run` every minute from cron, as the user that runs PHP for the web server:

```text
* * * * * cd /path/to/narvi && /usr/bin/php artisan schedule:run > /dev/null 2>&1
```

Write the path that `command -v php` prints: cron looks for programs in few directories, and with this line nobody sees that it did not find PHP. Run the line once by hand,
from `cd` to `schedule:run`, to see what it says.

The [shop](modules.md#before-you-sell) sends its mails with it, and closes when it did not run for an hour. A shop also needs a mail server, HTTPS, the right `APP_URL`, and the address of its messages, `/shop/payments/<provider>/messages`, in the webhook of each payment provider.

Once a day it removes for good the pages that have been in the [trash](pages.md#the-trash) for 30 days, and from the lists the access tokens that
expired. It also looks for [updates](updates.md) and installs them. Without it the site works, but the trash is never emptied and the button for updates is off. Expired tokens are refused in any case.

## Install

Run the commands as the user that runs PHP for the web server. Files made by another user, such as root, cannot be written
later by the site.

1. Create an empty PostgreSQL database.
2. Download the archive `narvi-<version>.zip` of the newest [release](https://github.com/Marco-O94/Narvi/releases/latest), and unpack it. It holds the packages and the assets, so the server needs no Composer and no Node:

    ```sh
    curl -fLO https://github.com/Marco-O94/Narvi/releases/download/v0.1.0/narvi-0.1.0.zip
    sha256sum narvi-0.1.0.zip   # must be the SHA-256 at the end of the notes of the release
    unzip -q narvi-0.1.0.zip
    cd narvi
    cp .env.example .env
    ```

    A site with a [module](modules.md) or a primitive block of its own in `blocks/`, or with [server-side rendering](#server-side-rendering), is installed [with git](#with-git) instead.

3. Edit `.env`: see [Environment](#environment). `narvi:install` fills in `APP_KEY`.
4. Install:

    ```sh
    php artisan narvi:install
    ```

5. Point the web server at `public/`, with every path that is not a file sent to `public/index.php`. For nginx and PHP-FPM,
   use the [example of Laravel](https://laravel.com/docs/deployment#nginx) with the changes below. `public/.htaccess` does it for
   Apache, which needs `mod_rewrite`, and `mod_headers` for the headers that keep other sites from framing the panel.
6. Add the line of [cron](#requirements).
7. Open `/admin` and sign in. The dashboard lists what is left to set up.

In the nginx example:

- Delete the line `location = /robots.txt { ... }`. Narvi writes that file itself, and with the line it answers 404, so search engines ignore it.
- Add `client_max_body_size 12m;` to the `server` block. Without it nginx refuses an [image](media.md#setup) over 1 MB. A proxy in front needs it too.
- Only when an old site had addresses that end in `.php`, and you [redirect](pages.md#from-an-old-site) them: a block such as `location ~ \.php$` sends them to PHP-FPM, which answers "File not found" before Narvi sees them. Add
  `try_files $uri /index.php?$query_string;` inside it. The example of Laravel names only `index.php` there, and needs nothing.

### With git

Choose it when the site has code of its own, or when you deploy with git anyway. The panel then says when a release is out, and you [update with git](updates.md#a-site-deployed-with-git). In place of step 2:

```sh
git clone --branch v0.1.0 https://github.com/Marco-O94/Narvi.git narvi
cd narvi
composer install --no-dev
cp .env.example .env
```

Then provide the [assets](#assets) before step 4.

### From git to an archive

A site without code of its own can move to the archive of the same version, and then update from the panel. [Back up](#backup-and-restore), run `php artisan down` in the old folder, unpack the archive in a new one, and there:

```sh
cp /path/to/old/.env .env
cp -Rp /path/to/old/storage/app storage/
php artisan narvi:install --no-interaction
```

The database stays the same. When the site keeps composites in `blocks/site/`, copy them to `releases/<version>/blocks/site/`. Point the web server at the new `public/` and cron at the new folder, and keep the old one until you have seen the site work.

### `narvi:install`

It checks the server, generates `APP_KEY` when there is none, runs the migrations, links `public/storage` to the uploaded
files and creates the first administrator, already verified and approved. Run it again at any time: it repairs what is
missing and leaves the rest. When there is an administrator it creates no account, whatever the options say.

| Option                 | What it does                                                                                                                                                |
| ---------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `--email=`, `--name=`  | The first administrator. In a terminal, the command asks for those you leave out                                                                            |
| `--password-stdin`     | Reads the password of the administrator from the standard input. Prefer it to `--password`                                                                  |
| `--password=`          | The same password, visible to others: see below                                                                                                             |
| `--site-name=`         | Sets the [name of the site](site.md)                                                                                                                        |
| `--close-registration` | Stops new people from creating an account. An administrator changes it back at `/settings/users`                                                            |
| `--starter`            | Creates the [starter site](#narvistarter), when the site has no pages. In a terminal, the command offers it                                                 |
| `--updates=`           | Which [releases the site installs by itself](updates.md#automatic-updates): `off`, `fixes` or `all`. In a terminal, the command asks a site from an archive |
| `--json`               | Prints the report as JSON and never asks                                                                                                                    |
| `--no-interaction`     | Never asks                                                                                                                                                  |

An agent runs:

```sh
php artisan narvi:install --json --email=ada@example.com --name=Ada --password-stdin --site-name='My site' --close-registration --starter < /path/to/password
```

The file holds only the password, and the end of its last line does not count. From a variable of a deploy script:
`printf '%s' "$ADMIN_PASSWORD" | php artisan narvi:install --json --password-stdin ...`.

The command never prints the password. Given with `--password=` it stays in the history of the shell, and other users of the server can see it
in the list of processes while the command runs: use that only for a site that nobody else reaches. A person in a
terminal leaves both out and types it when asked. No other command takes a secret.

In production a password needs 12 characters, with uppercase and lowercase letters, a number and a symbol, and must not be
in a known leak.

### `narvi:starter`

`php artisan narvi:starter` gives a new site something to edit: a header and a footer with links, and three draft pages, `/`,
`/about` and `/contact`. The text is in English and says what to write in its place. The contact page has a form when the
[contact module](modules.md#the-contact-module) is on. A module that is on can [add a draft of its own](modules.md#starterpagemodule-path-title-file), such as `/articles` of the [articles module](modules.md#the-articles-module).
On a site with more than one [language](site.md#languages) the header ends with the [change of language](blocks.md#the-change-of-language).
Everything is saved with the tools that an agent uses, so it passes
the same checks.

| Option          | What it does                                                                                                                                                                                                                                                                                                           |
| --------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `--dry-run`     | Checks everything and writes nothing                                                                                                                                                                                                                                                                                   |
| `--force`       | Runs also when the site has pages. It adds what is missing and never replaces a page, a header or a footer                                                                                                                                                                                                             |
| `--language=en` | Creates the header, the footer and the pages of one of the other [languages](site.md#languages) of the site, at `/en`, `/en/about` and `/en/contact`, each tied to the page at the same path without `/en` when there is one. The text is in English for any language. Only pages in that language count for `--force` |
| `--json`        | Prints `{ "ok", "dry_run", "created", "kept", "violations" }`, or `{ "ok": false, "error" }`                                                                                                                                                                                                                           |

Without `--force` it is refused, with exit code 1, when any page exists. Either all of it is created or nothing.

The pages are drafts, but a header and a footer are public at once on every published page. With `--force` on a site that
visitors already use, publish the new pages soon: until then those links answer 404.

### `narvi:doctor`

`php artisan narvi:doctor` makes the same checks and changes nothing. Use it to find out what is wrong with a site. It sees
what the user who runs it sees, so run it as the user of the web server.

Both commands exit with 1 when a check failed, and with 0 otherwise, also with a warning. With `--json` they print:

```json
{
    "ok": false,
    "checks": [
        {
            "name": "migrations",
            "status": "failed",
            "message": "Migrations to run: 2.",
            "fix": "Run \"php artisan migrate --force\"."
        }
    ]
}
```

`status` is `ok`, `warning`, `failed` or `skipped`. A `warning` is about a site that works and could do better, and it does not stop an update: today `rendering`, `fonts`, `uploads` and `media_files` give one. `fix` is null unless the check failed or warns. Read the exit code or `ok` first, then
the `fix` of each failure.

## Assets

`public/build` holds the JavaScript, the styles and the fonts. An archive has it. It is not in the repository, and no page works without it.
With git there are two ways to get it.

**Build on the server**, with Node:

```sh
npm ci
npm run build
```

**Build elsewhere**, and keep Node off the server. On a machine with PHP, Composer and Node:

```sh
composer install
npm ci
npm run build
```

Then deploy that checkout, or copy its `public/build` to the server. Build from the same version of the code that the server
runs. The build runs `php artisan`, to generate the TypeScript routes, and downloads one of the fonts: the others are packages of npm. It needs no database.

The [fonts of the theme](site.md#fonts) are in the build too. Until a new build is in place, a site whose theme uses a font that the build does not have shows one of the system.

Do not copy `public/hot`, `public/storage` or `.env` from another machine.

## Environment

The variables of `.env` that matter. Leave the others as they are in `.env.example`.

| Variable                                                          | Set it to                                                                                                                                                                                                  |
| ----------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `APP_ENV`                                                         | `production` on a public site. It turns on the strong password rules                                                                                                                                       |
| `APP_DEBUG`                                                       | `false` on a public site. With `true` an error shows the code and the configuration to visitors                                                                                                            |
| `APP_URL`                                                         | The address of the site, such as `https://example.com`. Links in emails, passkeys, and the addresses given to search engines and social networks depend on it                                              |
| `APP_KEY`                                                         | Written by `narvi:install`. Back it up: without it the client secrets of the sign-in providers, the secrets of the [integrations](modules.md#integrationmodule-name-adapter) and two-factor codes are lost |
| `DB_CONNECTION`                                                   | `pgsql`                                                                                                                                                                                                    |
| `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | The PostgreSQL database                                                                                                                                                                                    |
| `SESSION_SECURE_COOKIE`                                           | `true` when the site uses HTTPS                                                                                                                                                                            |
| `MAIL_MAILER` and the other `MAIL_*`                              | A mail server. The default writes emails to the log, so nobody can verify an address or reset a password, and the [shop](modules.md#before-you-sell) does not sell                                         |
| `TRUSTED_PROXIES`                                                 | The proxies in front of the site: see [Behind a proxy](#behind-a-proxy). Empty by default: nobody is trusted                                                                                               |
| `INERTIA_SSR_ENABLED`                                             | `true` for [server-side rendering](#server-side-rendering). Off by default                                                                                                                                 |
| `NARVI_UPDATES`, `NARVI_PG_DUMP`                                  | Optional: see [the settings of updates](updates.md#settings)                                                                                                                                               |

If you run `php artisan optimize` or `config:cache`, run it again after every change to `.env`. See [Caches](#caches).

PHP and the web server must also accept large enough uploads: see [Media library](media.md#setup).

### Behind a proxy

When a proxy, a load balancer or a CDN receives HTTPS and passes plain HTTP to PHP, only its `X-Forwarded-*` headers say that the visitor uses HTTPS,
which host they asked for and from which address. Narvi believes them only from the addresses in `TRUSTED_PROXIES`:

```ini
TRUSTED_PROXIES=10.0.0.5,10.1.0.0/16
```

- List addresses and ranges, separated by commas. `*` trusts whoever connects: use it only when nothing but the proxy can reach PHP.
- **The proxy must set `X-Forwarded-For`, `X-Forwarded-Proto` and `X-Forwarded-Host` itself**, and remove `X-Forwarded-Prefix` and `X-Forwarded-Port` if it does not set
  them. Many proxies pass on what the visitor sent, and Narvi would believe it. In nginx:

    ```nginx
    proxy_set_header Host $host;
    proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
    proxy_set_header X-Forwarded-Proto $scheme;
    proxy_set_header X-Forwarded-Host $host;
    proxy_set_header X-Forwarded-Port "";
    proxy_set_header X-Forwarded-Prefix "";
    ```

- Without it links and assets start with `http://`, cookies are not marked secure unless `SESSION_SECURE_COOKIE` is `true`, the history of the panel is not
  [encrypted](#error-pages), and all visitors share the address of the proxy, so one of them can use up the limits on signing in and on the contact form for everybody.
- From any other address the headers are ignored, so a visitor cannot escape those limits.

The addresses given to search engines and social networks, and the links in the emails that reset a password and verify an address, come from `APP_URL` and never from the request. The limit of `/mcp`
counts calls by user. On Laravel Cloud, Forge domains and Vapor the framework trusts their proxy when the variable is empty.

## Update

See [updates.md](updates.md): the button, the terminal and automatic updates of a site from an archive, and the commands for a [site deployed with git](updates.md#a-site-deployed-with-git).

## Backup and restore

Three things hold a site: the database, `.env` with its `APP_KEY`, and `storage/app/`, with the uploaded images and the blocks installed at runtime. The rest comes from the
release. `storage/updates/` need not be in it. Keep the backup away from the server and from the public: it holds every secret of the site. To make one, as the user of the web server:

```sh
umask 077
pg_dump --format=custom --no-owner --file=/backup/narvi.dump "postgresql://USER@HOST:PORT/DATABASE"
tar -czf /backup/narvi-files.tar.gz .env storage/app
cp current /backup/narvi-version             # with git: git rev-parse HEAD > /backup/narvi-version
```

`pg_dump` asks for the password, or reads it from `~/.pgpass`. It must be at least as new as the server. A page saved or an image uploaded between the first two commands is in only one of them:
run `php artisan down` before and `php artisan up` after when that matters.

To restore, on a server that meets the [requirements](#requirements), with an empty database, unpack the archive of the version in `narvi-version`, and in its folder `narvi`:

```sh
tar -xzf /backup/narvi-files.tar.gz        # .env and storage/app
pg_restore --no-owner --exit-on-error --dbname="postgresql://USER@HOST:PORT/DATABASE" /backup/narvi.dump
php artisan narvi:install --no-interaction # makes the link to the images and checks the site
```

With git, in an empty directory:

```sh
git clone https://github.com/Marco-O94/Narvi.git narvi
cd narvi
git checkout "$(cat /backup/narvi-version)"
composer install --no-dev
tar -xzf /backup/narvi-files.tar.gz        # .env and storage/app
pg_restore --no-owner --exit-on-error --dbname="postgresql://USER@HOST:PORT/DATABASE" /backup/narvi.dump
npm ci && npm run build                    # or copy the public/build of this version
php artisan narvi:install --no-interaction # makes the link to the images and checks the site
```

When the address or the database changed, correct `.env` before the last line, with git before the last two. Then point the web server at `public/` as in [Install](#install), and set up [cron](#requirements) again.
Accounts, passwords, access tokens, pages, their history, images and blocks are as they were. Try it once before you need it.

## Error pages

With `APP_ENV=production` an error of the panel or of the sign-in pages shows its number, what to do next and a link back, inside the look of the panel. It never
shows the message, the code or the path of a file: those are in `storage/logs`. In other environments the page of Laravel stays, with the details.
When a save fails, the panel says so in a notice and what was typed stays on the page. So it does when the session has ended: log in again in another tab, then save.

Over HTTPS the browser keeps the visited panel pages encrypted, and signing out makes them unreadable, so the Back button shows none of them. Over plain HTTP it cannot.
[Behind a proxy](#behind-a-proxy) that ends TLS, set `TRUSTED_PROXIES`, or Narvi does not know that the address is HTTPS.

Visitors of the public site get [a page of the site](site.md#addresses-without-a-page) for an unknown address, and the page of Laravel for a failure of the server.

## Caches

- **`php artisan optimize`** is the command of Laravel. It caches the configuration, the routes, the events and the views, which
  saves a few milliseconds on each request. Run it on each deploy, or not at all: a cached configuration
  ignores `.env`, and cached routes hide those of a new version, also from the build. Run it on the server, where the database says which [modules](modules.md#on-and-off) are on: turning one on or off deletes the cached routes and the cached configuration, until you run it again or an update does. So run `optimize:clear` before the build.
- **The blocks** need no command. The first request checks every block and keeps the result in the cache of the application
  (`CACHE_STORE`, by default the database). Each request compares the content of the files, and of the code that checks them,
  with what was cached. So a deploy, an edited file and a block installed or removed at runtime are seen at once, by every
  PHP process. `optimize:clear` removes it with the rest of the cache, and the next request writes it again.
- When that cache does not work, the site does: the blocks are checked on each request, about 1 ms for each block, and
  each time the log has a warning that says so. On one server `CACHE_STORE=file` saves a query on each request.
- **Public pages** are sent to visitors who are not signed in with an `ETag` and `Cache-Control: private, no-cache`. The browser keeps the page and
  asks each time whether it changed, and an answer 304 has no content. Do not cache them in a proxy or a CDN: the response sets the
  cookies of the session, and what belongs to one visitor, such as the errors of a form and the theme. The files in
  `public/build` have a name that changes with their content, so a proxy can keep those forever. The panel, and any page for
  somebody who is signed in, have no `ETag`.

## Server-side rendering

It is optional and off by default, and recommended for a public site [deployed with git](#with-git). A site needs no Node process to work.

**Without it**, PHP sends the title, the [tags for search engines and shared links](site.md#search-engines-and-shared-links) and the `lang` of each public page in the HTML, and the content of
the page as JSON. The browser needs JavaScript to show the blocks, and so does a crawler: Google runs it, and
[a study of December 2024](https://vercel.com/blog/the-rise-of-the-ai-crawler) found that the crawlers of OpenAI, Anthropic and Perplexity did not. `narvi:doctor` says it with the warning `rendering`, and so do the dashboard, to administrators and not on a local site, and the Site page.

**With it**, a Node process on the same server turns each page into HTML, blocks included, before it is sent. To turn it on:

1. Build both bundles: `npm run build:ssr`. It replaces `npm run build`, and adds `bootstrap/ssr`. If you build elsewhere,
   deploy `bootstrap/ssr` with `public/build`. The bundle imports packages, so the server also needs `node_modules`
   (`npm ci`).
2. Set `INERTIA_SSR_ENABLED=true` in `.env`.
3. Keep `php artisan inertia:start-ssr` running with a process manager such as systemd or Supervisor. It listens on
   `127.0.0.1:13714`, and nothing outside the server should reach that port. Two sites on one server cannot share it: give
   one another port, in `ssr.url` of `config/inertia.php` and in `inertia({ ssr: { host: '127.0.0.1', port: 13715 } })` of `vite.config.ts`.
4. Check it with `php artisan narvi:doctor`: the check `rendering` is `ok`.

After each build, restart it: `php artisan inertia:stop-ssr` stops it, and the process manager starts it again.

**When the process is down**, pages are still served, exactly as without server-side rendering. Nothing is logged, but the check
`rendering` of `narvi:doctor` fails, with exit code 1, and the dashboard says so. When the process accepts connections but does not answer, each page waits 3 seconds
first (`ssr.timeout` in `config/inertia.php`).

To turn it off, set `INERTIA_SSR_ENABLED=false` and stop the process.

## Windows

Narvi was never run on Windows, neither as a server nor to develop. Use Linux or macOS. WSL 2, with the checkout inside its Linux file system, should
behave like Linux, and is untested too.
From reading the code, expect at least this:

- PowerShell has no `<`: give the password with a pipe, `Get-Content password.txt | php artisan narvi:install --password-stdin ...`.
- Installing or replacing a block can fail while another PHP process has one of its files open. The change is then undone.
- The viewer of the log that `composer dev` starts needs `pcntl`, which Windows does not have.
- Tests that use symbolic links, file permissions, `/dev/null` or `pgrep` fail or prove nothing.
- Whether `narvi:verify` can start `tsc` and `vp` and load the components is not known.

## Troubleshooting

By the name of the check that failed in `narvi:doctor`:

- **`php`**: install PHP 8.5 or the extensions it names. The command line and the web server often have their own PHP and
  their own list of extensions: check both.
- **`images`**: install and enable `gd` or `imagick` with WebP, for both PHPs, then run `php artisan narvi:media:variants`.
- **`uploads`**: a warning when `upload_max_filesize` or `post_max_size` of PHP is under the 10 MB that Narvi accepts for an image. Raise both in the `php.ini` of the web server and restart its PHP. The command reads the one of the command line, so it can go on after that: the limit
  that counts is on the Media page.
- **`fonts`**: a warning when the site does not serve the fonts of its theme, so visitors see one of their device. Build again with `npm run build`, or copy `public/build` from the archive of the same version: see [Fonts](site.md#fonts).
- **`media_files`**: a warning about files of the media library that belong to no image. Run `php artisan narvi:media:orphans`: see [Files without an image](media.md#files-without-an-image).
- **`rendering`**: a warning when [server-side rendering](#server-side-rendering) is off, and a failure when it is on and the process does not answer or `bootstrap/ssr` is missing. Build with
  `npm run build:ssr` and start the process, or set `INERTIA_SSR_ENABLED=false`.
- **`app_key`**: with no key, run `narvi:install`. When there is a key and it is not valid, restore it from a backup: it is
  never replaced for you. If `.env` has the key and the check still fails, run `php artisan config:clear`.
- **`storage`**: create the directories it names, and give `storage/` and `bootstrap/cache/`, with all they hold, to the user of
  the web server. It also names the directories and logs inside them that another user made. When it says
  that the disk is full, less than 1 MB is left: free some space.
- **`database`**: the message is the one of PostgreSQL. `Connection refused` is a wrong host or port, or a server that is
  not running. `could not find driver` is the missing extension `pdo_pgsql`. The database must exist: nothing creates it.
- **`migrations`**: the code is newer than the database. Run `php artisan migrate --force`.
- **`storage_link`**: `public/storage` is missing, or leads to another checkout. Run `php artisan storage:link --force`. When
  it is a real directory, move it away first. If PHP may not create links, make it by hand:
  `ln -s ../storage/app/public public/storage`.
- **`assets`**: see [Assets](#assets).
- **`administrator`**: run `narvi:install`, or `php artisan narvi:admin <email>` for an account that exists.
- **skipped**: a check it depends on failed. Fix that one first.
- **`Database connection [...] not configured`, and no report, also with `--json`**: `DB_CONNECTION` is misspelt, so no
  `artisan` command can start. Set it to `pgsql`.

When every check passes:

- **Error 500**: read `storage/logs/laravel.log`.
- **Every write over `/mcp` is refused because the audit log cannot be written**: give `storage/logs` and its files to the user of the web server, and check
  that the disk is not full. See [Audit log](mcp.md#audit-log).
- **Error 502 behind nginx, and its log says `upstream sent too big header`**: raise `proxy_buffer_size`, or `fastcgi_buffer_size` when nginx talks to
  PHP-FPM itself, to `16k`, and the `_buffers` next to it.
- **An upload answers 413**: the file is over `client_max_body_size` of nginx, in the server or in a proxy, or over `post_max_size` of PHP.
- **`/mcp` answers 401 to a valid token**: its user is no longer approved or verified, or the web server does not pass the
  `Authorization` header to PHP. `public/.htaccess` does it for Apache.
- **The page is blank and the browser asks for another port, such as 5173**: delete `public/hot`, left by the development server.
- **Links and assets start with `http://` on an HTTPS site**: a proxy in front of the server ends TLS. Set
  `TRUSTED_PROXIES`: see [Behind a proxy](#behind-a-proxy).
