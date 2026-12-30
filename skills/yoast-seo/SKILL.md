---
name: yoast-seo
description: Read and change SEO on a site that runs Yoast SEO (title, meta description, focus keyphrase, noindex, canonical, social tags, schema type, category SEO, redirects). Use for any SEO change when Yoast is active.
---

# Yoast SEO

All names below are abilities: run them with `mcp-adapter-execute-ability`, and call `mcp-adapter-get-ability-info` before the first use of each. Site-wide settings and verification codes are in the `seo-settings` skill.

## Steps

1. `wmc/inspect-post` (by `post_id` or `url`) to get the right ID and confirm `seo.plugin` is `yoast`.
2. Read: `wmc/yoast-get-post-seo` or `wmc/yoast-get-term-seo`.
3. Show the user current and proposed values and get a yes.
4. Write only the fields that change.
5. Check `verified` in the reply. If it is false, report `stored` and `next_step`; do not say it worked.

## Writing

| Task | Ability | Fields |
|---|---|---|
| Post, page, product | `wmc/yoast-set-post-seo` | `title`, `description`, `focus_keyphrase`, `noindex`, `nofollow`, `advanced_robots`, `canonical`, `og_*`, `twitter_*`, `schema_page_type`, `schema_article_type`, `cornerstone`, `breadcrumb_title`, `redirect_url` |
| Category, tag, product category | `wmc/yoast-set-term-seo` | `title`, `description`, `focus_keyphrase`, `noindex`, `canonical`, `og_*`, `twitter_*`, `cornerstone`, `breadcrumb_title` |

- `noindex` is `default`, `index` or `noindex`. `default` follows the content type setting.
- An empty string resets a field to the Yoast template. Never send empty strings for fields you do not mean to reset.
- Titles accept Yoast variables such as `%%title%%`, `%%sep%%`, `%%sitename%%`.
- Terms have no `nofollow`, `advanced_robots`, schema type or redirect.

## Many posts

`wmc/bulk-update-seo` (`items` with `post_id`, `seo_title`, `seo_description`), `wmc/bulk-set-focus-keywords` (`post_id`, `keyword`) and `wmc/bulk-set-robots`. They are off until the owner enables "Bulk SEO", save at once without a dry run, and take up to 100 items. Show the list and get a yes first.

## Schema

`schema_page_type` and `schema_article_type` set the type. For FAQ questions, products and other data see the `schema-markup-builder` skill.

## Redirects

Yoast's redirect manager is Premium only. In the free plugin:

- One existing, published post or page to another URL on the same site: `redirect_url` on `wmc/yoast-set-post-seo`.
- Any other path (deleted content, other domain): `wmc/manage-redirects` (`action` `add`, `list` or `delete`; `from` is a path such as `/old-page`). This is this plugin's own redirect list, not Yoast's.

## Rules

- Do not write `_yoast_wpseo_*` post meta or `wpseo*` options with generic tools; the page would not update.
- Yoast has one focus keyphrase in the free version, and no per-post sitemap switch (noindex removes a post from the sitemap).
- Use the `wmc/yoast-*` tools, not the older `wmc/set-post-seo`, `wmc/set-term-seo` or `wmc/update-post-seo-meta`. `wmc/exclude-from-sitemap` is refused.
- `yoast-seo/*` are Yoast's own abilities. Reading works; the ones that change the site are off until the owner enables them.
- A mistake: `wmc/undo-change` with the `call_id` from the answer.
- A disabled ability means the site owner turned it off. Ask; do not use another route.
