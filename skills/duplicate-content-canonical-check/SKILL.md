---
name: duplicate-content-canonical-check
description: Find posts, pages, and taxonomy terms with duplicate or near-duplicate SEO
  titles/descriptions, and fix them with unique meta or a canonical URL. Use when asked about
  duplicate content, duplicate meta, or canonical issues.
---

# Duplicate Content & Canonical Check

All names below are abilities: run them with `mcp-adapter-execute-ability`, and call `mcp-adapter-get-ability-info` before the first use of each. Unknown parameters are rejected. A disabled ability means the site owner turned it off: ask, do not use another route.

Different pages need their own title and description. Copies of the same content need a canonical URL instead.

## Pick the tools

| | Rank Math | Yoast | All in One SEO, or none |
|---|---|---|---|
| Read a post | `rank-math/get-post-seo-meta` | `wmc/yoast-get-post-seo` | `wmc/get-post-seo` |
| Write a post | `wmc/rankmath-set-seo` | `wmc/yoast-set-post-seo` | `wmc/set-post-seo` |
| Read a term | `wmc/rankmath-get-term-seo` | `wmc/yoast-get-term-seo` | `wmc/get-term-seo` |
| Write a term | `wmc/rankmath-set-term-seo` | `wmc/yoast-set-term-seo` | `wmc/set-term-seo` |
| Canonical | `canonical` in the write tool | `canonical` in the write tool | `wmc/set-canonical-url` |

`wmc/detect-seo-setup` shows the active plugin. With `seo_plugin` = `none` use the last column: this plugin prints the tags itself. If it names a plugin that is not in the table, no tool here can write: tell the user to edit SEO there.

All in One SEO is not tested and keeps its data in a table of its own: change one post, open the page source, and go on only if the new value is there.

## Steps

1. `wmc/seo-overview-report` per `post_type`, with `limit` above the number of posts. It flags `duplicate_title` on the second and later copies only, for exact matches.
2. It does not check descriptions: compare the `seo_description` values in the same report yourself.
3. Read each flagged pair, and categories or tags with the same name as a post.
4. Decide per group:
   - Different content: write a unique title and description for one side.
   - Same content (print version, filtered or copied page): set the canonical to the main page. Never on pages that should rank themselves.
5. Show the full list, get a yes, then write. Check `verified` in the reply on Rank Math and Yoast.

## Output format

Duplicate group | URLs | Decision (rewrite or canonical) | Fix applied.
