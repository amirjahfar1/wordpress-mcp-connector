# SEO guide

Which tools change SEO depends on the SEO plugin of the site. `wmc/inspect-post` names the right ones for a post, `wmc/detect-seo-setup` shows the active plugin.

## Pick the tools

| Task | Rank Math | Yoast SEO |
|---|---|---|
| Read a post, page or product | `rank-math/get-post-seo-meta` | `wmc/yoast-get-post-seo` |
| Change it | `wmc/rankmath-set-seo` | `wmc/yoast-set-post-seo` |
| Read a category or tag | `wmc/rankmath-get-term-seo` | `wmc/yoast-get-term-seo` |
| Change it | `wmc/rankmath-set-term-seo` | `wmc/yoast-set-term-seo` |
| Many posts (off by default) | `wmc/rankmath-bulk-set-seo` | `wmc/bulk-update-seo` |
| Schema | `wmc/rankmath-set-schema` | `schema_page_type` in the post tool, or `wmc/add-schema-markup` |
| Redirects | `wmc/rankmath-set-redirect` | `wmc/manage-redirects` |
| Verification codes | `wmc/seo-set-verification-code` | the same |
| Site-wide settings | `wmc/seo-get-settings`, `wmc/seo-update-settings` | the same |

- **No SEO plugin:** `wmc/set-post-seo`, `wmc/set-post-robots`, `wmc/set-open-graph`, `wmc/set-twitter-card` and `wmc/set-term-seo` work; this plugin prints the tags. The focus keyword is only stored. Breadcrumbs and verification codes need Rank Math or Yoast SEO.
- **All in One SEO:** not tested. Change one post and check the page source first.
- The older `wmc/get-post-seo-meta` and `wmc/update-post-seo-meta` still work, but should not be used for new work.

## Example

Set title and description on a Yoast site with `wmc/yoast-set-post-seo`:

```json
{ "post_id": 455, "title": "Running shoes for beginners", "description": "How to choose your first pair, in five steps." }
```

Only the fields you send change. An empty string resets a field to the plugin's default. The answer has `verified`, and `undo` with the ID to take it back.

## Good values

- Title: up to 60 characters, keyword near the front.
- Description: 120 to 158 characters, different for every page.
- noindex: only for pages that should not be found.

## Whole site

- Missing or duplicate: `wmc/seo-overview-report`, `wmc/posts-missing-seo`
- One page: `wmc/get-seo-audit`
- 404 hits: `wmc/get-404-logs`, broken links: `wmc/get-broken-links`
- What is in the sitemap: `wmc/get-sitemap-urls`

The [skills](README.md#skills) combine these tools into complete audits.
