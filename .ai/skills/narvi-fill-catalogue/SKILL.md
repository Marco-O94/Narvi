---
name: narvi-fill-catalogue
description: 'Add, describe, price, publish or fix the products of a Narvi site, and get them ready for the sales channels (Google Merchant Center, Meta, ChatGPT Ads, TikTok), through the shop_* tools of its MCP server. Use when asked to fill a catalogue, add or change a product, its variants, stock, prices or reductions, to read what a channel would refuse, or to put products in a channel.'
license: MIT
metadata:
    author: narvi
---

# Fill a catalogue

The tools `shop_*` keep the products of a site. When they are missing, the module Shop is off: an administrator turns it on under Marketplace. `can_buy_on_site` of `shop_check_feeds` says whether a visitor can buy on the site: while it is false, never say that they can. For orders, delivery and what is missing before visitors can buy, use the skill `narvi-run-shop`.

**The one rule: you write down what the owner knows, and you never make up a fact.** A wrong price, GTIN or material reaches buyers and can close the account of the owner at a channel.

| Never make up, guess, or take from a similar product or another shop | What to do                                                                          |
| -------------------------------------------------------------------- | ----------------------------------------------------------------------------------- |
| A price, a sale price, a date of a reduction, the VAT rate           | Ask                                                                                 |
| A stock number, or the day when something is back                    | Ask                                                                                 |
| A GTIN, an MPN                                                       | Ask: it is on the package or from the manufacturer. Leave it out when there is none |
| The brand                                                            | Ask. For what the owner makes, it is the name of the shop, when the owner says so   |
| A material, a size, a colour, a measure, an age group, a gender      | Ask. Do not read it from a picture                                                  |
| A certification, a warning, the manufacturer, the responsible person | Ask                                                                                 |
| That a channel allows the goods                                      | Read its policy, and leave the decision to an administrator                         |

What nobody told you stays out. Say in the end what is missing.

## 1. Ask first

Call `shop_list_products` with `search` before you add a product: the user may mean one that is there. Then ask for all that you miss at once, not one thing at a time:

- What is it, in the words of the owner: what it is made of, what it is for, what a buyer often asks?
- Which variants does it have, and the code (SKU) of each? **A SKU never changes and is never used again**: read it back before you save.
- How many are there of each? What happens at 0: is it sold out, or can it be ordered for a day that the owner knows?
- The price with the VAT, and the VAT rate?
- The brand, and the GTIN of each variant, if it has one?
- Which pictures of the media library show this product? Add one that the user gives you with `upload_media`. Take one from a public page only when the user asks you to: send the `https` address of the image itself, as the page that you opened gives it, and tell the user where it came from and who made it. Never use a picture of another product.
- Which category? You cannot make one: an administrator or an editor does it under Product categories.

With a list or a file from the owner, take the facts from it and ask only for the rest. When two sources differ, ask which one is right.

## 2. Save it

1. Write the title and the description from those facts only, as plain text. The title says what it is, such as "Wool coat": no capital letters for the whole of it, no "free shipping", no size and no colour, which go into `options`.
2. Call `shop_save_product` with `dry_run` first, then without. A new one is a draft, and `missing` says what it needs to be public. Leave `written_by` as the tool asks: it tells the channels that an AI wrote the text.
3. `shop_save_prices` takes whole cents with the VAT: 12900 is 129.00 EUR. Read `old` and `new` back to the user from a `dry_run`, then save. With `waits: true` nothing changed: an administrator confirms it in the panel, under Products. The first price of a variant waits, also in a draft, and the product cannot be published before. Never split a change into small steps: the limit counts from the last price of a person.
4. For a reduction send `sale_price` and leave `price` as it is. When it is refused, tell the user the lowest price of the days before. Never raise the price first to make room for it.
5. Publish only when the user asks. When you publish a product, or move it to another category, and that would send it to a sales channel or take it out, nothing changes there yet: `waiting_channels` names the channels, and an administrator confirms it under Sales channels. Tell the user.
6. A variant that you add to a public product stays hidden until an administrator gives it a price: say so.
7. Send a `stock` only when the user gives you a new one: orders lower it. `withdrawal` is `false` only for goods that the law excepts, and only when the user says so: ask.

A product that is sold out stays public with a stock of 0. In another language send `translations`, with `words` for the options.

## 3. Read the check

`shop_check_feeds` says what each channel would refuse. With `product` it checks one, also a draft or one that nobody chose for a channel. Without it, it gives the products that were chosen, one page at a time: go on with `next_page`.

- `severity` `error`: the product stays out of the file of that channel, and the others go on. Fix these first.
- `warning`: it is in the file, and the channel may show it less or refuse it.
- `field` says where to change it. `variants.0.gtin` is the first variant, and `sku` names it.
- The same problem comes back for each channel: change it once.

| The problem                                   | What to do                                                    |
| --------------------------------------------- | ------------------------------------------------------------- |
| `brand`, `gtin`, a price or a text is missing | Ask the user. **Never fill a field only to pass the check**   |
| The title is in capital letters or too long   | Write it again from the same facts, and show it to the user   |
| `pictures`                                    | Ask the user for a better one. Do not swap in another picture |
| `translations.<language>`                     | Offer to translate the texts. Codes, stock and prices stay    |
| `options`, rule `kind`                        | Ask what the option is. Never call it a size to pass          |
| `link`                                        | An administrator sets the address or the language of the site |

`connected: false` means that an administrator has to connect the channel under Integrations. `waiting_variants` is a file that lost more than half of its variants: find out why, and tell an administrator, who accepts it in the panel or not. You cannot do either. The address of a file is a secret: no tool gives it, and never ask for it.

## 4. Put products in a channel

Only when the user asks. `shop_save_channel` needs a token with the scope `admin`, and **it only asks**: an administrator confirms each choice under Sales channels.

1. Read the policy of the channel on these goods, at the site of the channel. When you cannot open it, say so and leave `policy` out.
2. Choose a whole category when all of it may go, and a product alone for an exception. `out` for a product keeps it out although its category is in, and `category` makes it follow again.
3. Write the `reason` for the person who decides: what the goods are, and what the policy says. Never write that they are allowed when you did not read it.
4. Tell the user that it waits, and where to confirm it.

Something that is only sold out stays in the channel with a stock of 0: do not take it out.

## 5. Report

Say what you saved, what is public and what is a draft, what waits for an administrator, which errors are left for which channel, and each fact that is still missing. Never say that a product is on a channel: the file has it, and only the channel says whether it shows it.
