# Proposal: search engines, AI readers and content people can trust

Status: **for discussion**. Nothing here is built. Written from reading the code at `f46776d`; the starter site was then run on one computer, for the numbers in [part 21](#21-one-interface-for-people-and-agents). No real site was measured.

Each part says what exists, what is missing, a possible change, the files it touches and how to check it. The parts are independent: each can
be one pull request, and any of them can be refused without the others.

## The principle: make trust visible

Google describes good content with E-E-A-T: experience, expertise, authoritativeness and trustworthiness. [Its guide](https://developers.google.com/search/docs/fundamentals/creating-helpful-content) says three things that shape this proposal:

- **Trust is the most important of the four**, and the others contribute to it.
- **E-E-A-T is not a ranking factor by itself**, and no tag or setting gives it to a page. The platform cannot create trust. It can make sure that what earns it is stored, shown to visitors and stated in the markup.
- **"Extensive automation to produce content on many topics"** is on its list of warning signs, and so is changing the date of a page that did not change. Narvi is a CMS that an agent operates, so it should make the honest way the easy one.

So the platform needs a place for each signal, in three layers that always agree because they come from the same data:

| Aspect            | Stored                                                    | Shown to visitors                              | In the markup                                                         | Parts          |
| ----------------- | --------------------------------------------------------- | ---------------------------------------------- | --------------------------------------------------------------------- | -------------- |
| Experience        | who made a picture and when, the author's first-hand role | credit under the picture, a line on the author | `ImageObject` with `creator` and `creditText`                         | 12, 20         |
| Expertise         | author, role, qualifications, subjects, profiles, sources | byline, author page, list of sources           | `author`, `ProfilePage`, `Person` with `sameAs`, `citation`           | 12             |
| Authoritativeness | one identity of the site and its official profiles        | About page, the same name everywhere           | `Organization` with `sameAs` and `logo`                               | 4, 15, 16      |
| Trustworthiness   | contacts, true dates, reviewer, policies                  | contacts, updated date, "reviewed by"          | `LocalBusiness`, `dateModified`, `reviewedBy`, `publishingPrinciples` | 12, 13, 16, 17 |

Rules for all of it: nothing goes in the markup that a visitor cannot see, an empty field prints nothing, and each signal is a field with a schema, so an agent fills it in and `seo_audit` reports what is missing. Schema.org defines all these
properties; Google documents that it uses only some of them, such as `author`, the dates, `sameAs` and the image credit.

For "AEO" and "GEO", the same company says that [optimizing for its AI answers is still SEO](https://developers.google.com/search/docs/fundamentals/ai-optimization-guide), and that structured data is useful but not required for them. So nothing here writes text for machines: it makes visible what is true.

## What is already there

This proposal does not touch it: clean paths, `keep_redirect` and redirects by hand, a real 404 with `noindex`, the meta description, canonical, Open Graph and
Twitter tags, `/sitemap.xml`, `/robots.txt`, `noindex` for a page and for the site, WebP copies at 480, 960 and 1600 pixels with `srcset`, alternative texts, history.

## Summary

| #   | Part                                                                                 | Where           | Size   | Priority     |
| --- | ------------------------------------------------------------------------------------ | --------------- | ------ | ------------ |
| 1   | [The first image loads at once](#1-the-first-image-loads-at-once)                    | core            | small  | high         |
| 2   | [Content without JavaScript](#2-content-without-javascript)                          | core            | small  | high         |
| 3   | [Redirects from an old site](#3-redirects-from-an-old-site)                          | core            | medium | high         |
| 4   | [Structured data](#4-structured-data)                                                | core and module | medium | high         |
| 5   | [A share image of the right size](#5-a-share-image-of-the-right-size)                | core            | small  | medium       |
| 6   | [A title for search engines](#6-a-title-for-search-engines)                          | core            | small  | medium       |
| 7   | [The words of the 404 page](#7-the-words-of-the-404-page)                            | core            | small  | medium       |
| 8   | [A log of missing addresses](#8-a-log-of-missing-addresses)                          | module          | medium | medium       |
| 9   | [An SEO check](#9-an-seo-check)                                                      | module          | medium | medium       |
| 10  | [Pages as Markdown](#10-pages-as-markdown)                                           | core or module  | medium | low          |
| 11  | [More than one language](#11-more-than-one-language)                                 | core            | large  | decide early |
| 12  | [Articles, authors and dates](#12-articles-authors-and-dates)                        | module          | large  | high         |
| 13  | [A person answers for the content](#13-a-person-answers-for-the-content)             | core            | medium | high         |
| 14  | [A choice for each kind of AI crawler](#14-a-choice-for-each-kind-of-ai-crawler)     | core            | small  | high         |
| 15  | [Site icon and ownership](#15-site-icon-and-ownership)                               | core            | small  | high         |
| 16  | [The facts of the business in one place](#16-the-facts-of-the-business-in-one-place) | module          | medium | medium       |
| 17  | [Pages to check again](#17-pages-to-check-again)                                     | module          | small  | medium       |
| 18  | [What search engines report](#18-what-search-engines-report)                         | module          | medium | medium       |
| 19  | [Tools for agents in the browser](#19-tools-for-agents-in-the-browser)               | module          | medium | later        |
| 20  | [Credit for pictures and testimonials](#20-credit-for-pictures-and-testimonials)     | core            | small  | medium       |
| 21  | [One interface for people and agents](#21-one-interface-for-people-and-agents)       | core and module | medium | high         |

**Core or module.** `AGENTS.md` says that an optional feature is a module. The rule used here: what corrects something every site already has is core, and
what a site can do without is a module, `modules/seo`. The module needs two things that `Narvi\Core\Modules\Modules` does not offer today: a way to add structured data to
a public page (part 4), and a way to know that an address was not found (part 8).

## 1. The first image loads at once

**Today.** `BlockImage` gives every image `loading="lazy"`, also the one at the top of the page, which is often the largest thing a visitor sees first (the LCP element).
Chrome's guidance is to never load that one lazily, and to give it [`fetchpriority="high"`](https://web.dev/articles/fetch-priority).

**Change.**

- `PageController` finds the first image in the expanded blocks of the page, only inside the first top-level block, and sends its address as a prop, `lead`. No image there, no `lead`.
- `BlockImage` reads it from a context, as it does with `BlockImagesContext`. For that image it leaves out `loading`, sets `fetchPriority="high"`, and uses
  `sizes="100vw"`: the value `auto` is only for lazy images.
- `app.blade.php` adds a `<link rel="preload" as="image">` with the same `imagesrcset` and `imagesizes`. Without server-side rendering the `<img>` does not exist until
  React runs, so this is where most of the gain should be.

The widths in `srcset` depend on `frame`, which only the component knows. Either the preload uses the plain widths and `BlockImage` does the same for the lead image, or the browser
may download two files. The first is simpler.

**Files.** `app/Http/Controllers/Site/PageController.php`, `resources/js/lib/block-image.tsx`, `resources/js/blocks/frame.tsx`, `resources/views/app.blade.php`, `docs/media.md`.

**Check.** `PublicPageTest`: one preload when the first block has an image, none otherwise. `image.test.tsx`: the lead image is not lazy, the others are. In a browser: one download
of the lead image, and LCP measured before and after on the same page.

## 2. Content without JavaScript

**Today.** Server-side rendering is off by default, and `docs/install.md` says it clearly: without it the content is sent as JSON, and a crawler needs JavaScript. Google
runs it. [A study by Vercel and MERJ](https://vercel.com/blog/the-rise-of-the-ai-crawler) of December 2024 found that the crawlers of OpenAI, Anthropic and Perplexity did not. For a CMS built for
agents this matters. And when the renderer stops, pages lose their HTML and nothing says so. On the starter site, the body of the home page without JavaScript has no text and no link with rendering off, and 658 characters and 7 links with it on.

**Change.** Not a second renderer, only making the state visible:

- A check `rendering` in `App\Installation\Checks`. Rendering on and the process not answering: `failed`. Rendering off: a site can work so, and it should not make
  `narvi:doctor` exit with 1. `Check` has only `ok`, `failed` and `skipped`, so either the message of an `ok` says it, or there is a new status `warning`.
- The same line on the dashboard and next to `discourage_search`, where someone gets a site ready to be found.
- `docs/install.md` recommends it for a public site, and still does not require it.

A fallback in plain HTML made by PHP is possible, but it would need a second description of each block. [Part 10](#10-pages-as-markdown) meets the same question and is the better place to answer it.

**Files.** `app/Installation/Checks.php`, `app/Installation/Check.php`, the dashboard, `docs/install.md`.

**Check.** `InstallTest`: off, on and answering, on and not answering. By hand: `curl` a page with rendering on, and find the text of a block outside the JSON.

## 3. Redirects from an old site

**Today.** `Redirect::rules()` checks the old path with `PagePath`, so it accepts only what a Narvi page could have. When a site moves to Narvi from another system, these cannot be redirected:

| Old address         | Why it is refused          |
| ------------------- | -------------------------- |
| `/chi_siamo.html`   | underscore and dot         |
| `/Servizi/Trekking` | uppercase                  |
| `/caff%C3%A8`       | encoded characters         |
| `/?p=12`            | the query is never matched |

A site with some years of links loses them on the day it moves.

**Change.** Keep the good rule that a redirect leads to a page and never to an address: no chains, no loops, nothing leaves the site. Only the source gets wider.

- A rule `App\Rules\RedirectPath` for the source: starts with one `/`, valid UTF-8, no control characters, 255 characters at most, and not taken by a route or a file. `PagePath` stays as it is for pages.
- One stored form: decoded once, no trailing slash, case kept. `PageController` puts the requested path in the same form before it asks `Redirect::target()`. Today it uses `$request->path()`, which is not decoded.
- **410 Gone** for a page removed on purpose: `page_id` becomes nullable, and null means gone. `target()` must then tell "gone" from "nothing here", and the listing in `SiteController`, which uses `whereHas('page')`, must show those rows.
- **Import** of a CSV with `from,to`: `php artisan narvi:redirects:import <file> --dry-run --json`, and a tool `add_redirects` with at most 500 rows in a call. All rows or none, with one violation for each bad row, as the other tools do.
- **Queries**, such as `/?p=12`: a separate step, only if wanted. `/` always has a page, so the lookup must come before it, and for a short list of names only.

**On the server.** With the usual nginx configuration a missing `.php` file is answered by PHP-FPM and never reaches Laravel. `docs/install.md` should say how to pass those on.

**Files.** `app/Models/Redirect.php`, `app/Rules/`, `app/Http/Controllers/Site/PageController.php`, `app/Http/Controllers/Admin/SiteController.php`, `app/Mcp/Tools/AddRedirect.php`, a migration, `docs/pages.md`.

**Check.** `RedirectsTest`: each row of the table above but the query answers 301; gone answers 410; a page at the path still wins; no source can hide a route; a file with one bad row writes nothing.

## 4. Structured data

**Today.** None. Search engines get no machine-readable statement of who runs the site and where a page sits in it.

**Change.** Made from data that is already checked, never typed as JSON by a person or an agent. This keeps the principle that AI writes configuration, and the markup cannot say something the page does not.

In the core, from what it already knows:

- `WebSite` on the home page: name, address, language.
- `WebPage` on each page: title, description, share image. No `dateModified` from `updated_at`, which also changes when somebody only moves a block: see [part 12](#12-articles-authors-and-dates) for a true date.
- `BreadcrumbList` when the parents of the path are published pages. A parent does not have to exist, so a missing one is left out.

The extension point, one method of `Modules`:

```php
/**
 * Add structured data to the public pages. The core encodes it: a module gives arrays, never HTML.
 *
 * @param  Closure(Page, Site): list<array<string, mixed>>  $data
 */
public function structuredData(string $module, Closure $data): void
```

In `modules/seo`:

- `Organization` or `LocalBusiness`, from [the facts of the business](#16-the-facts-of-the-business-in-one-place).
- `FAQPage` from `core/faq` blocks, read after composites are expanded. Google [no longer shows FAQ results](https://developers.google.com/search/updates) since May 2026, so this only describes the content to other readers. Low value: do it last or not at all.

Other modules gain from the same method: a shop would add `Product`, a calendar `Event`.

**Safety.** Texts of the site go into a `<script>`: encode with `JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR`. An exception in a module is reported and its data left out, as `look()` does with the fonts. Nothing is printed on a page with `noindex`.

**Files.** `src/Modules/Modules.php`, a new `app/StructuredData.php`, `app/Http/Controllers/Site/PageController.php`, `resources/views/app.blade.php`, `modules/seo/`, `docs/site.md`, `docs/modules.md`.

**Check.** `SearchEnginesTest`: the JSON parses; a title with `</script>` stays inside; a draft parent is not in the breadcrumb. `ModulesTest`: a module that throws does not break the page. By hand: the [Rich Results Test](https://search.google.com/test/rich-results).

## 5. A share image of the right size

**Today.** `og:image` is the original file, which may weigh 10 MB, be 8192 pixels wide, be AVIF, and still hold the place where a photo was taken. Some services do not show an image that is too heavy.

**Change.** `MediaVariants` also makes one JPEG, 1200 pixels wide at most, without metadata, on a white background when the image is transparent. It goes in its own column and not in `variants`, which feeds `srcset`. `app.blade.php` uses it with its own size and type, and the original when there is none.
`narvi:media:variants` makes it for the images already there. No cropping: a crop needs a person or a focal point.

**Files.** `app/MediaVariants.php`, `app/Models/Media.php`, a migration, `app/Http/Controllers/Admin/MediaController.php` for the deletion, `resources/views/app.blade.php`, `docs/media.md`.

**Check.** `MediaVariantsTest` with GD and with Imagick; deleting the image deletes the file; `SearchEnginesTest` for the tags.

## 6. A title for search engines

**Today.** The title of a page is also its name in the panel, and it always gets ` · <site>` after it, except on a home page named as the site.

**Change.** A nullable `seo_title` on pages, 255 characters at most, used as it is in `<title>` and `og:title`, without the name of the site. It is part of the history. The Page tab shows a preview of the search result and of the shared link, with a hint on length, never a refusal: engines cut by width and choose their own text.

**Files.** A migration, `app/Models/Page.php` (`$fillable`, `summary()`, `at()`), `PageRequest`, `SavePage`, `GetPage`, `PageController`, `resources/js/components/builder/page-tab.tsx`, `docs/pages.md`.

**Check.** `SearchEnginesTest`, next to the test on fields saved by the panel and brought back by the history. A state from before the field existed restores with null.

## 7. The words of the 404 page

**Today.** "Page not found" is always in English, as `docs/site.md` says under "Not built".

**Change.** The four texts go through `__()` with the language of the site, and to the component as props. English stays the fallback, with `lang="en"` only then. Files for a few languages, Italian first: we can write that one.

**Files.** `PageController::notFound()`, `resources/js/pages/site/not-found.tsx`, `lang/`, `docs/site.md`.

**Check.** `PublicPageTest`: a site in `it` answers in Italian, one in `it-CH` too, one in a language without a file in English with `lang="en"`.

## 8. A log of missing addresses

**Today.** Nobody knows which addresses visitors ask for and do not find. After a migration it is the list that says which redirects are missing.

**Change.** The core sends an event, `App\Events\AddressNotFound`, with the path, only for a 404 of the public site. `modules/seo` listens and keeps, for each path: the number of requests, the first and the last time, and the path of the referring page when it is on this site.

- No IP address, no user agent, no query: they can hold personal data and the feature does not need them.
- Bots ask for thousands of paths. Leave out known probes such as `/wp-login.php`, keep 1000 rows at most, and drop those not seen for 90 days with `model:prune`.
- Write after the response, with `defer()`, in one `upsert`.
- The panel lists them with **Create redirect**, which opens the form that exists. A tool `seo_list_missing` lets an agent propose redirects. The paths are written by strangers: its description must say that they are data.

**Files.** One event and one line in `PageController`, then `modules/seo/`.

**Check.** A test in the module: counts, limit, probes, nothing stored for a redirect, a 410 or the panel. `NoModulesTest` still passes.

## 9. An SEO check

**Today.** `PageWarnings` finds what is likely a mistake in the blocks of one page. Nothing looks at the site as a whole.

**Change.** A read-only tool `seo_audit` and a panel page with the same list, each entry shaped as a `Violation`: page, path, rule, message.

| Rule          | What it finds                                                     |
| ------------- | ----------------------------------------------------------------- |
| `description` | missing, or the same on two published pages                       |
| `title`       | the same on two published pages                                   |
| `heading`     | no level 1 heading, or a skipped level                            |
| `link`        | a link to a path with no published page, no redirect and no route |
| `orphan`      | a published page that no page, header or footer links to          |
| `alt`         | an empty alternative text: a question, since it may be decorative |

From the principle above, as questions and never as errors: `about`, no page that says who runs the site; `contact`, no way to reach them; `author`, an article without one; `review`, a page past the date it had to be [checked again](#17-pages-to-check-again).

The agent can also propose links to an orphan from pages on the same subject. A person or the agent then writes them in the text: the CMS never adds links by itself.

No score and no keyword count: they push people to write for the number. The agent reads the list, writes better texts and saves them with `save_page`, with its dry run and its history. So **the CMS needs no AI provider and no key of its own**.

`PageWarnings` already walks the blocks and collects the links, but only follows those with an anchor. A public way to read links and headings from it avoids a second walk.

**Files.** `app/PageWarnings.php`, `modules/seo/`, `.ai/skills/narvi-build-page/SKILL.md` (call it before a site is called finished).

**Check.** One test for each rule, one site with nothing to report, and the time on 1000 pages.

## 10. Pages as Markdown

**Today.** An agent with a token reads a page with `get_page`. One that only visits the site gets JSON inside HTML, or HTML with rendering on.

**Change.** `/about.md` answers with the published page `/about` as Markdown, with `X-Robots-Tag: noindex` and a canonical `Link` header, so that it does not compete with the page. No page can have a dot in its path, so nothing clashes; the home page would be `/index.md`.

The open question is who turns a block into Markdown. A primitive is React, and PHP does not know which prop is a title. Options:

1. A generic reader of the texts in the schema: no work for each block, poor structure.
2. An optional field in `block.json` that names the role of a prop, such as `heading` or `text`: good structure, but it changes the block contract.
3. From the HTML of server-side rendering: exact, and only for sites that have it.

We lean to 2, if the contract is going to change anyway, and otherwise to wait.

**`llms.txt`** could list those pages. Google [says it does not need it](https://developers.google.com/search/docs/fundamentals/ai-optimization-guide) for Search, and we know of no measured benefit elsewhere. Cheap once the Markdown exists, not worth it before.

## 11. More than one language

**Today.** One language for each site, "Not built" in `docs/site.md`. Sites for tourism, which we work on most, nearly always need two or more.

We do not propose a design here, only to decide early whether it is a goal, because it touches pages, paths, header, footer, redirects, sitemap and every tool. The smallest version that would work:

- `language` on a page, null for that of the site, and a `translation_group` that ties pages together.
- `hreflang` in the head and in the sitemap, made from the group, with `x-default`. Each page lists all the others and itself, or engines ignore it.
- A header and a footer for each language.
- Each page keeps its own path. A prefix such as `/en` is a convention, not a rule.

If the answer is no, a site for each language still works, and only `hreflang` between sites is missing.

## 12. Articles, authors and dates

**Today.** Everything is a page. There is no author, no date that a visitor can see, no category, no list that updates itself and no feed.

**Change.** A module, `modules/articles`, on top of the pages and not beside them: an article is a page with one more row, so paths, history, trash and tools stay the same.

- **Author:** name, role, a short text on what they know, qualifications, subjects, a picture, public profiles, and a page of the site about them, marked up as [`ProfilePage`](https://developers.google.com/search/docs/appearance/structured-data/profile-page). A real person, or the organization when nobody signs. An author is not a user of the panel: many never sign in, and an account must not become public by itself.
- **Two dates written by people:** published, and updated. The second changes only when somebody says that the content changed. `updated_at` stays for the machine. Google asks for [a visible date that agrees with the structured one](https://developers.google.com/search/docs/appearance/publication-dates).
- **Reviewed by**, optional, another of the authors, with a date, for subjects such as health, money or safety, where Google gives more weight to these signals.
- **Sources**, optional: a list of titles and addresses, shown at the end.
- Blocks `articles/byline`, `articles/list`, `articles/author` and `articles/sources`, categories, an RSS feed, and [`Article` data](https://developers.google.com/search/docs/appearance/structured-data/article) through part 4.

It waits for something that `docs/modules.md` already names under "Planned: e-commerce": a block receives only the props stored in the page, so a list cannot show live data. Articles are a smaller case than a shop to design it on.

**Check.** Moving a block does not change the updated date; the visible date and the structured one agree; an article without an author can be saved and is in the report of part 9.

## 13. A person answers for the content

**Today.** The history already says which access token made a change: a very good base. But a token with the scope `write` publishes at once, and nothing says whether a person has read the page.

**Change.**

- A site setting, off by default: **a person publishes**. With it, a call over the MCP server saves drafts, and `publish_page` and changes to a public page are refused with a rule that says why. The local server is included, or the setting protects nothing.
- For a public page the agent needs somewhere to leave its change: a proposed version next to the public one, which a person compares and accepts. This is the larger half, and can come second.
- The instructions of the server and `narvi-build-page` say what an agent must never make up: an author, a qualification, a review, a first-hand experience, a price, a source. They already say it for prices, addresses and quotations. When a fact is missing, it asks.
- The skill asks the owner for what only they know, before it writes: cases, numbers, pictures, mistakes. That is the experience no model has.

**Files.** `app/Site.php`, `app/Mcp/Servers/NarviServer.php`, `app/Mcp/Tools/PublishPage.php`, `app/Mcp/Tools/SavePage.php`, `app/Mcp/Tools/RestorePageRevision.php`, `.ai/skills/narvi-build-page/SKILL.md`, `docs/mcp.md`.

**Check.** With the setting on, no tool can change what a visitor sees on a page, restoring a revision and recovering from the trash included.

## 14. A choice for each kind of AI crawler

**Today.** `/robots.txt` has one group, for everybody. An owner who does not want to train models has no way to say it, and a single "block AI" switch would also take the site out of the answers.

**Change.** Two settings, both on "allow" as today, because the companies use different names for each purpose:

| Setting            | Names                                                | When refused                                    |
| ------------------ | ---------------------------------------------------- | ----------------------------------------------- |
| Search and answers | `OAI-SearchBot`, `Claude-SearchBot`, `PerplexityBot` | the site is less visible, or absent, in answers |
| Training           | `GPTBot`, `ClaudeBot`                                | the content is not used for future models       |

Sources: [OpenAI](https://developers.openai.com/api/docs/bots), [Anthropic](https://support.claude.com/en/articles/8896518-does-anthropic-crawl-data-from-the-web-and-how-can-site-owners-block-the-crawler), [Perplexity](https://docs.perplexity.ai/docs/resources/perplexity-crawlers). The fetchers that act for a person, such as `ChatGPT-User`, are a third kind: we would leave them alone, and some do not follow `/robots.txt` anyway.

A crawler follows only the group that names it, so a named group must repeat the private paths. The names live in the code, with a link to each source.

**Files.** `SearchEngineController::robots()`, `app/Site.php`, `resources/js/pages/admin/site.tsx`, `docs/site.md`.

**Check.** `SearchEnginesTest`: refusing training leaves search allowed; no group opens `/admin`.

## 15. Site icon and ownership

**Today.** `/favicon.ico` is a file of the repository, so every site shows the same icon until somebody replaces it on the server. There is no field for the codes that prove to Google and Bing who owns the site.

**Change.** `icon` in the site settings, an image of the library, square, with PNG copies made by `MediaVariants`. And two fields for the verification codes: only the code, checked against letters, digits, `-`, `_` and `=`, never a whole tag.

**Files.** `app/Site.php`, `app/MediaVariants.php`, `resources/views/app.blade.php`, `resources/js/pages/admin/site.tsx`, `docs/site.md`.

**Check.** `SearchEnginesTest`: the tags are there, on the home page and on the page of a site without pages; a pasted tag is refused with a message that says what to send.

## 16. The facts of the business in one place

**Today.** An address or an opening time is typed in each block that shows it. When it changes, some page keeps the old one.

**Change.** One record in `modules/seo`: name, legal name, tax number, address, coordinates, telephone, email, opening hours with exceptions, official profiles, and the pages of the site that say who it is, how to reach it and how it works (about, contacts, policies). It feeds the `Organization` or `LocalBusiness` data of part 4, and two tools, `seo_get_business` and `seo_save_business`, so an agent reads the facts before it writes and does not guess.

A block that shows them live waits for the same design as part 12. Until then, the check of part 9 can say that a telephone number in a page is not the one of the record.

**Check.** The structured data has only fields that are filled in; a change of the hours is in the page data at the next request.

## 17. Pages to check again

**Today.** Nothing says that a page with prices, times or a season is old.

**Change.** An optional date on a page, "check again by", in a table of `modules/seo`. The dashboard counts those that are due, with `summary()`, and `seo_audit` lists them. Whoever checks says **still right**, which only moves the date, or changes the page. Only a real change of the content touches the updated date of part 12.

**Check.** Confirming a page changes neither its content, nor its revision, nor any date that visitors or engines see.

## 18. What search engines report

**Today.** Whoever writes, person or agent, does not see what happens to a page after it is published.

**Change.** Two separate things in the module, both off until configured:

- **Search Console**, read-only: clicks, impressions and queries of each page. Since December 2026 [its API also has the data of Google's AI features](https://developers.google.com/search/blog/2026/12/search-console-api-ai-platforms), by page and not by query. A tool, `seo_page_performance`, lets the agent work on pages that people look for, instead of guessing. The credentials are encrypted, and the numbers come from a daily job, never from a public request.
- **[IndexNow](https://www.indexnow.org/documentation)**: tells Bing and others when a page is published, changed or removed, from the queue. Google does not take part. Not for a draft, a page with `noindex` or a site with `discourage_search`.

**Check.** With fake HTTP: an error of either service never stops a page from being saved or shown.

## 19. Tools for agents in the browser

[WebMCP](https://developer.chrome.com/docs/ai/webmcp) lets a page declare what an agent in the browser can do on it, such as sending a form. Narvi already describes its blocks with schemas, so it would suit it, and `BlockForm` is the one place to add it. It is still a proposal on trial in Chrome: worth following, not building on. The interface of [part 21](#21-one-interface-for-people-and-agents) comes first, because every agent can use it today.

## 20. Credit for pictures and testimonials

**Today.** An image has a name and an alternative text, and nothing on who made it. The WebP copies lose the metadata of the original, credit included. A quotation has an author and a role, with no way to say where it comes from.

**Change.**

- On `media`: `credit`, `creator`, `taken_on` and `license_url`, all optional. `BlockImage` cannot show a credit by itself, so `core/image` and `core/gallery` get a choice, `showCredit`, and the text comes with `Media::images()`. The markup follows Google's [image metadata](https://developers.google.com/search/docs/appearance/structured-data/image-license-metadata).
- On `core/quote`: an optional `source`, a link to where the words can be checked. No `Review` markup for the testimonials a business shows about itself: Google does not give stars for those.

**Files.** A migration, `app/Models/Media.php`, `app/Http/Controllers/Admin/MediaController.php`, `resources/js/lib/block-image.tsx`, `blocks/core/image/`, `blocks/core/gallery/`, `blocks/core/quote/`, `docs/media.md`.

**Check.** `narvi:verify`; a credit changed in the library changes on every page; an image without one prints nothing.

## 21. One interface for people and agents

An agent that visits a site for somebody reads [the HTML, the accessibility tree and screenshots](https://web.dev/articles/ai-agent-site-ux). What helps it helps people too: real links and buttons, labels, a layout that does not move. So we propose **one interface for everybody**, and no second site for agents.

**Today.** A very good start. Measured on the three pages of `narvi:starter`, published, in Chrome 159:

| Check                                                                                                                          | Result                                                           |
| ------------------------------------------------------------------------------------------------------------------------------ | ---------------------------------------------------------------- |
| Lighthouse 13.9.1, [Agentic Browsing](https://developer.chrome.com/docs/lighthouse/agentic-browsing/scoring), home and contact | both audits that apply pass: accessibility tree and layout shift |
| axe on home, contact and 404, at 1280 and 390 pixels                                                                           | no violation                                                     |
| Menu, headings, fields and buttons                                                                                             | found by role and name; the current page is marked               |
| Contact form with JavaScript                                                                                                   | sent, and the confirmation is in a `status` region               |

Lighthouse passes also with server-side rendering off, because it runs JavaScript: it does not replace the check of [part 2](#2-content-without-javascript).

Three things were not right:

1. **A message can be lost while the visitor reads that it was sent.** The form has a hidden field, `website`, and the server drops what fills it in. It is out of the accessibility tree, but an agent that works on the HTML can fill in every field, and so can a browser extension.
2. **Without JavaScript the form works and does not say so.** With rendering on, the message is stored, and the page comes back without a confirmation. Whoever sent it may send it again.
3. **There is no link to skip to the content.** It matters most to people who use a keyboard, on a site with a long menu.

**Change.**

- Store such a message as suspected spam: out of the count of unread messages, in its own list, deleted after some days. The answer stays the same for everybody, so a bot still learns nothing.
- `MessageController::store()` also leaves the result in the session, and the first render of `BlockForm` reads it. The same way brings back the errors.
- A first link in `Frame` to `<main id="content" tabindex="-1">`, visible on focus. Its words need the language of the site, as those in [part 7](#7-the-words-of-the-404-page).
- Rules in `docs/blocks.md` for the blocks to come, such as search, filters, a large menu or a cart: each state that matters has an address, each result is said in the text, and nothing appears only on hover.
- A test in a browser on the starter site, in CI: find the contact page from the menu and send the form, by role and name only, with JavaScript and without. axe already runs on each fixture, not on a whole page.

**Files.** `modules/contact/src/`, `resources/js/lib/block-form.tsx`, `resources/js/blocks/frame.tsx`, `docs/blocks.md`, `.github/workflows/tests.yml`.

**Check.** `ContactTest`: a message with `website` filled in is stored apart and not counted as unread. In a browser without JavaScript, a sent form shows its confirmation and a refused one its errors.

## What we would leave out

- A second site, or other content, for agents.
- Texts written for AI systems, or a page for each way to ask the same question: made to manipulate results, Google treats them as spam.
- A "GEO score" or an "E-E-A-T score": neither exists, and Google gives no such number.
- Invented authors, reviews or experiences, and dates moved to look fresh.
- FAQ blocks added only for their markup.

## Suggested order

1. Parts 1, 7, 14 and 15: small, and little to decide.
2. Parts 3 and 5, before the first site moves to Narvi.
3. Part 2, once the status of a check is decided, part 21, and the first half of part 13.
4. Part 4, then 16, 9 and 17, which share `modules/seo`.
5. Part 12, once a block can show live data.
6. Parts 6, 8, 18 and 20.
7. Parts 10, 11 and 19 after a talk.

## Questions for Marco

1. Is the line between core and `modules/seo` where you want it?
2. Do you accept `structuredData()` on `Modules`, and an event for a missing address?
3. May a redirect lead to nothing, as a 410, or should that be a separate table?
4. A `warning` status for `narvi:doctor`: yes, or is the message of an `ok` enough?
5. Is more than one language a goal of Narvi?
6. Should an owner be able to ask that only a person publishes, also against an agent with the scope `write`?
7. Would articles be the first case for blocks with live data, before the shop?
8. May the contact form keep what its hidden field catches, as suspected spam, instead of dropping it?
9. Who does what? We can start with part 1 and part 7, one pull request each.

## For an agent that works on this

- Read `AGENTS.md` first: it wins over this file. Take one part at a time, and only one that has been agreed.
- The files listed are where to start, not a complete list. Names of new classes, methods and tools are proposals.
- Update the document of the area in the same change, with its "Not built" list, and run `composer ci:check`. After a change in `modules/`, run `narvi:modules:publish`.
- Delete a part from this file when it is built: the documentation then says what it does.
