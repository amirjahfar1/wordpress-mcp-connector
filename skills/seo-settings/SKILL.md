---
name: seo-settings
description: Change site-wide SEO settings with Rank Math or Yoast SEO and WooCommerce - verification codes (Google Search Console, Bing, Pinterest), breadcrumbs, strip category base, product and category URL bases, attachment redirects, external link nofollow, social defaults.
---

# Site-wide SEO settings

All names below are abilities: run them with `mcp-adapter-execute-ability`, and call `mcp-adapter-get-ability-info` before the first use of each. They work the same with Rank Math and Yoast.

## Verification code ("here is my Search Console code, save it")

1. `wmc/seo-set-verification-code` with `engine` (`google`, `bing`, `yandex`, `baidu`, `pinterest`) and `code` (the code or the whole `<meta>` tag).
2. Read `on_front_page`. `true`: tell the user to press Verify. `false` or `null`: report `next_step`; do not say it is live.

## Other settings

1. `wmc/seo-get-settings`. It returns current values and, under `unsupported`, what this site cannot do and why. Tell the user; do not work around it.
2. `wmc/seo-update-settings` with only the keys to change and `dry_run: true`.
3. Show the changes and get a yes.
4. Send again without `dry_run`. Check `verified`.

## Keys that change public URLs

`strip_category_base`, `remove_product_base`, `remove_product_category_base`, `remove_product_category_parent_slugs`, `woo_product_base`, `woo_category_base`, `woo_tag_base`.

- Show the user the `url_changes` examples, `conflicts` and `warning` from the dry run.
- Fix or accept every conflict first: a shared URL makes one of the two pages unreachable.
- Send `confirm_url_change: true` only after a clear yes to those URLs.
- Afterwards open a few old URLs. Add redirects for any that do not redirect (`wmc/rankmath-set-redirect` on Rank Math, `wmc/manage-redirects` on Yoast).
