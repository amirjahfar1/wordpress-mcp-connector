---
name: woocommerce-product-seo-optimizer
description: SEO audit and fixes specific to WooCommerce product pages — title/description,
  Product schema, image alt text, and category/tag SEO. Use when asked to optimize product SEO,
  fix store SEO, or audit WooCommerce product pages.
---

# WooCommerce Product SEO Optimizer

All names below are abilities: run them with `mcp-adapter-execute-ability`, and call `mcp-adapter-get-ability-info` before the first use of each. Unknown parameters are rejected. A disabled ability means the site owner turned it off: ask, do not use another route.

Products need unique titles and descriptions. Category pages often rank for the broad "buy X" searches, so give them the same care.

## Pick the tools

| | Rank Math | Yoast | All in One SEO, or none |
|---|---|---|---|
| Read a product | `rank-math/get-post-seo-meta` | `wmc/yoast-get-post-seo` | `wmc/get-post-seo` |
| Write a product | `wmc/rankmath-set-seo` | `wmc/yoast-set-post-seo` | `wmc/set-post-seo` |
| Read a category or tag | `wmc/rankmath-get-term-seo` | `wmc/yoast-get-term-seo` | `wmc/get-term-seo` with `taxonomy` |
| Write a category or tag | `wmc/rankmath-set-term-seo` | `wmc/yoast-set-term-seo` | `wmc/set-term-seo` with `taxonomy` |

The product ID is the `post_id`. `taxonomy` is `product_cat` or `product_tag`.

`wmc/detect-seo-setup` shows the active plugin. With `seo_plugin` = `none` use the last column: this plugin prints the tags itself. If it names a plugin that is not in the table, no tool here can write: tell the user to edit SEO there.

All in One SEO is not tested and keeps its data in a table of its own: change one post, open the page source, and go on only if the new value is there.

## Steps

1. `wmc/seo-overview-report` with `post_type=product` and a high `limit`: what is missing or duplicate.
2. `wmc/get-woo-product-detail` per product: description, price, stock, `featured_image_id`, `gallery_ids`.
3. `wmc/get-media-details` for those image IDs: alt text. `wmc/get-media-without-alt` covers the whole library and cannot be limited to products.
4. `wmc/get-woo-product-categories` and `wmc/get-woo-product-tags`, then read the SEO of the important ones.
5. Schema: WooCommerce already prints Product schema for products with a price, and Rank Math its own. Check the page source before adding anything (`schema-markup-builder` skill). Missing price, image or stock is fixed in the product, not in extra schema.
6. Thin or copied descriptions: propose a new text, write it with `wmc/update-woo-product` (`description`, `short_description`).
7. Show the list, get a yes, then write. Alt text: `wmc/bulk-update-media`. Many products: `meta-bulk-optimizer` skill.

## Output format

Product | Own title | Own description | Images with alt (X/Y) | Schema present | Category done. Most gaps first.
