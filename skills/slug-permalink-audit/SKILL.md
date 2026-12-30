---
name: slug-permalink-audit
description: Audit permalink structure and individual post/page/category slugs for
  SEO-friendliness — flag non-descriptive, overly long, or keyword-stuffed slugs. Use when
  asked to review URLs, slugs, or permalink structure.
---

# Slug & Permalink Audit

All names below are abilities: run them with `mcp-adapter-execute-ability`, and call `mcp-adapter-get-ability-info` before the first use of each. Unknown parameters are rejected. A disabled ability means the site owner turned it off: ask, do not use another route.

Changing a live URL breaks links to it. Leave pages that already rank alone unless the slug is really bad, and pair every change with a redirect.

## Steps

1. `wmc/get-permalink-structure`. Post-name based is best for most sites.
2. Collect slugs from the `url` values of `wmc/get-posts`, `wmc/get-pages` and `wmc/get-woo-products` (go through all pages with `page`). For terms take the IDs from `wmc/get-categories`, `wmc/get-tags` or `wmc/get-woo-product-categories`, then `wmc/get-category-slug` with `term_id` and `taxonomy` (`category`, `post_tag`, `product_cat`, `product_tag`).
3. Flag slugs that are numeric or automatic, over about 75 characters, or repeat a word.
4. Propose a short slug from the real title. `wmc/check-slug-availability` with `slug`, the right `post_type` and `exclude_id`.
5. Show old and new URLs and get a yes.
6. `wmc/set-post-slug` or `wmc/set-category-slug` (always send `taxonomy`; the default is `category`). Use the `new_slug` from the answer: WordPress may add a number.
7. Redirect every old path: `wmc/rankmath-set-redirect` on Rank Math, otherwise `wmc/manage-redirects` with `action=add`, `from` and `to`. A changed parent page or category changes the URLs below it too.

## Changing the whole structure

`wmc/set-permalink-structure` changes every post URL. Only on a clear request, after showing before and after URLs. Send `plain`, `day`, `month`, `numeric`, `postname` or a real pattern such as `/%category%/%postname%/`; never the word `custom`. It refreshes the rewrite rules itself; `wmc/flush-rewrite-rules` is only for pages that suddenly give 404. Category and product bases: see the `seo-settings` skill.

## Output format

Current slug | Issue | New slug | Free? | Redirect needed.
