# WooCommerce Product SEO Optimizer

Products need unique titles and descriptions. Category pages often rank for the broad "buy X" searches, so give them the same care.

The product ID is the `post_id`. For categories and tags `taxonomy` is `product_cat` or `product_tag`.

## Steps

1. `wmc/seo-overview-report` with `post_type=product` and a high `limit`: what is missing or duplicate.
2. `wmc/get-woo-product-detail` per product: description, price, stock, `featured_image_id`, `gallery_ids`.
3. `wmc/get-media-details` for those image IDs: alt text. `wmc/get-media-without-alt` covers the whole library and cannot be limited to products.
4. `wmc/get-woo-product-categories` and `wmc/get-woo-product-tags`, then read the SEO of the important ones.
5. Schema: WooCommerce already prints Product schema for products with a price, and Rank Math its own. Check the page source before adding anything (references/schema.md). Missing price, image or stock is fixed in the product, not in extra schema.
6. Thin or copied descriptions: propose a new text, write it with `wmc/update-woo-product` (`description`, `short_description`).
7. Show the list, get a yes, then write. Alt text: `wmc/bulk-update-media`. Many products: references/bulk-meta.md.

## Output format

Product | Own title | Own description | Images with alt (X/Y) | Schema present | Category done. Most gaps first.
