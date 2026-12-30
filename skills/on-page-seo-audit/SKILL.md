---
name: on-page-seo-audit
description: Run a deep SEO audit on a single post, page, or product — meta title/description
  length, focus keyword usage, headings, image alt tags, internal links, canonical URL, robots
  directives, and schema markup. Use when asked to audit, review, or check the SEO of one
  specific page/post/product.
---

# On-Page SEO Audit

All names below are abilities: run them with `mcp-adapter-execute-ability`, and call `mcp-adapter-get-ability-info` before the first use of each. Unknown parameters are rejected. A disabled ability means the site owner turned it off: ask, do not use another route.

## Pick the tools

| | Rank Math | Yoast | All in One SEO, or none |
|---|---|---|---|
| Read SEO | `rank-math/get-post-seo-meta` | `wmc/yoast-get-post-seo` | `wmc/get-post-seo` |
| Read schema | `rank-math/get-post-schema` | `schema_page_type`, `schema_article_type` in the read above | `wmc/get-schema-markup` |
| Write SEO | `wmc/rankmath-set-seo` | `wmc/yoast-set-post-seo` | `wmc/set-post-seo` |
| Write schema | `wmc/rankmath-set-schema` | see the `schema-markup-builder` skill | `wmc/add-schema-markup` |

`wmc/detect-seo-setup` shows the active plugin. With `seo_plugin` = `none` use the last column: this plugin prints the tags itself. If it names a plugin that is not in the table, no tool here can write: tell the user to edit SEO there.

All in One SEO is not tested and keeps its data in a table of its own: change one post, open the page source, and go on only if the new value is there.

## Steps

1. `wmc/inspect-post` with `post_id` or `url`. It gives the ID, the content, the `editor`, the SEO plugin and the tool to edit with.
2. Read SEO and schema as in the table.
3. `wmc/get-seo-audit`: lengths, keyword density, headings, alt text, internal links. It reads the stored content only, so on Elementor, WPBakery, Divi and Bricks pages headings, images and links can be wrong. There use `wmc/elementor-inspect` or `wmc/wpbakery-inspect`, or open the page. Its score is a rough guide; ignore the keyword density check.
4. Judge the slug from the `slug` of step 1.
5. Rate:
   - noindex on a page that should rank → **Critical**
   - Canonical pointing to another page → **Critical**, unless intended
   - No own title, or over 60 characters → **High** (Rank Math and Yoast show a template title when it is empty)
   - Description missing or outside 120–158 characters → **High**
   - Keyword not in title, first paragraph or URL → **Medium**
   - Images without alt text → **Medium** (`image-seo-fixer` skill)
   - No fitting schema → **Low** (`schema-markup-builder` skill)

## Output format

A one-line verdict, findings from Critical to Low with the exact field and fix, then the exact write calls you propose. Ask for a yes before making any of them.
