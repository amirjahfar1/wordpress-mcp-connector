---
name: schema-markup-builder
description: Add or verify JSON-LD structured data (Article, Product, FAQ, HowTo,
  LocalBusiness, BreadcrumbList) across posts, pages, and WooCommerce products. Use when asked
  to add schema markup, structured data, or rich snippets.
---

# Schema Markup Builder

All names below are abilities: run them with `mcp-adapter-execute-ability`, and call `mcp-adapter-get-ability-info` before the first use of each. Unknown parameters are rejected. A disabled ability means the site owner turned it off: ask, do not use another route.

Every value must come from the page or the product. Never invent a price, rating, review or date.

## Pick the tools

| Site | Read | Write |
|---|---|---|
| Rank Math | `rank-math/get-post-schema` | `wmc/rankmath-set-schema` (`schema` object with `@type`; pass `schema_id` to replace one) |
| Yoast, page or article type | `wmc/yoast-get-post-seo` | `wmc/yoast-set-post-seo` with `schema_page_type` or `schema_article_type` |
| Yoast, any other type; all other sites | `wmc/get-schema-markup` | `wmc/add-schema-markup` |

`wmc/add-schema-markup` prints its own block in the page head, next to what the SEO plugin prints. Do not use it on a Rank Math site, or for a type that is already there.

## Steps

1. `wmc/inspect-post` for the ID and the content, `wmc/detect-seo-setup` for the SEO plugin.
2. See what is already there. The read tools show only their own schema, so open the page source or ask the user to run Google's Rich Results Test. SEO plugins already add Article, WebPage, Organization and breadcrumbs. **WooCommerce adds Product schema to every product with a price:** add another only if it is really missing.
3. Pick the type: article, FAQ, how-to, local business. Collect the data; list required values you do not have.
4. Show the JSON and get a yes.
5. Write, then read it back. On Rank Math check `verified`.

## `schema_data` for `wmc/add-schema-markup`

| `schema_type` | Keys |
|---|---|
| `Article` (use this for blog posts too) | `headline`, `author`, `description` |
| `FAQPage` | `{"questions":[{"q":"...","a":"..."}]}` |
| `HowTo` | `name`, `description`, `steps` (list of texts) |
| `LocalBusiness` | `name`, `telephone`, `street`, `city`, `region`, `zip`, `country`, `hours` |
| `Product` | `name`, `description`, `image`, `brand`, `price`, `currency`, `availability`. Always send the last three: they default to empty, USD and InStock |
| `BreadcrumbList` | `items` with `name` and `url` |
| `custom` | the complete JSON-LD object |

- One block per post: a new call replaces the old one. For several types send `custom` with an `@graph`.
- To remove it: `wmc/update-post-meta` with `meta_key` `_wmc_schema_markup` and `delete: true`.
- Google shows FAQ results for few sites and how-to results no longer. Do not promise rich results.

## Output format

Content | Type | Values set | Missing values.
