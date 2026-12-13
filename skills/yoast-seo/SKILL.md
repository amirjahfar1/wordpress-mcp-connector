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

## Redirects

Yoast's redirect manager is Premium only. In the free plugin:

- One existing, published post or page to another URL on the same site: `redirect_url` on `wmc/yoast-set-post-seo`.
- Any other path (deleted content, other domain): `wmc/manage-redirects` (`add`, `list`, `delete`). This is this plugin's own redirect list, not Yoast's.

## Rules

- Do not write `_yoast_wpseo_*` post meta or `wpseo*` options with generic tools; the page would not update.
- Yoast has one focus keyphrase in the free version, and no per-post sitemap switch (noindex removes a post from the sitemap).
- A disabled ability means the site owner turned it off. Ask; do not use another route.
