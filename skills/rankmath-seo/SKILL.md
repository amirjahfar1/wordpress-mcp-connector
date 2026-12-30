---
name: rankmath-seo
description: Read and change SEO on a site that runs Rank Math (title, meta description, focus keyword, robots, canonical, social tags, category SEO, schema, redirects). Use for any SEO change when Rank Math is active.
---

# Rank Math SEO

All names below are abilities: run them with `mcp-adapter-execute-ability`, and call `mcp-adapter-get-ability-info` before the first use of each.

## Steps

1. `wmc/inspect-post` (by `post_id` or `url`) to get the right ID and confirm `seo.plugin` is `rankmath`.
2. Read: `rank-math/get-post-seo-meta` for posts and products, `wmc/rankmath-get-term-seo` for categories and tags.
3. Show the user current and proposed values and get a yes.
4. Write only the fields that change.
5. Check `verified` in the reply. If it is false, report `stored` and `next_step`; do not say it worked.

## Writing

| Task | Ability | Notes |
|---|---|---|
| Post, page, product SEO | `wmc/rankmath-set-seo` | `title`, `description`, `focus_keyword`, `robots`, `canonical`, `og_*`, `twitter_*` |
| Category / tag SEO | `wmc/rankmath-set-term-seo` | does not change the term's own name or description |
| Schema | `wmc/rankmath-set-schema`, `wmc/rankmath-delete-schema` | read with `rank-math/get-post-schema`; updating by `schema_id` replaces the whole object |
| Redirect | `wmc/rankmath-set-redirect`, `wmc/rankmath-delete-redirect` | list with `rank-math/get-redirections` first. Both need the Redirections module of Rank Math; if it is off, ask the owner to enable it. Cannot be undone with `wmc/undo-change` |
| Many items | `wmc/rankmath-bulk-set-seo` | off until the owner enables "Bulk SEO"; up to 100 items; run the default dry run, show it, then `dry_run: false` |

## Rules

- `robots` replaces the whole list. Read the current one first.
- An empty string resets a field to the Rank Math default. Never send empty strings for fields you do not mean to reset.
- `rank-math/get-post-seo-meta` does not return the social images. `wmc/get-post-seo` does (reading only).
- Do not use the older writers `wmc/set-post-seo` and `wmc/set-term-seo`, nor `wmc/bulk-update-seo`, `wmc/bulk-set-focus-keywords`, `wmc/bulk-set-robots`, `wmc/add-schema-markup` or `wmc/manage-redirects` on a Rank Math site. `wmc/exclude-from-sitemap` does work here.
- `rank-math/set-*` change the whole site and are off by default. Prefer `wmc/seo-update-settings` (`seo-settings` skill).
- `rank-math/fix-site-seo` can overwrite focus keywords in bulk. Use only when the user asks for it by name.
- A mistake: `wmc/undo-change` with the `call_id` from the answer.
- A disabled ability means the site owner turned it off. Ask; do not use another route.
