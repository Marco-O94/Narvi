# Proposal: measurement without a master

Status: **for discussion**. Nothing here is built. Written from reading the code at `eba3f5e` and the public documentation of the tools on 23 December 2026. No tool was connected.

## The idea

A site usually starts from a tool: it installs Google Analytics, and from then on its data has the shape of Google Analytics. We propose the opposite.

**Narvi owns the events, the owner chooses the tools.** The site says "a form was sent" once, in its own words. Each connected tool gets a translation. To change from Google Analytics to Matomo, or to use both for a month, is a setting: no page and no block changes.

- **No tool is the default**, and none is recommended by the interface. The list is in alphabetical order.
- **Nothing connected means nothing loaded**: no script, no cookie, no request to others.
- **AI writes configuration, never code.** So there is no box to paste a script in. A tool is an adapter that entered through the repository, and what an owner or an agent writes is only its settings.

## Summary

| #   | Part                                                                    | Where  | Size   | Priority      |
| --- | ----------------------------------------------------------------------- | ------ | ------ | ------------- |
| 1   | [One list of events](#1-one-list-of-events)                             | core   | medium | high          |
| 2   | [Adapters](#2-adapters)                                                 | module | medium | high          |
| 3   | [Consent](#3-consent)                                                   | module | medium | high          |
| 4   | [The section "Integrations"](#4-the-section-integrations)               | module | medium | high          |
| 5   | [Results where decisions are made](#5-results-where-decisions-are-made) | module | medium | medium        |
| 6   | [Confirmed events from the server](#6-confirmed-events-from-the-server) | module | medium | with the shop |

"Core" is only the function that blocks call. The rest is one module, `modules/measurement`. Without it, that function does nothing.

## 1. One list of events

**Today.** Nothing is measured, and a block has no way to say that something happened.

**Change.** One function for blocks, `measure()`, in `resources/js/lib/`, and a closed list of events in the repository:

| Event                                        | When                                  | What it carries                    |
| -------------------------------------------- | ------------------------------------- | ---------------------------------- |
| `page_view`                                  | a page is shown                       | path                               |
| `contact_click`                              | a telephone, email or messaging link  | which kind                         |
| `form_sent`                                  | the server accepted it, not the click | which form                         |
| `product_view`, `cart_add`, `checkout_start` | with the shop                         | `sku`, quantity, value, currency   |
| `purchase`                                   | the order is confirmed                | order code, items, value, currency |

- The names are ours. The adapter for Google turns `cart_add` into [`add_to_cart`](https://developers.google.com/analytics/devguides/collection/ga4/reference/events), the one for OpenAI turns `purchase` into its own [`order_created`](https://developers.openai.com/ads/conversion-tracking).
- **Never a name, an email address, a telephone number or the text of a message.** The list has a schema, and a field that is not in it is dropped.
- Links are recognized from their address, so existing blocks measure `contact_click` without a change.

**Check.** With no adapter, `measure()` does nothing and the pages have no request to another host. An unknown field does not get through.

## 2. Adapters

An adapter is a PHP class with a schema for its settings, and a small script that loads the tool and translates the events. A module registers it with one new method of `Modules`, so somebody else can write one without asking us.

What we would start with, to prove that the interface is not made for one company:

| Tool             | Where the data can live                                                                                                              | Without cookies                                                                                                         | Own MCP server                                                                         |
| ---------------- | ------------------------------------------------------------------------------------------------------------------------------------ | ----------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------- |
| Google Analytics | Google                                                                                                                               | no such mode in what we read; [consent mode](https://developers.google.com/tag-platform/security/concepts/consent-mode) | [yes](https://developers.google.com/analytics/devguides/MCP), read-only                |
| Matomo           | own server or its cloud                                                                                                              | [a setting](https://matomo.org/faq/general/faq_157/)                                                                    | [yes](https://matomo.org/faq/how-to/how-to-configure-the-matomo-mcp-server/), a plugin |
| Plausible        | [own server or its cloud](https://plausible.io/self-hosted-web-analytics)                                                            | always                                                                                                                  | not checked                                                                            |
| PostHog          | [European or US cloud](https://posthog.com/blog/posthog-cloud-eu); [own server](https://posthog.com/docs/self-host), without support | [a setting](https://posthog.com/tutorials/cookieless-tracking)                                                          | [yes](https://posthog.com/docs/model-context-protocol)                                 |
| Umami            | [own server or its cloud](https://umami.is/)                                                                                         | always                                                                                                                  | [yes](https://umami.is/mcp), read-only                                                 |

They do not do the same job. Plausible and Umami count visits simply. Matomo is closest to a full replacement for Google Analytics. PostHog is made to study how a product is used, with recordings and experiments: more than most sites need.

Then the advertising platforms, only for whoever advertises: Google Ads, Meta, OpenAI, TikTok. **They are a separate group**, because they need another kind of consent.

- Scripts load after the page, and never delay its first image.
- Each adapter lists the hosts it talks to, so a site with a `Content-Security-Policy` knows what to allow.
- Recordings of what visitors do are off, and turning them on says what they collect.
- **Google Tag Manager is a question, not a plan.** It runs any code that somebody writes in its panel, outside the review and the history of Narvi. It is useful to agencies, and it goes against the third point of the idea above.

**Check.** The same test runs on every adapter: the events of part 1 arrive with the right names, nothing leaves before consent, and an unreachable tool does not break the page.

## 3. Consent

Without this part the others should not go live in Europe.

- Three purposes: **necessary**, **statistics**, **marketing**. Each adapter declares its own. Its script is not even downloaded before the visitor agrees.
- "Accept" and "refuse" have the same weight and the same number of clicks. The choice can be changed from a link in the footer, and withdrawing it deletes the cookies that the site can delete.
- The choice is stored with its date and the version of the question. A new tool with a new purpose asks again.
- The same choice is translated for each tool, such as the four signals of Google's consent mode.
- The banner is a block with the theme of the site, that a keyboard, a screen reader and [an agent](seo.md#21-one-interface-for-people-and-agents) can use. No choice is assumed for an agent.
- **When every connected tool is exempt, there is no banner.** It is less common than the makers of the tools say: see below.

Who is exempt depends on the country and on how a tool is set up. **"Without cookies" does not mean "without consent"**: Matomo itself [recommends](https://matomo.org/faq/how-to/how-do-i-use-matomo-analytics-without-consent-or-cookie-banner/) to treat a script in the browser as something that needs consent, also with cookies off, until an authority says otherwise. In Italy the [Garante](https://www.garanteprivacy.it/faq/cookie) treats statistics as technical cookies when the site does them itself in aggregate form, or when a third party gets minimized data and does not combine it. Information for visitors is always needed. So "exempt" is a statement that the owner makes and signs with a date, never a default of an adapter. This is not legal advice.

**Check.** In a browser: before the choice, no request to another host and no new cookie; after a refusal, the same; after a withdrawal, nothing more is sent.

## 4. The section "Integrations"

One page in the panel, for administrators, in groups: **statistics**, **search engines**, **advertising**, **product feeds**.

- Each integration shows whether it is connected, when it last worked and its last error in plain words.
- "Send a test event" says what was sent and what came back.
- Settings come from the schema of the adapter, as the props of a block do.
- **Secrets only go in.** They are encrypted, as the secret of a sign-in provider already is, and neither the panel nor a tool shows them again.
- An agent can read the state and propose settings that are public, such as the code of a property. It cannot send or read a secret. To connect a tool that sends data of visitors to somebody else, a person confirms.

[Search Console and IndexNow](seo.md#18-what-search-engines-report) belong here, and Bing next to Google. So do the [feeds of the shop](ecommerce.md#5-one-feed-for-each-channel).

## 5. Results where decisions are made

**We would not build dashboards.** Each tool has its own, better than ours could be, and several have an MCP server. An agent can connect to Narvi and to that server at once: it reads what happened there, and changes the page here.

What only Narvi can add is the link between the two:

- `measurement_list_events`: what this site measures, with which names in each tool. Without it an agent guesses.
- `measurement_changes`: when each page was published or changed, from its history, to set next to the numbers.
- One small summary for each page, from the tool that the owner chooses: visits, and how many people wrote or bought. It is read once a day by the scheduler and never during a visit.

Two tools never give the same number, because they count in different ways. So the summary always names its source, and never adds two of them.

**Check.** With fake HTTP: a tool that does not answer leaves the last numbers with their date.

## 6. Confirmed events from the server

A browser can block a script, or close before the thank-you page. For an order, the server knows better. OpenAI, Meta and TikTok accept events from a server, and [OpenAI](https://developers.openai.com/ads/conversions-api) recognizes the same event from both sides when it has the same event ID.

- Only for `purchase` and `form_sent`, and only with the consent that the visitor gave, stored with the order. **It is not a way around a refusal.**
- One ID for each event, made by Narvi and used on both sides.
- Sent by the scheduler, with a limited number of tries: Narvi needs no queue worker. An order never waits for it.
- Customer data for matching, even hashed, is a separate choice, off by default.

**Check.** The same order sent twice counts once. Without consent nothing leaves.

## What we would leave out

- Our own statistics tool. Good open source ones exist.
- A box for free scripts in the panel.
- A tool that is on by default, or free in exchange for the data of visitors.
- A score that mixes the numbers of different tools.

## Suggested order

1. Part 1, with `form_sent` in the contact form as the first event.
2. Parts 3 and 4, with **two adapters from the start**: one that can live on the owner's server and Google Analytics. With only one, the interface takes its shape.
3. The other statistics tools, then part 5.
4. Advertising and part 6, with the shop.

## Questions for Marco

| #   | Question                                                            | What we suggest                                                                  |
| --- | ------------------------------------------------------------------- | -------------------------------------------------------------------------------- |
| 1   | Does the core get `measure()`, which does nothing without a module? | Yes: otherwise every block with an event depends on a module                     |
| 2   | Which two adapters first?                                           | Matomo and Google Analytics: the most different in who holds the data            |
| 3   | Google Tag Manager?                                                 | Not in the first version. If it comes, only administrators, with a clear warning |
| 4   | Is the consent banner in this module, or its own?                   | In this module: it is needed by what the module loads                            |
| 5   | May an agent connect a tool by itself?                              | It prepares, a person confirms                                                   |

## For an agent that works on this

- Read `AGENTS.md` first: it wins over this file. Take one part at a time, and only one that has been agreed.
- Read the linked documentation of a tool again before you write its adapter.
- Delete a part from this file when it is built: the documentation then says what it does.
