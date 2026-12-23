# Proposal: a product catalogue that feeds every sales channel

Status: **for discussion**. Nothing here is built. Written from reading the code at `eba3f5e` and the public documentation of the channels on 23 December 2026. No feed was sent to any of them.

It adds to "Planned: e-commerce" in [modules.md](../modules.md#planned-e-commerce), and does not design the cart, the payments or the orders. It is about what comes before and around them: products described once, and well enough for the site, search engines, advertising channels and agents.

## The idea

**One catalogue, many readers.** A price is written in one place. The product page, its structured data and each feed read it from there, so they cannot disagree. Disagreement is what channels refuse: Google wants the [price](https://support.google.com/merchants/answer/6324371?hl=en) and the [availability](https://support.google.com/merchants/answer/6324448?hl=en) of the feed to match the page.

No channel is the main one. The catalogue uses our own names, and each channel is a small map from them to its own. A new channel is a new map.

## Summary

| #   | Part                                                                  | Where           | Size   | Priority |
| --- | --------------------------------------------------------------------- | --------------- | ------ | -------- |
| 1   | [What the core needs first](#1-what-the-core-needs-first)             | core            | large  | first    |
| 2   | [The catalogue](#2-the-catalogue)                                     | module          | large  | high     |
| 3   | [Prices with a history](#3-prices-with-a-history)                     | module          | small  | high     |
| 4   | [Product pages](#4-product-pages)                                     | module          | medium | high     |
| 5   | [One feed for each channel](#5-one-feed-for-each-channel)             | module          | medium | high     |
| 6   | [A check before the channel's](#6-a-check-before-the-channels)        | module          | medium | high     |
| 7   | [Which product goes where](#7-which-product-goes-where)               | module          | small  | high     |
| 8   | [Texts and pictures made with AI](#8-texts-and-pictures-made-with-ai) | core and module | small  | high     |
| 9   | [Pictures that channels accept](#9-pictures-that-channels-accept)     | core            | small  | medium   |
| 10  | [Tools for the agent](#10-tools-for-the-agent)                        | module          | medium | high     |
| 11  | [Faster updates](#11-faster-updates)                                  | module          | medium | later    |

"Module" is one module, `modules/shop`.

## 1. What the core needs first

Four extension points are missing. None of them names the shop, and [articles](seo.md#12-articles-authors-and-dates) need the first three too.

- **Blocks with live data.** A block receives only the props stored in the page. Pictures already work in another way: the page stores an address, and `PageController` sends what belongs to it in a separate prop, `images`. The same could hold for data: `block.json` names a source, such as `shop/products`, the module registers a PHP function for it, and the page sends the result beside the blocks. The page keeps the question ("the six newest of this category") and never the answer.
- **Public pages of a module.** A module can register a route, but it has no way to answer with the header, the footer, the theme and the meta tags of the site. What `PageController` does around the blocks would become something a module can call.
- **Addresses in the sitemap**, which lists only pages today.
- **[Structured data](seo.md#4-structured-data)**, already in the search proposal.

`PagePath` already refuses a page at an address that a route answers, so a page and a product cannot take the same one.

**Check.** With no module installed nothing changes: `NoModulesTest`. A source that throws leaves out its block, not the page.

## 2. The catalogue

A **product** is what a person looks at. A **variant** is what a person buys, with its own code, price and stock. A product without choices has one variant, so the rest of the code has one case.

| Field                                      | Why                                                                                                                                                                                                                       |
| ------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `sku` of the variant                       | The identity in every channel. **Never changes and is never used again**, also when title, price or stock change. At most 50 characters, the limit of [Google](https://support.google.com/merchants/answer/7052112?hl=en) |
| code of the product                        | Groups the variants: `item_group_id`, or `group_id` for OpenAI                                                                                                                                                            |
| title, description, brand, condition       | Plain text. The title of a variant includes what is different                                                                                                                                                             |
| `gtin`, `mpn`                              | As the manufacturer gives them. Empty when there are none, never made up                                                                                                                                                  |
| options                                    | Colour, size, and any other                                                                                                                                                                                               |
| price, sale price, currency                | [Part 3](#3-prices-with-a-history)                                                                                                                                                                                        |
| availability                               | In stock, out of stock, preorder, backorder, with the day for the last two                                                                                                                                                |
| category                                   | Ours for the site, and the Google one for the channels that read it                                                                                                                                                       |
| measure                                    | Weight, volume or length, for the [price per unit](https://eur-lex.europa.eu/eli/dir/1998/6/2022-05-28/eng)                                                                                                               |
| manufacturer, responsible person, warnings | Article 19 of the [EU regulation on product safety](https://eur-lex.europa.eu/eli/reg/2023/988/oj/eng) asks for them in an online offer                                                                                   |

Money is a whole number of the smallest unit with its currency, never a decimal in floating point.

A product that is no longer sold becomes out of stock before it disappears: Google warns that a deleted product [takes a long time to show again](https://support.google.com/merchants/answer/6324448?hl=en), and Meta prefers ["out of stock"](https://developers.facebook.com/documentation/ads-commerce/catalog/guides/scheduled-feeds) so that it can still show similar products.

**Check.** A code that was used once is refused for another variant. A product cannot be published without what every channel asks for.

## 3. Prices with a history

In the European Union, whoever announces a reduction must show the [lowest price of at least the 30 days before](https://eur-lex.europa.eu/eli/dir/1998/6/2022-05-28/eng) (Article 6a of Directive 98/6/EC). It cannot be rebuilt later, so the history has to be there **from the first day**, even if nothing shows it yet.

**Change.** A table with each price of a variant and when it started. When a reduction begins, the shop works out the earlier price and shows it. An earlier price that is higher than that is refused, with a message that says the right one.

Member states may have other rules for goods that go off, for new products and for reductions that grow, so the period is a setting. This is not legal advice, and the owner confirms it.

**Check.** A price that rises for a day and then "drops" does not make a discount.

## 4. Product pages

- One address for the product, and one that selects a variant, such as `/products/coat?size=m`. It works on the first request, without JavaScript, because channels and agents open it that way: see [part 2](seo.md#2-content-without-javascript) and [part 21](seo.md#21-one-interface-for-people-and-agents) of the search proposal.
- `Product` with `Offer`, and `ProductGroup` for the [variants](https://developers.google.com/search/docs/appearance/structured-data/product-variants), made from the catalogue: [what Google reads](https://developers.google.com/search/docs/appearance/structured-data/merchant-listing).
- Shipping and [returns](https://developers.google.com/search/docs/appearance/structured-data/return-policy) once for the shop, with exceptions on the product.
- Ratings only from reviews that the shop really received. An agent never writes one.

**Check.** For each variant, the price and the availability are the same in the page, in the structured data and in each feed. This is the most important test of the module.

## 5. One feed for each channel

All four channels can read a file from an address, and all four read delimited text. So one writer is enough, with four maps.

|                  | Google Merchant Center                                                           | Meta                                                                                                              | ChatGPT Ads                                                    | TikTok                                                                            |
| ---------------- | -------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------- | --------------------------------------------------------------------------------- |
| File             | [TSV or XML](https://support.google.com/merchants/answer/12158380?hl=en)         | [CSV, TSV or XML](https://developers.facebook.com/documentation/ads-commerce/catalog/reference)                   | [CSV](https://developers.openai.com/ads/product-feeds)         | [CSV, TSV or XML](https://business-api.tiktok.com/portal/docs/create-a-feed/v1.3) |
| Reads it         | [once a day](https://support.google.com/merchants/answer/14991445?hl=en) at most | [once an hour](https://developers.facebook.com/documentation/ads-commerce/catalog/guides/scheduled-feeds) at most | not stated in what we read                                     | on a schedule                                                                     |
| Code             | `id`                                                                             | `id`                                                                                                              | [`item_id`](https://developers.openai.com/commerce/specs/feed) | [`sku_id`](https://ads.tiktok.com/help/article/catalog-product-parameters)        |
| Address, picture | `link`, `image_link`                                                             | `link`, `image_link`                                                                                              | `url`, `image_url`                                             | `link`, `image_link`                                                              |
| Available        | `in_stock`                                                                       | `in stock`                                                                                                        | `in_stock`                                                     | `in stock`                                                                        |
| Preorder         | `preorder`                                                                       | see its reference                                                                                                 | `pre_order`                                                    | `preorder`                                                                        |
| Asks also for    | what depends on product and country                                              |                                                                                                                   | `seller_name`, `target_countries`                              | `condition`, `brand`                                                              |

The small differences in that table are the reason to have maps, tests and no feed written by hand.

- **Address:** `/feeds/<channel>-<secret>.csv`, with `X-Robots-Tag: noindex`. The secret can be changed. The data is public, but a list of every price is a gift to a competitor.
- **Made by the scheduler**, not at each request: Narvi needs no queue worker, and a catalogue can be large. The new file replaces the old one only when it is complete.
- **An empty or much smaller feed is not published** without a person who confirms: some channels delete what is missing from it.

What we could not confirm: whether catalogue ads on TikTok are open to every account in Italy. Its help page speaks of managed accounts in some markets. ChatGPT Ads [are open in Italy](https://help.openai.com/en/articles/20001245-ads-manager-availability-by-country), and product feeds there are still a beta. According to [its help](https://help.openai.com/en/articles/20001268-creating-campaigns-from-product-feeds-in-ads-manager) those products appear only in ads, while a [separate route](https://developers.openai.com/commerce/guides/submit-product-feeds) is for being found in ChatGPT.

**Check.** One fixture catalogue and one expected file for each channel: commas, quotes, line breaks, accents, a code with leading zeros, a product on sale and one out of stock.

## 6. A check before the channel's

Channels answer hours later, in their own panel, with their own words. A check in Narvi answers at once, in the shape of a `Violation`: product, field, rule, message.

- **Stops the product:** no price, no picture, an address that does not answer, a sale price that is not lower than the price, a `gtin` whose check digit is wrong.
- **Warns:** a title over the limit of a channel, capitals or "free shipping" in the title, a picture under 500 pixels, no brand, two variants with the same options.

One product with a mistake is left out, and the others go. The panel shows, for each channel, how many products are in, how many are out and why.

## 7. Which product goes where

Policies differ: a channel can refuse a category that another accepts, and one refused product can put an account at risk. So each category has a choice for each channel, **in or out**, and a product can change it.

A new category is out until somebody chooses. Sending the whole catalogue by default is easy to do and hard to undo. The choice, its reason and its date stay in the history.

Narvi does not decide whether a product is allowed. The agent can propose, with the link to the policy, and a person confirms.

## 8. Texts and pictures made with AI

This one matters more to Narvi than to other systems. Google [requires](https://support.google.com/merchants/answer/14743464?hl=en) that titles and descriptions made with generative AI go in `structured_title` and `structured_description`, marked `trained_algorithmic_media`, and that generated pictures keep their IPTC `DigitalSourceType`.

**Today** nothing says who wrote a text, and the WebP copies lose all metadata, that mark included.

**Change.**

- Title and description each remember where they come from: a person, or AI. What a tool of the MCP server writes is AI, unless the call says that a person gave the text. A person who rewrites it in the panel changes it back.
- `media` gets the same field, read from the IPTC of the file when it is uploaded, and the copy for the feeds keeps the mark. It fits next to the [credit for pictures](seo.md#20-credit-for-pictures-and-testimonials).
- The map of each channel decides what to do with it. Only Google asks for it among the documents we read.

**Check.** A generated title goes out as `structured_title` and never as `title`. A generated picture has the mark in the file that the feed points to.

## 9. Pictures that channels accept

Meta wants [JPEG or PNG](https://developers.facebook.com/docs/commerce-platform/catalog/fields/), at least 500 by 500 pixels and up to 8 MB. TikTok wants addresses that end in JPG or PNG. Google also reads WebP, and [asks for 500 by 500 from 31 January 2027](https://support.google.com/merchants/answer/7052112?hl=en).

So the JPEG copy of the [share image](seo.md#5-a-share-image-of-the-right-size) serves the feeds too: one job for both. A new picture gets a new address, because Meta does not notice a change behind the same one. Media files never change after the upload, so this already holds.

## 10. Tools for the agent

| Tool                                                                           | Scope   |
| ------------------------------------------------------------------------------ | ------- |
| `shop_list_products`, `shop_get_product`                                       | `read`  |
| `shop_check_feeds`: what is out, where and why                                 | `read`  |
| `shop_save_product`, with `dry_run`, revision and conflict as for pages        | `write` |
| `shop_save_prices`, many at once, with the old and the new price in the answer | `admin` |
| `shop_save_channel`: categories in and out                                     | `admin` |

An agent **never makes up** a code, a price, a stock, a material, a certification or a review. When a field is missing it asks. A change of price above a limit chosen by the owner waits for a person, as in [part 13](seo.md#13-a-person-answers-for-the-content) of the search proposal.

## 11. Faster updates

A file read once a day is enough for most shops. When stock changes by the hour, each channel has an API for prices and availability. It comes later, one channel at a time, and the file stays the source: two sources that disagree are worse than one that is late.

## What we would leave out

- A copy of the panel of each channel. Campaigns stay where they are.
- An automatic import of the whole catalogue into every channel.
- A connector for each marketplace. The map for a new channel is small, and it is added when somebody needs it.

## Suggested order

1. Part 1, with [articles](seo.md#12-articles-authors-and-dates) as the smaller test.
2. Parts 2 and 3 together: identities and price history cannot be added later.
3. Parts 4 and 9.
4. Parts 5, 6, 7 and 8 with one channel, then the others.
5. Part 10 along the way, a tool with each part.
6. Part 11 if a shop asks for it.

What a visitor does, from seeing a product to buying it, is measured with [the proposal on measurement](measurement.md). The `sku` is the identity there too, so that a sale finds its product.

## Questions for Marco

| #   | Question                                                                | What we suggest                                                                                |
| --- | ----------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------- |
| 1   | Does live data for blocks follow the way of `images`?                   | Yes: the page stores the question, the server sends the answer                                 |
| 2   | Can the catalogue come before cart and payments?                        | Yes, but the feeds only when a visitor can really buy                                          |
| 3   | Is a price change a matter for `write` or for `admin`?                  | `admin`, with a limit above which a person confirms                                            |
| 4   | Do we record whether a text or a picture was made with AI, in the core? | Yes for pictures, in the module for products                                                   |
| 5   | Which channel first?                                                    | Google Merchant Center: its specification is the most complete, and the others are close to it |

## For an agent that works on this

- Read `AGENTS.md` first: it wins over this file. Take one part at a time, and only one that has been agreed.
- The channels change often. Read the linked specification again before you write a map.
- Delete a part from this file when it is built: the documentation then says what it does.
