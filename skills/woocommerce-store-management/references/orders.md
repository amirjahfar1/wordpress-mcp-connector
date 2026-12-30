# Orders and reports

## Orders: cannot be undone

- `wmc/get-woo-orders`, `wmc/get-woo-order-detail`, `wmc/get-woo-order-notes`.
- `wmc/update-woo-order-status` and `wmc/create-woo-order` can send emails to the customer and change stock. `wmc/add-woo-order-note` with `customer_note: true` emails the customer. Get a yes first.
- `wmc/create-woo-refund` only **records** a refund. It does not send money back and does not restock. Say so, and tell the user to pay it back in the payment provider or use the refund button in WooCommerce. Without `amount` it records the full total.
- `wmc/delete-woo-order` deletes for good. Cancelling is nearly always better.

## Reports

`wmc/get-woo-sales-report` (`period` or `date_from` and `date_to`) and `wmc/get-woo-top-products` count orders that are completed or processing, in the time zone of the site. Partial refunds are not subtracted: say so when the store has refunds, or send the user to WooCommerce > Analytics for net sales.
