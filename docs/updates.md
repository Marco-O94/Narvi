# Updates

Narvi looks for new releases once a day. On a site installed [from an archive](install.md#install) an administrator installs one with a button, in the terminal,
or lets the site do it at night. A site deployed with git hears of new releases and [updates with git](#a-site-deployed-with-git).

- **Only an archive signed by the project replaces code.** The public keys are in the code of the installed version, and the address is always
  that of the [releases on GitHub](https://github.com/Marco-O94/Narvi/releases). No setting, option or tool changes either of them. Without a good signature nothing is offered and nothing is
  installed.
- **Only the command line replaces code.** The button leaves a request, and the scheduler carries it out. An AI agent can [read](mcp.md#tools) which release
  is out, and cannot install it.
- **A failed update goes back by itself.** The old version stays in place until the new one has checked the content of the site.

## The layout of a site from an archive

```
narvi/
├── current                 the name of the running version, such as 0.2.0
├── artisan                 runs the command of that version
├── .env                    yours
├── storage/                yours: uploads, logs, blocks installed at runtime, and storage/updates/
├── public/                 the root of the web server
│   ├── index.php           runs that version
│   └── build/0.2.0/        its assets
└── releases/
    ├── .update/            the lock of the update, and while it runs its journal and the archive
    ├── 0.1.0/              the version before
    └── 0.2.0/              the code, with its packages
```

An update adds a folder beside the old one and then changes `current`, one small file, in one move. The version before stays for [going back](#going-back-by-hand).
PHP sees new paths, so PHP-FPM needs no reload, also with `opcache.validate_timestamps=0`.

## What an update touches

It replaces the code, the packages, the assets, and the loose files of `public/`, such as the icon, when they are as they were shipped. It changes the database only through the
migrations of the release.

It never touches `.env`, the uploaded images, the blocks installed at runtime, or files in `public/` that are not of Narvi. The blocks that a site keeps in `blocks/site/` go along to the new version, when they are composites or markup blocks. A block with code that came in at runtime is not in `blocks/`, and stays with the others installed that way.

Some sites have code that an archive does not hold: a [module](modules.md) of your own, a primitive block in `blocks/`, or [server-side rendering](install.md#server-side-rendering). An update would drop it, so Narvi refuses to install
one there. Deploy such a site [with git](#a-site-deployed-with-git).

## With the button

**Updates** (`/admin/updates`) shows administrators the installed version, what is new in each release since, what stops the update and how to fix it. **Update to ...** asks for
consent when it is needed, then for the password. When it asked for the password, nothing has started yet: the screen says so, and you press the button again. Consent is needed when:

- **Files of Narvi were changed on the server.** The new release will not contain the changes. The list says which files, and a copy of them stays in the folder of the run. If the files change after you
  agreed, the update stops.
- **The database cannot be copied first**, because `pg_dump` is not there or is older than the server. Agree when you have a backup of your own.

The scheduler starts the update within a minute. Visitors see the maintenance page, usually for less than a minute, and the screen follows the steps. You can close it. A request that waits for more than 15 minutes
no longer counts.

The button needs [cron](install.md#requirements). When the scheduler has not run for five minutes the screen shows the line to add, and the button is off. Without it the site also looks for no release and installs none by itself.

When the newest release also has new features and there is a fix for the version you have, there is a second button for the fix.

## In the terminal

Run it as the user that owns the files, which is the one that runs PHP for the web server.

```sh
php artisan narvi:update
```

It shows what is new, checks the site, and asks. Without a terminal it goes on without asking, and stops where consent is needed.

| Option                    | What it does                                                                         |
| ------------------------- | ------------------------------------------------------------------------------------ |
| `--check`                 | Only looks for new releases. Works also on a site deployed with git                  |
| `--dry-run`               | Only says whether the update can be installed. With `-v` it lists every changed file |
| `--to=0.2.1`              | Installs this version instead of the newest                                          |
| `--accept-changes`        | Goes on although files of Narvi were changed                                         |
| `--without-database-copy` | Goes on without a copy of the database                                               |
| `--json`                  | Prints the result as JSON and never asks                                             |

It exits with 0 when the update is installed or there is none, and with 1 otherwise. `--scheduled` and `--automatic` are for the scheduler.

## Automatic updates

An administrator chooses under **Updates** which releases the site installs by itself, between 03:00 and 04:00 UTC. `narvi:install` asks too, and takes `--updates=off|fixes|all`.

| Choice            | Installs                                                                                           |
| ----------------- | -------------------------------------------------------------------------------------------------- |
| **None**          | Nothing. It is the default                                                                         |
| **Only fixes**    | `0.2.1` to `0.2.2`, and never `0.3.0`                                                              |
| **Every release** | Also `0.2.1` to `0.3.0`. A new first number, such as `1.4.0` to `2.0.0`, always waits for a person |

While Narvi is at `0.x`, only the newest version gets fixes. Once `0.3.0` is out, a site on **Only fixes** at `0.2` gets no more of them, not even for security problems.

- It never gives consent: a release that needs it waits for a person, and a mail says why. That includes a release that changes the database when `pg_dump` is missing.
- A version that failed once is not tried again at night, nor one that was installed and that you [went back](#going-back-by-hand) from. A newer one is, and a person can try the same one at any time. A download that
  fails is tried again the next night.
- The verified administrators get a mail after every update that the scheduler made or refused, one for each version when it stays the same, and one when a release that fixes a security problem will not
  be installed by itself, whatever the choice. For that `MAIL_MAILER` must be a [mail server](install.md#environment). The screen warns when it is not.

## What happens, in order

- **preflight** asks for the list of releases again and checks PHP, PostgreSQL, permissions, space, changed files, and code that the archive does not hold.
- **download**, **verify** and **stage** compare the archive with the size and the hash that were signed, then each file with the manifest of the release. The site still works for visitors.
- **maintenance** shows visitors the maintenance page.
- **copy** makes the copy of the database, when the release changes it. Sessions and the cache are left out.
- **prepare** lets the new version run its migrations in one transaction, then check the site and every page with its own rules. When something is wrong, the transaction is undone.
- **caches**, **switch** and **probe** make `current` name the new version, and the site must answer at `/up`. When it does not, the old version comes back.
- **finish** ends the maintenance and removes the versions before the last one.

## Settings

Two variables of `.env`, both optional:

| Variable        | Set it to                                                                                                                                                      |
| --------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `NARVI_UPDATES` | `on`, the default. `notify` only looks: the button is gone, and an administrator updates in the terminal. `off` does not look. With git it is `notify` at most |
| `NARVI_PG_DUMP` | The path of `pg_dump`, with `pg_restore` in the same folder, when Narvi does not find it                                                                       |

The button works because the user of the web server can write the code, as in most systems with such a button. Who does not want that gives the files to another user, sets
`NARVI_UPDATES=notify` and runs `php artisan narvi:update` as that user, who then also needs to write in `storage/`. The files that decide what an update does are in `releases/.update/`, where the user of the web server cannot write.
On such a site the scheduler cannot finish an update that stopped half way: [run the command again](#when-an-update-stops-half-way) as the owner. This keeps a mistake of the site away from the code. It does not
stop somebody who has taken over the user of the web server: both users run the compiled views in `storage/framework/views/`.

### What the check sends

A request for one public file, `releases.json`, to github.com, with `Narvi` as the name of the program. No version, address, key or number of the site. GitHub sees the IP address of the server, as any site does.
`NARVI_UPDATES=off` stops it.

## Changed files

Narvi compares its files with the manifest of the installed release. It finds what a person changed or forgot there. **It is not a security scan**: who can change the files can change the manifest too.

Put a customisation where an update leaves it alone: a [theme](site.md#theme) or a [composite block](blocks.md#installing-blocks-at-runtime) for the look, and a [module](modules.md) for code, on a site deployed with git.

## The log

Each run has a folder in `storage/updates/runs/`, named by its time and the two versions. **Last updates** on the screen shows the same log.

- `log.txt`: every check and every step with its time, and the output of the commands.
- `result.json`: `state` is `done`, `failed` (the old version is back), `refused` (nothing was changed) or `broken` (a person must act: `message` says how).
- `database.dump`: the copy of the database, in the format of `pg_restore`. It holds the accounts and the content of the site. The last two copies stay.
- `changed/`, `public/`: the files that you had changed.

The last 20 runs stay.

## When an update stops half way

After a crash or a restart of the server, the scheduler finds the open update within a minute and finishes it or goes back. Without cron, or when the code
belongs to another user than the one of cron, run as the owner of the code:

```sh
php artisan narvi:update
```

It does the same, and says so before it does anything else. When the state was `broken`, fix the cause in the log first.

When that does not work either, go back by hand. In the folder of the site, with the version from before the update, which is in the name of the folder of the run:

```sh
echo 0.1.0 > current
rm -f releases/.update/journal.json
php artisan optimize:clear
php artisan up
```

When the log says that the database could not be restored, or that the release cannot go back without its copy, restore the copy before `php artisan up`. The log has the whole command, which begins
with `pg_restore --clean --if-exists`.

## Going back by hand

An update goes back by itself only while it runs. Later, visitors have written to the site. To go back anyway, one version, run this. [Automatic updates](#automatic-updates) do not install the version that you
leave again, but they install a newer one: choose **None** to stay where you are.

```sh
php artisan down
echo 0.1.0 > current
php artisan optimize:clear
php artisan up
php artisan narvi:doctor
```

The version that you go back to has its own caches, which may be from before a [module](modules.md#on-and-off) was turned on or off: `optimize:clear` deletes them.

The migrations of a release leave the database usable for the version before it, unless its **Upgrade notes** say that it cannot be undone. In that case only a backup from before the update takes you back, without what was written since.

What was made with something that only the newer version has stays stored, and the version before does not show it: a page leaves out such a block, and with a new font, colour or image in the theme the site has the
default theme. It is all there again after you update again.

## Updating by hand

For a site without cron and without a terminal that can run `narvi:update`, or when a message says so. [Back up](install.md#backup-and-restore) first. Download the archive from the
[releases](https://github.com/Marco-O94/Narvi/releases) only, and unpack it in another folder, here `/tmp/new`. Nothing checks the signature for you on this way: compare
the output of `sha256sum narvi-0.2.0.zip` with the notes of the release. In the folder of the site:

```sh
php artisan down
cp -R /tmp/new/narvi/releases/0.2.0 releases/
cp -R /tmp/new/narvi/public/build/0.2.0 public/build/
echo 0.2.0 > current
php artisan migrate --force
php artisan narvi:doctor
php artisan up
```

Copy `releases/0.1.0/blocks/site/` along when the site keeps composites there. Leave `current` for last when you copy the files over FTP.

## A site deployed with git

The screen and the mails say when a release is out. The site never changes its own code: Composer and git would not agree with it. `php artisan narvi:update --check` looks at once.
[Back up](install.md#backup-and-restore), then:

```sh
php artisan down --render="errors::503" --retry=60
php artisan optimize:clear     # before the build, which reads the routes
git fetch --tags
git checkout v0.2.0            # or git merge v0.2.0, on a branch of your own
composer install --no-dev
npm ci && npm run build        # or copy the public/build of this version
php artisan migrate --force
php artisan narvi:media:variants   # as the user of the web server
php artisan optimize           # optional, see Caches
php artisan narvi:doctor
sudo systemctl reload php8.5-fpm   # with PHP-FPM: see below
php artisan up
```

`--render` prepares the maintenance page before the update starts, so visitors see it, with the status 503, also while the packages or the database cannot be used.
[Caches](install.md#caches) says when to run `optimize`.

`narvi:media:variants` makes the [smaller copies](media.md#smaller-copies), and the [one for shared links](media.md#image-for-shared-links), of the images uploaded before they existed. It does nothing when
none is missing.

**The reload** is what makes PHP run the new code when it does not look for changed files (`opcache.validate_timestamps=0`). Without it the old
code runs with the new assets and blocks, and nothing says so. In the default configuration of PHP it is not needed, and does no harm. The name of the service depends on the system, and the
command needs the rights of an administrator of the server. Where there is no systemd, such as in a container, send `USR2` to the main process of PHP-FPM: `kill -USR2 <pid>`.
With Apache and `mod_php`, reload Apache. With FrankenPHP, restart it.

When the update changes a [module](modules.md) installed from outside this repository, run `php artisan narvi:modules:publish` before the build.

With server-side rendering on, build with `npm run build:ssr` instead and restart the renderer before `narvi:doctor`, which fails while it does not answer.

## Containers and several servers

- **In a container** Narvi refuses to update itself: the next container would start with the old code on a changed database. Use an image with the new version. When the whole folder of the site is on a
  volume, set `NARVI_UPDATES=on` in so many words.
- **Several web servers with one database**: Narvi cannot see the others. Set `NARVI_UPDATES=notify` on all of them and deploy with a tool of your own.

## Making a release

For who maintains Narvi. The scripts are in `release/`, and `.github/workflows/release.yml` runs them.

1. Set `App\Narvi::VERSION`, and write the entry at the top of [CHANGELOG.md](../CHANGELOG.md): one line for each change, without markup, under `Added`, `Changed`, `Fixed`, `Removed`, `Security` or `Upgrade notes`.
   A `Security` section makes it a security release.
2. Set `release/release.json`: `requires` is the least the release needs, with the oldest version of Narvi that can update to it, and `database` is `reversible`, or `one-way` when the version before cannot run on the changed database. A `one-way` release says so
   under `Upgrade notes`.
3. Merge to `main`, and push the tag `v0.2.0` there. The workflow checks that the tag, the version and the changelog agree, runs the tests, builds the archive, rehearses updating to it, signs the index and publishes.
   The notes on GitHub end with the SHA-256 of the archive.

The private key is a secret of the GitHub environment `release`, and a second key is kept offline, in case the first is lost or stolen: a site accepts a release signed with either, so both public halves are in
`App\Updates\ReleaseKeys` from the first release on. `php release/keys.php <name> <file>` makes a pair: the file gets the private half, and the line it prints goes in that class. To replace a key, sign with the old and the new one until
the sites have a version that knows the new one.

The same workflow runs once a week, and by hand, with a key made on the spot, and publishes nothing.

A migration of a release adds, and never removes or renames what the version before still uses: that comes one release later. It never leaves the transaction that the update opens. It creates only tables, columns, indexes, keys and views: going back from a `one-way`
release removes nothing else, such as a type or a function. `artisan` and `public/index.php` of the archive, in `release/skeleton/`, are
never replaced on a site: every release must work under the first ones.
