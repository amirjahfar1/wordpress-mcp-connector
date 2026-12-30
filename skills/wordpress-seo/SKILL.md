---
name: wordpress-seo
description: SEO on a WordPress site - titles, descriptions, keywords, noindex, canonical, schema, social previews, slugs, redirects, 404s, broken links, sitemap, alt text, verification codes, audits and weekly reports. Works with Rank Math, Yoast SEO or no SEO plugin.
---

# WordPress SEO

Names like `wmc/save-post` are abilities: run them with `mcp-adapter-execute-ability`. Parameters: `wmc-find-tools` or `mcp-adapter-get-ability-info`. A disabled ability was turned off by the site owner: ask, do not take another route.

Start with `wmc/detect-seo-setup`, or `wmc/inspect-post` for one page: both name the active SEO plugin. Take the tools from its column.

| To | Rank Math | Yoast | None, or All in One SEO |
|---|---|---|---|
| Read a post, page, product | `rank-math/get-post-seo-meta` | `wmc/yoast-get-post-seo` | `wmc/get-post-seo` |
| Write it | `wmc/rankmath-set-seo` | `wmc/yoast-set-post-seo` | `wmc/set-post-seo` |
| Read a category, tag | `wmc/rankmath-get-term-seo` | `wmc/yoast-get-term-seo` | `wmc/get-term-seo` |
| Write it | `wmc/rankmath-set-term-seo` | `wmc/yoast-set-term-seo` | `wmc/set-term-seo` |
| Canonical, noindex, social fields | in the write tool | in the write tool | `wmc/set-canonical-url`, `wmc/set-post-robots`, `wmc/set-open-graph`, `wmc/set-twitter-card` |
| Many posts | `wmc/rankmath-bulk-set-seo` | `wmc/bulk-update-seo`, `wmc/bulk-set-focus-keywords`, `wmc/bulk-set-robots` | same as Yoast |
| Schema | `rank-math/get-post-schema`, `wmc/rankmath-set-schema` | page and article type in the write tool, others `wmc/add-schema-markup` | `wmc/get-schema-markup`, `wmc/add-schema-markup` |
| Redirects | `rank-math/get-redirections`, `wmc/rankmath-set-redirect` | `wmc/manage-redirects` | `wmc/manage-redirects` |

- None: this plugin prints the tags itself.
- All in One SEO is not tested and keeps its data in a table of its own: change one post, open the page source, go on only if the new value is there.
- Any other SEO plugin: no tool here can write. Tell the user to edit SEO there.

## Always

1. Read the current values. Show current and new, get a yes.
2. Send only the fields that change. An empty text resets a field.
3. Check `verified` in the answer, or read the value back. False: report `next_step`, do not say it worked.
4. A mistake: `wmc/undo-change` with the `call_id` from the answer.

## Read only the file the task needs

| Task | File |
|---|---|
| Edit SEO on a Rank Math site: robots, schema, redirects, bulk | references/rank-math.md |
| Edit SEO on a Yoast site: noindex, bulk, redirects | references/yoast.md |
| Search Console or Bing code, breadcrumbs, category and product URL bases | references/site-settings.md |
| Audit one page | references/page-audit.md |
| Write missing titles and descriptions for many posts | references/bulk-meta.md |
| "Why is my page not in Google?", noindex, robots.txt, sitemap | references/indexability.md |
| Schema, FAQ, rich results | references/schema.md |
| Facebook, WhatsApp, X previews | references/social-previews.md |
| Change slugs or the permalink structure | references/slugs.md |
| 404s, broken links, redirects | references/broken-links.md |
| Duplicate titles, canonical | references/duplicates.md |
| Alt text, large images | references/image-alt.md |
| Product and product category SEO | references/products.md |
| Check the whole site | references/health-check.md |
| Weekly report over everything | references/weekly-report.md |
