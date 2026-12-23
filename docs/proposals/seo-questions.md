# Questions for Marco

The decisions that [the proposal](seo.md) needs, in short. Answer in the pull request with the number and "yes", "no" or a few words: "yes" accepts what we suggest.

| #   | Question                                                                                     | What we suggest                                           | Part                                                                                 |
| --- | -------------------------------------------------------------------------------------------- | --------------------------------------------------------- | ------------------------------------------------------------------------------------ |
| 1   | May the contact form keep what its hidden field catches, instead of dropping it?             | Yes, as suspected spam: today a real message can be lost  | [21](seo.md#21-one-interface-for-people-and-agents)                                  |
| 2   | May `narvi:doctor` have a status `warning`, for a site without server-side rendering?        | Yes: without it, a reader with no JavaScript gets no text | [2](seo.md#2-content-without-javascript)                                             |
| 3   | May an owner ask that only a person publishes, also against an agent with the scope `write`? | Yes, as a setting that is off by default                  | [13](seo.md#13-a-person-answers-for-the-content)                                     |
| 4   | Is the line between the core and `modules/seo` where you want it?                            | The core corrects what every site has, the module adds    | [Summary](seo.md#summary)                                                            |
| 5   | May `Modules` get `structuredData()`, and the core an event for a missing address?           | Yes: `modules/seo` needs both                             | [4](seo.md#4-structured-data), [8](seo.md#8-a-log-of-missing-addresses)              |
| 6   | May a redirect lead to nothing, as a 410?                                                    | Yes, in the same table                                    | [3](seo.md#3-redirects-from-an-old-site)                                             |
| 7   | Are articles the first case for blocks with live data, before the shop?                      | Yes: they are the smaller one                             | [12](seo.md#12-articles-authors-and-dates)                                           |
| 8   | Is more than one language a goal of Narvi?                                                   | Decide early: it touches pages, paths, sitemap and tools  | [11](seo.md#11-more-than-one-language)                                               |
| 9   | Who does what?                                                                               | We start with parts 1 and 7, one pull request each        | [1](seo.md#1-the-first-image-loads-at-once), [7](seo.md#7-the-words-of-the-404-page) |
