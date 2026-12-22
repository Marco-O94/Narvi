# Installing Narvi

One checkout of this repository on one server is a whole site: the public pages, the admin panel and the API of the panel.
There is no front end to deploy on its own. For a machine to develop on, start from the [README](../README.md#local-development).

## Requirements

- PHP 8.5 or later, for the web server and for the command line, with the `ext-*` extensions listed in
  [composer.json](../composer.json). `zip` is there for block packages.
- PostgreSQL. No other database works.
- Composer.
- Node.js 22.13 or later, only on the machine that builds the assets, and on the server only for
  [server-side rendering](#server-side-rendering).
- A web server whose root is `public/`. Never serve the directory above it: it holds `.env`.

- HTTPS, if agents connect with [access tokens](mcp.md#over-http): a token sent over plain HTTP can be read and used by
  others. It is also what keeps passwords and sessions safe on a public site.

No queue worker is needed. A scheduled task is optional: `php artisan schedule:run` every minute, from cron, removes
expired access tokens from the lists a day after they expire. They are refused in any case.

## Install

Run the commands as the user that runs PHP for the web server. Files made by another user, such as root, cannot be written
later by the site.

1. Create an empty PostgreSQL database.
2. Get the code and its PHP dependencies, and create the configuration:

    ```sh
    git clone https://github.com/Marco-O94/Narvi.git narvi
    cd narvi
    composer install --no-dev
    cp .env.example .env
    ```

3. Edit `.env`: see [Environment](#environment). `narvi:install` fills in `APP_KEY`.
4. Provide the [assets](#assets).
5. Install:

    ```sh
    php artisan narvi:install
    ```

6. Point the web server at `public/`, with every path that is not a file sent to `public/index.php`. For nginx and PHP-FPM,
   use the [example of Laravel](https://laravel.com/docs/deployment#nginx). `public/.htaccess` does it for Apache.
7. Open `/admin` and sign in. The dashboard lists what is left to set up.

### `narvi:install`

It checks the server, generates `APP_KEY` when there is none, runs the migrations, links `public/storage` to the uploaded
files and creates the first administrator, already verified and approved. Run it again at any time: it repairs what is
missing and leaves the rest. When there is an administrator it creates no account, whatever the options say.

| Option                               | What it does                                                                                                |
| ------------------------------------ | ----------------------------------------------------------------------------------------------------------- |
| `--email=`, `--name=`, `--password=` | The first administrator. In a terminal, the command asks for those you leave out                            |
| `--site-name=`                       | Sets the [name of the site](site.md)                                                                        |
| `--close-registration`               | Stops new people from creating an account. An administrator changes it back at `/settings/users`            |
| `--starter`                          | Creates the [starter site](#narvistarter), when the site has no pages. In a terminal, the command offers it |
| `--json`                             | Prints the report as JSON and never asks                                                                    |
| `--no-interaction`                   | Never asks                                                                                                  |

An agent runs:

```sh
php artisan narvi:install --json --email=ada@example.com --name=Ada --password='...' --site-name='My site' --close-registration --starter
```

The command never prints the password, but a password given as an option stays in the history of the shell, and other
users of the server can see it while the command runs. A person should leave it out and type it when asked.

In production a password needs 12 characters, with uppercase and lowercase letters, a number and a symbol, and must not be
in a known leak.

### `narvi:starter`

`php artisan narvi:starter` gives a new site something to edit: a header and a footer with links, and three draft pages, `/`,
`/about` and `/contact`. The text is in English and says what to write in its place. The contact page has a form when the
[contact module](modules.md#the-contact-module) is installed. Everything is saved with the tools that an agent uses, so it passes
the same checks.

| Option      | What it does                                                                                               |
| ----------- | ---------------------------------------------------------------------------------------------------------- |
| `--dry-run` | Checks everything and writes nothing                                                                       |
| `--force`   | Runs also when the site has pages. It adds what is missing and never replaces a page, a header or a footer |
| `--json`    | Prints `{ "ok", "dry_run", "created", "kept", "violations" }`, or `{ "ok": false, "error" }`               |

Without `--force` it is refused, with exit code 1, when any page exists. Either all of it is created or nothing.

The pages are drafts, but a header and a footer are public at once on every published page. With `--force` on a site that
visitors already use, publish the new pages soon: until then those links answer 404.

### `narvi:doctor`

`php artisan narvi:doctor` makes the same checks and changes nothing. Use it to find out what is wrong with a site. It sees
what the user who runs it sees, so run it as the user of the web server.

Both commands exit with 1 when a check failed, and with 0 otherwise. With `--json` they print:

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

`status` is `ok`, `failed` or `skipped`, and `fix` is null unless the check failed. Read the exit code or `ok` first, then
the `fix` of each failure.

## Assets

`public/build` holds the JavaScript, the styles and the fonts. It is not in the repository, and no page works without it.
There are two ways to get it.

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
runs. The build runs `php artisan`, to generate the TypeScript routes, and downloads the fonts. It needs no database.

Do not copy `public/hot`, `public/storage` or `.env` from another machine.

## Environment

The variables of `.env` that matter. Leave the others as they are in `.env.example`.

| Variable                                                          | Set it to                                                                                                                    |
| ----------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------- |
| `APP_ENV`                                                         | `production` on a public site. It turns on the strong password rules                                                         |
| `APP_DEBUG`                                                       | `false` on a public site. With `true` an error shows the code and the configuration to visitors                              |
| `APP_URL`                                                         | The address of the site, such as `https://example.com`. Links in emails and passkeys depend on it                            |
| `APP_KEY`                                                         | Written by `narvi:install`. Back it up: without it the client secrets of the sign-in providers and two-factor codes are lost |
| `DB_CONNECTION`                                                   | `pgsql`                                                                                                                      |
| `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | The PostgreSQL database                                                                                                      |
| `SESSION_SECURE_COOKIE`                                           | `true` when the site uses HTTPS                                                                                              |
| `MAIL_MAILER` and the other `MAIL_*`                              | A mail server. The default writes emails to the log, so nobody can verify an address or reset a password                     |
| `INERTIA_SSR_ENABLED`                                             | `true` for [server-side rendering](#server-side-rendering). Off by default                                                   |

If you run `php artisan optimize` or `config:cache`, run it again after every change to `.env`.

PHP must also accept large enough uploads: see [Media library](media.md#setup).

## Update

Back up the database, `.env` and `storage/app/` first.

```sh
php artisan down
git pull
composer install --no-dev
npm ci && npm run build        # or copy the public/build of this version
php artisan migrate --force
php artisan optimize:clear
php artisan narvi:doctor
php artisan up
```

When the update changes a [module](modules.md) installed from outside this repository, run `php artisan narvi:modules:publish` before the build.

With server-side rendering on, build with `npm run build:ssr` instead and restart the renderer.

## Server-side rendering

It is optional and off by default. A site needs no Node process.

**Without it**, PHP sends the title, the meta description and the `lang` of each public page in the HTML, and the content of
the page as JSON. The browser needs JavaScript to show the blocks, and so does a crawler.

**With it**, a Node process on the same server turns each page into HTML, blocks included, before it is sent. To turn it on:

1. Build both bundles: `npm run build:ssr`. It replaces `npm run build`, and adds `bootstrap/ssr`. If you build elsewhere,
   deploy `bootstrap/ssr` with `public/build`. The bundle imports packages, so the server also needs `node_modules`
   (`npm ci`).
2. Set `INERTIA_SSR_ENABLED=true` in `.env`.
3. Keep `php artisan inertia:start-ssr` running with a process manager such as systemd or Supervisor. It listens on
   `127.0.0.1:13714`, and nothing outside the server should reach that port. Two sites on one server cannot share it: give
   one another port, in `ssr.url` of `config/inertia.php` and in `inertia({ ssr: { port: 13715 } })` of `vite.config.ts`.
4. Check it with `php artisan inertia:check-ssr`.

After each build, restart it: `php artisan inertia:stop-ssr` stops it, and the process manager starts it again.

**When the process is down**, pages are still served, exactly as without server-side rendering. Nothing is logged, so watch
`inertia:check-ssr`, which exits with 1. When the process accepts connections but does not answer, each page waits 3 seconds
first (`ssr.timeout` in `config/inertia.php`).

To turn it off, set `INERTIA_SSR_ENABLED=false` and stop the process.

## Troubleshooting

By the name of the check that failed in `narvi:doctor`:

- **`php`**: install PHP 8.5 or the extensions it names. The command line and the web server often have their own PHP and
  their own list of extensions: check both.
- **`app_key`**: with no key, run `narvi:install`. When there is a key and it is not valid, restore it from a backup: it is
  never replaced for you. If `.env` has the key and the check still fails, run `php artisan config:clear`.
- **`storage`**: create the directories it names, and give `storage/` and `bootstrap/cache/`, with all they hold, to the user of
  the web server. It also names the directories and logs inside them that another user made.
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
- **`/mcp` answers 401 to a valid token**: its user is no longer approved or verified, or the web server does not pass the
  `Authorization` header to PHP. `public/.htaccess` does it for Apache.
- **The page is blank and the browser asks for another port, such as 5173**: delete `public/hot`, left by the development server.
- **Links and assets start with `http://` on an HTTPS site**: a proxy in front of the server ends TLS, and Narvi does not
  trust proxies yet. End TLS on the web server that runs PHP.
