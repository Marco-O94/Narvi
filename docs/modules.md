# Modules

A module adds an optional feature to Narvi without changing it: blocks, pages of the admin panel, tools of the MCP server. It
is a Composer package. Laravel finds its service provider, and the provider tells `Narvi\Core\Modules\Modules` what it adds.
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
            "providers": ["Narvi\\Contact\\ContactServiceProvider"]
        },
        "narvi": { "module": "contact" }
    }
}
```

`extra.narvi.module` is the name of the module: lowercase letters, digits and hyphens, neither `core` nor `site`. It is also the
namespace of its blocks, and no other source can install a block there.

```
modules/contact/
├── composer.json
├── src/ContactServiceProvider.php          registers everything
├── routes/web.php
├── database/migrations/
├── blocks/contact/form/                    <module>/<block>/, as in blocks/
├── resources/js/pages/messages.tsx
└── tests/ContactTest.php
```

A module in this repository lives in `modules/<name>/`, which the root `composer.json` reads as a path repository:
`composer require acme/shop:^0.1`, with a `version` in the `composer.json` of the module. `composer test` runs the tests in `modules/*/tests`.
A module from elsewhere is required like any package.

## Extension points

Call them in `boot()` of the provider. Each takes the name of the module first, and refuses to add the same thing twice.

```php
public function boot(Modules $modules): void
{
    $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
    $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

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

Routes, migrations, rate limits, gates and commands need nothing from Narvi: use what Laravel gives a package.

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

## Publishing

```sh
php artisan narvi:modules:publish
php artisan narvi:verify
npm run build
```

`narvi:modules:publish` copies the primitive blocks to `blocks/<module>/` and the pages to `resources/js/pages/modules/<module>/`.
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

`extra` lists files in those two directories that the module does not have, such as a block that an update removed. They are
never deleted for you.

## Listing

`php artisan narvi:modules` lists the installed modules with what each adds. With `--json` it prints
`{ "ok", "modules", "problems" }`, and each module has `name`, `package`, `version`, `blocks`, `pages`, `tools`, `navigation`,
`summaries`, `setup_steps` and `account_policy`. It exits with 1 when there is a problem: copies that are missing or old, a
module that adds nothing, or a name that no package or more than one declares.

## Adding and removing one

To add: `composer require`, `php artisan migrate`, then [publish](#publishing).

To remove: take its blocks out of the pages, run `composer remove narvi/contact`, delete `blocks/contact/` and
`resources/js/pages/modules/contact/`, and build. `modules/contact/` can go too. Without the last steps the core still works, but the block stays in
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

- No email is sent when a message arrives.
- The error messages are in the language of the application, `APP_LOCALE`, and not of the site.
- [Behind a proxy](install.md#behind-a-proxy) that is not in `TRUSTED_PROXIES`, all the visitors share one address, and the limit.

## Planned: e-commerce

Not built. It will be a module, and nothing of it will be in the core:

| It needs                                        | Extension point                                                                        |
| ----------------------------------------------- | -------------------------------------------------------------------------------------- |
| Product lists, product details, a cart          | `blocks`: primitives in the namespace of the module, which send forms with `BlockForm` |
| Products, orders and customers in the panel     | `pages` and `navigation`, with a gate for what only administrators see                 |
| An agent that manages products and reads orders | `tool`, with the scopes `read`, `write` and `admin`                                    |
| Orders to ship, on the dashboard                | `summary`                                                                              |
| Payments to connect, products to add            | `setupStep`                                                                            |
| Customers who register by themselves            | `accountPolicy`: registration is open, and `needsApproval()` is false                  |

One thing is missing today: a block receives only the props stored in the page, so a product list cannot show live data. How a
block gets data from the server is to be designed, for every module, before the shop is built.
