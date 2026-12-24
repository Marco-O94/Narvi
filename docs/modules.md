# Modules

A module adds an optional feature to Narvi without changing it: blocks, pages of the admin panel, tools of the MCP server. It
is a Composer package. While it is [on](#on-and-off), Narvi registers its service provider, and the provider tells `Narvi\Core\Modules\Modules` what it adds.
There is no other plugin system.

`modules/contact` is a small, complete module: a contact form, with its messages in the panel. Every example below comes from
it, and the quickest way to start a module is to copy it.

A module is code. It enters like the rest of the code, with Composer and a review, and never at runtime. So a site with a module of its own is
[deployed with git](install.md#with-git), and [updates with git](updates.md#a-site-deployed-with-git): the archive of a release holds only the modules of this repository.

## The package

```json
{
    "name": "narvi/contact",
    "autoload": { "psr-4": { "Narvi\\Contact\\": "src/" } },
    "extra": {
        "laravel": {
            "narvi": {
                "contact": {
                    "provider": "Narvi\\Contact\\ContactServiceProvider",
                    "title": "Contact form",
                    "description": "Visitors write to you from a page, and you read what they send in the panel.",
                    "adds": [
                        "The block “Contact form”, for any page",
                        "The messages in the panel"
                    ],
                    "on": true
                }
            }
        }
    }
}
```

`contact` is the name of the module: lowercase letters, digits and hyphens, neither `core` nor `site`. It is also the
namespace of its blocks, and no other source can install a block there. The rest is what the [Marketplace](#on-and-off) says about it:

| Field         | What it is                                                                                                     |
| ------------- | -------------------------------------------------------------------------------------------------------------- |
| `provider`    | The service provider. **Never list it in `providers`**: Laravel would register it also while the module is off |
| `title`       | The name for people                                                                                            |
| `description` | One sentence: what a site gets from it                                                                         |
| `adds`        | What appears on the site and in the panel, one short text each                                                 |
| `on`          | Whether it is on for a site that never chose. `false` when it is left out                                      |

It is under `laravel` because that is the part of a `composer.json` that Laravel keeps in `bootstrap/cache`, and each request reads it. **Raise the `version` of the module when you change
it**: Composer installs a package again only when its version changes. In this repository, run `composer update narvi/<name>` after that.

```
modules/contact/
├── composer.json
├── src/ContactServiceProvider.php          registers everything. Directly in src/
├── routes/web.php
├── database/migrations/                    always run, also while the module is off
├── blocks/contact/form/                    <module>/<block>/, as in blocks/
├── resources/js/pages/messages.tsx
└── tests/ContactTest.php
```

A module in this repository lives in `modules/<name>/`, which the root `composer.json` reads as a path repository:
`composer require acme/shop:^0.1`, with a `version` in the `composer.json` of the module. `composer test` runs the tests in `modules/*/tests`.
A module from elsewhere is required like any package.

## On and off

The modules of this repository come with every release, and an administrator turns each one on or off in the panel, under **Marketplace** (`/admin/marketplace`), which asks for the password.
Nothing is downloaded, and no code enters. In the terminal: `php artisan narvi:modules:turn shop on`.

**The provider of a module that is off is never registered**, so nothing it would add is there: no route, block, page, tool, menu entry, command, schedule, listener, source, structured data, script or address in the sitemap.
A module has nothing to check. It does everything in its provider, and nothing in a file that loads by itself, such as `autoload.files`.

- **Its tables always exist.** Narvi runs `database/migrations/` of every included module, on or off, so an update has one set of migrations for every site, and turning a module on changes only a setting. It finds them next to `src/`, so **the provider lies directly in `src/`**: from `src/Providers/` they are not found, and nothing says so. Do
  not call `loadMigrationsFrom()`. The migrations follow [the rules of the releases](updates.md#making-a-release) like those of the core.
- **Its data stays**, and is there again when it is turned back on. What its schedule would delete waits too, such as the suspected spam of the contact form.
- **Its files are in every build**: `narvi:modules:publish`, `narvi:modules` and `narvi:verify` look at every included module, because nothing is built on a server.
- **A page that uses one of its blocks** keeps it, and visitors see the rest: a block that holds nothing else, such as a section around the form, goes with it. The builder shows a notice in its place. Until
  the block is taken out or the module is on again, a public page cannot be saved, and a draft can. The same holds for a block of the site that shows [data of the module](#sourcemodule-name-answer). The panel and the command say which pages, drafts, proposed versions, blocks and parts of the site these are before they turn a module off.
- **Its namespace stays reserved**: no block can be installed there.
- A page at a path that the module also answers is hidden while the module is on.

The choice is in the setting `modules` of the [site](site.md#revisions-and-history), and the history of the site says who made it. Restoring an old state does not change it. `App\ModuleSwitch` is the only one that writes it, and it also deletes
the routes and the configuration that `php artisan optimize` cached, so `mergeConfigFrom()` works in a module. Run `optimize` again afterwards: until then the site only answers a little slower. A process that was already running, such as the local MCP server, goes on as it started: start it again.

**An agent cannot turn a module on or off**: it reads them with [`list_modules`](mcp.md#tools). A module can open the registration, publish addresses and give agents new tools, and the panel asks for a password that an agent does not have.

A module that a site adds itself can do the same. One whose provider is in `extra.laravel.providers`, with its name in `extra.narvi.module`, is always on, and loads its own migrations.

### In a test

A test starts with each module as it declares. For one that starts off, load it before anything else:

```php
protected function setUp(): void
{
    parent::setUp();

    $this->loadModule('shop');
}
```

`loadModule()` is in `Tests\TestCase`, and skips the test when the package is not installed. `route()` knows the routes of the module from then on.

## Extension points

Call them in `boot()` of the provider. Each takes the name of the module first, and refuses to add the same thing twice.

```php
public function boot(Modules $modules): void
{
    $this->loadRoutesFrom(__DIR__.'/../routes/web.php');

    $modules->blocks('contact', __DIR__.'/../blocks');
    $modules->pages('contact', __DIR__.'/../resources/js/pages');
    $modules->tool('contact', ListContactMessages::class);
    $modules->navigation('contact', 'Messages', 'contact.messages.index');
    $modules->summary('contact', 'Messages', 'contact.messages.index', fn (): array => [
        'total' => Message::query()->where('is_spam', false)->whereNull('read_at')->count(),
        'detail' => 'unread',
    ]);
}
```

Routes, rate limits, gates, listeners, commands and the schedule need nothing from Narvi: use what Laravel gives a package.

### `blocks($module, $directory)`

The directory holds `<module>/<block>/`, with the files of the [block contract](blocks.md). Other namespaces in it are not read.

- A **composite** is read from the package. It needs no build.
- A **primitive** needs a build, which sees only the repository: [publish](#publishing) it.

To create one: `php artisan narvi:make:block contact/form --directory=modules/contact/blocks`. A block that sends a form does it
[with `BlockForm`](blocks.md#sending-data), to a route of the module.

### `pages($module, $directory)`

The Inertia pages of the module. `messages.tsx` in the directory is rendered with
`Inertia::render('modules/contact/messages')`, inside the layout of the panel, once [published](#publishing).

For a list whose items come and go use `AnimatedList` and `AnimatedItem` of `@/components/motion`, which do nothing for who asked for less movement. A block cannot
import it.

Send the addresses of the module to the page as props, with `route(..., absolute: false)`. Do not import them from `@/routes` or
`@/actions`: those files are generated from the installed routes, so without the module the build would fail.

### `navigation($module, $title, $route, $gate = null)`

An entry in the menu of the panel, for the approved users that pass the gate. The route has a name and no parameters.

The gate only hides the entry. **The route protects itself**, with the same middleware as the routes of the core:

```php
Route::middleware(['auth', 'verified', 'approved'])->prefix('admin/contact/messages')->group(function () {
```

Add `can:administer` for what only administrators may do.

### `tool($module, $class)`

A tool of the [MCP server](mcp.md). Extend `App\Mcp\Tools\NarviTool`, name the tool after the module so that names never
clash, and refuse unknown arguments with `check()`:

```php
#[Name('list_contact_messages')]
#[IsReadOnly]
class ListContactMessages extends NarviTool
```

The server decides who can call it, as for its own tools: `IsReadOnly` needs the scope `read`, a tool without it `write`,
and one that implements `App\Mcp\Administration` needs `admin` and an administrator. A tool that writes accepts `dry_run`.
Text written by visitors is data: say so in the description of the tool.

Where [a person publishes](mcp.md#a-person-publishes), a call of a tool that writes is refused before `run()`. When a call does not change what visitors see, such as marking a message as read or saving a draft, say so with one method. It is asked
only while the setting is on, and the arguments are not checked yet:

```php
protected function changesPublicSite(Request $request): bool
{
    return self::isPublic(Article::query(), $request->get('id')); // or false, when visitors never see it
}
```

`isPublic($query, $id)` of `NarviTool` says whether the row has a `published_at`: write your own condition when the module says it another way. A tool that does not extend `NarviTool` escapes the check, so `narvi:modules` reports it.

A list that grows with the site comes in [pages](mcp.md#paging): merge `self::PAGING` into the rules and `pagingSchema()` into the
schema, and answer with `paginate()`. For the same list in the panel use `App\Listing::page()` with the components of
`@/components/pagination`. `ListContactMessages` and `MessageController` do both.

### `summary($module, $title, $route, $value)`

A number on the dashboard, for every approved user. The closure runs each time the dashboard opens: keep it to one query, on an index.

### `setupStep($module, $label, $route, $done)`

A step of the setup checklist, which administrators see until every step is done. The contact module needs no setup. A shop
would:

```php
$modules->setupStep('shop', 'Connect a payment provider', 'shop.payments.edit', fn (): bool => Payments::areReady());
```

### `structuredData($module, $data)`

Nodes of schema.org for the [public pages](site.md#structured-data) that search engines may list. The closure gets the page and the site, and returns a list of arrays, each with its `@type`, or `[]` when it has nothing to say about that page:

```php
$modules->structuredData('shop', fn (Page $page, Site $site): array => [
    ['@type' => 'Organization', '@id' => Site::url('/').'#organization', 'name' => $site->name],
    // The same @id adds to a node of the core.
    ['@type' => 'WebSite', '@id' => Site::url('/').'#website', 'publisher' => ['@id' => Site::url('/').'#organization']],
]);
```

- Give arrays, never HTML, `@context` or JSON: the core encodes them, and no text in them can close the `<script>`.
- Say only what a visitor of that page can see, and leave out an empty field.
- It runs on every view of a page: keep it to one query. `$page->blocks` holds composites as they are stored, and `app(BlockRegistry::class)->expand($block)` gives what they are made of.
- When it throws, or gives what is not JSON, the log says so, at most once an hour, and the page is shown without it.

A page that the module shows itself passes its nodes [with the page](#a-public-page-of-the-module).

### `source($module, $name, $answer)`

Answers the blocks whose `block.json` names `<module>/<name>` as the [source of their data](blocks.md#blocks-with-live-data):

```php
$modules->source('shop', 'products', fn (stdClass $props): array => [
    'products' => Product::query()->where('category', $props->category)->latest()->limit(12)->get()
        ->map(fn (Product $product): array => ['name' => $product->name, 'image' => $product->image->src()])->all(),
]);
```

- `$props` has passed the schema of the block. An optional prop may be missing: use the `default` yourself.
- The answer is what `json_encode()` turns into the object of `data.schema`. One that does not match is not shown.
- It runs on every view, once for each block that asks. Keep it to a query on an index, and never call another site from it.
- Only what every visitor may see, or what belongs to the visitor of this request. `request()` gives the address, such as for a filter in its query.

### `sitemap($module, $addresses)`

Adds the public addresses of the module to `/sitemap.xml`:

```php
$modules->sitemap('shop', fn (): iterable => Product::query()->whereNotNull('published_at')->select('slug', 'updated_at')->toBase()->cursor()
    ->map(fn (stdClass $product): array => ['path' => "/shop/$product->slug", 'changed_at' => Date::parse($product->updated_at)]));
```

`path` starts with `/`, and `changed_at` can be left out. Give only what search engines should list. The pages come first, and 50000 addresses is the limit for all together. When it throws, the log says so and
the rest is listed. It is not asked while search engines are [discouraged](site.md#search-engines-and-shared-links).

### `measurement($module, $adapter, $script)`

Connects a tool that measures the visits. The events are [those of Narvi](blocks.md#measuring), and the adapter translates them, so no page or block names a tool.

```php
$modules->measurement('stats', CounterAdapter::class, __DIR__.'/../resources/js/counter.ts');
```

The class implements `Narvi\Core\Modules\MeasurementAdapter`:

| Method       | What it gives                                                                                                                      |
| ------------ | ---------------------------------------------------------------------------------------------------------------------------------- |
| `title()`    | The name of the tool, for people                                                                                                   |
| `purpose()`  | `Purpose::Necessary`, `Statistics` or `Marketing`. The first only where the owner of the site stated that nobody needs to be asked |
| `schema()`   | The schema of the settings, in the subset of [props](blocks.md#blockjson)                                                          |
| `settings()` | The settings, or `null` while the tool is not connected. **Every visitor can read them**: never a secret                           |
| `hosts()`    | The sites that the browser talks to, for a `Content-Security-Policy`. Nothing reads it yet                                         |

The script is a TypeScript file, which enters through the repository once [published](#publishing):

```ts
import type { MeasurementScript } from '@/lib/measure';

const start: MeasurementScript = (settings) => {
    // Load the tool here. It can be async.
    return (event) => {
        if (event.name === 'cart_add') {
            // Tell the tool, in its words: event.fields.sku
        }
    };
};

export default start;
```

- A page names a script only while its module is active and `settings()` gives some that match the schema. The browser downloads it after the page has loaded, and the events wait for it.
- **Until there is a way to ask for consent, only a `necessary` script is downloaded.** The others get nothing, and what happened before is not kept for them: see `allowed` in `resources/js/lib/measure.ts`.
- A script that cannot be reached or that throws writes to the console, and stops neither the page nor the other tools.
- The page that says "not found" and what the panel shows in a frame, such as the two versions of a page, are not measured.

### `integration($module, $name, $adapter)`

A service that an administrator connects in the panel, under **Integrations** (`/admin/integrations`), which asks for the password. The page and its menu entry are there only while a module that is on adds one.

```php
$modules->integration('stats', 'counter', CounterAdapter::class);
```

The class implements `Narvi\Core\Modules\IntegrationAdapter`:

| Method          | What it gives                                                                                                                                                                                                   |
| --------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `title()`       | The name of the service. A group is in alphabetical order, so none is recommended                                                                                                                               |
| `description()` | What the site gets from it, in one sentence                                                                                                                                                                     |
| `group()`       | `IntegrationGroup::Statistics`, `SearchEngines`, `Advertising` or `ProductFeeds`. A group without integrations is not shown                                                                                     |
| `visitorData()` | Which data of visitors goes to whom, such as "The address of each page that a visitor opens goes to Acme.". A person confirms this text each time they save. `null` when nothing about visitors leaves the site |
| `schema()`      | The settings, in the subset of [props](blocks.md#blockjson). **Agents read them**, and with `measurement()` every visitor: never a secret                                                                       |
| `secrets()`     | What only goes in, by name: `['key' => ['label' => 'Key', 'hint' => '...', 'required' => false]]`. `hint` can be left out, and a secret is required unless it says otherwise                                    |

`App\Models\Integration` is what was connected. Ask for it each time, also in a command of the schedule:

```php
$connection = Integration::connected('stats/counter');

if ($connection === null) {
    return; // Nobody connected it: send nothing.
}

$answer = Http::timeout(10)->withToken($connection->secrets['key'])->post(...);
$answer->successful() ? $connection->worked() : $connection->failed('Acme refused the key.');
```

- `settings` is an object that was valid when it was saved, and `secrets` an array. An optional one may be missing: use the `default` of the schema yourself. When a later version changes the schema, go on reading what is stored.
- `worked()` and `failed()` are what the panel and the agents see. Write the error in plain words. **Never the message of an exception**, which can hold an address with a key in it: `report()` it. The stored secrets are taken out of the text, and it is cut at 500 characters.
- Implement `TestableIntegration` too for the button **Send a test**: `sendTest($connection)` returns `['ok' => bool, 'sent' => '...', 'received' => '...']`, in plain words. Send something harmless, with a short timeout: a person is waiting. The core calls `worked()` or `failed()`.
- An agent [reads the state and proposes settings](mcp.md#tools), never a secret. Nothing changes until a person saves them.
- **Disconnect** deletes the secrets and the state, and keeps the settings. A module that is turned off keeps its connections.
- One class can also be the adapter of [`measurement()`](#measurementmodule-adapter-script), with the same `title()` and `schema()`. Its `settings()` is then `null` until someone connects it: `return ($connection = Integration::connected('stats/counter')) === null ? null : (array) $connection->settings;`.
- The secrets are encrypted with `APP_KEY`. When that changes they are asked again.

### `accountPolicy($module, $class)`

Who may register, and whether a new account waits for approval. The class implements `Narvi\Core\Modules\AccountPolicy`, and
only one module can replace the one of the core, `App\DefaultAccountPolicy`:

| Method                 | In the core                                          |
| ---------------------- | ---------------------------------------------------- |
| `allowsRegistration()` | The registration setting that administrators change  |
| `needsApproval()`      | `true`: every new account waits for an administrator |

The intended use is a module with customers. **A customer is a valid account that is never approved for the panel.** With
`needsApproval()` false:

- the account signs in as any other, and is not listed as waiting for approval;
- it is **not** approved. `/admin` sends it to the home page, and its access tokens do not work. No policy can let an account
  into the panel: only an administrator does, on the Users page, for example when a customer becomes a colleague.

The answer is stored with each account when it is created, in `users.needs_approval`, whoever creates it. A later change of
policy does not touch the accounts that exist. The policy covers the registration form. Whether a
[sign-in provider](../app/Http/Controllers/Auth/ProviderLoginController.php) creates an account depends on the email domains it allows.

While a module replaces the policy, the Users page does not show the registration setting. After signing in, an account goes to
`/admin` unless it was on its way to another page, so a module with customers sends them to its own pages: bind the responses of
Fortify, such as `LoginResponse`.

### A public page of the module

Not a method of `Modules`: a route of the module answers with `App\PublicPage`, which puts around its content what every public page has: the header and the footer, the theme, the language, the tags for search engines
and shared links, the structured data and the images.

```php
Route::middleware('web')->get('/shop/{slug}', function (Request $request, string $slug) {
    $product = Product::query()->where('slug', $slug)->whereNotNull('published_at')->first();

    return $product === null ? app(PageController::class)($request) : app(PublicPage::class)->show(
        $request,
        new Page(['path' => "/shop/$slug", 'title' => $product->name, 'description' => $product->summary, 'share_image' => $product->image]),
        'modules/shop/site/product',
        ['product' => ['name' => $product->name, 'image' => $product->image]],
        lead: $product->image,
        structuredData: [['@type' => 'Product', 'name' => $product->name]],
    );
});
```

- The page is an `App\Models\Page` that is **not saved**. It takes `path`, `title`, `seo_title`, `description`, `share_image`, `noindex`, `layout` and `blocks`, a list of blocks as a page stores them.
- Without a component the blocks are the content, and the module needs no build for it.
- A component is an Inertia page in the directory `site/` of [`pages()`](#pagesmodule-directory): `resources/js/pages/site/product.tsx` is `modules/shop/site/product`. It returns only the content, without header and footer, and has one `<h1>`. It gets its props and also
  `blocks`, which `<Blocks blocks={blocks} />` of `@/blocks/frame` shows. Its own props cannot take the name of one that every public page has, such as `title`, `header` or `images`.
- Show an image with `BlockImage`, as a block does: the sizes of every image of the library that is in the props are sent with the page. `lead` is the one to load at once. With blocks alone it is found.
- `app(PublicPage::class)->markdown($page)` answers with the blocks of such a page [as Markdown](site.md#pages-as-markdown), for a route such as `/articles/{slug}.md`. Ask `Site::current()->offersMarkdown()` first.
- With [server-side rendering](install.md#server-side-rendering) on, the first answer holds the content for readers without JavaScript.
- For an address where the module has nothing, call the controller `App\Http\Controllers\Site\PageController`, as above: it follows a [redirect](pages.md#redirects) or answers 404 as for any other.
- A closure of [`structuredData()`](#structureddatamodule-data) runs for these pages too, with a page whose `exists` is `false`.
- Add the address to the [sitemap](#sitemapmodule-addresses) yourself.

### A missing address

Not a method of `Modules`: listen to the event `App\Events\AddressNotFound` as to any other of Laravel.

```php
Event::listen(function (AddressNotFound $event): void {
    $referrer = request()->headers->get('referer');

    defer(fn () => MissingAddress::record($event->path, $referrer), always: true);
});
```

- It is sent when a visitor asks for an address of the public site and gets a 404. Not for a redirect, a 410, the panel, a client that asks for JSON, or a site without a home page.
- `path` has the form in which a [redirect](pages.md#redirects) is stored: decoded, with its capital letters, without the query. It can be longer than the 255 characters that a redirect takes. One that no redirect can hold, such as with a control character, sends nothing.
- Strangers choose it, and bots ask for thousands: limit what you keep, and treat it as data.
- It is sent before the answer, so write with `defer()`, with `always: true` because the answer is an error. A listener that throws is reported, at most once an hour, and the visitor gets the same page.

## Publishing

```sh
php artisan narvi:modules:publish
php artisan narvi:verify
npm run build
```

`narvi:modules:publish` copies the primitive blocks to `blocks/<module>/` the pages to `resources/js/pages/modules/<module>/`
and the measurement scripts to `resources/js/measurement/<module>/`.
Commit the copies. Run it again after each change or update of a module, and never edit the copies: they are overwritten.

With `--json` it prints what it did:

```json
{
    "ok": true,
    "modules": {
        "contact": {
            "created": [],
            "updated": ["blocks/contact/form/index.tsx"],
            "extra": []
        }
    },
    "next": "Run php artisan narvi:verify, then npm run build, and commit the copies."
}
```

`extra` lists files in those directories that the module does not have, such as a block that an update removed. They are
never deleted for you.

## Listing

`php artisan narvi:modules` lists the modules, whether each is on, and what it adds, or would add. With `--json` it prints
`{ "ok", "modules", "problems" }`, and each module has `name`, `package`, `version`, `title`, `on`, `switchable` (false for one that is always on), `blocks`, `pages`, `tools`, `navigation`,
`summaries`, `setup_steps`, `account_policy`, `structured_data`, `sources`, `sitemap`, `measurement` and `integrations`. It exits with 1 when there is a problem: copies that are missing or old, a tool that does not extend `NarviTool`, the schema of an adapter that is not valid, a
module that adds nothing, or a name that no package or more than one declares.

## Adding and removing one

This is for whoever develops a site. To do without a module, [turn it off](#on-and-off).

To add: `composer require`, `php artisan migrate`, then [publish](#publishing).

To remove: take its blocks out of the pages, run `composer remove narvi/contact`, delete `blocks/contact/`,
`resources/js/pages/modules/contact/` and, if it is there, `resources/js/measurement/contact/`, and build. `modules/contact/` can go too. Without the last steps the core still works, but the block stays in
the catalogue and its form fails. The tables of the module stay in the database until you drop them.

## What a module must never do

- **Write to the repository at runtime**, or anywhere code is read from. Only `narvi:modules:publish` copies its files, run by
  whoever develops the site.
- **Bypass `narvi:verify`.** Its blocks follow the same contract as the others, and a composite that is not valid is left out.
- **Expose tools outside the scope rules**: no MCP server or tool route of its own, and no `IsReadOnly` on a tool that writes.
- **Approve accounts for the panel**, or give administration rights.
- **Trust what visitors send.** A public route validates every field and limits the rate.
- Ask for a change in a file of the core that names it. A missing extension point is added for every module. The one exception is
  the [starter site](install.md#narvistarter), which puts `contact/form` on its contact page.

## The contact module

The block `contact/form` posts to `/contact/messages`. The server checks the three fields, accepts five tries a minute from one
address, and keeps apart what fills in a hidden field, as programs do: the assistant or the browser extension of a person can do it too. The messages are under **Messages** in the panel, for
every approved user.

- **Suspected spam** is a list of its own there. It is not counted as unread, `list_contact_messages` leaves it out, and each message is deleted after 30 days by the
  [scheduler](install.md#requirements). **Not spam** moves one to the others. Whoever sent it gets the same answer as everybody.
- The form also works without JavaScript, when [server-side rendering](install.md#server-side-rendering) is on: the next page has the confirmation or the errors.
  After an error the fields are empty again, and on a site without HTTPS the browser gives no proof of where the form comes from, so the message is refused.

- While the module is off the suspected spam is not deleted. The day after it is turned back on, what is older than 30 days is.
- No email is sent when a message arrives.
- The error messages are in the language of the application, `APP_LOCALE`, and not of the site.
- [Behind a proxy](install.md#behind-a-proxy) that is not in `TRUSTED_PROXIES`, all the visitors share one address, and the limit.

## The search engines module

`modules/seo` starts off. Once it is [on](#on-and-off) it adds four pages to the panel, the five tools in [mcp.md](mcp.md#tools-of-modules), structured data on the public pages, and two services to connect under [Integrations](#integrationmodule-name-adapter).

### SEO check

**SEO check** and the tool `seo_audit` give the same list. It reads the published pages, the header and the footer each time, composites included, and stores nothing. There is no score. On 1000 pages of about 50 blocks it took
1.6 seconds and 44 MB on a laptop.

| Rule          | Says that                                                                                                            |          |
| ------------- | -------------------------------------------------------------------------------------------------------------------- | -------- |
| `description` | A page has no description of its own, or that of another page                                                        |          |
| `title`       | Two pages have the same title for search engines                                                                     |          |
| `heading`     | A page has no heading of level 1, or skips a level                                                                   |          |
| `link`        | A link leads to no published page, redirect or other address of the site. Other sites are not asked                  |          |
| `orphan`      | No page, header or footer links to the page. The home page is left out                                               |          |
| `alt`         | An image has an empty alternative text                                                                               | question |
| `telephone`   | A link calls another number than that of the facts                                                                   | question |
| `about`       | The facts name no published page about who runs the site                                                             | question |
| `contact`     | There is no contact page in the facts, no contact form on a public page, and no link to an email address or a number | question |
| `review`      | The day to check a page again has come                                                                               | question |
| `module`      | The rules of another module failed, and are not in the list                                                          |          |

A question may be right as it is. A page with `noindex` is not asked for a description, a title or a link to it. Only `core/heading`, `core/styled-text` and `core/card` count as headings.

Another module adds its own rules when it listens to the event `Narvi\Seo\Auditing`. Without this module the event is never sent, so the listener needs nothing else:

```php
Event::listen('Narvi\Seo\Auditing', function (object $audit): void {
    // Links that the pages do not store, such as those of a block with live data.
    $audit->linked('/articles');
    // The types of the blocks that visitors see, composites expanded. So modules/contact says that there is a form to write with.
    if (isset($audit->types['shop/question'])) {
        $audit->canWrite();
    }
    $audit->add(new Violation("page $page->path", '', 'author', 'Who wrote this article?'), $page->id, isQuestion: true);
});
```

### Missing addresses

The paths that visitors asked for and did not find, from [the event of the core](#a-missing-address), with how many times, the first and the last one, and the path of the page of this site that led there. It keeps no IP address, no
browser and no query, and is written after the response. **Create redirect** opens the form of the Site page with the path filled in, for administrators.

- What programs look for in every site, such as `/wp-login.php` or `/.env`, is left out, and so is an address longer than 255 characters.
- It holds 1000 addresses. Beyond them the 500 asked for the most stay, and of the others the one not asked for the longest goes, so a new one always gets in. One that nobody asks for in 90 days is deleted by the [scheduler](install.md#requirements).
- An address with a public page or a redirect that works by now is not shown. When a draft has the path, or the page that its redirect leads to is a draft, the list names the draft and offers no redirect: publish the page.

### Pages to check

An approved user gives a page the day by which to check it again. When it comes the dashboard counts the page, and **Still right** gives it another day. Nothing of the page changes: not its content, its history, or the date it was changed.
The day is in a table of the module and visitors never see it. A draft is not counted.

### Business facts

One record, which administrators change: the kind, the name, the legal name, the tax number, the address, the position, the telephone, the email, the opening hours and the days with others, the official profiles, and the pages about the business, for contacts and on how it works. A page is
stored by its id, so it can move. An agent reads the facts before it writes them in a text, and changes them with a token of the scope `admin`.

The home page, the page about the business and the contact page give search engines what is filled in, and nothing else, as `Organization` or, for a place, `LocalBusiness`, with `@id` `<APP_URL>/#organization`. The home page names it as the publisher of the site.
The logo is the [icon of the site](site.md#site-icon). The facts change no text: a block that shows them does not exist.

A page with a `core/faq`, also inside a composite, says its questions and answers as `FAQPage`.

### Google Search Console

Once a day, at 05:00 UTC, the [scheduler](install.md#requirements) reads how the pages did in Google Search in the last 28 days with final numbers, which end three days ago: clicks, impressions, average position, the part of the AI features of Google, and the ten searches with the most clicks for each page. An agent gets
them with `seo_page_performance`. The site never asks Google while a page is saved or shown.

To connect it, under **Integrations**:

1. In the [Google Cloud console](https://console.cloud.google.com) create a project, turn on the **Google Search Console API**, create a service account and download a JSON key of it.
2. In Search Console, under **Settings** and **Users and permissions** of the property, add the address `client_email` of the key as a user. **Restricted** is enough: the site asks only to read.
3. Write the property as Search Console names it, `sc-domain:example.com` or `https://www.example.com/`, and paste the whole JSON. It is stored encrypted and never shown again.
4. **Send a test** asks for the total of the site.

People report that Search Console sometimes refuses the address of a new service account with "email not found". The field also takes a JSON with `client_id`, `client_secret` and `refresh_token`, the type `authorized_user` of Google, for the account of a person who
already sees the property, with the scope `https://www.googleapis.com/auth/webmasters.readonly`. Google ends such a token after 7 days while the app of its project is in the state "Testing".

- The numbers replace those of the day before, in a table of the module. When Google does not answer they stay, and the panel says why.
- Addresses of other hosts, such as a subdomain of a domain property, are left out. When none is of the host of `APP_URL`, that is an error and the numbers stay. One page can have several addresses, such as with a query: they are counted together.
- Google leaves out rare searches, and gives 25000 rows for each question: the pages, and the pages with their searches.
- The searches are written by strangers. They hold no visitor, and nothing about the visitors of the site goes to Google.

### IndexNow

Every ten minutes the scheduler compares the [sitemap](site.md#search-engines-and-shared-links), addresses of modules included, with what it said before, and tells [IndexNow](https://www.indexnow.org/documentation) which addresses are new, changed or gone. Bing and others take part, and Google does not.

- There is nothing to type. The key that IndexNow asks for comes from `APP_KEY`, and the site shows it at `/<key>.txt` while the service is connected.
- A draft, a page with `noindex` and a site with `discourage_search` are never named. A page that was named and is now gone, a draft or `noindex` is named once more, so that the engines look again.
- What was public before it was connected is not sent, as IndexNow asks: the sitemap lists it. So the first run only takes note of what is older than the connection. After a disconnection it starts again: what changed in the meantime is not sent.
- Only a change of the page counts, not one of the header, the footer or the theme.
- After an error the panel says why, and it tries again after an hour. Nothing is lost.

## Planned: e-commerce

Not built. It will be a module, and nothing of it will be in the core:

| It needs                                        | Extension point                                                                        |
| ----------------------------------------------- | -------------------------------------------------------------------------------------- |
| Product lists, product details, a cart          | `blocks`: primitives in the namespace of the module, which send forms with `BlockForm` |
| Products, orders and customers in the panel     | `pages` and `navigation`, with a gate for what only administrators see                 |
| An agent that manages products and reads orders | `tool`, with the scopes `read`, `write` and `admin`                                    |
| Products in the list of a page, as they are now | `source`: see [Blocks with live data](blocks.md#blocks-with-live-data)                 |
| The page of a product, at its own address       | [`PublicPage`](#a-public-page-of-the-module) and `sitemap`                             |
| Orders to ship, on the dashboard                | `summary`                                                                              |
| Payments to connect, products to add            | `setupStep`                                                                            |
| Customers who register by themselves            | `accountPolicy`: registration is open, and `needsApproval()` is false                  |

## Not built

- In the search engines module: a history of the facts, a block that shows them, a button that takes one address off the list of the missing ones, a tool that sets the day to check a page, and the rule `author`, which waits for a module with articles.
- The numbers of Search Console in the panel, those of earlier weeks to compare with, and a button that reads them at once: only the tool shows them, after the daily reading.
- A module of the core that uses `source`, `sitemap`, `measurement` or a public page: `tests/fixtures/modules/demo/` proves them.
- Modules from elsewhere in the Marketplace: it lists only those that come with the code of the site.
- Turning a module on refuses nothing: neither a page at a path that the module takes, nor another module that replaces the account policy, is looked for.
- Signing in to a service to connect it (OAuth): an integration has settings and secrets that a person types.
- Who connected an integration and when each setting changed: only the present state is kept.
- Asking visitors for consent, so no script for statistics or marketing is downloaded.
- A redirect to an address of a module: a redirect leads only to a page.
- An image that only a module uses is not counted as used in the media library, so it can be deleted there.
- Structured data and shared links of a module page with another `og:type` than `website`.
