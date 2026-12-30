---
name: woocommerce-store-management
description: Manage a WooCommerce store - products, variations, stock, prices, categories, orders, refunds, customers, coupons, reviews, shipping, tax, sales reports and product import. Use for any store change or store question.
---

# WooCommerce store management

Names like `wmc/save-post` are abilities: run them with `mcp-adapter-execute-ability`. Parameters: `wmc-find-tools` or `mcp-adapter-get-ability-info`. A disabled ability was turned off by the site owner: ask, do not take another route.

Newer WooCommerce versions add their own `woocommerce/*` abilities. Prefer the `wmc/*` ones, and use `woocommerce/*` only for what is missing here (product attributes, payment gateways, order emails) or where this skill says so. The store switches of this plugin apply to them too.

## Products

- Find: `wmc/get-woo-products` with `search`. Read: `wmc/get-woo-product-detail`.
- `wmc/create-woo-product` and `wmc/create-variable-product` make a draft. Send `status: "publish"` only when the user wants it live. `woocommerce/product-create` publishes at once.
- Then `wmc/set-woo-product-image` (IDs from `wmc/create-media`; `gallery_ids` replaces the gallery) and `wmc/assign-woo-product-categories`. "Add to a category" needs `append: true`; without it all categories are replaced.
- Prices are text without currency: `"29.99"`. `sale_price` `""` ends a sale.
- Variations: `wmc/get-woo-variations`, then `wmc/update-woo-variation` with `product_id` and `variation_id`. The price of a variable product is set on its variations.
- Low stock: `wmc/get-woo-low-stock` with `threshold`. It only sees products with stock management on.
- `wmc/delete-woo-product` deletes for good. Send `force: false` for the trash.
- Other fields: `wmc/get-woo-product-meta`, `wmc/update-woo-product-meta`.

## The rest

| Area | Notes |
|---|---|
| Orders, refunds, sales reports | references/orders.md first. Order changes cannot be undone and can email customers |
| Import products from another store | references/import.md |
| Coupons | `wmc/create-woo-coupon`: `discount_type` is `percent`, `fixed_cart` or `fixed_product`. Usage: `wmc/get-woo-coupon-usage` |
| Reviews | `wmc/get-woo-reviews` with `status: "hold"` for waiting ones; `wmc/update-woo-review` with `status` `approve` or `hold`. Never create invented reviews |
| Customers | `wmc/get-woo-customers`, `wmc/get-woo-customer-detail`, `wmc/update-woo-customer`. Show only the personal data that was asked for |
| Shipping, tax | List first. Zones, methods and rates can be added and deleted, not edited, and not undone |
| Settings | `wmc/get-woo-settings` with `group`: `general`, `products`, `tax`, `shipping`, `checkout`, `account` or `email`. `wmc/update-woo-setting` takes names starting with `woocommerce_` and does not check the value |
| URL bases | `wordpress-seo` skill, references/site-settings.md |
