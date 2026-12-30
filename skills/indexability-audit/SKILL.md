---
name: indexability-audit
description: Find pages accidentally blocked from search engines — noindex/nofollow set by
  mistake, robots.txt disallowing important paths, or pages missing from the sitemap. Use when
  asked why a page isn't showing in Google, or to audit indexability/crawlability.
---

# Indexability Audit

All names below are abilities: run them with `mcp-adapter-execute-ability`, and call `mcp-adapter-get-ability-info` before the first use of each. Unknown parameters are rejected. A disabled ability means the site owner turned it off: ask, do not use another route.

A page can be hidden by its robots setting, by robots.txt, by a canonical to another page, or by a missing sitemap entry. Check all of them.

## Pick the tools

| | Rank Math | Yoast | All in One SEO, or none |
|---|---|---|---|
| Read robots | `rank-math/get-post-seo-meta` | `wmc/yoast-get-post-seo` | `wmc/get-post-seo` |
| Change robots | `wmc/rankmath-set-seo`, `robots` list | `wmc/yoast-set-post-seo`, `noindex` and `nofollow` | `wmc/set-post-robots` |
| Sitemap | `rank-math/get-sitemap-status` | `/sitemap_index.xml` | `wmc/get-sitemap-urls` |
| robots.txt | `rank-math/get-robots-txt` | open `/robots.txt` | open `/robots.txt` |

`wmc/detect-seo-setup` shows the active plugin. With `seo_plugin` = `none` use the last column: this plugin prints the tags itself. If it names a plugin that is not in the table, no tool here can write: tell the user to edit SEO there.

All in One SEO is not tested and keeps its data in a table of its own: change one post, open the page source, and go on only if the new value is there.

## Steps

1. `wmc/detect-seo-setup`.
2. `wmc/inspect-post` with `url` or `post_id` for a page the user names: is `status` `publish`? Drafts and private pages are never indexed.
3. Read robots and canonical of the important pages. An empty value means the plugin's default for that content type.
4. robots.txt: `wmc/manage-robots-txt` with `action=read` shows only a real file. With `exists` false, WordPress or the SEO plugin builds it: read it as in the table. Blocking `/wp-admin/` is normal; `Disallow: /` or a whole content section is not.
5. `wmc/get-sitemap-urls` per `post_type`, with a high `limit` (up to 1000): look for the pages in the real sitemap. `more` means the list was cut. If it fails, open the address from the table; if that is not possible, say the sitemap was not checked.
6. Also ask the user to check Settings > Reading > "Discourage search engines".

## Fixing

- Show each block and get a yes: this changes what the public can find.
- Rank Math `robots` replaces the whole list. Read it first, send the full new list, for example `["index"]`. On Yoast send `noindex` `index` or `default`.
- A noindex page leaves the sitemap by itself. `wmc/exclude-from-sitemap` only takes a page out of the sitemap; Google can still index it. A page missing without noindex may be excluded this way: `exclude: false` puts it back. Yoast has no such setting.
- `wmc/manage-robots-txt` with `action=write` replaces the whole file and creates a real one, which switches off the version of the SEO plugin. Send the complete text.

## Output format

Page | Blocked by | Likely accidental? | Fix. Name every check you could not do.
