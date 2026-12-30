# Import from another store

Only from a store the user owns or may copy. `wmc/preview-woo-import` with `source_url`, show the products, then `wmc/import-woo-products` in batches (`per_page` up to 50, then `page`). They arrive as drafts. `price_adjustment` takes `type` (`percent_increase`, `percent_decrease`, `fixed_increase`, `fixed_decrease`, `set_fixed`) and `amount`.
