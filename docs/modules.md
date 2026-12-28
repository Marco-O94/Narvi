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
                    "icon": "inbox",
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

| Field         | What it is                                                                                                                                                                                            |
| ------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `provider`    | The service provider. **Never list it in `providers`**: Laravel would register it also while the module is off                                                                                        |
| `title`       | The name for people                                                                                                                                                                                   |
| `icon`        | Its icon in the menu: `calendar-days`, `chart-column`, `inbox`, `newspaper`, `shopping-bag` or `text-search`, those of `resources/js/components/module-icon.tsx`. Any other shows a piece of a puzzle |
| `position`    | A number that sorts it among the modules of the menu. One without it comes after the others, by name                                                                                                  |
| `description` | One sentence: what a site gets from it                                                                                                                                                                |
| `adds`        | What appears on the site and in the panel, one short text each                                                                                                                                        |
| `on`          | Whether it is on for a site that never chose. `false` when it is left out                                                                                                                             |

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
- **Its data stays**, and is there again when it is turned back on. What its schedule would delete waits too, such as the suspected spam of the contact form, unless the module deletes it with [`turningOff()`](#turningoffmodule-delete-deleted-stays-notes).
- **Its files are in every build**: `narvi:modules:publish`, `narvi:modules` and `narvi:verify` look at every included module, because nothing is built on a server.
- **Its images are safe from `narvi:media:orphans`**, the one other command that registers every provider, for as long as it runs: it asks each module which [images](#imagesmodule-uses) it uses before it deletes a file.
- **A page that uses one of its blocks** keeps it, and visitors see the rest: a block that holds nothing else, such as a section around the form, goes with it. The builder shows a notice in its place. Until
  the block is taken out or the module is on again, a public page cannot be saved, and a draft can. The same holds for a block of the site that shows [data of the module](#sourcemodule-name-answer). The panel and the command say which pages, drafts, proposed versions, blocks and parts of the site these are before they turn a module off.
- **Its namespace stays reserved**: no block can be installed there.
- A page at a path that the module also answers is hidden while the module is on.

The choice is in the setting `modules` of the [site](site.md#revisions-and-history), and the history of the site says who made it. Restoring an old state does not change it. `App\ModuleSwitch` is the only one that writes it, and it also deletes
the routes and the configuration that `php artisan optimize` cached, so `mergeConfigFrom()` works in a module. Run `optimize` again afterwards: until then the site only answers a little slower. A process that was already running, such as the local MCP server, goes on as it started: start it again.

**An agent cannot turn a module on or off**: it reads them with [`list_modules`](mcp.md#tools). A module can open the registration, publish addresses and give agents new tools, and the panel asks for a password that an agent does not have.

A module that a site adds itself can do the same. One whose provider is in `extra.laravel.providers`, with its name in `extra.narvi.module`, is always on, and loads its own migrations.

A package that adds nothing by itself, and is there for other modules, has its provider in `extra.laravel.providers` and **no** `extra.narvi`: it is no module, so neither the Marketplace nor `narvi:modules` lists it. A module that needs it
names it in the `require` of its `composer.json`. `modules/payments` is [the only one](#taking-money). It can add an [integration](#integrationmodule-name-adapter) under the name of a module that is off: the module stays off, and its namespace reserved.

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

**To read an address that a person typed, use `App\PublicFetch`**, outside a transaction: `app(PublicFetch::class)->read($address, $maxBytes)` gives the answer as text, or throws `App\FetchRefused` with a sentence for that
person. It takes only https on its usual port, refuses a name that leads to any address that is not on the public internet, connects only to those that it checked, checks each redirect in the same way, and stops after 15
seconds or at the size that you give. The answer is of a stranger: never show it as HTML, and do not repeat it in an error. A test binds one whose `$lookUp` gives the addresses, and uses `Http::fake()`.

### `blocks($module, $directory)`

The directory holds `<module>/<block>/`, with the files of the [block contract](blocks.md). Other namespaces in it are not read.

- A **composite** and a **[markup block](blocks.md#markup-blocks)** are read from the package. They need no build, and a markup block of a module no approval.
- A **primitive** needs a build, which sees only the repository: [publish](#publishing) it.

To create one: `php artisan narvi:make:block contact/form --directory=modules/contact/blocks`. A block that sends a form does it
[with `BlockForm`](blocks.md#sending-data), to a route of the module.

### `pages($module, $directory)`

The Inertia pages of the module. `messages.tsx` in the directory is rendered with
`Inertia::render('modules/contact/messages')`, inside the layout of the panel, once [published](#publishing).

For a list whose items come and go use `AnimatedList` and `AnimatedItem` of `@/components/motion`, which do nothing for who asked for less movement. A block cannot
import it.

For a form use `Form` of `@/components/form`, or `useForm` of `@/hooks/use-form` when its values are in a state, and not those of Inertia: they are the same, and an error goes away when its field changes.
Show each field with `FieldRow` of `@/components/field-row`, which says the messages of Laravel in words for people. When the values are elsewhere, give them to `useFreshErrors` of `@/hooks/use-form` with the errors.

A `Button` of `@/components/ui/button` takes its icon from the first word of its label, such as Save or Add. Put another icon before the label and it shows that one, and a `Spinner` while the label says that it works.

Write each text with `t()` of `@/lib/t`, and in PHP with `__()`. The Italian is in `lang/it.json` of the module, which its provider loads with `loadJsonTranslationsFrom()`: see
[The language of the panel](panel-language.md).

Send the addresses of the module to the page as props, with `route(..., absolute: false)`. Do not import them from `@/routes` or
`@/actions`: those files are generated from the installed routes, so without the module the build would fail.

### `navigation($module, $title, $route, $gate = null)`

An entry in the menu of the panel, for the approved users that pass the gate. The route has a name and no parameters.

The entries of a module that adds more than one are in a group, with the `title` and the `icon` of the module, so keep their names short: "Categories", not "Shop categories". When the address of one entry starts with that of another, the longest one that fits is the current one. The only entry of a module stands with those of
the core. An entry shows how many wait for a person when a [`summary`](#summarymodule-title-route-value-query--) has the same route.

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

### `summary($module, $title, $route, $value, $query = [])`

A number on the dashboard, for every approved user: how many of something wait for a person, never how many there are. The menu shows it next to the [entry](#navigationmodule-title-route-gate--null) with the same route, the sum when more
than one has it. The closure runs each time a screen of the panel opens: keep it to one query, on an index.

On the dashboard it is a counter with the icon of the module, and a link to `$route`. When that screen shows something else until a person chooses, `$query` makes it show those that are counted:

```php
$modules->summary('booking', 'Requests to answer', 'booking.bookings.index', fn (): array => [
    'total' => Booking::query()->waiting()->count(),
    'detail' => 'from visitors',
], ['state' => 'requests']);
```

### `setupStep($module, $label, $route, $done)`

A step of the setup checklist, which administrators see until every step is done. The contact module needs no setup. A shop
would:

```php
$modules->setupStep('shop', 'Connect a payment provider', 'shop.payments.edit', fn (): bool => Payments::areReady());
```

### `dashboardList($module, $name, $title, $description, $route, $rows, $gate = null)`

A list that an administrator can place on the [dashboard](site.md#the-dashboard-of-the-panel), such as the latest orders. It is not there until somebody places it:

```php
$modules->dashboardList('shop', 'orders', 'Orders to send', 'The five orders that wait the longest, with who bought.', 'shop.orders.index',
    fn (): Collection => Order::query()->toSend()->oldest()->limit(5)->get()->map(fn (Order $order): array => [
        'title' => "#$order->number, $order->name",
        'detail' => 'Paid', // one line of text
        'href' => route('shop.orders.show', $order, absolute: false), // can be left out
        'at' => $order->placed_at, // the same
    ]));
```

- `shop/orders` is its name in the layout from then on: never change it. `$title` and `$description` are for who chooses it, a person or an agent.
- The core draws it, with the icon of the module and a link to `$route` for all of them. Give text, never HTML.
- The closure runs each time the dashboard opens, only while the list is on it, and only for who passes `$gate`. Give five rows at most, from one query. When it throws, the log says so and the dashboard is shown without the list.
- While the module is off its lists cannot be placed. One that is already on the dashboard shows nothing and keeps its place, also when somebody changes the rest, and is back with the module. **Customise** and `get_dashboard` name it, as off, so that a person or an agent can take it away.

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

### `head($module, $head)`

What a public page says of itself in its head, beside the [tags of the core](site.md#search-engines-and-shared-links):

```php
$modules->head('shop', fn (Page $page, Site $site): array => [
    'properties' => ['og:type' => 'product'],
    'feeds' => ['/shop/feed.xml' => "New at $site->name"],
]);
```

- `properties` are texts by name: `og:type`, which takes the place of `website`, and those of another vocabulary, such as `article:published_time`. The other `og:` names are of the core, and are refused.
- `feeds` are the names of RSS feeds by path, for the programs that follow them.
- Give text, never HTML: the core writes the tags. Both can be left out. It runs on every view, also for the pages of modules. When it throws, the log says so and the page is shown without it.

### `starterPage($module, $path, $title, $file)`

A draft that [`narvi:starter`](install.md#narvistarter) adds while the module is on. The file holds its blocks as JSON, as those in `resources/starter/`. For another language the links that start with `/` get its path in front.

### `source($module, $name, $answer)`

Answers the blocks whose `block.json` names `<module>/<name>` as the [source of their data](blocks.md#blocks-with-live-data):

```php
$modules->source('shop', 'products', fn (stdClass $props, string $language): array => [
    'products' => Product::query()->where('category', $props->category)->latest()->limit(12)->get()
        ->map(fn (Product $product): array => ['name' => $product->name, 'image' => $product->image->src()])->all(),
]);
```

- `$props` has passed the schema of the block. An optional prop may be missing: use the `default` yourself.
- `$language` is that of the page around the block, such as `en`: see [the language of a page](#the-language-of-a-page). Leave the argument out when the answer is the same in all.
- A third argument is the page that shows the block, for what depends on it: `fn (stdClass $props, string $language, ?Page $page)`. It is `null` in the builder for the header, the footer and a page that was never saved, and its `exists` is `false` for a [page of a module](#a-public-page-of-the-module). Never change it.
- The answer is what `json_encode()` turns into the object of `data.schema`. One that does not match is not shown. Answer `null` when there is nothing to show: visitors get the page without the block, and nothing is logged.
- It runs on every view, once for each block that asks. Keep it to a query on an index, and never call another site from it.
- Only what every visitor may see, or what belongs to the visitor of this request. `request()` gives the address, such as for a filter in its query.

### `pageTab($module, $component, $props, $last)`

A part of the **Page** tab of the builder, for what the module stores about a page:

```php
$modules->pageTab('articles', 'article', ArticleController::props(...)); // fn (Page $page): array
```

- The component is `builder/article.tsx` in the directory of [`pages()`](#pagesmodule-directory), once [published](#publishing). It gets the props of the closure, and `onDirty`: call it with `true` while something is not saved, and the builder asks before it is left. Its type is `ModulePartProps` of
  `@/components/builder/module-parts`.
- **It saves on its own**, with a route of the module, and not with the page: the page, its revision and its history stay as they are. Keep a revision of your own row, and check it with `App\RevisionConflict`.
- Put `data-save` on its form: Ctrl or Cmd with S inside a dialog then presses the button that submits it. In a dialog without it the keys do nothing, and never save the page.
- It stays in place while another tab is open, so nothing typed is lost. The panel is 320 pixels wide: open a longer form with `DetailSheet`.
- Put what it shows in a `Group` of `@/components/builder/group`, with the icon of your module, as the core does: it is closed at first, says the essential then, and has a `note` that is always seen, for what is not saved.
- It stands after the languages of the page. With `last: true` it is under all the rest: for a part that is only read, such as the results of a page.
- A new page has no part until it is saved. The closure runs each time the builder opens.
- One for each module.

### `pageTemplate($module, $name, $title, $route, $blocks, $wears, $example)`

A [template of the site](site.md#templates-of-pages): the same blocks around the content of some pages, such as a title above and a signature below. An administrator or an agent changes it as they change the header.

```php
$modules->pageTemplate(
    'articles', 'article', 'Template of the articles', 'articles.index',
    Template::blocks(...), // fn (string $language): array, the one of a site that saved none
    Article::inTemplate(...), // fn (array $pages): array, those of these pages that are inside it, by the same keys
    fn (): ?Page => null, // a page to show inside it in the builder
);
```

- The settings store it as `articles/article`, so the `$name` never changes. `$title` is in English, and `$route` is the screen that the builder leads back to, without parameters.
- `$blocks` gives one `core/page-content` at the top level, and its words in the language.
- `$wears` gets many pages at once: answer with one query. It is asked on each view, and also about a page that is not stored yet. When it fails, the error is reported and the page shows without the template. Pages with the layout `blank` are never asked about.
- The page that wears it holds only its content. Whoever reads what a page shows, such as a source of `structuredData()`, asks `app(SiteFrame::class)->dress($page)` and not `$page->blocks`.
- The builder of a template is at `/admin/site/templates/<module>/<name>`, for administrators. A route of the module that redirects there can be a menu entry.

### `sitemap($module, $addresses)`

Adds the public addresses of the module to `/sitemap.xml`:

```php
$modules->sitemap('shop', fn (): iterable => Product::query()->whereNotNull('published_at')->select('slug', 'updated_at')->toBase()->cursor()
    ->map(fn (stdClass $product): array => ['path' => "/shop/$product->slug", 'changed_at' => Date::parse($product->updated_at)]));
```

`path` starts with `/`, and `changed_at` can be left out. With a `title` the address is in `/llms.txt` too, as `<path>.md`: give one only when the module [answers that](#a-public-page-of-the-module). Give only what search engines should list. The pages come first, and 50000 addresses is the limit for all together. When it throws, the log says so and
the rest is listed. It is not asked while search engines are [discouraged](site.md#search-engines-and-shared-links).

### `sharedRoutes($module, $names, $isTaken)`

A route such as `/shop/{slug}` answers at every address of that form, so no page and no redirect could have one. With this they can, while nothing of the module is there:

```php
$modules->sharedRoutes('shop', 'shop.site.', fn (string $path): bool => Product::isAt($path));
```

`$names` is how the names of these routes start, and `$isTaken` says whether visitors find something of the module at a path. The controller gives every other request to `App\Http\Controllers\Site\PageController`, which answers with the page, the redirect or the 404 of the site. The [SEO check](#seo-check) then finds the links to what is not there. Without it a route with a placeholder blocks every page and redirect under its beginning, also those that no visitor ever finds there. Call it once for each part of the module that opens and closes on its own.

### `publicAddresses($module, $answer, $isTaken)`

Routes are registered without the database, so none can hold a word that somebody chooses in the panel. This answers such addresses when the request comes:

```php
$modules->publicAddresses('shop', PublicController::answer(...), PublicController::answers(...));
```

`$answer` gets the request and gives the response, or null for what is not of the module. It is asked for each address that no route answers, before the pages and the redirects of the site, so look at the form of the path before any query. `$isTaken` gets a path and says whether visitors find something of the module there: then no page and no redirect can get it, and the [SEO check](#seo-check) knows that a link to it leads somewhere. One for each module.

### `translations($module, $pathIn)`

Says where a [public page of the module](#a-public-page-of-the-module) is in another language, so that [`core/language-switch`](blocks.md#the-change-of-language) leads a visitor to the same product and not to the home page, the [hint about the language](site.md#languages) offers it, and search engines get its `hreflang`:

```php
$modules->translations('shop', fn (Page $page, string $language): ?string => Product::at($page->path)?->pathIn($language));
```

- `$page` is the page that a module gave to `App\PublicPage`, and `$language` one of the other languages of the site. For a link in the [header of the site](site.md#one-header-for-all-the-languages), which leads there too, it is a page with only its `path`. A page of the site has its [versions](pages.md#languages), and is never asked about.
- Every module is asked, and the first path counts. Answer `null` for a page of another module, for what visitors do not find in that language and for a page that belongs to one visitor, such as that of an order.
- It runs on the views of a page that has the block, once for each language, and of one in another language, once for each link to an address of no page. On a site with more than one language it also runs on every view of a page of a module, twice for each other language. When it throws, it counts as `null`, and the log says so once an hour.
- For `hreflang` the closure gets `true` as a third argument, which one that needs it can take. Answer `null` then for what visitors find and search engines may not list, as the category of articles that are all `noindex`. A page that has `noindex` itself is not asked about. The answers must agree: when a page names another, that one must name it too, or search engines ignore both.

### `measurement($module, $adapter, $script)`

Connects a tool that measures the visits. The events are [those of Narvi](blocks.md#measuring), and the adapter translates them, so no page or block names a tool.

```php
$modules->measurement('stats', CounterAdapter::class, __DIR__.'/../resources/js/counter.ts');
```

The class implements `Narvi\Core\Modules\MeasurementAdapter`:

| Method       | What it gives                                                                                                                                                                                                                                                                           |
| ------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `title()`    | The name of the tool. Visitors read it in the question about consent                                                                                                                                                                                                                    |
| `purpose()`  | `Purpose::Statistics` or `Purpose::Marketing`. With `Necessary` the tool is not loaded and the log says so: only the owner of a site can state that a tool needs no consent                                                                                                             |
| `schema()`   | The schema of the settings, in the subset of [props](blocks.md#blockjson)                                                                                                                                                                                                               |
| `settings()` | The settings, or `null` while the tool is not connected. **Every visitor can read them**: never a secret                                                                                                                                                                                |
| `hosts()`    | The sites that the browser talks to, for a `Content-Security-Policy`: Narvi sends none, and the panel shows this list to a site that does                                                                                                                                               |
| `names()`    | How the tool calls each event, by our name, such as `['cart_add' => 'add_to_cart']`. An agent reads it. An event that the tool does not get is not there                                                                                                                                |
| `leaves()`   | How the names start of what the tool leaves in the browser, such as `['_pk_']`: cookies, and entries of the local and the session storage. They are deleted when a visitor refuses or withdraws. Give also what it left with other settings than those of now: nobody else deletes that |

The script is a TypeScript file, which enters through the repository once [published](#publishing):

```ts
import type { MeasurementScript } from '@/lib/measure';

const start: MeasurementScript = (settings) => {
    // Load the tool here, from an address that is written in this file. It can be async.
    return {
        send: (event, page) => {
            if (event.name === 'cart_add') {
                // Tell the tool, in its words: event.fields.sku, page.address
            }
        },
        // Optional: the visitor withdrew. Send nothing more, not even while the page closes.
        stop: () => {},
    };
};

export default start;
```

- A page names a script only while its module is active and `settings()` gives some that match the schema.
- **The script is downloaded, and gets events, only after the visitor agreed to its purpose**, or when the owner of the site exempted the tool. The module that is the [consent policy](#consentpolicymodule-class) asks. Without one no tool is ever loaded.
- `page` is where it happened: `address`, `title` and `referrer`. **Give it to the tool in place of what the browser says**, which can hold an email or a code after the `?`: this address keeps only the `utm_` parameters of a campaign. On the first page `referrer` is only the site that the visitor came from.
- **A yes is for the settings of that moment.** After a change of what `settings()` gives, visitors are asked again and the tool waits.
- `load()`, `decimal()`, `products()` and `total()` of `@/lib/measure-tool` load the script of a tool, turn cents into the amount that most tools want (with the digits of `schemas/currencies.json`, the list of ISO 4217 that PHP reads too), and read the products of an event of a shop. Turn off what the tool measures by itself, such as each new address: Narvi already says it.
- What happened before the visitor agreed is not kept. The page on which they agree is sent as a `page_view`, and so is the product that it showed last, as a `product_view`.
- After a withdrawal the script gets `stop()`, what it `leaves()` is deleted, and the page is loaded again without it. No tool hears that this page closes. The same happens when the visitor goes on to a page that is not measured, only that nothing is deleted.
- The script is downloaded after the page has loaded, and the events wait for it.
- A script that cannot be reached or that throws writes to the console, and stops neither the page nor the other tools.
- The page that says "not found" and what the panel shows in a frame, such as the two versions of a page, are not measured.

`App\Measurement` is the same in PHP: `tools()` lists what is connected, `forPage()` is what a page gives to the browser, and `events()` is the list of events with their schemas.

### `consentPolicy($module, $class)`

How visitors are asked before a tool measures them. Only one module can add it, and `modules/measurement` does. The class implements `Narvi\Core\Modules\ConsentPolicy`:

| Method                       | What it gives                                                                                                                                              |
| ---------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `version()`                  | The version of the question. When it changes, an earlier choice counts no more and visitors are asked again                                                |
| `isExempt($tool, $settings)` | Whether the owner of the site stated that nobody needs to be asked about `<module>/<script>` with these settings. It counts only for a tool for statistics |

When it throws, the log says so and nothing measures the page.

### `integration($module, $name, $adapter)`

A service that an administrator connects in the panel, under **Integrations** (`/admin/integrations`), which asks for the password. The page and its menu entry are there only while a module that is on adds one.

```php
$modules->integration('stats', 'counter', CounterAdapter::class);
```

The class implements `Narvi\Core\Modules\IntegrationAdapter`:

| Method          | What it gives                                                                                                                                                                                                                                                                                                                                                                                                                      |
| --------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `title()`       | The name of the service. A group is in alphabetical order, so none is recommended                                                                                                                                                                                                                                                                                                                                                  |
| `description()` | What the site gets from it, in one sentence                                                                                                                                                                                                                                                                                                                                                                                        |
| `group()`       | `IntegrationGroup::Statistics`, `SearchEngines`, `Advertising`, `ProductFeeds` or `Payments`. A group without integrations is not shown                                                                                                                                                                                                                                                                                            |
| `visitorData()` | Which data of visitors goes to whom, such as "The address of each page that a visitor opens goes to Acme.". A person confirms this text each time they save. `null` when nothing about visitors leaves the site                                                                                                                                                                                                                    |
| `schema()`      | The settings, in the subset of [props](blocks.md#blockjson). **Agents read them**, and with `measurement()` every visitor: never a secret                                                                                                                                                                                                                                                                                          |
| `secrets()`     | What only goes in, by name: `['key' => ['label' => 'Key', 'hint' => '...', 'required' => false]]`. `hint` can be left out, and a secret is required unless it says otherwise. No secret has the name of a setting. When a setting says to which host the secret goes, name it: `'for' => 'address'`. With another value there the stored secret is deleted and typed again, so nobody has it sent to a host that an agent proposed |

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
- Implement `ReceivesMessages` too when the service sends messages to the site: `messagesAt()` is the whole address, and `messagesHint()` says what to do with it there. The panel shows both also before anything is connected, because a service often gives its secret only for an address. The module adds the route, without the group `web`, and **checks the signature of each message** itself.
- Implement `ChecksSecrets` too when a wrong secret can be known by its look, such as a public key in the place of the secret one, or when two secrets go together: `secretErrors($secrets, $saved)` gets those that were just typed and those that are stored, by name, and returns an error for each wrong one, without a part of it.
- `connected_at` is the moment since when the service is connected with its present secrets: typing one again moves it.
- An agent [reads the state and proposes settings](mcp.md#tools), never a secret. Nothing changes until a person saves them.
- **Disconnect** deletes the secrets and the state, and keeps the settings. A module that is turned off keeps its connections.
- One class can also be the adapter of [`measurement()`](#measurementmodule-adapter-script), with the same `title()` and `schema()`. Its `settings()` is then `null` until someone connects it: `return ($connection = Integration::connected('stats/counter')) === null ? null : (array) $connection->settings;`.
- The secrets are encrypted with `APP_KEY`. When that changes they are asked again.

### `images($module, $uses)`

Says which images of the [media library](media.md#where-an-image-is-used) the module uses outside the pages, such as the pictures of a product. The details of an image then name it under "Used in", the image is not deleted, and it is not in the list of those that nothing uses.

```php
$modules->images('shop', fn (): Collection => Product::query()->get()->map(fn (Product $product): array => [
    'name' => "product \"$product->title\"",
    'href' => route('shop.products.edit', $product, absolute: false),
    'holds' => $product->pictures,
]));
```

- Give one entry for each thing of the module. `name` reads well after "The", as in "The product "Chair" uses this image", and `href` is the screen of the panel that changes it, or `null`.
- `holds` is anything that `json_encode()` can write, with the addresses of the images somewhere in it. Count what was deleted and can come back.
- It is called each time a person opens the details of an image or deletes one: select only the columns that you need.

### `turningOff($module, $delete, $deleted, $stays, $notes)`

Deletes what must not stay while the module is off, in the transaction that turns it off. The schedule of a module that is off does not run, so personal data that it deletes after some days would stay without a limit.

```php
$modules->turningOff('stats', fn () => WaitingEvent::query()->delete());
```

Delete only that. What a person wrote or set stays, for when the module is turned on again.

The panel asks before it turns a module off, and says "Its data stays, and is there again when you turn it back on". When a person would miss something of what you delete, give the lists that take the place of that sentence. `narvi:modules:turn` prints them too.

```php
$modules->turningOff(
    'stats',
    fn () => WaitingEvent::query()->delete(),
    deleted: ['The events that still wait'],
    stays: ['The results'],
    notes: ['Nothing is measured.'],
);
```

- `$deleted` is what is deleted for good, `$stays` what is there again when the module is turned back on, and `$notes` what to know while it is off.
- Each item is a short text of its own: a thing in the first two, a sentence in `$notes`. A person reads them before a deletion that cannot be undone.
- They are texts of the panel that [the check cannot find](panel-language.md#where-the-translations-are): add each to a file in `lang/keys/`.

### `staysOn($module, $reason)`

Says why the module cannot be turned off at this moment, or `null` when it can. The Marketplace shows the text, and nothing changes. Use it only for what ends by itself, such as a visitor who is paying: an administrator must always be able to turn a module off a little later.

```php
$modules->staysOn('stats', fn (): ?string => Export::isRunning() ? 'An export is running. Try again in a minute.' : null);
```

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

- The page is an `App\Models\Page` that is **not saved**. It takes `path`, `title`, `seo_title`, `description`, `share_image`, `noindex`, `layout`, `appearance`, `language` and `blocks`, a list of blocks as a page stores them.
- Without a component the blocks are the content, and the module needs no build for it.
- A component is an Inertia page in the directory `site/` of [`pages()`](#pagesmodule-directory): `resources/js/pages/site/product.tsx` is `modules/shop/site/product`. It returns only the content, without header and footer, and has one `<h1>`. It gets its props and also
  `blocks`, which `<Blocks blocks={blocks} />` of `@/blocks/frame` shows. Its own props cannot take the name of one that every public page has, such as `title`, `header` or `images`.
- Show an image with `BlockImage`, as a block does: the sizes of every image of the library that is in the props are sent with the page. `lead` is the one to load at once. With blocks alone it is found.
- `app(PublicPage::class)->markdown($page)` answers with the blocks of such a page [as Markdown](site.md#pages-as-markdown), for a route such as `/articles/{slug}.md`. Ask `Site::current()->offersMarkdown()` first.
- With [server-side rendering](install.md#server-side-rendering) on, the first answer holds the content for readers without JavaScript.
- For an address where the module has nothing, call the controller `App\Http\Controllers\Site\PageController`, as above: it follows a [redirect](pages.md#redirects) or answers 404 as for any other.
- A closure of [`structuredData()`](#structureddatamodule-data) runs for these pages too, with a page whose `exists` is `false`.
- Add the address to the [sitemap](#sitemapmodule-addresses) yourself.
- `measured: false` is for a page whose address or content belongs to one visitor, such as that of an order: no measurement tool is loaded there. Mark it `noindex`, and answer with `Cache-Control: no-store`.

### The language of a page

A site can have [more than one](site.md#languages). Where a module meets it:

| Where                                                           | The language                                                                                                                                |
| --------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------- |
| The closure of [`source()`](#sourcemodule-name-answer)          | Its second argument                                                                                                                         |
| The closure of [`structuredData()`](#structureddatamodule-data) | `$site->language`: the site it gets is in the language of the page                                                                          |
| A [public page](#a-public-page-of-the-module) of the module     | `language` of the `Page` it gives. Without one it is that of the public pages around its path, so `/en/shop/chair` is in English like `/en` |
| Any path, such as that of a route                               | `Site::current()->languageOf($path)`                                                                                                        |
| A page of the site                                              | `$page->language ?? Site::current()->language`. The column is null for the language of the site                                             |
| All those of the site                                           | `Site::current()->allLanguages()`, that of the site first                                                                                   |
| The same page in another one                                    | [`translations()`](#translationsmodule-pathin) says where                                                                                   |

A form request of a module takes the messages for `required`, `email` and `max` from `app(PublicPage::class)->formMessages()`, in the language of the page that the visitor sent it from, and `too_many` for a limit. Other words of a module are props of its blocks, written on each page.

### A missing address

Not a method of `Modules`: listen to the event `App\Events\AddressNotFound` as to any other of Laravel.

```php
Event::listen(function (AddressNotFound $event): void {
    $referrer = request()->headers->get('referer');

    defer(fn () => MissingAddress::record($event->path, $referrer), always: true);
});
```

- It is sent when a visitor asks for an address of the public site and gets a 404. Not for a redirect, a 410, the panel, a client that asks for JSON, or a site without a home page.
- `path` has the form in which a [redirect](pages.md#redirects) is stored: decoded, with its capital letters, without the query. It can be longer than the 255 characters that a redirect takes. One that no redirect can hold, such as with a control character, sends nothing. Neither does one with 32 letters and digits in a row that is no word: it could be a secret, such as the address of a file of a module that is off.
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
`summaries`, `setup_steps`, `account_policy`, `consent_policy`, `structured_data`, `head`, `starter_pages`, `sources`, `page_tab`, `sitemap`, `measurement` and `integrations`. It exits with 1 when there is a problem: copies that are missing or old, a tool that does not extend `NarviTool`, the schema of an adapter that is not valid, a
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
- The error messages are in the [language of the page](#the-language-of-a-page) with the form, when `lang/<language>/site.php` exists, and otherwise in English.
- [Behind a proxy](install.md#behind-a-proxy) that is not in `TRUSTED_PROXIES`, all the visitors share one address, and the limit.

## The search engines module

`modules/seo` starts off. Once it is [on](#on-and-off) it adds four pages to the panel, the five tools in [mcp.md](mcp.md#tools-of-modules), structured data on the public pages, and two services to connect under [Integrations](#integrationmodule-name-adapter).

### SEO check

**SEO check** and the tool `seo_audit` give the same list. It reads the published pages, the header, the footer and the templates that are around one of them each time, with the titles of a template counted on each page inside it, composites included, and stores nothing. There is no score. On 1000 pages of about 50 blocks it took
1.6 seconds and 44 MB on a laptop.

| Rule          | Says that                                                                                                                 |          |
| ------------- | ------------------------------------------------------------------------------------------------------------------------- | -------- |
| `description` | A page has no description of its own, or that of another page                                                             |          |
| `title`       | Two pages have the same title for search engines                                                                          |          |
| `heading`     | A page has no heading of level 1, or skips a level. One that a template skips is named once, with the template            |          |
| `link`        | A link leads to no published page, redirect or other address of the site. Other sites are not asked                       |          |
| `orphan`      | No page, header or footer leads to the page, nor the change of language in one of the last two. The home page is left out |          |
| `alt`         | An image has an empty alternative text                                                                                    | question |
| `telephone`   | A link calls another number than that of the facts                                                                        | question |
| `about`       | The facts name no published page about who runs the site                                                                  | question |
| `contact`     | There is no contact page in the facts, no contact form on a public page, and no link to an email address or a number      | question |
| `review`      | The day to check a page again has come                                                                                    | question |
| `author`      | An article names no author. From [the articles module](#the-articles-module), while it is on                              | question |
| `module`      | The rules of another module failed, and are not in the list                                                               |          |

A question may be right as it is. A page with `noindex` is not asked for a description, a title or a link to it. `core/heading`, `core/styled-text` and `core/card` count as headings, and so does a primitive block of a module or of the site with a prop named `level`, which is that of the title it writes.

Another module adds its own rules when it listens to the event `Narvi\Seo\Auditing`. Without this module the event is never sent, so the listener needs nothing else:

```php
Event::listen('Narvi\Seo\Auditing', function (object $audit): void {
    // Links that the pages do not store, such as those of a block with live data.
    $audit->linked('/articles');
    // The types of the blocks that visitors see, composites expanded. So modules/contact says that there is a form to write with.
    if (isset($audit->types['shop/question'])) {
        $audit->canWrite();
    }
    // The links to what is not a page, by path. Only the module knows that nothing is at one of its addresses.
    if (isset($audit->elsewhere['/shop/deleted'])) {
        $audit->leadsNowhere('/shop/deleted');
    }
    $audit->add(new Violation("page $page->path", '', 'author', 'Who wrote this article?'), $page->id, isQuestion: true);
});
```

The panel shows the findings of a page together. Of a question it puts the first sentence in bold. For another finding give `add()` a short `name` and a `text` to show under it, or it shows the whole message.

### Missing addresses

The paths that visitors asked for and did not find, from [the event of the core](#a-missing-address), with how many times, the first and the last one, and the path of the page of this site that led there. It keeps no IP address, no
browser and no query, and is written after the response. **Create redirect** opens the form of the Site page with the path filled in, for administrators.

- What programs look for in every site, such as `/wp-login.php` or `/.env`, is left out, and so is an address longer than 255 characters.
- It holds 1000 addresses. Beyond them the 500 asked for the most stay, and of the others the one not asked for the longest goes, so a new one always gets in. One that nobody asks for in 90 days is deleted by the [scheduler](install.md#requirements).
- An address with a public page or a redirect that works by now is not shown. When a draft has the path, or the page that its redirect leads to is a draft, the list names the draft and offers no redirect: publish the page.

### Page reviews

An approved user gives a page the day by which to check it again. When it comes the dashboard counts the page, and **Still right** gives it another day. Nothing of the page changes: not its content, its history, or the date it was changed.
The day is in a table of the module and visitors never see it. A draft is not counted.

### Business facts

One record, which administrators change: the kind, the name, the legal name, the tax number, the address, the position, the telephone, the email, the opening hours and the days with others, the official profiles, and the pages about the business, for contacts and on how it works. A page is
stored by its id, so it can move. The panel offers the published pages, and still shows one that was chosen and is a draft or deleted by now. An agent reads the facts before it writes them in a text, and changes them with a token of the scope `admin`.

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

## The articles module

`modules/articles` starts off. **An article is a page with one more row**, in the table `articles`: its text, path, history, trash, languages and tools are those of any page. Its [blocks](#what-visitors-see) show the fields to visitors.

| Field                        | What it is                                                                                                                                                                                                                 |
| ---------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `author_id`                  | Who wrote it. An article without one is saved, and the SEO check asks                                                                                                                                                      |
| `published_on`               | The day it was first published. Left empty, it is the day the page becomes public, written once: hiding the page and showing it again does not make it look new. Also when the page became public while the module was off |
| `updated_on`                 | The last day on which what it says changed. **Only somebody who says so changes it**: no save of the page does. `updated_at` is for the machine                                                                            |
| `reviewer_id`, `reviewed_on` | Another author who checked it, and the day. One needs the other                                                                                                                                                            |
| `sources`                    | Titles and addresses, up to 50, in the order in which visitors read them                                                                                                                                                   |
| `template`                   | `default`: the page is inside the [template](#the-template) of the site. `custom`: the page holds everything. It is not the `layout` of the page                                                                           |
| categories                   | Up to 20                                                                                                                                                                                                                   |

**Articles** (`/admin/articles`) lists the pages that are articles, drafts included: first those without a day, then the last published. A row opens the builder of the page. **New article** asks for a title and a path, for the language where the site has more than one, and if you want for the author and the categories. It suggests a path from the title, such as `/articles/spring-roses`, with the [words of the site](#the-addresses), until somebody types one. It makes an empty draft page and its article in one transaction, inside the [template](#the-template), with the rules of any new page, and opens the builder. A page that is already there becomes an article in its builder.
An agent does the same with [`create_article`](mcp.md#tools-of-modules), which also takes the blocks and all the fields.

A day that has not come is refused, and so is an update before the publication. The days are in UTC when Narvi fills them in.

**Authors** (`/admin/articles/authors`) have a name, a role, a text on what they know, qualifications, subjects, a picture of the library, public profiles and the page of the site about them, stored by its id. One is a real person, or an organization for texts that nobody signs. **An author is not a user of the panel**, and
nothing makes one from an account. One that an article names cannot be deleted. **Article categories** (`/admin/articles/categories`) have a name and a `slug`, which stays when the name changes. Every approved user changes all of this, as the pages. Only administrators change the [addresses](#the-addresses).

In the builder the fields are in the **Page** tab, under **Article**, and are saved apart from the page: at once, also on a public page. **Not an article** deletes the fields and leaves the page.

- The revision is that of the article, and is 0 for a page that is not one. The first one of an article is a large number that comes from the clock, so what was read before **Not an article** never fits the article that is made after it. A change of the fields adds nothing to the history of the page, and restoring an old state of the page leaves them.
- A translation that starts from an article, in the panel, with `translate_page` or with `translation_of`, is an article too, with the same author, sources, categories and choice of the template. Its days are its own, and nobody has reviewed it.
- Where [a person publishes](mcp.md#a-person-publishes), an agent changes neither the fields of a public page, nor an author or a category that a public article names, nor an author whose page is public or becomes a public one.
- In the code: `Article::public()` gives those whose page visitors can open, and `Article::write()`, `Author::write()` with `saveAt()`, and `Category::saveAt()` are the only ways to write. A block that shows an author or a category anywhere else must count in their `isPublic()`.

### The template

The site has one [template](site.md#templates-of-pages) for its articles, `articles/article`. Each article chooses in the field `template`, which the panel calls **Layout**:

- **Template of the site** (`default`): the page holds only the content, and the title, the byline, the picture, the sources and the author come from the template. Change the template once, and every article that uses it changes.
- **Custom** (`custom`): the page holds everything, also its title and its byline, and nothing goes around it but the header and the footer.

Who gets what, when nobody chooses:

| The article                                                           | Its choice                                     |
| --------------------------------------------------------------------- | ---------------------------------------------- |
| Made with **New article**                                             | `default`                                      |
| Made with `create_article`                                            | `default`, or `custom` with the layout `blank` |
| A page that becomes an article, in the builder or with `save_article` | `custom`, because it has a title already       |
| A translation                                                         | That of the article it starts from             |
| There before the template existed                                     | `custom`, so nothing about it changed          |

- Administrators change the template under **Template** in the menu, in the builder, and an agent with `templates` of `save_site`. Until somebody saves one, the site has one with the categories, the title, the author and the days, the picture, the content, the sources and the author. Its words are in English and in Italian, and in English for the other languages.
- A change of the choice is public at once, as the other fields, and copies nothing. An article that goes to `custom` needs a title and a byline of its own: the `warnings` of `save_article` say when it has no title, and nothing says that it has no byline. One that goes to `default` has to lose them, or visitors read them twice: Checks and the `warnings` of the tools say so.
- On a page with the layout `blank` the choice has no effect.
- While the module is off, the articles with `default` show only their content, without a title. The panel says it, with those articles, before the module is turned off. The choices and the template stay for when it is on again.

### What visitors see

| Block              | What it shows                                                                                                                                                                        |
| ------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `articles/byline`  | On an article: the author, the days, who reviewed it, and its categories, each with a link. `part` shows only the `people` or only the `categories`                                  |
| `articles/sources` | On an article: its sources. One without `https://` is a text with its address, not a link                                                                                            |
| `articles/author`  | On the page about an author, or on a translation of it: that person. On a page that several authors name: all of them. On any other article: who wrote it                            |
| `articles/title`   | The title of the page, with `level` 1 or 2. For the template                                                                                                                         |
| `articles/picture` | The share image of the page, with its alternative text from the library. For the template                                                                                            |
| `articles/list`    | The public articles in the language of the page, by category, number and order. It never lists the page it is on. With `paging` each part has an address, such as `/articles?page=2` |

- The SEO check counts the links that these blocks and the pages of the categories show, also those in the header and the footer, and reports a link to a category without public articles.
- They have [live data](blocks.md#blocks-with-live-data): the page stores what to ask for. So a list changes when an article is published, and moving a block changes no day. An empty field shows nothing, and a block with nothing to show is left out.
- The words of the blocks, such as "Published", are props with an English default. The days are written in the language of the page.
- **Search engines are told only what a block of the page, or of the template around it, shows**, from the same row: the author and the days with an `articles/byline` that shows the `people`, `articleSection` with one that shows the `categories`, `citation` with `articles/sources`, and `reviewedBy` and `lastReviewed` on the `WebPage`. All that is known of an author, such as `sameAs`, goes only where `articles/author` shows it. The page
  about one author is then a `ProfilePage`. An article without these blocks is still an `Article`, with its title. Its `og:type` is `article`.
- **Each category has a page** at `/articles/category/<slug>`, and at `/en/articles/category/<slug>` for another language of the site, or with the [words that you choose](#the-addresses), while a public article in that language is in it. It is in the sitemap, and as Markdown with `.md` at the end. It hides a page of the site at the same address. It has `noindex` when all its articles have it.
- **RSS** is at `/articles/feed.xml`, and at `/en/articles/feed.xml` for another language, or under the word that you choose: the 50 newest articles without `noindex`, with their description and not their text. The public pages name it in their head once it has an article.
- Nothing is at `/articles` until you make a page there: `narvi:starter` adds a draft with a list and a link to the feed. It is always at `/articles` and links to `/articles/feed.xml`, whatever words the site has: change its path in the builder, and the link leads on.

### The addresses

**Addresses** (`/admin/articles/addresses`, for administrators) has two words for each language of the site: the one for the articles, `articles` at first, and the one for the categories, `category` at first. With `articoli` and `categoria` a category is at `/articoli/categoria/<slug>`, the feed at `/articoli/feed.xml`, and a new article gets a path under `/articoli/`. The language stays in front, as for the pages, so two languages can have the same words.

- **No word moves a page.** The articles and the page that lists them keep their path until somebody changes it in the builder.
- The old addresses of the categories and of the feed answer with a 301 to the present ones, in one step also after several changes: the setting keeps every pair of words that a language had, and the address is made from the present pair. A public page or a redirect that was already at an old address wins, and a draft there does not. A new one is refused while the old address still leads somewhere: that of the feed always, that of a category while it has public articles. A category without public articles is sent nowhere.
- A word has the letters of a segment of a [path](pages.md), up to 40. The word for the articles cannot be the code of a language of the site, nor the first word of a route or of a file in `public/`: what Narvi and the modules that are on answer. A module that is turned on later is not looked for, and its own routes answer first.
- Words are refused when the page of a category, also of one without articles, would hide a page of the site or a draft. A page anywhere else under the word is no problem, and neither is a redirect: the category or the feed then takes its place. Words that do not change are not checked again.
- It is stored in the settings under `articles.addresses`, and `Addresses` is the only class that makes or reads an address of the module. An agent reads them with `list_article_categories` and cannot change them.

## The measurement module

`modules/measurement` starts off. It has the [tools](#the-tools) that an administrator can connect, and asks visitors before one of them measures them. None is connected by itself, and **while no connected tool needs a yes, visitors see neither the question nor the button**.

| Block                 | What it shows                                                                                                                                                                                                                                                                               |
| --------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `measurement/consent` | The question, over the page and first for the keyboard, so nothing moves. **Refuse** and **Accept** look the same and take one press each. With tools for both purposes, visitors can also tick one of them. Nothing is ticked before, but what they already agreed to for every tool in it |
| `measurement/choices` | A button that opens the question again, to change or withdraw the answer                                                                                                                                                                                                                    |

Put both in the footer of the site, and in that of each language that has its own. A page that hides the footer needs them too. In the builder they show an example that stores nothing.

- **Purposes**: `necessary`, `statistics` and `marketing`. Visitors are asked about the last two, and only for those that a connected tool has.
- **The choice** is in the cookie `narvi_consent` for 180 days, as JSON: `version`, `date`, the `purposes` that the visitor agreed to, the `tools` that the question named, each as `<name>@<version of its settings>`, and `signal`, which is the next point. The server stores nothing about it. Visitors are asked again when the words or the policy page change, when another tool is connected, and **when the settings of a tool change**, such as the recordings of PostHog or the address of Matomo: until they answer, that tool waits. The settings that only the server reads do not count.
- **A browser that sends Global Privacy Control or Do Not Track has already refused**: the question does not come by itself. Its visitor can still open it with the button and agree. A signal that is turned on after a yes takes the yes back, and what the tools left is deleted. The server reads the same signals, `Sec-GPC` and `DNT`. A tool that the owner signed as exempt is the exception: it needs no yes, so it also measures these browsers.
- **A refusal, now or later, deletes** the cookies and the storage entries that the tool said it leaves. A page cannot delete a cookie of another site, one that only the server reads, or one for a path other than `/`. Another tab that is open keeps the script it loaded until it is closed or loaded again, but Narvi gives it no more events.
- Without JavaScript nothing measures, so nobody is asked, and the button is not shown: its place stays empty.

**The panel** (`/admin/measurement/consent`) is for administrators and asks for the password. It has the words of the question in each language of the site, the policy page, which the question links in the language of the visitor, and the connected tools with what they leave and the sites they talk to. Without other words the question is in English or in Italian.

- **A tool that needs no consent**: an administrator states it there, for a tool for statistics only, with a dialog that they sign. The name of the account and the date are kept. The statement is for the settings of that moment: after a change of them visitors are asked, until somebody signs again. Nothing exempts a tool by default, and advertising always needs a yes.
- **Whether a tool needs consent, and what the policy must say, is a legal choice of the owner of the site.** Narvi keeps the choice and does not judge it: neither the words nor the defaults are legal advice.
- No tool of the MCP server changes any of this. `measurement_list_events` only [reads](mcp.md#tools-of-modules) the events and the connected tools.

### The tools

A person connects each one in **Integrations**, and confirms which data of visitors goes to whom. An agent can only [propose](mcp.md) the settings. None is recommended, and a page loads only those that are connected.

- The settings in the table reach the browser of every visitor. The property ID of Google Analytics, the domain of Plausible and the project ID of PostHog stay on the server: they are only for the [results](#results).
- All but Google Ads can have a key, which is a secret: for the results, or for the [events from the server](#events-from-the-server). It is never shown again, and no tool of the MCP server takes one.
- The key of Matomo, Plausible and Umami is for the server at that address. When the address changes it is deleted, and a person types one for the new.

| Tool                 | Settings                                                                          | Without consent, if the owner signs                                                                        |
| -------------------- | --------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------- |
| Google Analytics     | The measurement ID                                                                | Can be signed, but it always leaves the cookies `_ga`                                                      |
| Matomo               | The address, the number of the site, `cookies`                                    | Without `cookies` it leaves nothing new and does not read the features of the browser                      |
| Plausible            | The address, the name of the script, such as `pa-AbC123`                          | It leaves nothing                                                                                          |
| PostHog              | The region (`eu` or `us`), the project key, `cookies`, `recordings`               | Without `cookies` it leaves nothing new. PostHog must have its cookieless mode on, or it drops every event |
| Umami                | The address, the ID of the site                                                   | It leaves nothing                                                                                          |
| Google Ads           | The conversion ID, a label for forms, for contacts and for orders, `personalised` | Never                                                                                                      |
| Meta                 | The ID of the pixel                                                               | Never                                                                                                      |
| OpenAI (ChatGPT Ads) | The ID of the pixel                                                               | Never                                                                                                      |
| TikTok               | The ID of the pixel                                                               | Never                                                                                                      |

That a tool leaves nothing in the browser does not mean that it needs no consent.

| Event            | Google Analytics | Matomo    | Plausible              | PostHog, Umami  | Google Ads                     | Meta               | OpenAI                 | TikTok             |
| ---------------- | ---------------- | --------- | ---------------------- | --------------- | ------------------------------ | ------------------ | ---------------------- | ------------------ |
| `page_view`      | `page_view`      | page view | `pageview`             | their page view | `page_view` (1)                | `PageView`         | `page_viewed`          | page view          |
| `contact_click`  | `contact_click`  | event     | `contact_click`        | the same        | conversion (2)                 | `Contact`          | custom `contact_click` | `Contact`          |
| `outbound_click` | `click`          | outlink   | `Outbound Link: Click` | the same        | -                              | -                  | -                      | -                  |
| `file_download`  | `file_download`  | event     | `File Download`        | the same        | -                              | -                  | -                      | `Download`         |
| `form_sent`      | `generate_lead`  | event     | `Form: Submission`     | the same        | conversion (2)                 | `Lead`             | `lead_created`         | `SubmitForm`       |
| `product_view`   | `view_item`      | event     | `product_view`         | the same        | `view_item` (1)                | `ViewContent`      | `contents_viewed`      | `ViewContent`      |
| `cart_add`       | `add_to_cart`    | event     | `cart_add`             | the same        | `add_to_cart` (1)              | `AddToCart`        | `items_added`          | `AddToCart`        |
| `checkout_start` | `begin_checkout` | cart      | `checkout_start`       | the same        | `begin_checkout` (1)           | `InitiateCheckout` | `checkout_started`     | `InitiateCheckout` |
| `purchase`       | `purchase`       | order     | `purchase`             | the same        | conversion (2), `purchase` (1) | `Purchase`         | `order_created`        | `Purchase`         |

(1) Only with `personalised`. (2) Only with its label. In Plausible each name must also be a goal of the site before it shows.

- **What a tool measures by itself is off**: clicks, pages, recordings, errors. Only the events above leave the page, with one exception seen in a trial: the script of Google Analytics also sends its own `user_engagement`, the time a page was used. Two things are only in the panel of the tool, so its owner turns them off there: "Enhanced measurement" of Google Analytics, which counts pages, links and files a second time, and "Automatic advanced matching" of Meta, OpenAI and TikTok, which reads what visitors type.
- **Recordings** of PostHog are off, and need `cookies`. The setting says what they collect: what a visitor sees and does, so also the **whole address** of each page, with what follows the `?`.
- **PostHog** reads the address in many properties, such as `$pathname` and `utm_term`. Narvi removes them all and gives its own.
- **Meta and TikTok read the address of the page by themselves**, with what follows the `?`, and Narvi cannot change it. The others get it without, but for the recordings of PostHog.
- **Google** ([consent mode](https://developers.google.com/tag-platform/security/guides/consent)): the four signals start as denied. Google Analytics grants `analytics_storage`. Google Ads grants `ad_storage` and `ad_user_data`, and `ad_personalization` only with `personalised`. The script itself loads only after the yes, so Google gets no signal from who refused.
- **An address** that a person types (Matomo, Plausible, Umami) must begin with `https://` and holds no code. The browser of each visitor runs the script that this server gives, so connect only a server that you trust.
- **Test** sends an event to Matomo, which counts as one visit. For the others it asks for the script or the settings that a browser would, and counts nothing. Plausible and PostHog say whether the code is right. Google, Meta, OpenAI and TikTok, and Umami for its ID, answer the same to a wrong one, and the panel says so.

### Results

Once a day, at 05:30, the scheduler reads what the statistics tools counted, and keeps it for 180 days. A person adds the key under Integrations, in the settings of the tool:

| Tool             | What it needs                                                                                                  | What it says for each page |
| ---------------- | -------------------------------------------------------------------------------------------------------------- | -------------------------- |
| Google Analytics | The property ID, and the JSON key of a service account that is a viewer of the property                        | Every event                |
| Matomo           | An auth token                                                                                                  | Page views                 |
| Plausible        | The domain, and a key of the Stats API, which in the cloud needs the Business plan. Goals for the other events | Every event with a goal    |
| PostHog          | The project ID, and a personal API key with "Query Read"                                                       | Every event                |
| Umami            | An API key of Umami 3                                                                                          | Page views                 |

The panel shows them on the page **Results** and beside each published page in the builder, and an agent reads them with [`measurement_results` and `measurement_changes`](mcp.md#tools-of-modules).

- They are counts of the events of Narvi, and not of people: page views add up over days and pages, and visits do not.
- **Each tool keeps its own numbers.** They are never added, and those of two tools are never compared.
- **A day before the tool counted anything has no number**, and is not a 0. A new tool shows the days since its first number, and compares only once there are enough of them. It is the same while a service refuses to give the earlier days.
- The last 28 days stand next to the 28 before, and the 7 days after a change next to the 7 before it. "No clear change" means that chance alone can explain the difference: less than twice the square root of the sum of the two. A clear difference does not say what caused it.
- **Visitors who did not agree are missing**, unless the owner stated that the tool needs no consent. How many are missing changes with the words of the question, so a jump on such a day is not a change of the visits.
- What changed comes from the history of the pages and of the site. Changes of a draft are left out, and so are the settings that neither visitors nor search engines meet, such as who may publish. A page that went to the trash is listed, and disappears with its earlier changes once it is removed for good. The history keeps the last 50 changes of each page.
- **A page has the numbers of the days on which it was at an address**, also before it moved without a redirect. Its first address counts from before Narvi knew it too, for a site that had the same tool before, but never from days when another page was there. A page that was removed for good is not known any more.
- The first reading asks for 30 days, and each later one for more, up to 56. The last 3 are read again, because the tools correct them.
- What a tool counted without a page, such as the "Others" of Matomo and the "(other)" of Google, is only in the numbers of the site.
- When a tool does not answer, the last numbers stay with their days, and the panel says why. After a change of the site that it counts, the old numbers go away.
- The property ID, the domain and the project ID are for the server only: visitors do not get them.

### Events from the server

Some browsers block Meta, OpenAI and TikTok. With a key of their API for events in the settings of the tool, the server says too that a form was sent, with the id that the browser gives, so the tool counts it once.

- **The same choice counts.** The server reads it from the cookie `narvi_consent` that comes with the form. Without a yes for that tool, for that purpose and to the present question, nothing is kept and nothing is sent.
- Spam is never said. Whoever sent it gets the same answer as the others.
- The tool gets what its script already gets in the browser: the page without its query, the IP address, the browser, and the tool's own cookies. **Never what the visitor wrote**, also not hashed. The panel says so before a person connects the tool.
- Nobody waits for the tool. The event is kept encrypted, and the scheduler sends it within a minute, so it needs no queue worker. After an error it tries again for about 13 hours, five times in all. What it knew of the visitor is then deleted, also when it was sent. Its id stays 30 days, so that nothing is sent twice. A tool that refuses holds up no other. When the module is turned off all of it is deleted, and what waited is never sent.
- **Test** does not try this key, because a test would count, and says so. The first error of a real event shows in the panel.

### An event that the server confirms

A module that takes a form, or an order, says it with `App\Measurement`. It names no tool, and it does nothing without one:

```php
$measurement->confirm('form_sent', ['form' => '/contact/messages'], $measurement->visit($request), $id = (string) Str::uuid());
Inertia::flash(['sent' => '/contact/messages', 'sent_id' => $id]);
```

`BlockForm` gives `sent_id` to the tools of the browser. Call it once the form is really accepted, and never for spam.

An order is paid later, and a payment service says so without the visitor. A shop does this:

1. In the request in which the visitor orders, `$visit = $measurement->visit($request)`. Store it with the order in a column with the cast `encrypted:array`: it holds an IP address and cookies. It is `null` when no tool may hear of it: one that the visitor agreed to, and that takes events from the server with the key that it needs.
2. When the payment is confirmed, and after the transaction is committed: `$measurement->confirm('purchase', ['order' => $order->code, 'items' => [['sku' => 'CHAIR-1', 'quantity' => 2, 'value' => 12900]], 'value' => 25800, 'currency' => 'EUR'], $visit, $order->code)`. Amounts are in cents.
3. Empty that column. Do it also for an order that is never paid.
4. On the page that thanks for the order, call `measure('purchase', ..., order)` with the same `order`, as `modules/shop/resources/js/pages/site/thanks.tsx` does. Its code is the id for the tools, so the order counts once.

- A form that does something else than sending a message says so with `measured` in the flash: `['name' => 'cart_add', 'fields' => ['sku' => 'CHAIR-1', 'quantity' => 1, 'value' => 12900, 'currency' => 'EUR']]` is sent in place of `form_sent`, and `null` sends nothing.
- `confirm()` takes only `form_sent` and `purchase`, with the fields of `schemas/events.json`. It never throws: a wrong field goes to the log, without its value.
- The same id said twice is sent once, so a payment service may repeat itself.
- It sends `App\Events\EventConfirmed`. A module that listens writes with `defer()` and calls no service: somebody is waiting for the answer.
- An adapter whose service takes events from the server implements `Narvi\Core\Modules\ServerMeasurementAdapter` in place of `MeasurementAdapter`: `hearsServer()` says whether it can now, such as once its key is there. For the others `visit()` keeps nothing.
- An event carries the time at which `confirm()` was called. What is older than 7 days is given up, because Meta and OpenAI refuse it.

## Taking money

`modules/payments` (`Narvi\Payments`) is what the modules that take money share: Stripe and PayPal, their messages, and one engine for the payments and the refunds. It is no module and has no switch, and **it adds nothing until a module that is on says that it takes money**. The shop and the bookings do. It knows no order and no
other thing that is sold.

A module that takes money has two tables of its own, with the columns of `shop_payments` and `shop_refunds` and a real foreign key to what it sells, and two models that extend `Narvi\Payments\Payment` and `Narvi\Payments\Refund`. Copy `Narvi\Shop\Payments\Payment`. In `boot()`:

```php
$this->app->make(Providers::class)->serve('acme', AcmePayment::class);
Event::listen(PaymentChanged::class, AcmePayments::heard(...));
```

| Method of the payment | What it does                                                                                                                                                                                     |
| --------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `asked()`             | An `Asked`: the language, what it is for, the email, the paths to come back to, an address of delivery, whether [Klarna](#klarna) may pay it, and whether what takes days is left out (`atOnce`) |
| `payable()`           | What is paid for, **locked before any payment**, so that everybody locks in the same order                                                                                                       |
| `keep()`              | Asked before the money is taken. It is a promise and no question: with true the pieces or the place are held for ten more minutes at least. With false nothing is taken                          |
| `found()`             | Writes a refund that somebody made on the site of the provider                                                                                                                                   |
| `siblings()`          | All the payments for the same thing, the newest first: money is taken only for the newest                                                                                                        |
| `refunds()`           | Those of this payment                                                                                                                                                                            |

| Method of the engine                          | What it does                                                                                                                                                                                                                                          |
| --------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `Payments::add()`, then `start()`             | Writes a payment, in the transaction that writes what is sold, and after the commit asks for the page on which one pays. The page is open for 31 minutes: hold what you sell for longer                                                               |
| `Payments::settle()`                          | **The only way to a paid payment.** It asks the provider, and never believes a browser or a message, so call it as often as you like. `ask()` is the same for a page that a visitor loads again                                                       |
| `Payments::close()`, `isOver()`               | Makes sure that nobody can pay any more, and says whether the page is closed for 15 minutes when the provider does not answer                                                                                                                         |
| `Payments::checkAll()`, `Refunds::checkAll()` | For the schedule of the module, every five minutes, each in `rescue()`. A row that goes wrong stops no other                                                                                                                                          |
| `Refunds::refuseUnlessPossible()`, `send()`   | Write the refund yourself, with what it stands for, after the first, and call the second after the commit. Without an answer the same refund is asked for again, and never a second one. `done()` is for money that a person gave back in another way |
| `PaymentMessage::tidy()`                      | For the daily schedule: deletes the messages of 90 days ago                                                                                                                                                                                           |

The engine says what happened with **one event, `PaymentChanged`, inside the transaction that writes it**, with `payable` and `payment` locked. A listener looks first whether `payment` is of its own model, writes what follows, and asks no service: when it throws, all of it is undone and tried again. `DB::afterCommit()` is for
the rest.

| `news`                     | When                                                                                                |
| -------------------------- | --------------------------------------------------------------------------------------------------- |
| `Processing`               | The money is on its way, for the first time                                                         |
| `Paid`                     | What was asked for arrived, also late: `was` says what the payment was before                       |
| `Failed`, `Cancelled`      | The provider refused it, or its page ended without money                                            |
| `Review`                   | Another amount or currency arrived, or money of a test. **It never pays**, and a person looks at it |
| `Refunded`, `RefundFailed` | With `refund`. One that was done can fail later. `isFirst` is false when it had been done before    |
| `Disputed`                 | The buyer asked their bank or the provider for the money                                            |
| `Unreachable`              | Nobody could be asked for a day, about the payment or about `refund`. Said at each try              |

A message that comes twice, late or never changes nothing: it only makes the server ask, and what was said once is not said again.

- **The names say "shop"**, from when only the shop took money: the integrations `shop/stripe` and `shop/paypal`, the address `/shop/payments/<provider>/messages`, which owners typed at Stripe and PayPal, and the table `shop_payment_messages`. They work the same while the shop is off, and do not change.
- **A message about a payment of a module that is off** is taken as one of another site with the same account, when another module that takes money is on: it is answered with 200, and taken only when somebody sends it again from the site of the provider once the module is on. When the module is turned on again, its schedule asks about each payment and refund that was open. Only a dispute, or a refund that somebody made at the provider in
  the meantime, is not known here. When no such module is on the address does not exist, and the provider tries again for some days.

### A payment provider

A class that implements `Narvi\Payments\PaymentProvider`, added with `app(Providers::class)->add('acme', AcmeProvider::class)`. Its keys are those of the integration `shop/acme`. `HostedProvider` has what Stripe and PayPal share. `hear()` checks the signature of a message and says which payment or refund it is about. `look()` says with `mayStillPay` that somebody can be on a page behind its own, such as that of Klarna: the schedule then asks about the payment each hour until 4 hours after the page closed, also when what was sold has ended.
`modules/payments/tests/PretendProvider.php` is the one for the tests, and never runs on a site.

`capabilities()` says what it can do, and nothing else is taken for granted:

| `Capabilities`                               | Stripe                   | PayPal                                                            |
| -------------------------------------------- | ------------------------ | ----------------------------------------------------------------- |
| `hostedPage`: a page of its own              | Yes                      | Yes                                                               |
| `takesByItself`: `capture()` is never called | Yes                      | No: the visitor agrees, `keep()` answers, and the server takes it |
| `holdsForLater`: takes the money days later  | Not built                | Not built                                                         |
| `closesPage`                                 | Yes                      | No, but nothing moves without `capture()`                         |
| `refunds`, `refundsInPart`                   | Yes                      | Yes                                                               |
| `canBeSlow`: means of payment that take days | Yes                      | No, Narvi asks for those that pay at once                         |
| `canRefuseSlow`                              | Yes, by the name of each | Not needed                                                        |

With `atOnce` a payment is refused by a provider that can be slow and cannot leave that out, and `Refunds` refuses what a provider cannot give back.

`Providers::label()` is what a visitor reads who chooses how to pay, and `Providers::paidWith()` what one reads of a payment that was made. `Providers::CURRENCIES` are those that both services take with two decimals.

### Klarna

Klarna is **a choice of its own beside the card**, and no provider: `Klarna::NAME` in the form of a visitor is a payment of Stripe with the `method` `klarna`, with the keys, the messages and the refunds of Stripe. Its page of Stripe takes Klarna alone, and that of the card everything but Klarna. Klarna can also be chosen inside of [Link](https://docs.stripe.com/payments/link/klarna), but only by buyers in the United States, where it takes only US dollars. So the page of the card hides Link from who pays in US dollars and may not use Klarna, and from nobody else. When Stripe leaves no Klarna on the first one, that payment fails before anybody is sent there. Whom Klarna refuses goes back to what they are buying, and chooses the card there. The setting `klarna` of the integration `shop/stripe` says whether it is offered: `yes`, `no`, or none in a connection of 0.2.0, where the Dashboard of Stripe decides until somebody saves the settings.

`Klarna::offers($stripe, $fits, $currency, $country)` gives the answer for `Asked::$klarna`. **The module says whether what it sells fits**, and never the browser. The rest is checked there:

| What must be true for a yes                                                                                 | Who knows it |
| ----------------------------------------------------------------------------------------------------------- | ------------ |
| The setting is `yes`                                                                                        | `Klarna`     |
| The Dashboard of Stripe does not say that Klarna is off. It is asked once an hour, and not known is not off | `Klarna`     |
| The currency is one of Klarna, and the country of the buyer, when it is known, uses it with Klarna          | `Klarna`     |
| No company buys, the whole price is paid, and it is sent or done soon                                       | The module   |
| The amount is one that Klarna takes in that country, and Klarna accepts the buyer                           | Stripe       |

Offer the choice only with `true`: `Providers::choices($connected, $language, $klarna)` gives what a visitor can choose between, and with `true` the names that a form may send. Ask again when the form comes, and refuse Klarna with the word `no_klarna` when it no longer fits: never take the card in its stead. `Payments::add()` takes the choice, `Providers::behind()` says which provider takes its money,
and `Payments::start()` looks once more at what was written, and then asks for no page. With `null` nobody chose: Klarna is no choice, and the page of the card is asked for as in 0.2.0, so the Dashboard decides. A module that must never offer it by accident passes `Klarna::offers(...) === true`. Never ask another price for it, and write its name in words only.

When a payment is paid, Stripe is asked with what, and `method` of the payment is then what it says, such as `card`. That question may fail, and changes nothing about the money. Give `method` to `Providers::paidWith()`: without it only the name of Stripe is said. The table of the payments of a module needs the column `method`, a text that may be null.

### Who sells

`Narvi\Payments\Seller` knows who sells, for every module that sells something: the name and the address, the country, the legal pages, a sentence on the VAT and for how many years names are kept. It is stored in the setting `shop.selling`, where the shop has more of its own: `Seller::change()` leaves that as it is.

- `current()`, `knows()`, `pages($language)`, `hasPages([...])` and `terms($language, [...])`, the text that a buyer accepts.
- A form sends back `RevisionConflict::seen(Seller::current())`, and `change()` refuses it when somebody saved in the meantime, also in another module.

### Mails that wait

`Narvi\Core\Mails\WaitingMail` is a mail that is written in the transaction that makes it necessary, and that the schedule sends: nobody waits for a mail server, and nothing fails because of one. Copy `Narvi\Shop\Mails\Mail`: a table of its own with the columns of `shop_mails`, `letter()` with what to send, and `counters()` with the table that keeps when it last ran. Call `sendAll()` each minute. After five more tries within about 13 hours a mail has failed, and `sendAgain()` starts again. `isRunning()` says whether the schedule ran in the last hour. **A mail is written when it goes**, not when it is queued: `isCurrent()` says whether that is still true, such as that something waits for a payment. One that is not is deleted and never sent, and what came since has a mail of its own.

### Pages about one buyer

The middleware `App\Http\Middleware\NotStored` is for a checkout, or a page whose address has a secret: no cache, history or search engine keeps it, and with a route parameter `secret` or `token` the address is told to nobody.

## The shop module

`modules/shop` starts off. It is a **catalogue**: visitors see the products with their price and stock. The [cart, the checkout and the orders](#selling) are there, with [Stripe and PayPal](#stripe-and-paypal) for the payments, and stay closed to visitors until a person has set [all that selling needs](#before-you-sell).

A **product** is what a visitor looks at, and a **variant** is what they buy: a coat, and its sizes. A product without choices has one variant.

| Of the product                            | What it is                                                                                                                                                                                       |
| ----------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `code`                                    | Groups the variants in the sales channels. It never changes, and is never used again                                                                                                             |
| `slug`                                    | The end of its path, `/products/<slug>`, and `/en/products/<slug>` in another language of the site. Each path that visitors knew is kept, and leads to the present one                           |
| `title`, `description`, `warnings`        | Plain text. `title_by_ai` and `description_by_ai` say whether an AI wrote it, because some channels ask: a person who changes the text makes it theirs, or says in the panel that an AI wrote it |
| `brand`, `condition`, `details`, category | `details` holds what is the same for every variant: colour, size, material, pattern, gender and age group                                                                                        |
| `options`                                 | Up to 4 names, such as "Size", each with the `kind` that the channels know: `size`, `color`, `material` or `pattern`                                                                             |
| `pictures`                                | Up to 20 of the media library, the main one first                                                                                                                                                |
| `vat_rate`                                | In hundredths of a percent: 2200 is 22%. The prices hold the VAT                                                                                                                                 |
| `manufacturer`, `responsible_person`      | For the European rules on product safety                                                                                                                                                         |
| `withdrawal`                              | Whether a buyer can send it back in the days of withdrawal. Yes, until somebody says no: the law lists the few exceptions, such as goods made to measure                                         |
| texts in other languages                  | Title, description, warnings, `slug`, and a word for each option and detail. A product without texts in a language is not there in it. Codes, stock and prices are the same in all               |

| Of the variant                  | What it is                                                                                                                                                            |
| ------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `sku`                           | Its code for every channel and every order. **It never changes, and is never used for another variant**, also after the product was deleted                           |
| `options`                       | One value for each option of the product. Two variants with the same ones are refused                                                                                 |
| `gtin`, `mpn`                   | The last digit of a GTIN is checked. Nobody makes one up: it stays empty                                                                                              |
| `stock`                         | How many there are. An order takes from it when it is paid. Whoever changes it sends `stock_was`, the number they read: when an order changed it since, it is refused |
| `when_sold_out`, `available_on` | At a stock of 0: `stop`, or `preorder` and `backorder` until that day                                                                                                 |
| `measure`, `measure_unit`       | What is in it, such as 750 `ml`, for the price per kilogram, litre, metre, square metre or piece                                                                      |
| `picture`                       | When it looks different                                                                                                                                               |

- A product is a draft until somebody publishes it. A public one needs a description, a picture and a VAT rate, a description in each of its languages, and a price for each variant: a save that would leave it without one is refused.
- **A variant that is added to a public product stays hidden until it has a price**: it is not on the page, in the lists, in the structured data or in the files. A product has at most 200 variants.
- A variant that is taken away comes back with its history when its code is sent again for the same product. A deleted product is under the filter **Deleted** and comes back as a draft.
- The media library does not delete a picture that a product or a variant uses, also a deleted one, which can come back, and names each product.
- **Product categories** have a name in each language, a `slug`, and the category of Google. A product has one. Deleting a category leaves its products without one.
- Every approved user changes all of this. **Only administrators change prices, sales channels, Shop settings, and all that [selling](#selling) needs.**

### Prices

A price is a whole number of the smallest unit of the currency of the shop, 12900 for 129.00 EUR, and holds the VAT. The currency is under **Shop settings**, and stays once there is a price.

A reduction is a sale price with a beginning and an end, next to the price. **Nobody types what it is reduced from**: Narvi keeps each price that visitors could see, in rows that never change, and works out the lowest one of the 30 days before the reduction began, as
[article 6a of the European directive 98/6](https://eur-lex.europa.eu/eli/dir/1998/6/2022-05-28/eng) asks. The settings have the number of days.

- A price that rises for a day and then "drops" to what it was is refused as a reduction, with the price it would have to be below.
- The days count from the moment visitors first saw the reduction, not from today or from a date that somebody typed. After a product was hidden for longer than those days they count again. When a reduction grows, the lower price before it counts.
- A price that was only in a draft does not count. A product that was never public at another price has a price and no reduction.
- This is not legal advice: some countries have other rules for goods that go off quickly, for new products and for reductions that grow.

An AI agent changes prices with `shop_save_prices`, which needs the scope `admin`. One that moves a price, or what visitors pay now or when a reduction begins or ends, by more than 20% changes nothing, and neither does the first price of a variant, also in a draft: it **waits until an administrator confirms it** on the page of the prices, and the dashboard says so. The settings have the limit. Where [a person publishes](mcp.md#a-person-publishes),
each change of a public product waits. **The limit counts from the last price that a person set or confirmed**, so many small steps wait like a large one. A product with a price that waits for its first confirmation cannot be published. Any other change of that price takes the place of the one that waits, and an agent takes it back by sending the present price.

**Shop settings** has the time zone of the shop. It decides which day visitors read as the last one of a reduction: one that ends at midnight in New York ends on the day before.

### What visitors see

- **Each public product has a page** at `/products/<slug>`, and at `/en/products/<slug>` in another language of the site that it has texts in. An old address leads to the new one with 301, also when the product was a draft or deleted in between. A draft takes no address that visitors know: the product that is published there does.
- **Each variant has an address**, `?sku=<sku>`, so a channel or a friend can link to it: the page then shows its price, stock, picture and codes. Without one it shows the first variant that is there to have. Search engines get the address without `?sku=` as the canonical one.
- **Each category has a page** at `/products/category/<slug>`, 24 products at a time, each part at `?page=2` and so on, while a public product in that language is in it.
- All of them are in the sitemap, as Markdown with `.md` at the end, and in `/llms.txt`. A page of the site can be under `/products/` too, and so can a redirect. A product that is published at the same path hides it.
- `narvi:starter` adds a draft of `/products` with the list of them all.
- The page announces a reduction with the price before it, the lowest price of the days before and its last day. A card in a list shows the price of now with the one before it struck through and the word for a reduction. The rest is on the page of the product.
- The structured data is a `Product`, or a `ProductGroup` with its variants, from the same methods as the page. It has only what the page shows, so the MPN and the reduction are only of the variant that is open. Its `Offer` always says the price, and the `availability` only while [visitors can buy](#selling).
- The check of the [search engines module](#the-search-engines-module) finds a link to a product or a category that is not there.

Two blocks show products on any page. The page keeps the question, and the answer is asked on each view:

| Block          | What it shows                                                                                                                                                                                    |
| -------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `shop/list`    | Products of a `category` or all, by `order` (`newest`, `name`, `cheapest`, `dearest`), `count` at most, with `paging`                                                                            |
| `shop/product` | One, by its `code`: a `card` that leads to its page, or `whole`. It sends the event `product_view` only as `whole`. It shows nothing while the product is not public in the language of the page |

Their words are in `modules/shop/lang/`, English and Italian: a page in another language has the English ones. Prices and days are written as the language does. Without the PHP extension `intl` a price is `129.00 EUR`.

### Pictures for the sales channels

A channel gets the JPEG of the [shared links](media.md#image-for-shared-links), with the mark that says [how it was made](media.md#how-an-image-was-made). The page of a product in the panel, and `picture_problems` of `shop_get_product`, say which picture a channel may refuse, judged on that copy: one without a JPEG or a PNG, with less than 500 pixels on its shorter side, or larger than 8 MB. **It stops nothing**: the site shows the picture anyway. The ratio is free, and no picture is cropped or enlarged.

### Sales channels

The site makes a file of products for each channel, and the channel comes to read it. Nothing is sent out. **Sales channels** in the panel has a tab for each, and the page **Channels** of a product has them all.

| Channel                | File | What an administrator does there                                                         |
| ---------------------- | ---- | ---------------------------------------------------------------------------------------- |
| Google Merchant Center | TSV  | Adds the address as a file that Google fetches, and sets the shipping costs              |
| Meta                   | CSV  | Adds the address as a scheduled feed of a catalogue, for Facebook and Instagram          |
| ChatGPT Ads            | CSV  | Gives the address to OpenAI. The setting `countries` says where the products are offered |
| TikTok                 | CSV  | Adds the address as a scheduled feed of a catalogue                                      |

1. An administrator connects the channel under **Integrations**. It has no key: only the language of the texts, that of the site when it is empty.
2. An administrator puts categories, or single products, in the channel.
3. The scheduler makes the file every hour, or an administrator with **Make the file now**.
4. An administrator copies the address of the file into the channel.

**The address is a secret**: `/feeds/<channel>-<40 characters>.<csv or tsv>`. Only administrators see it, no tool gives it to an agent, and **Change the address** stops the old one at once. A visitor who asks for it gets a file that is there already: no request makes one. A channel that is not connected has no file at any address.

A file has a row for each variant of the products that are public, in the channel, and without an error. Its price, stock and texts come from the same methods as the page of the product, which is where each row leads. A value with a quote, a comma or a new line is quoted, and nothing else of it changes. Do not open a file in a spreadsheet: it would run a text that begins with `=` as a formula. A text that an AI wrote says so where the channel has a field for it.

**What an administrator takes out leaves the file at once**, also when it is most of it: Narvi takes those rows out of the file that is there, and does not wait for the next one. The channel stops showing them when it reads the file again.

**A file that would lose more than half of its variants for another reason waits.** A channel may delete what is no longer in the file, so it still gets the old one until an administrator accepts the smaller one. While it waits, the prices and the stock in the old one stay as they were: the page and the dashboard say so. When making a file fails, the old one stays too, and the page says why, or that the file is more than three hours old. Turning the module off deletes the files, so an old one is not there when it is turned on again: the next run makes them.

**While nobody can buy on the site**, the files do not say otherwise. Each product leads to its page, with its true stock. Google shows only what a visitor can buy, so its file keeps the products out of Shopping ads and free listings with `excluded_destination`, and Merchant Center can check them already. ChatGPT is told that there is no checkout. `Shop::sells()` is the one switch.

#### In or out

- A category is **out** until an administrator puts it in. Its products follow it, also those added later: **an editor who publishes a product in it, or moves one to it, sends it to the channel.**
- A product can have a choice of its own, and can go back to following its category.
- Each choice has a reason, and can have the address of the policy that somebody read. They stay in the history, with who chose and when.
- **An AI agent only asks**, with `shop_save_channel` and the scope `admin`: nothing changes until an administrator confirms it, on every site. One that publishes a product, or moves one to another category, changes no channel either: the product keeps what it had as a choice of its own, and following its category waits. A new request for the same thing takes the place of the one that waits.
- Narvi does not know whether a channel allows some goods. The person who chooses reads its policy.

#### The check

Before the channel says so itself, the panel and `shop_check_feeds` say what is missing or wrong. **A product with an error is left out of that file, with all its variants, and the others go on.** A warning stops nothing.

| Error                                                                                  | Warning                                                                                                      |
| -------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------ |
| It is a draft, or misses what a public product needs                                   | No brand, for Google and Meta                                                                                |
| Nobody outside can open the site at `APP_URL`                                          | A title in capital letters, or one that speaks of free shipping                                              |
| No texts in the language of the file, or the site does not have that language any more | A title longer than the channel takes                                                                        |
| No brand, for ChatGPT Ads and TikTok                                                   | A picture that is small, or too large for Meta                                                               |
| A variant with a wrong GTIN                                                            | What a channel has no word for, such as a preorder at Meta, or an option without a `kind` at Meta and TikTok |
| A picture that the channel cannot read                                                 | A variant of a public product without a price: only that one is left out                                     |

The check reads what Narvi stores. It does not open the pages or the pictures as the channel would.

### Selling

Visitors can buy once `Shop::sells()` is true. That needs all of this, and the page **Selling** of the panel says what is missing: who sells and in which country, the public pages with the conditions of sale, the privacy and the right of withdrawal, a delivery method or a pickup, a rate of VAT for one country at least, a currency that the providers take, a payment provider with real keys, a mail server, and a schedule that ran in the last hour, because it sends [the mails](#the-mails-of-the-shop). When one of them goes missing, the shop closes by itself. Until then `/shop/cart`, `/shop/checkout` and the others are free for the pages of the site, and no product has a button. With test keys an administrator who is signed in can try it all, also without mails: such an order takes no stock and gets no number.

| Address                                                | What is there                                                                                                                   |
| ------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------- |
| `/shop/cart`                                           | The articles at the price of now. What cannot be bought any more says why, and stops the checkout                               |
| `/shop/checkout`                                       | Country, address, provider and the whole order, above the button **Order with obligation to pay**. No account is needed         |
| `/shop/orders/<48 letters>`                            | One order, for whoever has the address. It asks the provider when a payment is open, and there a visitor pays again or gives up |
| `/shop/thanks`                                         | After a payment, only in the browser that ordered. It names no buyer, because tools can measure it                              |
| `/shop/orders/<48 letters>/withdraw`, `/shop/withdraw` | [Withdraw from the contract](#withdrawal), with the address of the order or without                                             |
| `/shop/find-order`                                     | Sends the addresses of their orders to who types the email                                                                      |
| `/shop/account`                                        | The [account](#customers) of who wants one                                                                                      |

The first two are there while the shop sells, and the others also after it stopped, as long as there are orders.

The checkout first asks for the country, and shows the ways to deliver there and the total. The rest of the form follows. An order keeps a copy of the conditions, the withdrawal and the guarantee as the buyer accepted them.

In another language they are under its tag, such as `/it/shop/cart`. All work without JavaScript, and no search engine lists them. The page of an order, the account and the withdrawal are not [measured](#measurementmodule-adapter-script): their address or their content belongs to one person. When a tool of the page before still runs, the page is loaded again without it. No page, log or tool gets an address with a secret as the one a visitor came from.

**The amounts.** Each total is computed on the server, from the database. An order copies what it sold: title, code, options, price, VAT rate. It never changes with the product. When a price, the stock or the VAT changed since the visitor looked, nothing is ordered, and the page says so. The price holds the VAT, which is worked out once for each rate, on what is paid.

A discount is shared among the articles, and the delivery among their rates, each in proportion. The cents that are left go one each to the largest remainders, so the parts always make the whole. **The amounts of an order are those of the checkout**, and nobody computes them again: a refund takes its part of them with `Refunded::of()`, and the refunds of a whole order give back exactly what was paid, for each rate too.

**Narvi computes with the rates and the rules that you enter. This is not tax or legal advice: have them checked by whoever keeps your books.**

**Delivery.** A zone is a group of countries, and each country is in one zone at most. A zone has ways to deliver, each with a name in every language, a price with VAT, the days it takes, and, when you want, an amount from which it is free: that of the articles after the discount. A **pickup** at the shop is free and in no zone. A shop in the European Union can send to all of it, and one elsewhere only to its own country. Nothing goes to the places that belong to a country of the Union and not to its VAT, such as Livigno, the Canary Islands or Åland: the checkout refuses their postcodes. The list is in `Vat::OUTSIDE`. The Faroe Islands and Greenland are countries of their own there, and are not offered.

**VAT abroad.** Under **Selling** you choose what a buyer in another country of the Union pays:

- **The VAT of the country where it goes**, which is the rule above 10,000 EUR a year of such sales, and the choice at the start. The page **VAT abroad** has a table: for each country and each rate of your products, the rate there. A person enters it. One button proposes the standard rates, those of [Your Europe](https://europa.eu/youreurope/business/taxation/vat/vat-rules-rates/index_en.htm) on 13 July 2026, and nothing counts until somebody saves. **An article whose rate is missing cannot be ordered to that country.** Narvi never takes the rate at home in its place.
- **The VAT of the shop, everywhere**, for a shop below that amount which did not choose the One Stop Shop.

The price is the same in every country, and only the part that is VAT changes. A pickup has the VAT of the shop. Narvi does not add up your sales, does not tell you when you reach the amount, and files nothing.

**Discount codes.** A code gives a percentage or an amount off the articles, or free delivery. It can have a beginning, an end, an amount from which it counts, and a number of uses, in all and for each email. One code counts for an order. The code and its kind never change, and one that an order used is turned off, not deleted. An order that is given up or not paid in time gives its use back. Two visitors cannot take the last use. One order can go beyond the limit: that whose money comes after its time was over, because its price was promised. The limit for each email stops nobody who has two.

**The stock.** What is in a cart is not kept for anybody. An order keeps its pieces for the 45 minutes in which it can be paid, and they leave the stock when it is paid. Two visitors cannot order the last piece. **What was paid and not sent is promised too**: when the pieces of an order were gone, those that you add to the stock are for it first, and they leave the stock when it is marked as sent. A `preorder` or a `backorder` can be ordered beyond the stock.

| State                  | When                                                                                                                                                             |
| ---------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `pending`              | Ordered, not paid                                                                                                                                                |
| `paid`                 | **The provider said so to the server**, with the same amount and currency. The visitor who comes back proves nothing. It then gets its number: they have no gaps |
| `shipped`              | A person marked it as sent, or as picked up, with the carrier and the link to follow it when they typed them                                                     |
| `expired`, `cancelled` | Not paid in time, or given up: its articles stay in the cart. An administrator can also cancel a paid order that was not sent                                    |

Every five minutes the scheduler asks the provider about what is open, so an order is right also when a message is lost. While a provider does not answer, an order waits for a day, and is asked for once an hour. Then it ends as not paid, and the provider is still asked for 14 days: money that comes late pays it. A visitor who gives up need not wait: the order ends 15 minutes after the page of the provider closed. **Giving up never takes money**, also when the visitor had agreed at PayPal. These need a person, and `problem` of the order says which: `amount` (another amount or currency came), `stock` (paid late, and pieces were gone), `twice` (two payments), `after_end` (paid after it was cancelled), `unreachable`, `refund` (one did not go through, or nobody knows) and `dispute` (the buyer asked their bank or PayPal for the money). **Nothing is refunded by itself.**

#### The orders in the panel

**Orders** lists what to send first. The search takes the number of an order or the whole email: names and addresses are encrypted, so nobody can search them. Every approved user sees the orders with their addresses, marks them as sent, takes that back and ends a problem. **Only an administrator gives money back, cancels, makes a new address for the page of an order, or downloads the file**, and types the password again for the first two. An AI agent [reads orders without the buyer and marks them as sent](#what-an-agent-can-do-with-orders), and no tool moves money.

- **A refund** is for pieces of the order, for the delivery, or an amount for no article. The server computes what the pieces cost, and never gives back more than came in. The cost of the delivery that the form proposes is that of the cheapest way offered, which is what a withdrawal gives back. For a withdrawal from the whole order it is filled in. Pieces go back to the stock only when the person says so, and never more than the order took from it.
- **Cancelling** gives back all that is left of a paid order that was not sent, and puts its pieces back in the stock. When the provider refuses, the order stays cancelled and has the problem `refund`: a person tries again.
- **A payment that is no part of the order**, such as a second one, goes back as a whole from its own row.
- **Without an answer of the provider** a refund is neither done nor failed. For 20 hours the scheduler looks for it at the provider, and when it is not there asks again with the same key, by which the provider makes only one. After that it only looks.
- **A refund made on the site of the provider** comes in as a message and counts for the order. The stock does not change. One that a person made in cash or by a bank is written down with **I gave the money back elsewhere**. When the provider then tells of a refund of the same amount, the two are taken for one, and with another amount the order gets the problem `refund`. So do not write down an amount in cash that you also give back at the provider.
- **The file for the books** has a line for each order, day and rate of VAT, and the refunds with a minus on their own day. It has no name. The rates and the VAT are those of the order: whoever keeps your books checks them.

#### Customers

**A guest needs no account.** The address of the order, with its 48 letters, is in every mail. Who lost it types the email at `/shop/find-order`, and gets a mail with the addresses of at most 20 orders. The answer is the same for an email that never bought, so nobody learns who did.

**The account is a choice of the buyer**, and has no password. They type the email at `/shop/account`, and the mail has a link that opens the account once, for 30 minutes. Opening it only shows a button, because programs that check mails open every link. In the account they see their orders, keep an address for the checkout, download all that the shop has about them, sign out here or everywhere, and delete the account. Signing out also empties the cart of that browser and forgets its last order. Their orders then stay without it.

**A customer is nobody in the panel.** Customers are in a table of their own, `shop_customers`, and are no `User`: `$request->user()`, `auth` and every permission do not know them. They never reach `/admin`, need no approval, and a closed registration of the panel stays closed. The other way round, somebody of the panel is no customer. In the code, `Customer::of($request)` says who is signed in to the shop.

Each form that sends a mail to a typed address takes 20 tries an hour from one IP address, and 5 for one email.

#### Withdrawal

Since 19 June 2026 a shop on the web must have a function to withdraw from the contract (article 11a of [directive 2011/83/EU](https://eur-lex.europa.eu/eli/dir/2011/83/oj), in Italy 54-bis of the consumer code). Every paid order has the link **Withdraw from the contract here** on its page and in its confirmation. `/shop/withdraw` is for who does not have that address: **put a link to it in the footer**.

The buyer says who they are and what they give back, and confirms on a second page. They get a receipt by mail with the day and the time, and you get a mail too. When neither the order nor the email is known, the receipt repeats nothing of what was typed but the number, so that nobody sends words to a stranger in the name of the shop. No reason is asked, and nothing is refused as too late: the shop does not know the day of the delivery, so a person judges. The link stays until 30 days after the days of withdrawal, counted from the day it was sent. An article without a right of withdrawal says so.

**A withdrawal refunds nothing.** It is on the page of the order, where an administrator opens the refund with those pieces filled in, and under **Withdrawals**, also when no order has that number and that email. The money is due within 14 days.

#### The mails of the shop

| To the buyer                                                         | To the shop, at the address for orders under **Selling** or else that of the seller |
| -------------------------------------------------------------------- | ----------------------------------------------------------------------------------- |
| The payment is on its way, for a means of payment that takes days    | An order to send                                                                    |
| It failed, and until when the order can be paid again, if it can     | An order with a problem                                                             |
| **The confirmation of the contract**, once it is paid                | A withdrawal                                                                        |
| It was sent, or handed over. It was cancelled. A refund              |                                                                                     |
| The receipt of a withdrawal, the link to sign in, their orders again |                                                                                     |

- The confirmation has what the law asks for: who sells, the articles, the amounts with the VAT, the delivery, the withdrawal and the guarantee. The conditions are attached as a text file, as they were at the order. It is not an invoice, and says so.
- They are in the language of the order, in English when the module has no words for it. Those for the shop are in the language of the site. What a buyer typed is shown as plain text.
- Each is written in the database together with what it is about, and the [schedule](install.md#requirements) sends it, usually within a minute. **No order waits for a mail server or fails because of it.** One that fails goes again after 1, 5, 25, 125 and 625 minutes, and then stops. The page of the order says why and has a button to send it again, and the dashboard counts those that failed.
- When the process stops between sending and writing it down, a mail goes twice.

#### Events

For the [tools that measure](#the-measurement-module), and only to those that the visitor agreed to: `product_view`, `cart_add` once the server put it in the cart, `checkout_start` once in a tab for each content of the cart, with the articles after the discount, and `purchase`. The server says `purchase` when the provider confirmed the payment, and the page of the thanks says it too, with the same number, so a tool counts one. A test order is no purchase. A refund sends nothing, so the numbers of the tools are those before refunds. No event has a name, an email or an address.

#### What an agent can do with orders

| Tool               | What it does                                                                                                                                                                                            |
| ------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `shop_list_orders` | Lists orders by state                                                                                                                                                                                   |
| `shop_get_order`   | Reads one: articles, amounts, how it is sent, refunds, its story                                                                                                                                        |
| `shop_get_selling` | Reads what is still missing before visitors can buy, the zones, the rates, the codes, and whether each payment service has real or test keys                                                            |
| `shop_ship_order`  | Marks a paid order as sent. **The buyer gets a mail**, so it is only for an order that a person said has left. The carrier is a short name, and the tracking a code or an https address: no other words |

**No tool gives the name, the email, the address, the telephone, the message or the secret address of a buyer.** None refunds, cancels, marks as paid, changes a rate, a price of the delivery, a discount code or a setting of selling, or writes to a buyer in its own words: a person does it in the panel. The skill [narvi-run-shop](../.ai/skills/narvi-run-shop/SKILL.md) tells an agent so.

`shop_ship_order` works also on a site where [a person publishes](mcp.md#a-person-publishes): it changes no page.

#### Before you sell

Under **Selling** the panel counts what is missing. In this order:

1. **Who sells**: the name, the address, the email, the telephone, the VAT number and the entry in the register of companies.
2. **The texts that the law asks**, as pages of the site: conditions of sale, privacy, right of withdrawal with its form, legal guarantee. Narvi writes none of them. Have them checked by a lawyer. The privacy page names the payment services, and says how long you keep orders.
3. **The VAT**: the rate of each product, and those of the countries to which you deliver. Ask whoever keeps your books about the One Stop Shop, and how you make receipts and invoices: Narvi makes none.
4. **Where you deliver**, how, for how much and in how many days, and who pays to send something back.
5. **The products that nobody can send back**: in each product, only where the law excepts them.
6. **A mail server** (`MAIL_MAILER`) and the line of [cron](install.md#requirements), `APP_URL` with HTTPS.
7. **The link to `/shop/withdraw`** in the footer.
8. **A payment service with test keys**, with its webhook. Signed in as an administrator, buy something. Read the mails. Mark it as sent, give a part back, cancel another one, withdraw from a third. Do it with each service that you connect.
9. **The real keys**, with their own webhook. Then buy the cheapest article yourself, look at the money at the provider, and give it back.
10. **How long orders are kept**: 10 years at first. Ask whoever keeps your books.

**This is no legal or tax advice, and the list may not be whole for your goods or your country.**

#### Stripe and PayPal

Both are under **Integrations**, and a site can use one or both. The visitor pays on the page of the provider. Narvi uses their plain HTTPS API, and no package.

|              | Stripe                                                                                                                                    | PayPal                                                                                                      |
| ------------ | ----------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------- |
| Where        | [dashboard.stripe.com](https://dashboard.stripe.com), a restricted key that writes Checkout Sessions and Refunds and reads PaymentIntents | An app at [developer.paypal.com](https://developer.paypal.com)                                              |
| What to type | The key and the signing secret of the webhook                                                                                             | The environment, the client ID, the ID of the webhook and the client secret                                 |
| To try it    | A key that begins with `sk_test_` or `rk_test_`                                                                                           | The environment `sandbox`                                                                                   |
| What it gets | The email, the amount, the language and the address of the page of the order. Klarna asks on a page of its own for what it needs          | The name and the address of the delivery, the amount, the language and the address of the page of the order |

1. Copy the address under **Address for its messages** into the webhook of the provider, with the events that the panel lists. It needs HTTPS and the right `APP_URL`.
2. Type the keys, save, and press **Send a test**. It charges nothing. It says whether the keys work and may read what the shop needs, whether they are test keys, and whether a signed message has come since the keys were typed. That a restricted key may also write shows only with the first payment and the first refund.
3. Buy something with test keys while you are signed in as an administrator. Then connect the real ones: they have their own webhook and secret, and Stripe refuses a real key without a new one.

- **An order is paid only by the [answer of the provider to the server](#taking-money).** A message with a wrong or old signature is refused, and a right one only makes the server ask. So one that comes twice, late or never changes nothing: the scheduler asks too.
- **Another amount, another currency or a test key never pays an order.** It gets the problem `amount`, and a person decides.
- PayPal takes the money only when the server asks for it, after the visitor agreed. The server does that only while the pieces are there.
- In Stripe turn off the means of payment that take days, such as a bank debit: an order waits for them with its pieces. When one fails, the buyer gets a mail and has a day to pay again.
- **Klarna** is a choice in the settings of Stripe. With `yes` visitors find it beside the card, but for a company, for what is sent later and for a country where Klarna does not serve buyers in your currency. It opens a page of Stripe that takes only Klarna. A connection made with Narvi 0.2.0 works as before, and shows Klarna when it is on in your Dashboard, until you save its settings and choose. Before you choose `yes`:
    - Turn Klarna on in your Dashboard, under **Payment methods**, and see whether it is available for your account. **Send a test** says how it stands.
    - Klarna asks for a separate approval for hotels and other accommodation, tours, events, medical services and down payments. Ask Stripe Support in writing whether your business may use it, and say how long before the stay or the service people pay.
    - It is not for sales to companies, nor for vouchers and gift cards. The shop leaves it out when the buyer types a company, but does not know which product is a voucher: choose `no` when you sell those.
    - It [costs more than a card](https://stripe.com/en-it/pricing/local-payment-methods), and you may not add that to the price.
    - Refunds are possible for 180 days. Your invoices for these orders must not show your bank account.
    - Do not buy from your own business with it, not even as a test. Use a test key.
- When the keys cannot be read any more, as after a change of `APP_KEY`, the provider counts as not connected.
- The keys are encrypted, and no page, tool or log shows them. Leave the webhook in place when you change a key, and disconnect a provider only when no payment and no refund is open.
- The module cannot be turned off while somebody is paying, or while a refund waits for its answer.
- **After you restore an older backup**, orders and refunds made since are missing here and exist at the provider. Compare with its list before you send or refund anything.

#### The data of who orders

| What                                                                          | How it is kept                             | Until                                                                                                                       |
| ----------------------------------------------------------------------------- | ------------------------------------------ | --------------------------------------------------------------------------------------------------------------------------- |
| A cart: codes and quantities, no name                                         | A cookie `narvi_cart`, needed for the cart | 30 days after the last change, or the module is turned off                                                                  |
| Email, telephone, message, addresses                                          | Encrypted with `APP_KEY`                   | With the order                                                                                                              |
| Who used a discount code: a hash of the email                                 | `HMAC` with `APP_KEY`                      | With the name of the order                                                                                                  |
| An order that was not paid, or a test                                         |                                            | 30 days                                                                                                                     |
| An order that ended and for which money came all the same                     |                                            | As a paid one                                                                                                               |
| A paid order                                                                  |                                            | The years under **Selling**, 10 at first. Then the name, the addresses, the email and the tracking go, and the amounts stay |
| What the measurement needs, only of a visitor who agreed: IP address, cookies | Encrypted                                  | The order is paid or ends                                                                                                   |
| The messages of the provider: id and kind, no content                         |                                            | 90 days                                                                                                                     |
| A mail: its address and what is not in the order                              | Encrypted                                  | 30 days after it was written, or with its order                                                                             |
| A withdrawal: name, email, articles                                           | Encrypted                                  | With its order, or 2 years when it belongs to none                                                                          |
| An account: email and address                                                 | Encrypted                                  | The customer deletes it                                                                                                     |
| The link to sign in: a hash of it, and the email                              | Encrypted                                  | 30 minutes, and deleted within a day                                                                                        |

**Turning the module off** stops what deletes. So it deletes at once the carts, the links to sign in, the mails that went or failed, the orders that ended without money and the tests. Paid orders, withdrawals and accounts stay, and nothing of them is deleted while it is off: turn it on again, or delete them yourself, when their time is over.

No card data passes through the site. None of this is in a log, an event or a tool. The cookies that the shop needs are `narvi_cart` and that of the session, which every form of the site uses: the statement on cookies names both, and they need no consent. When a visitor agreed to a tool, the browser also keeps in the tab which cart and which order it told it (`narvi_checkout_start`, `narvi_purchase`). Stripe and PayPal keep what they got by their own rules: name them on the privacy page. **A backup without `APP_KEY` cannot give the names and addresses back.** The owner decides how long orders are kept, says it on the privacy page, and answers who asks for their data.

More is for the owner: the conditions of sale, the information on the withdrawal and the notice on the legal guarantee, which Narvi does not write, how many years orders are kept, which VAT is charged, and how invoices and receipts are made. No tool of an AI agent sets a rate of VAT, a price of the delivery or a discount code: a person does it in the panel.

### In the code of the shop

Pages, feeds and a cart ask the same methods, so they cannot say two different things:

| Method                                                 | What it gives                                                                                                                                                                                                                                            |
| ------------------------------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `Product::public()`, `Product::publicIn($language)`    | The query of those that visitors can open                                                                                                                                                                                                                |
| `Product::at($language, $slug)`                        | The public product at a path, also at an old one: when `pathIn($language)` differs, answer 301                                                                                                                                                           |
| `$product->textsIn($language)`, `word()`, `pathIn()`   | Its texts, an option or a detail in a language, and its path. `null` when it is not there in that language                                                                                                                                               |
| `$product->sold()`                                     | The variants that visitors and channels get: those with a price                                                                                                                                                                                          |
| `$variant->offer()`                                    | `currency`, `amount`, `earlier` (what a reduction is announced from, or `null`) and `until`. `null` without a price                                                                                                                                      |
| `$variant->availability()`                             | `in_stock`, `out_of_stock`, `preorder` or `backorder`, by the stock and the day                                                                                                                                                                          |
| `$variant->titleIn()`, `pathIn()`, `detailsIn()`       | Of the variant in a language: the path has `?sku=` when the product has more than one                                                                                                                                                                    |
| `$variant->perUnit($amount)`                           | The price per kilogram, litre or other unit                                                                                                                                                                                                              |
| `Narvi\Payments\Money::decimal()`, `text()`, `shown()` | An amount as `129.00`, as `129.00 EUR`, and as a visitor of a language reads it                                                                                                                                                                          |
| `$product->pictureProblems()`                          | Why a channel may refuse a picture: `src`, `rule` (`format`, `dimensions` or `bytes`) and `message`                                                                                                                                                      |
| `Media::shareUrl()`                                    | The whole address of the copy of a picture for a channel                                                                                                                                                                                                 |
| `Shop::sells()`                                        | Whether a visitor can buy on the site. **It is false until all that [selling](#selling) needs is there**, and the feeds, the structured data and the notes of the channels read it: nothing may tell a channel anything else. `Shop::missing()` says why |
| `Checkout::offer()`                                    | What a cart costs in a country, with a way and its code: the articles, the totals, the ways, and why something cannot go there. The page and the order both use it                                                                                       |
| `Totals::of()`, `Totals::share()`                      | The amounts of an order from its articles, discount, way and rates, and an amount shared without losing a cent                                                                                                                                           |
| `Refunded::of()`                                       | What a refund gives back of an order, by pieces, delivery or a free amount, with the VAT in it. It refuses more than what is left                                                                                                                        |
| `Selling::current()`                                   | Who sells, the country, the VAT, the pages, the days of withdrawal and the years. `Selling::pages($language)` has those pages that are public                                                                                                            |
| `Payments::settle()`                                   | The only way to a paid order: [it asks the provider](#taking-money)                                                                                                                                                                                      |
| `Refunds::make()`, `cancel()`, `giveBack()`            | The only ways to give money back                                                                                                                                                                                                                         |
| `Order::send()`                                        | Marks a paid order as sent. The buyer gets a mail                                                                                                                                                                                                        |
| `Customer::of($request)`                               | Who is signed in to the shop, which is nobody of the panel                                                                                                                                                                                               |
| `Mail::add()`, `tellShop()`                            | Write a mail that the schedule sends. A new kind is a line in `Mail::KINDS`, its content in `Letter` and its words in `lang/`                                                                                                                            |
| `OrderChanged`                                         | The event of an order that was paid, sent, refunded or ended, inside the transaction. Listen to it to write, and do the slow work after the commit                                                                                                       |

`Product::write()`, `removeAt()`, `restoreAt()`, `Category::saveAt()` and `Price::change()` are the only ways to write: they check the revision and keep the history of the prices. `ChannelChoice::decide()` and `accept()` are those for the channels.

`Feed` makes and checks the file of a channel. A channel is a class that extends `Channel`, with its columns in `row()`, and a line in `Channel::ALL`: the integration, the page and the tools follow.

## The bookings module

`modules/booking` starts off. A room, a table, a tour and an appointment are the same thing with other settings:

- An **offer** is what one books: "Double room", "Dinner", "Walking tour". It goes by the `night`, or by a `slot` of so many minutes.
- A **resource** is what a booking occupies: room 1, table 4, a guide, a dining room. It has a `capacity`, and any resource of an offer can serve it. The same one can serve many offers.
- An **occupancy** is a resource that is taken from one instant to another, by a number of units.

For a room that is also sold on a portal, see [the calendars of other sites](#calendars-of-other-sites).

### No place twice

`Narvi\Booking\Reservations\Reservations` is the only class that writes occupancies. It locks the rows of the resources, in the order of their id, and then counts what is taken in a second statement. What counts is the most that is taken at any moment, and not the sum. A person in the panel can go beyond the opening hours, and never beyond the capacity.

- While somebody pays, the place is held for 45 minutes. **A hold ends by itself** at its last instant, because nobody counts it any more: the schedule only tidies up behind it.
- Money that comes later confirms the booking when the place is still free. When neither the visitor nor a person chose the resource, it can be another one at the same price. Otherwise the booking expires with the problem `no_place`, the money stays written as paid, and an administrator gives it back.
- All locks are taken in this order: booking, payment, refund, offer, resources by their id. **Whoever saves an offer, its prices, its hours or its resources locks the row of the offer first**, and whoever changes a resource or its hours the row of the resource.

### Hours

A row of `booking_schedule` is of an offer, of a resource, or of the whole site. For each of the three:

1. A `closed` row closes a date, or only its hours when it has some. It always wins, also over the hours after midnight of the evening before.
2. Else the exceptions that match the date count, when there are any, and else the regular rows.
3. Without any regular row every date is open that no exception matches.

A slot lies whole in the hours of all three. Buffers may lie outside. An offer without hours of its own begins when its resource opens, and then each `unit_minutes`.

Times are local to the place, and stored next to the instants in UTC. Only `Narvi\Booking\Availability\Clock` turns one into the other: when the clocks change, a local time can be missing or come twice, and PHP picks one in silence. **Never add minutes to a local time.** A slot of 1440 minutes is a day of the clock, also when it has 23 or 25 hours. A form sends the instant, and never "02:00".

### Calendars of other sites

Classes in `Narvi\Booking\Calendars`, and the part of the screen of a resource below its form. Only administrators see and change an address: whoever has one can read the calendar.

**Out.** `/booking/calendars/<id>-<40 letters>.ics` is an iCalendar file (RFC 5545) of when the resource is taken: confirmed bookings, holds that are not over, and the closing days of the site and of the resource. It has no name, price or title. The address is made from the key of the application (`APP_KEY`) and is stored nowhere: another key, or **Replace address**, makes another one.

- A resource that serves an offer by the night gives whole days: a night is taken when a stay in it, with the time to make ready, would meet a booking. The others give instants in UTC, with that time.
- One with many places is in it when none is left. One that only one session can share, such as a guide, is in it from the first booking on.
- Opening hours, and closing days of an offer, are not in it. **Neither is what another site sold**, because two sites would keep a time busy for each other for ever: connect them to each other too.

**In.** Up to 5 calendars for each resource, read at 7, 22, 37 and 52 minutes past the hour and by **Read now**. What is busy there takes all of the resource through `Reservations::mirror()`, so nobody books it, in the panel neither. What is gone there is free again.

- **When it cannot be read, what was read before still counts.** That is so also for a page in its stead, or a file that is cut off.
- Whole days on a resource by the night go from the arrival to the departure of its offers, so a guest can leave on the day on which another one comes. Else they go from midnight to midnight. A time without a zone is that of the place.
- Events that repeat are read when they do so each so many days, weeks, months or years, on days of the week or of the month, with their exceptions and changes. **Any other rule, a time zone without a known name and a broken entry are not guessed**: the list says how many there are, and their times are free here until somebody writes them under Closing days.
- An entry that is cancelled, or that counts as free in the other calendar, takes nothing. Our own entries that a site gives back are left out by their `UID`.
- Busy times that overlap are taken as one. A calendar has at most 2000 to come, and a file at most 2 MB, 10,000 events and 40,000 lines about when they are: with more it is not read.
- One that was not read for 3 hours, or only in part, is counted on the dashboard and marked in the list of the resources.
- Titles and notes are not read. The address is stored encrypted, and the panel shows only its host. With another `APP_KEY` nobody can read it, and an administrator types it again.

**It can still be sold twice.** A site reads our file when it wants to: Airbnb says every 3 hours. When both sold the same place, nothing is cancelled or moved: a confirmed booking gets the problem `clash`, with the mail to who takes the bookings, and is listed on the screen of the resource. It is told once for each part of the booking that is busy there, also when that time then moves or gets shorter, and ends by itself when the booking is moved or the time is free again there. Some sites also repeat what they read from ours, with another `UID`: then a person settles it.

### Prices

The first row of the price list that matches counts, in the order that a person gave them. Each night looks for its own row. An amount `per` `booking` or `person` is taken once for a stay, from the first night that has it. **When a night has no row, the offer cannot be booked for it**: a missing price is never zero.

### Children

`bands` of an offer are the children that it counts apart, at most 10, which an administrator names under Prices and conditions. Each has an `id` that never changes, its `names` by language, whether it `counts`, and its `price`:

- `percent` is a part of the price of an adult, rounded for each child. Only a row `per` `person` or `person_unit` has such a price: beside one for the whole booking or night it adds nothing, and visitors read that the child is free.
- `fixed` is an amount for each child, added to any row, once or for each night as that row counts.
- `free` costs nothing.

`Narvi\Booking\Offers\Party` says who comes. Its `people` are the adults and the children of the bands that count: they alone take places, and count for the fewest and the most people of the offer and of a resource, and for the rows of the price list. An address and a form say the adults as `people` and the rest as `children[<id>]`. At least one adult comes. A booking keeps `children`, a copy of the bands with their names and prices, and one without it counted nobody apart. Everything after the total, such as the deposit, the VAT and Klarna, goes on from the total.

### In the panel

The module adds Calendar, Bookings, Offers, Resources, Closing days and Settings to the menu, all under `/admin/booking`. A business can work with the panel alone, and write down who calls or comes to the desk.

| Who                                          | What                                                                                                                                                                                                                                                                                |
| -------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Everybody who is approved                    | The calendar, the bookings with their names, a booking by hand, moving one, changing its resource, what was paid at the desk, who did not come, cancelling a booking for which no money came, answering a request, the offers but for their prices, the resources, the closing days |
| Administrators                               | The calendars of other sites, prices, children, whether a person answers first, payment, rules to cancel, VAT, right of withdrawal, settings, the two files, a new address for the page of a booking                                                                                |
| Administrators who just typed their password | Every refund, cancelling a booking for which money came or is on its way, and saying that nothing more goes back                                                                                                                                                                    |

- **Try a date** (`Narvi\Booking\Panel\Trial`) says what a visitor would be offered on a day, with the row of the price list that gives the price, or why not. It asks `Availability`, as everything else does. A booking by hand and a move choose their time from the same answer.
- Nothing is published without a resource and a price. For what is free, the price is a row with 0.
- The time zone of a place stays while somebody booked a time there that is still to come, and nobody books by hand before an administrator saved the settings once.
- A booking that is moved keeps its length and its price, also when the offer has others by now.
- Whether an offer goes by the night, and what one booking takes, stay as they are once somebody booked it. Its address can change, and the old one leads to the new one. Its code never does.
- **Fewer places, a closing day or an offer that is deleted cancel no booking.** The screen of a resource lists the bookings to come for which there is no room any more, and Closing days counts those on the days. With more places, a booking that has all of a resource keeps all of it.
- Nothing goes back by itself. A cancelled booking waits under "To give back" until an administrator gives the money back, or says that nothing more goes back.
- "Mark as paid", which is "Correct the amount paid" once nothing is left to pay, takes all that was paid at the desk, not one more payment, and the history keeps each change with its difference.
- The file for the books has a row for each amount that came in, online or at the desk, and one for each that went back, on its own day in the time of the place. It names nobody. The list of who comes has the names, for the desk and for the time while the module is off.

### Requests that a person answers

With `by_request` an offer is not booked at once: an administrator sets it under Prices and conditions, with the `answer_hours`, 48 at first. `Narvi\Booking\Reservations\Requests` is the only one that answers.

- The booking is `requested`. Its place is taken at once, with the same locks, until `hold_until`: the hours to answer, and never after the start. Nobody pays anything, and there is no payment.
- Everybody who is approved accepts or refuses it on its screen. The menu counts those that wait, and Requests lists them. It can be neither moved nor given another resource before.
- **Accepted**, it is confirmed when nothing is due online. Else it is `pending` until the end of the day that the person chooses, and the visitor gets the mail with the page to pay, as for a booking by hand.
- **Refused**, it is `refused`, its place is free, and the visitor reads the reason. No tool gives that reason.
- **Without an answer** nobody can accept it after `hold_until`, and `Holds` makes it `expired` with a mail. `Booking::isUnanswered()` tells it from one that nobody paid.
- It counts among the 3 bookings of an email that wait, and a visitor who books something else keeps it.
- A booking by hand needs no answer.

Each change writes a line of the history and sends `Narvi\Booking\Reservations\BookingChanged`, whose documentation lists the words.

### What visitors see

Classes in `Narvi\Booking\Site`. Each address also has a form with the language in front, such as `/it/book`. Without a public offer the addresses belong to the pages of the site.

| Address                              | What is there                                                                                                                                                                                |
| ------------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `/book`                              | All public offers, or with `?from=&until=&people=` those that are free then, with their price                                                                                                |
| `/book/<slug>`                       | One offer with its month and the free times of a day. It stays while nobody can book, and says so                                                                                            |
| `/booking/checkout`                  | What the link with `?offer=&when=&people=` chose, with the `children`, kept in the session, who books, the rules to cancel, the conditions and how to pay. Nothing is held before the button |
| `/booking/reservations/<48 letters>` | The booking: pay, cancel, withdraw. Whoever has the address can do it, so nothing measures or keeps this page. It answers as long as there are bookings                                      |
| `/booking/thanks`                    | After booking, in the same browser. It says neither who nor when, because tools can measure it                                                                                               |
| `/booking/find`                      | Sends the addresses of the bookings of an email again. Its answer is the same when there are none                                                                                            |

- **The form is not believed.** It sends which offer, when, for how many, and a fingerprint of what the page showed. The server computes the price again, and asks to look again when anything differs. The same form sent twice makes one booking.
- **Coming back from the provider confirms nothing.** The server asks the provider, on the return, on each view while a payment is open, and from the schedule.
- A browser holds one place at a time. Whoever chooses again gives up the booking that they did not pay, and it does not stand in their way.
- Whoever cancels gets what the conditions of the booking say, and sees the amount first. A person sends the money. To withdraw from the contract is something else: it takes two steps, cancels nothing by itself and marks the booking for a person.
- With a right of withdrawal and a start within 14 days, the visitor asks for the service to begin earlier. That sentence is stored with the conditions that they accepted.
- An email can have 3 bookings that wait for a payment, and 5 to come for which nothing was paid online. An IP address looks for what is free 30 times a minute under `/book`, and opens the page of an offer 60 times.
- Everything up to the checkout works without JavaScript, when the pages are rendered on the server.
- Before visitors can book, an administrator can try all of it with test keys. Such a booking is a test, takes a real place, and has no number.

`/book` and the pages of the public offers are in the sitemap, in each language of the site. They have no Markdown, so they are not in `/llms.txt`.

Two blocks show offers on any page. The page keeps the question, and the answer is asked on each view, but the next free starts at most once a minute:

| Block           | What it shows                                                                                                                                                                                                                                          |
| --------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `booking/list`  | All public offers, or those in `offers`, by their codes and in that order. `narvi:starter` adds a draft of `/bookings` with it                                                                                                                         |
| `booking/offer` | One, by its `code`: a `card`, or `whole` with the description, what children pay, whether a person answers first, the rules to cancel and the next 6 free starts of the next 60 days for the usual party. While visitors cannot book it shows no times |

**A block books nothing**, and holds no place: it leads to `/book/<slug>`. Price and times are those of `Narvi\Booking\Site\Shown` and `Availability`, so a block never says something else than the page.

For the [tools that measure](#the-measurement-module), and only to those that the visitor agreed to: `product_view` on the page of an offer that costs something, with its code as `sku`, `checkout_start`, and `purchase` once money came in, with `B-1001` and the whole price, also after a deposit. A booking without money online is `form_sent` with `/booking/checkout`, and a request for one too, when it is sent and not again with the answer. No event says a day, a name or how many come, and no address does either, because some tools read it by themselves: the checkout keeps the choice out of its address, and `/book` and the pages of the offers are not measured when theirs has one.

The words are in `modules/booking/lang/<language>/site.php`, in English and Italian. The mails are written by `Narvi\Booking\Mails\Mail::about()`, which hears `BookingChanged`, and sent by the schedule each minute.

What a module that sells shares with these pages and mails: `@/lib/site-parts` for the form of the public pages, `@/lib/measure-once` for the events, `@/components/money-parts` for the payments and refunds in the panel, and `Narvi\Core\Mails\WaitingMail` with `Narvi\Core\Mails\PlainLetter` for mails that wait, in HTML and as text.

### What an agent can do with bookings

| Tool                                           | What it does                                                                                                                                                       |
| ---------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `booking_list_offers`, `booking_get_offer`     | Read what can be booked, with its hours, resources, prices and rules                                                                                               |
| `booking_save_offer`                           | Writes the texts and the pictures of an offer, and adds one as a draft. It takes nothing of money, hours or capacity, and publishes nothing                        |
| `booking_check_availability`                   | Says what is free on a day for a party and what it costs, from `Narvi\Booking\Panel\Trial`, as "Try a date" does, and what is busy in the calendar of another site |
| `booking_list_bookings`, `booking_get_booking` | Read the bookings: what, when, how many, the money and the story                                                                                                   |
| `booking_get_setup`                            | Reads what is still missing before visitors can book, and whether each payment service has real or test keys                                                       |

**No tool gives the name, the email, the telephone, the message or the secret address of who booked, nor the address of a calendar.** None books, accepts or refuses a request, moves, cancels, refunds, marks as paid, closes a day, or changes a price or a setting: a person does it in the panel. The skill [narvi-run-bookings](../.ai/skills/narvi-run-bookings/SKILL.md) tells an agent so.

### Before visitors book

`Narvi\Booking\Bookings::missing()` says what is left, on the screen Settings and in `booking_get_setup`. Visitors can book when it is empty:

1. Under Settings: the seller, the pages with the conditions, the privacy and, when an offer has it, the right of withdrawal, and the **time zone of the place**. Who sells and the pages are [the same as those of the shop](#who-sells).
2. An offer that is published, with a resource and a price. Look at some days with "Try a date", also in high season and on a closing day.
3. When an offer asks for money online: Stripe or PayPal with real keys, and the address of its messages, `/shop/payments/<provider>/messages`, also on a site without a shop. See [Stripe and PayPal](#stripe-and-paypal).
4. A mail server, and cron. When the scheduler has not run for an hour, visitors cannot book.

Before that, connect a service with test keys and book as an administrator, with a deposit and with a cancellation. Such a booking takes a real place until you cancel it. **Have a lawyer read the conditions, the rules to cancel and whether an offer has a right of withdrawal, and ask who keeps the books for the VAT of deposits**: this module decides none of that.

### Turning it off

It is refused while somebody pays, while money is on its way, and while a refund waits for its answer.

- **Confirmed bookings stay valid for whoever made them**, and nobody sees them: their page, the calendar and the mails are gone. Download the list under Bookings first.
- Deleted for good: the bookings that nobody paid, also those that still wait for a payment, the requests that nobody accepted, the tests, the mails that were sent or failed, and what was kept for the tools that measure. A booking whose provider was never asked again stays, because money may be there.
- Everything else stays, with the places that are taken, so nothing is given twice when the module is on again. The holds that are over end at the first run of the schedule.
- The calendars of other sites are not read, and the files for them answer nothing. What was busy there counts again when the module is on, until it is read again.
- A shop goes on: its payments, its connections and its messages do not need this module.

### In the code of the bookings

| Where                                           | What                                                                                                                 |
| ----------------------------------------------- | -------------------------------------------------------------------------------------------------------------------- |
| `Availability\`                                 | `Clock`, local times and instants. `Hours`, the schedule. `Availability`, what is free. `Quote`, what it costs       |
| `Reservations\`                                 | `Reservations`, the only one that writes places. `Booking` and its states, `Requests`, `Holds`, `Cancelling`, `Tidy` |
| `Calendars\`                                    | `CalendarFile`, the file for other sites. `CalendarText`, which reads theirs, `Calendars` and `Clashes`              |
| `Offers\`                                       | `Offer`, `BookingResource`, `ScheduleRow`, `Price`, `Party`, with the validation and the locks of who writes them    |
| `Payments\`                                     | The payments and refunds of a booking on the [shared engine](#taking-money)                                          |
| `Panel\`, `Site\`, `Mails\`, `Tools\`, `Blocks` | The screens, the public pages, the mails, the tools for an agent, the blocks                                         |

A test extends `BookingTestCase`, which has the four examples: rooms, a dinner, a tour and a consultation. For its pages use `SiteTestCase`, for the panel `PanelTestCase`.

## Not built

- [WebMCP](https://developer.chrome.com/docs/ai/webmcp), with which a page tells an agent in the browser what it can do there, such as sending a form: it is still on trial in Chrome. `BlockForm` is the one place to add it.
- In the search engines module: a history of the facts, a block that shows them, a button that takes one address off the list of the missing ones, and a tool that sets the day to check a page.
- In the articles module: more than one template, such as one for each category, a copy of the template into an article that becomes `custom`, a text on each category, a feed for each category, a choice of the category from a list in the builder, a check that an article shows its byline, and the words of the category pages in languages other than English and Italian. A history of these fields, a version of them that an agent proposes for a public page, a filter of the list in the panel by author or category, tools that delete, and the texts on an author or the name of a category in more than one language.
- The numbers of Search Console in the panel, those of earlier weeks to compare with, and a button that reads them at once: only the tool shows them, after the daily reading.
- In the measurement module: Google Tag Manager, which runs code that nobody reviewed, a PostHog on your own server, the script of Plausible before the one with a name for each site (`script.js`), and the click codes of the ads in the address that Google Analytics gets.
- In the measurement module: a proof of the choice of each visitor on the server, a history of the words and of the statements, and words in languages other than English and Italian.
- In the results of the measurement module: charts, visits or people, where visitors came from, a choice of the days, the numbers of Google Ads, Meta, OpenAI and TikTok, a button that reads them at once, and more than the 100000 busiest rows of a day in Google Analytics, 50000 in PostHog and 10000 in Plausible and Umami.
- In the events from the server: those to Google and to the statistics tools, refunds, and the data of a customer, such as a hashed email address.
- Modules from elsewhere in the Marketplace: it lists only those that come with the code of the site.
- Turning a module on refuses nothing: neither a page at a path that the module takes, nor another module that replaces the account policy, is looked for.
- Signing in to a service to connect it (OAuth): an integration has settings and secrets that a person types.
- Who connected an integration and when each setting changed: only the present state is kept.
- A redirect to an address of a module: a redirect leads only to a page.
- In the sales channels of the shop: updates between two files through the API of a channel, shipping costs, energy labels and other certifications, a statement that a product has no GTIN, the age group for TikTok, more than one language or file for a channel, a check that opens the pages and the pictures as a channel does, and what the channel itself says about a product.
- In the shop module, of what buying needs: other payment providers, a mail when a cart is left, one about stock that came back, a text of the mails that you can change, a delivery slip, a reply to a buyer from the panel, a password for customers, a change of the address of an order by its buyer, a guess of the day of delivery, means of payment inside the page of the shop, invoices, an answer to a dispute, which is given on the site of the provider, and a change of an order after it was paid. Delivery outside the European Union, a price of the delivery by weight or by region, a tracking of parcels, sales to a business without VAT, a sum of the sales abroad and a file of them for the One Stop Shop, another rate abroad for two products that have the same one at home, the rates of the Azores, of Madeira and of Jungholz and Mittelberg, a discount on some products only or by itself, and two codes in one order. A history of the products other than their prices, a file to import them from, more than one currency, price or stock, a price without VAT, a weight, and a tool that deletes a product or changes the categories and the settings. A preview of the page of a draft, a redirect from the old address of a category, filters and a search for visitors, the words around the products in languages other than English and Italian, and square or enlarged copies of the pictures.
- The Media page and `list_media` do not know which images a module that is off uses.
- In the bookings module: prices and texts sent to a portal such as Booking.com or Airbnb, and one place of many given to it, a search in the list of offers that knows children, the ages of the children, several rooms or offers in one booking, extras, discount codes, gift cards, the tourist tax, a shortest stay or days of arrival by season, paying the rest online, another date chosen by the visitor, two resources that the module picks for one booking (a person can assign them), waiting lists, appointments that repeat, reminders, a calendar file in the mail to who booked, a block that searches, an account for visitors, invoices, the registration of guests, structured data, and words in languages other than English and Italian.
- In the panel of the bookings module: the order of offers and resources, bringing back an offer that was deleted, and dragging a booking in the calendar.
