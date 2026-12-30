---
name: woocommerce-store-management
description: Manage a WooCommerce store - products, variations, stock, prices, categories, orders, refunds, customers, coupons, reviews, shipping, tax, sales reports and product import. Use for any store change or store question.
---

# WooCommerce store management

All names below are abilities: run them with `mcp-adapter-execute-ability`, and call `mcp-adapter-get-ability-info` before the first use of each. Unknown parameters are rejected. A disabled ability means the site owner turned it off: ask, do not use another route.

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

## Orders: cannot be undone

- `wmc/get-woo-orders`, `wmc/get-woo-order-detail`, `wmc/get-woo-order-notes`.
- `wmc/update-woo-order-status` and `wmc/create-woo-order` can send emails to the customer and change stock. `wmc/add-woo-order-note` with `customer_note: true` emails the customer. Get a yes first.
- `wmc/create-woo-refund` only **records** a refund. It does not send money back and does not restock. Say so, and tell the user to pay it back in the payment provider or use the refund button in WooCommerce. Without `amount` it records the full total.
- `wmc/delete-woo-order` deletes for good. Cancelling is nearly always better.

## Reports

`wmc/get-woo-sales-report` (`period` or `date_from` and `date_to`) and `wmc/get-woo-top-products` count orders that are completed or processing, in the time zone of the site. Partial refunds are not subtracted: say so when the store has refunds, or send the user to WooCommerce > Analytics for net sales.

## The rest

| Area | Notes |
|---|---|
| Coupons | `wmc/create-woo-coupon`: `discount_type` is `percent`, `fixed_cart` or `fixed_product`. Usage: `wmc/get-woo-coupon-usage` |
| Reviews | `wmc/get-woo-reviews` with `status: "hold"` for waiting ones; `wmc/update-woo-review` with `status` `approve` or `hold`. Never create invented reviews |
| Customers | `wmc/get-woo-customers`, `wmc/get-woo-customer-detail`, `wmc/update-woo-customer`. Show only the personal data that was asked for |
| Shipping, tax | List first. Zones, methods and rates can be added and deleted, not edited, and not undone |
| Settings | `wmc/get-woo-settings` with `group`: `general`, `products`, `tax`, `shipping`, `checkout`, `account` or `email`. `wmc/update-woo-setting` takes names starting with `woocommerce_` and does not check the value |
| URL bases | `seo-settings` skill |

## Import from another store

Only from a store the user owns or may copy. `wmc/preview-woo-import` with `source_url`, show the products, then `wmc/import-woo-products` in batches (`per_page` up to 50, then `page`). They arrive as drafts. `price_adjustment` takes `type` (`percent_increase`, `percent_decrease`, `fixed_increase`, `fixed_decrease`, `set_fixed`) and `amount`.
