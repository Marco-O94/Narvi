# The language of the panel

The panel, its sign-in pages and its error pages are in English or in Italian. Each person chooses the language in "Your account", "Appearance". Without a
choice it is the first language that the browser asks for and the panel has, else English.

The English text is in the code, and it is the key of its translation. Nothing else follows this language: the public site, the mails to visitors, the
MCP server and the commands each keep their own.

## In JavaScript

Everything is in `@/lib/t`:

```tsx
import { language, msg, t, tn, tx } from '@/lib/t';

// A text, with its values as ":name".
t('Save');
t('Delete ":title"?', { title: page.title });
<Input placeholder={t('Search the pages')} aria-label={t('Search')} />;

// A count: the form for 1, "|", the form for the rest. ":count" is the number.
tn(':count page|:count pages', total);
tn(
    'Delete :count image of ":name"?|Delete :count images of ":name"?',
    images.length,
    { name },
);

// A sentence that holds elements. A function draws the words between the tags, and a value can be an element. It gives nodes, not a string.
tx('Read <a>the guide</a> before you turn on :name.', {
    a: (words) => <TextLink href={guide}>{words}</TextLink>,
    name: <strong>{name}</strong>,
});

// One English text with two translations. The key in the file is "Published [product]".
t('Published', {}, 'product');

// Outside a function the language is not known yet: mark the text there, and translate it where it is shown.
const tabs = [{ id: 'all', title: msg('All') }];
tabs.map(({ title }) => t(title));
// With a context, write it in both: msg('Paid', 'order'), and t(text, {}, 'order') where it is shown.

// The breadcrumbs of a screen are such a case. Make the layout a function.
Users.layout = () => ({ breadcrumbs: [{ title: t('Users'), href: index() }] });
```

- The key is a whole text or a choice between whole texts, `t(on ? 'Turn off' : 'Turn on')`. Never a template or a sum: the order of the words changes from
  one language to another. Write the whole sentence, not its pieces.
- Dates, times and numbers take `language()` where they had `'en'`: `date.toLocaleDateString(language(), { dateStyle: 'medium' })`. Call it inside a
  function, also for `new Intl…`. Use `day()`, `dateOf()` and `priced()` of `@/lib/amounts`, `RelativeTime`, and `languageName()` of `@/lib/language`. What a field
  holds and what goes to the server does not change with the language.
- Never compare a text that `t()` gave, and never use it as an id or as a value of the server. `english()` gives back the text it came from.
- Never give `t()` what a person wrote, such as the title of a page: a page called "Shop" keeps its name.
- Blocks, `resources/js/pages/site/` and the `site/` pages of a module are of the public site: no `t()` there.

## In PHP

`__('Page saved.')`, `__('The path :path is taken.', ['path' => $path])` and `trans_choice('{1} One page|[2,*] :count pages', $count)`, with the same rules for the
key. During a request of the panel they answer in its language, and everywhere else in English.

- A text that is stored, sent by mail or shown to visitors keeps its own language. Do not store what `__()` gives: store English or a code, and translate it where the panel
  shows it. What is stored in English comes out in the language of the panel with `App\StoredText::inPanel()`, when its text is a key in `lang/keys/`.
- A text that the MCP server and the panel share can use `__()`: for the MCP server it stays in English.
- What the panel knows but does not say with `__()`, such as the title of a module or of a block, goes to the browser in English, and the screen gives it to `t()`. This also holds for what is
  shown of a module that is off: PHP does not have its translations, and the browser does.
- `app()->getLocale()` is the language of the panel only during its requests. The default language of the content of a site is `config('app.site_locale')`.
- The messages of Laravel are in `lang/<language>/validation.php`, `auth.php`, `passwords.php` and `pagination.php`. They stand at their field and do not name it. What
  the JSON Schema of the blocks says is put in words by `resources/js/lib/error-words.ts`.

## Where the translations are

| File                                   | What it holds                                                                    |
| -------------------------------------- | -------------------------------------------------------------------------------- |
| `lang/it.json`                         | The texts of the core: `{ "Save": "Salva" }`. PHP and the browser read it        |
| `modules/<name>/lang/it.json`          | Those of a module that the core does not have already                            |
| `lang/keys/<area>.json`                | The keys that no code writes in `t()` or `__()`, and the words that are the same |
| `modules/<name>/lang/keys/<area>.json` | The same for a module                                                            |

One text has one translation in all the files. When two are needed, give one a context.

A file of keys is:

```json
{
    "about": "The titles of the blocks, from their block.json.",
    "keys": ["Card", "Gallery"],
    "same": ["Slug"]
}
```

`keys` are the texts that reach `t()` or `__()` in a variable. The check finds some of those by itself, so leave them out: what is in `msg()`, the titles and
descriptions in `block.json`, what `composer.json` says of a module, and the titles that a provider gives to `navigation()`, `summary()`, `dashboardList()` and
`setupStep()`. Any other it cannot find: when you write or change one, change its key too. `same` are the words that are the same in both languages, which the check would refuse.

The build reads the modules in `modules/`. The screens of a module installed anywhere else stay in English.

## The check

```sh
node tests/panel-texts.mjs                                # everything
node tests/panel-texts.mjs modules/shop               # the files that start so
node tests/panel-texts.mjs --unwrapped modules/shop       # what looks like a text and is not translated: a hint, with false alarms
```

It says, file by file, which texts have no translation, which translations nothing uses, are empty, are the same as in English, or have other values, elements or forms than the
English, and which text has two translations. `npm test` runs it too, in `resources/js/panel-texts.test.ts`.

The tests are in English and need no setup. One in another language calls `await speak('it')`, and `await speak()` after it.

## Another language

Add its tag to `App\PanelLanguage::ALL`, then write `lang/<tag>.json`, one for each module, and the four files of Laravel and `rules.php` in `lang/<tag>/`. Add its calendar to `locales` in
`resources/js/components/date-field.tsx`. For a language with more than two forms
of a count, `tn()` needs `Intl.PluralRules`.
