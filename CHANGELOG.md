# WordPress MCP Connector — Changelog

---

## [3.18.0] - 2026-12-31

The active theme: options, demo import and ready-made blocks, for any theme.

Tested on WordPress 7.2 with NexSas 2.6 (Codestar options, One Click Demo Import 3.4, its real demo of 219 items from a copy on a test server), Twenty Twenty-Five and Ipsum. Redux was only tested with a stand-in. Not tested: Elementor Pro, other demo importers, a live host.

Blocks were tested with the NexSas theme: all 395 blocks of its library arrived with every element and setting, fetched from a copy of the library on a test server. Also tested with an addon that only answers editor requests and with a theme that ships JSON files. Both tools are on by default.

### Added
- **Active theme**, a new group, on by default:
  - `wmc/theme-inspect`: what the theme is made of; for one address, the header, footer and page options that really apply there; and a search for faults (missing plugins, lost widgets, errors, pictures on the theme maker's server).
  - `wmc/theme-get-options`, `wmc/theme-set-options`: theme options of Codestar, Redux and the Customizer, also those of single pages. Names and values are checked, the theme rebuilds its styles, and the answer says whether the change shows.
  - `wmc/theme-demo`: imports a demo of the theme without wp-admin, in slices; names what it replaced and can put it back. Asks for a backup on sites with content.
  - `wmc/theme-create-child`: tries the child theme before switching, and handles styles that the parent writes into one folder and loads from another.
  - `wmc/theme-save-note`: facts for later sessions.
- **Guides:** `theme-customizing`, and `active-theme`, which the site writes itself: widgets, options, header, footer, blocks and notes of the theme in use.
- The names of the theme's blocks are saved in the background when an AI client connects. A server that does not answer no longer empties that list.
- `wmc/elementor-list-blocks`: the block libraries that the theme and addon plugins put into the Elementor editor, with search and categories.
- `wmc/elementor-import-blocks`: inserts up to ten of those blocks into a page, or into a new draft, in one save. The theme's own code fetches them, so its licence rules stay in force. Pictures are copied to the media library; SVG only where the site allows it.
- `wmc/elementor-apply-template` takes `element_id`, and copies a section of any other Elementor page.
- Guide `references/theme-blocks.md`.

### Fixed
- Undo and `wmc/patch-option` changed theme options without the theme's styles following: the old colors stayed.

Blocks that need a plugin which is off are refused with its widgets named. Elementor itself leaves those parts out without a word.

---

## [3.17.0] - 2026-12-31

Elementor: every setting of the 37 classic widgets and the container was tried one by one (2,221), plus pages of up to 1,176 elements, calls at the same time and wrong input. Tested with Elementor 4.4.6 (free) on WordPress 7.2, PHP 8.2 and MySQL 8.4. Not tested with Elementor Pro.

### Added
- `wmc/elementor-edit-page`: add, change, move and copy elements in one save, all or nothing, with one undo.
- `wmc/elementor-check-page`: finds hard to read colors, sizes too large for phones, missing alt texts, sample texts, heading mistakes and dead links to site colors, and names the fix.
- `wmc/elementor-list-choices`: searches icon, font and animation names.
- **Plain CSS in settings:** `background` with colors or gradients, `border`, `box_shadow`, `text_shadow`, `display: grid`, `grid_template_columns`, `span 2`, `top`/`right`/`bottom`/`left`, `font_size`, `color`, `padding` and more on every widget. Sides may use different units.
- Guide `references/complex-design.md`: grids, overlaps, gradients, hover effects.

### Changed
- Unknown icons and animations are refused with the closest names; fonts Elementor does not know give a warning. Font Awesome 6 spelling is accepted.
- Keys in the wrong place of an element, such as `title` outside `settings`, are refused. Before, they were dropped without a word.

### Fixed
- **Changes sent at the same time erased each other.** Of six parallel calls one survived, while others had answered "ok". Calls that change the same page, or the site design, now wait for each other.
- `line_height: 1.2` was saved as 1.2px, which put lines of text on top of each other.
- Masks, CSS filters and 3D rotation had no effect, because their switch was not turned on.
- Sides with different units (`top: 10vh`, `left: 20px`) all got the last unit.
- Shadow sizes given as "20px" broke the shadow.
- `wmc/elementor-get-widget-schema` returned no settings for containers.
- Old sections and columns could not be built from exported elements (`_column_size`).
- A gradient with one color now warns; Elementor shows nothing for it.

---

## [3.16.0] - 2026-12-31

AI clients load only what the task needs. Measured on a site with Elementor and WooCommerce: instructions on connect 17,452 to about 1,400 characters, the list of all abilities 115,386 to about 11,300.

### Added
- `wmc/find-tools`: describe a task, get the abilities that fit with parameters and advice. Offered to clients as a tool of its own.
- `wmc/get-guide`: the skills of this plugin, one file at a time, for every client. Before, only those who copied the folders could use them.

### Changed
- **Skills:** 23 became 7. The 15 SEO skills are one, `wordpress-seo`, with a reference file per task; `site-maintenance`, `woocommerce-store-management` and `elementor-page-building` have reference files too. If you copied the old folders, replace them.
- The instructions sent on connect stay below 2,000 characters. Some clients cut off the rest, so most of the old ones never arrived.
- `mcp-adapter-discover-abilities` returns names by group instead of every description.
- **Claude Desktop, local** is the first choice on the Connection tab.

---

## [3.15.1] - 2026-12-31

### Changed
- The admin page has the look of 3.11 again (white cards, number boxes, coloured labels), on all five tabs.
- **Tools** shows how many tools exist, are enabled and are disabled, counted per tool and updated while you switch.
- Every group has **Enable all** and **Disable all**; so has the whole list, and each part of a group has All and None. Powerful tools still ask first. During a search only the tools shown are changed.
- Groups fold, and the browser remembers which ones are open.
- Each card lists the exact names of its tools.

### Fixed
- After "Switch on" in the question about powerful tools, the switches could change a moment late and mix with the next click.

---

## [3.15.0] - 2026-12-31

Tested on WordPress 7.2 with PHP 8.2 and MySQL 8.4, with Elementor, WooCommerce and Yoast SEO; Contact Form 7 6.2.6 on PHP 8.4. The sign-in was completed with Claude Code. Not tested with claude.ai (needs a public site), on a live site, on multisite or on PHP 7.4.

### Behaviour changes to check before updating a site
- The list of missing pages (`wmc/get-404-logs`) has one row per address with `hits`, no longer one per request, and stores no visitor IP. Break-in probes such as `/x.php` are left out.
- `wmc/manage-redirects` refuses redirects that go in a circle, from the home page, or from addresses of WordPress itself.
- Redirects and the list of missing pages can now be switched off under Modules. They stay on by default.

### Added
- **Sign-in for AI apps (OAuth 2.1 with PKCE).** Off until an administrator presses "Allow sign-in". Tokens only open the MCP address, are stored as fingerprints, and end when the connection is removed or the user is no longer an administrator.
- **Connections page:** separate connection per app, configs for Claude, Claude Code, Cursor, VS Code and Claude Desktop, a test after creating one, "Last used", and disconnecting a single one. Claude Code, Cursor and VS Code connect without Node.js.
- **Checks** for HTTPS, application passwords, a dropped Authorization header and blocked addresses, each with the fix.
- **New admin page** with tabs, search, groups and three ready-made choices. Powerful tools ask before they go on.
- **Activity tab** with what each call changed, and Undo.
- **Modules:** redirects and missing pages, smaller images (WebP copies, originals untouched), SVG uploads (cleaned), header and footer code.
- Tools: `get-image-savings`, `optimize-images`, `get-site-code`, `update-site-code` (off by default); for Contact Form 7 `list-forms`, `get-form`, `save-form`, `get-form-messages` (off by default, needs Flamingo).

### Fixed
- Creating a connection deleted the previous one of the same user, which disconnected every other computer and app.
- The config used the wrong address on sites whose WordPress lives in its own folder.
- Saving the switches forgot those of plugins that were inactive at that moment.
- Redirects from addresses with letters such as é or اردو did not work.
- "Diagnose" on the settings page answered 401.

---

## [3.14.0] - 2026-12-31

Tested on WordPress 7.2 with PHP 8.2 and MySQL 8.4, with Elementor 4.4.6 (free) and WooCommerce on one site and Yoast SEO on another, including calls over MCP HTTP. Not tested on a live site, on multisite, on PHP 7.4 or with MariaDB.

### Behaviour changes to check before updating a site
- **Sites without an SEO plugin:** titles, descriptions, robots, canonical and social tags saved earlier with the SEO tools now appear on the page, including any `noindex`. Before, they were saved and never shown.
- `wmc/create-woo-product` and `wmc/create-variable-product` create drafts unless `status` is sent.
- The store switches (read, change, delete) now also apply to WooCommerce's own `woocommerce/*` tools when an AI client calls them.
- `wmc/create-backup` no longer offers `uploads`; it never worked.

### Added
- **Content of any type:** `list-post-types`, `list-taxonomies`, `query-posts`, `save-post`, `patch-post-content` (change a piece of text without sending the whole page), `duplicate-post`, `trash-post`, `restore-post`, `get-page-html` (what a visitor really gets).
- **Terms of any taxonomy:** `get-terms`, `save-term`, `delete-term`, `set-post-terms`.
- **Menus:** `get-menu` (full tree), `update-menu` (name and theme locations), `save-menu-item`, `delete-menu-item`, `reorder-menu`.
- **Settings:** `get-settings` and `update-settings` for all Settings screens, home page, logo and icon; `get-option` (also searches names) and `patch-option` for single keys inside plugin and theme options.
- **Media and users:** `set-featured-image`, `resize-media` (makes a copy), `get-user`.
- **Performance and security:** `performance-report`, `security-scan`, `get-hardening`, `set-hardening` (six protection switches), `search-access-log`.
- **Search:** `search-content` finds a text in posts, page builder data, custom fields, terms, menus and widgets, and names the tool that edits it.
- **REST fallback** for plugins without tools here: `rest-discover`, `rest-get`, and `rest-write` (off by default). Application passwords, passwords, MCP and batch routes are closed, and a switched-off tool cannot be reached this way.
- **Off by default:** files (`search-files`, `edit-file`, `delete-file`, `quarantine-file`, `list-quarantine`, `restore-quarantined-file`), database (`list-tables`, `describe-table`, read-only `query-db`, `insert-row`, `update-rows`, `delete-rows`) and WP-CLI background jobs (`start-wp-cli-job`, `get-wp-cli-job`).
- A PHP edit with a syntax error is refused, and a file change that makes the site fail is taken back.
- Undo covers changed files and table rows.

### Changed
- `wmc/create-media` uploads any allowed file type, also from base64 (`data` with `filename`). Without a file it now fails; before, it created an empty media entry.
- `wmc/get-broken-links` was rewritten: all post types by default, Elementor pages, menus, missing files and unpublished targets, with paging.
- `wmc/inspect-post` also returns terms, author, parent, template and featured image.
- `wmc/read-file` has `offset`. `wmc/run-wp-cli` finds WP-CLI in more places.

### Fixed
- `wmc/get-options`, `wmc/get-post-meta`, `wmc/get-woo-product-meta`, `wmc/get-theme-mods` and `wmc/manage-transients` showed stored API keys and passwords. They are hidden now, and a value that contains `(hidden)` is not written back.
- Sales report and top products count orders in WooCommerce's newer order storage, and use the time zone of the site.
- `wmc/get-woo-orders` failed on stores with refunds.
- `wmc/get-sitemap-urls` reads the real sitemap instead of listing published posts. `wmc/exclude-from-sitemap` now works with Rank Math and with the WordPress sitemap.
- `wmc/moderate-comment` has `trash`; an unknown status is refused instead of unapproving the comment.
- `wmc/set-permalink-structure` refuses text that is not a permalink structure, such as "custom".
- `wmc/get-woo-settings` has `group`. `BlogPosting` schema has its author and dates. `robots` in `wmc/set-post-seo` is checked.
- `wmc/create-woo-refund` says that it only records the refund, `wmc/ping-search-engines` that nothing is sent, and `wmc/detect-seo-setup` names the right tools for Rank Math and Yoast.
- `wmc/get-change` and the call log showed keys stored inside a plugin option. They are hidden now.
- Uploads no longer claim that undo removes them; use `wmc/delete-media`.
- After undoing a change of the category or tag base, the old category addresses work again at once.

---

## [3.13.0] - 2026-12-30

Tested with Elementor 4.4.6 (free) on WordPress 7.2 and MySQL 8.4, including a full homepage opened and edited in Elementor's own editor. Not tested with Elementor Pro, older Elementor versions, or on a live site.

### Added
- **Elementor.** 25 tools to build, edit and restyle Elementor sites, for all widgets on the site including those of other plugins:
  - Read: `elementor-status`, `inspect`, `get-element`, `list-widgets`, `get-widget-schema`, `find-text`, `get-kit`, `list-templates`, `export-page`
  - Create: `elementor-build-page` (a whole page in one call), `duplicate-page`, `import-page`, `save-template`
  - Edit: `elementor-add-elements`, `update-elements`, `move-element`, `duplicate-element`, `remove-element`, `update-page-settings`, `replace-text`, `apply-template`, `regenerate-css`
  - Site design: `elementor-update-colors`, `update-fonts`, `update-site-settings`
- Settings are checked before saving. Misspelled names are refused with a suggestion, "20px" and "global:primary" are understood, and settings that would not show are reported.
- Every save is read back and rendered once. If Elementor lost something or the page fails, it is put back.
- Pages that use widgets of a switched-off plugin are not saved, because Elementor would delete those widgets.
- Toggle "Atomic Editor" (off by default) offers Elementor 4's own `elementor/*` tools through this connection.
- Skill `elementor-page-building`.

### Changed
- `wmc/update-post-meta` refuses `_elementor_data` and `_elementor_page_settings`.

---

## [3.12.0] - 2026-12-30

Tested on WordPress 7.2 with MySQL 8.4, together with Elementor 4.4.6 (free), WooCommerce, Yoast SEO and Rank Math; not tested on a live site, on multisite or with WPBakery.

### Behaviour changes to check before updating a site
- `wmc/update-post` and `wmc/update-page` refuse `content` on pages built with Elementor, Bricks or WPBakery. On Elementor and Bricks it reported success while visitors saw no change; on WPBakery it could break the layout. Title, status and date still work.
- `wmc/clear-cache` with `all` removes only expired transients. Use `type: transients` to remove every one.
- `wmc/write-file` refuses script files in the uploads folder.
- The longer HTTP timeout (60 seconds) now applies to image downloads only, not to every request of the site.
- Abilities now say whether they are read-only. WordPress's own REST route `/wp-abilities/v1/.../run` therefore expects GET for them. MCP clients are not affected.

### Added
- **Undo.** Changes to posts, pages, products, custom fields, categories, menus, settings, comments, user roles and files are recorded for 30 days and can be put back: `wmc/list-changes`, `wmc/get-change`, `wmc/undo-change` (one change, one call, or a whole session). It stops when somebody edited the item since. This covers all existing tools.
- **Call log.** `wmc/get-activity` shows every call: tool, client, user, duration and error, including wrong parameters and failed sign-ins. Passwords and keys are hidden.
- Not undoable: PHP code outside WordPress functions, WP-CLI, database search-replace, orders and refunds, deleted media files, plugin and theme installs, password changes, Rank Math redirects.
- `wmc/clear-cache` also clears Elementor CSS, SiteGround, WP Fastest Cache, Autoptimize and current LiteSpeed versions.
- Two new database tables, removed when the plugin is deleted.

### Changed
- Bundled MCP Adapter updated from 0.5.0 to 0.7.4. It suggests the right name when a tool is misspelled.
- `WMC_Tool::module()`: a group of abilities is declared once, and its settings cards, defaults and system prompt text follow.

---

## [3.11.0] - 2026-12-14

### Behaviour change
- Auto-updates are switched **on** for this plugin once, on first load. Turn them off on the settings page or the Plugins screen; they stay off.

### Added
- A notice on admin screens, with **Update now**, while a newer version is waiting.
- A count bubble on the **MCP Connector** menu.
- Automatic updates on/off link on the settings page.

---

## [3.10.2] - 2026-12-14

No code changes. A release for testing updates from the Plugins screen and the settings page.

---

## [3.10.1] - 2026-12-14

### Added
- **Check for updates** button on the MCP Connector settings page, with an **Update now** link when a newer version is waiting.

---

## [3.10.0] - 2026-12-14

### Added
- Updates from GitHub releases: the Plugins screen shows "Update now" when a newer release is published, and "Enable auto-updates" works.
- Bundled [Plugin Update Checker](https://github.com/YahnisElsts/plugin-update-checker) 6.0 (MIT).

Install this version by uploading the zip once; later versions update from the Plugins screen.

---

## [3.9.0] - 2026-12-14

Tested on a local WordPress 7.2 with WooCommerce 11.4 beta and either Yoast SEO 29.0 or Rank Math 1.0.284; not tested on a live site. WPBakery tools were not tested with the real WPBakery plugin.

### Behaviour changes to check before updating a site
- On Yoast sites the older SEO writers (`wmc/set-post-seo`, `set-term-seo`, `update-post-seo-meta`, `set-canonical-url`, `set-post-robots`, `set-open-graph` and similar) now use the Yoast tools and their settings toggles.
- On Yoast sites the bulk writers (`bulk-update-seo`, `bulk-set-robots`, `bulk-set-focus-keywords`) are **off** until "Yoast SEO > Bulk SEO" is enabled.
- On Yoast sites `yoast-seo/*` abilities that change site-wide settings are **off** until enabled.
- On Yoast sites `wmc/exclude-from-sitemap` returns an error: Yoast never read the value it stored.

### Added
- `wmc/seo-get-settings`, `wmc/seo-update-settings`, `wmc/seo-set-verification-code` (Rank Math or Yoast, plus WooCommerce permalink bases). URL changes need `confirm_url_change`.
- `wmc/yoast-get-post-seo`, `yoast-set-post-seo`, `yoast-get-term-seo`, `yoast-set-term-seo`.
- Settings groups "Yoast SEO" and "SEO Settings"; skills `yoast-seo` and `seo-settings`.

### Fixed
- Yoast term SEO written by the old tool did not change the page.
- `wmc/manage-redirects` did not match a URL that differed only by a trailing slash.
- PHP deprecation notice from the Rank Math tools.

---

## [3.8.0] - released as part of 3.9.0

### Behaviour changes to check before updating a site
- Execute PHP, file read/write, WP-CLI, database search-replace and plugin/theme install are now **off** until enabled in settings.
- Usage tracking is off unless `define( 'WMC_ALLOW_TRACKING', true );` is set.
- Unknown parameters are rejected, and failed operations now return errors.
- Reading drafts, users and media now needs the matching capability; edits are checked against the specific object.
- SVG is no longer force-allowed by the plugin.

### Added
- `wmc/inspect-post`, `wmc/rankmath-*` tools, `wmc/wpbakery-*` tools, settings groups for them, two skills.

### Fixed
- Fatal error in assign-woo-product-categories; HTML stripped from product category descriptions; new reviews saved as hidden.
- Schema markup XSS and lost backslashes; public database backups; "Disable All" re-enabling everything.
- Missing admin includes for category and user tools; widget update overwriting all instances; post meta keys being lowercased.

## v3.7.0 — 2026-07-14

### Added — 13 SEO Skills + Non-Technical Setup Guide

Adds a `skills/` directory of Claude skills that chain the existing SEO/technical abilities into repeatable workflows, plus a `SETUP.md` written for non-technical users.

#### New Skills

- `on-page-seo-audit` — deep audit of a single post/page/product
- `site-wide-seo-health-check` — full-site scan for missing/duplicate meta, broken links, 404s, sitemap gaps
- `image-seo-fixer` — find and fix missing alt text, compress oversized images
- `broken-link-redirect-fixer` — detect broken links/404s and set up 301 redirects
- `schema-markup-builder` — add/verify JSON-LD schema (Article, Product, FAQ, HowTo, etc.)
- `meta-bulk-optimizer` — bulk-generate missing SEO titles/descriptions/keywords
- `duplicate-content-canonical-check` — find and fix duplicate meta with rewrites or canonical URLs
- `indexability-audit` — find pages accidentally blocked by noindex, robots.txt, or sitemap exclusion
- `slug-permalink-audit` — flag non-SEO-friendly slugs and fix permalink structure
- `woocommerce-product-seo-optimizer` — SEO audit/fixes for product pages and categories
- `social-preview-optimizer` — fix Open Graph/Twitter Card previews for social sharing
- `error-log-diagnostics` — diagnose PHP errors/site health issues causing SEO regressions
- `weekly-technical-seo-report` — master skill chaining the others into one prioritized report

#### Docs

- **Added:** `SETUP.md` — step-by-step, non-technical walkthrough covering Node.js installation (required for the `npx @automattic/mcp-wordpress-remote` connector), plugin installation, Application Password generation, and Claude Code/Desktop configuration
- **Added:** "Available Skills" and "Skill Usage Examples" sections in `README.md`
- **Fixed:** `WMC_VERSION` constant was out of sync with the plugin header version (`3.6.4` vs `3.6.7`) — both now read `3.7.0`

---

## v3.1.0 — 2026-06-20

### Simplified Connection — No OAuth, No Python Script

Removed all OAuth/token-based auth complexity. Connection now uses WordPress Application Passwords — the native, secure standard built into WordPress 5.6+.

#### What Changed

- **Removed:** OAuth flow, polling system, Python connect scripts (`wmc_connect.py`, `wmc_callback_server.py`)
- **Removed:** Bearer token authentication filter and custom token endpoints
- **Added:** Application Password generator built into the Settings page — select a user, click Generate, copy the JSON config, give it to Claude
- **Added:** Auto-redirect to Settings page immediately after plugin activation
- **Added:** Step-by-step setup UI with how-to guide directly on the settings page
- **Improved:** OAuth auth page completely redesigned with dark glassmorphism UI and SVG permission icons

#### New Connection Flow

```
Install plugin → Settings page opens automatically
→ Select admin user → Click "Generate"
→ Copy JSON config → Tell Claude: "Update my MCP config with this"
→ Restart Claude Code → Connected forever
```

No username/password to remember. No scripts to run. No OAuth pages. Just generate and paste.

---

## v3.0.0 — 2026-06-20

### Major Expansion: WooCommerce Full Control + Developer Toolkit + Product Importer

This is the biggest release since v1.0. Three completely new modules have been added bringing the total ability count from **63 → 142 abilities**.

---

### 🛒 Module 1: WooCommerce Extended (`includes/woocommerce-extended.php`)

**47 new WooCommerce abilities** — full control over every WooCommerce feature without any REST API keys. All abilities run server-side using WooCommerce PHP classes directly.

#### Products (18 abilities)

| Ability | Description |
|---|---|
| `wmc/get-woo-product-detail` | Full product details including all meta, gallery, attributes, variations |
| `wmc/delete-woo-product` | Permanently delete a product |
| `wmc/set-woo-product-image` | Set or replace the featured image of a product |
| `wmc/get-woo-product-categories` | List all product categories with counts |
| `wmc/create-woo-product-category` | Create a new product category (with optional parent) |
| `wmc/update-woo-product-category` | Update category name, slug, or description |
| `wmc/delete-woo-product-category` | Delete a product category |
| `wmc/get-woo-product-tags` | List all product tags |
| `wmc/create-woo-product-tag` | Create a new product tag |
| `wmc/delete-woo-product-tag` | Delete a product tag |
| `wmc/get-woo-product-meta` | Read any custom meta field on a product |
| `wmc/update-woo-product-meta` | Write any custom meta field on a product |
| `wmc/create-variable-product` | Create a variable product with attributes and variations |
| `wmc/get-woo-variations` | List all variations of a variable product |
| `wmc/update-woo-variation` | Update price, stock, or image of a specific variation |
| `wmc/delete-woo-variation` | Delete a specific variation |
| `wmc/assign-woo-product-categories` | Assign/replace categories on a product |
| `wmc/get-woo-low-stock` | List products below a stock threshold |

#### Orders (7 abilities)

| Ability | Description |
|---|---|
| `wmc/get-woo-order-detail` | Full order details: line items, billing, shipping, meta |
| `wmc/add-woo-order-note` | Add a public or private note to an order |
| `wmc/create-woo-order` | Programmatically create a new order |
| `wmc/delete-woo-order` | Delete an order permanently |
| `wmc/create-woo-refund` | Issue a full or partial refund on an order |
| `wmc/get-woo-order-notes` | List all notes on an order |
| `wmc/get-woo-customer-detail` | Full customer profile with order history |

#### Coupons (5 abilities)

| Ability | Description |
|---|---|
| `wmc/get-woo-coupons` | List all coupons |
| `wmc/create-woo-coupon` | Create a coupon (percent/fixed, expiry, usage limits) |
| `wmc/update-woo-coupon` | Update an existing coupon |
| `wmc/delete-woo-coupon` | Delete a coupon |
| `wmc/get-woo-coupon-usage` | See who used a coupon and when |

#### Reviews (4 abilities)

| Ability | Description |
|---|---|
| `wmc/get-woo-reviews` | List product reviews with filtering |
| `wmc/create-woo-review` | Create a product review |
| `wmc/update-woo-review` | Update or approve/reject a review |
| `wmc/delete-woo-review` | Delete a review |

#### Shipping (4 abilities)

| Ability | Description |
|---|---|
| `wmc/get-woo-shipping-zones` | List all shipping zones and their methods |
| `wmc/create-woo-shipping-zone` | Create a new shipping zone |
| `wmc/add-woo-shipping-method` | Add a method (flat rate, free shipping, etc.) to a zone |
| `wmc/delete-woo-shipping-zone` | Delete a shipping zone |

#### Tax (3 abilities)

| Ability | Description |
|---|---|
| `wmc/get-woo-tax-rates` | List all tax rates |
| `wmc/create-woo-tax-rate` | Create a tax rate for a country/state |
| `wmc/delete-woo-tax-rate` | Delete a tax rate |

#### Reports (2 abilities)

| Ability | Description |
|---|---|
| `wmc/get-woo-sales-report` | Revenue, orders, refunds for today/week/month/year |
| `wmc/get-woo-top-products` | Best-selling products by quantity or revenue |

#### Customers (2 abilities)

| Ability | Description |
|---|---|
| `wmc/update-woo-customer` | Update any customer field (billing, shipping, meta) |
| `wmc/get-woo-customer-orders` | All orders placed by a specific customer |

#### WooCommerce Settings (2 abilities)

| Ability | Description |
|---|---|
| `wmc/get-woo-settings` | Read any WooCommerce settings group (general, products, tax, shipping, checkout, account, email) |
| `wmc/update-woo-setting` | Update any individual WooCommerce setting by group and key |

---

### 🔧 Module 2: Advanced Developer / Admin / Security (`includes/advanced-abilities.php`)

**29 new abilities** covering server control, file system, SEO, security, and backup — organized in 4 tiers.

#### Tier 1 — Full Server Control (9 abilities)

| Ability | Description |
|---|---|
| `wmc/install-plugin` | Install a plugin from WordPress.org by slug or from a ZIP URL |
| `wmc/install-theme` | Install a theme from WordPress.org by slug or from a ZIP URL |
| `wmc/delete-plugin` | Deactivate and permanently delete an installed plugin |
| `wmc/execute-php` | Execute raw PHP code on the server and return output |
| `wmc/get-options` | Read wp_options values by key list or partial name search |
| `wmc/update-option` | Write any value to wp_options directly |
| `wmc/search-replace-db` | Search & replace text in all database tables — handles serialized data, dry-run mode included |
| `wmc/get-error-logs` | Read PHP error log, WordPress debug.log, or WooCommerce logs |
| `wmc/get-server-info` | PHP version, memory, disk space, loaded extensions, WordPress config |

#### Tier 2 — Developer Filesystem (8 abilities)

| Ability | Description |
|---|---|
| `wmc/read-file` | Read any theme or plugin file by path |
| `wmc/write-file` | Write or overwrite any file (creates file if not exists, append mode available) |
| `wmc/list-files` | List files in any directory — recursive and extension filter supported |
| `wmc/run-wp-cli` | Run any WP-CLI command on the server (requires WP-CLI installed) |
| `wmc/manage-transients` | Get, set, delete, or flush all WordPress transients |
| `wmc/manage-redirects` | Add, delete, and list 301/302 redirects (enforced automatically via template_redirect) |
| `wmc/get-post-meta` | Read all custom fields or a specific meta key on any post/page |
| `wmc/update-post-meta` | Set or delete a custom field on any post/page |

#### Tier 4 — SEO & Performance (6 abilities)

| Ability | Description |
|---|---|
| `wmc/bulk-update-seo` | Bulk update SEO title + description for multiple posts — supports Yoast, Rank Math, AIOSEO, auto-detects active plugin |
| `wmc/get-broken-links` | Scan post content for internal broken links (404 pages) |
| `wmc/get-404-logs` | List recent 404 errors — tracked automatically in background |
| `wmc/manage-robots-txt` | Read or write the robots.txt file |
| `wmc/manage-htaccess` | Read, write, or append to .htaccess |
| `wmc/compress-images` | Regenerate WordPress image thumbnails for selected media items |

#### Tier 5 — Security & Backup (6 abilities)

| Ability | Description |
|---|---|
| `wmc/get-login-attempts` | List recent failed logins — tracked automatically in background |
| `wmc/block-ip` | Block or unblock an IP address (enforced automatically on every request) |
| `wmc/create-backup` | Export database as SQL file or create theme ZIP — saved to `wp-content/uploads/wmc-backups/` |
| `wmc/list-backups` | List all backup files created by the connector |
| `wmc/manage-user-sessions` | List, or destroy all/other sessions for any user |
| `wmc/reset-user-password` | Set a new password for any user — auto-generate mode available |

**Background automation (always active, no ability call needed):**
- Failed login tracker — every failed login saved to `wmc_failed_logins` option
- 404 tracker — every 404 saved to `wmc_404_log` option
- IP blocker — blocked IPs receive `403 Forbidden` on every request
- Redirect enforcer — managed redirects applied automatically on `template_redirect`

---

### 🌐 Module 3: WooCommerce Product Importer (`includes/import-abilities.php`)

**3 new abilities** to copy products from any public WooCommerce store — including images, prices, categories, descriptions, and tags. No API keys required on either side.

| Ability | Description |
|---|---|
| `wmc/preview-woo-import` | Preview products and categories available to import from a source store — nothing is created |
| `wmc/import-woo-products` | Import products from a WooCommerce store including all images (downloaded to media library), prices, categories, tags, and descriptions |
| `wmc/import-woo-categories` | Import only the product categories from a source store |

**Import features:**
- Images are downloaded and stored in your media library (including gallery images)
- Categories are created automatically if they don't exist
- Optional price adjustment: increase/decrease by percent or fixed amount
- Pagination support — import in batches
- Skip existing products by name to avoid duplicates
- Products imported as `draft` by default for review before publishing
- Source URL and original product ID stored in post meta for reference

**How it works:** Uses the WooCommerce Store API (`/wp-json/wc/store/v1/products`) which is publicly accessible on all WooCommerce stores without authentication.

---

### 🔢 Ability Count Summary

| Module | New Abilities | Running Total |
|---|---|---|
| v2.5.0 baseline | — | 63 |
| WooCommerce Extended | +47 | 110 |
| Advanced (Tier 1–5) | +29 | 139 |
| Product Importer | +3 | **142** |

---

## v2.5.0 — 2026-06-12

### Feature: Modern Card-Based Admin Dashboard

Complete redesign of the WordPress Admin → MCP Connector settings page:

- **Card UI** — every ability control is shown as its own card with toggle switch, badge, description, and ability slug
- **Live counters** — active/disabled count updates instantly when toggles are flipped, no page reload needed
- **Stats bar** — shows Total Abilities, Active, Categories, Disabled at a glance
- **Section collapse** — every category is collapsible; arrow indicator shows open/closed state
- **Enable All / Disable All** — global buttons plus per-section All/None buttons
- **Badge system** — READ-ONLY (blue), WRITE (green), DESTRUCTIVE (red), MODERATE (orange)
- **Card state** — enabled cards show with indigo border/tint; disabled cards are greyed/faded
- **Diagnose link** — header shortcut to `/wp-json/wmc/v1/diagnose` for quick health check
- Fully responsive (collapses to 1-column on mobile)

---

## v2.4.0 — 2026-06-12

### Feature: Bulk & Advanced Media Management

**5 new abilities added:**

| Ability | Description |
|---|---|
| `wmc/get-media-details` | Full metadata of one media item: alt, caption, description, dimensions, file size, attached post |
| `wmc/get-media-without-alt` | Find all images missing alt text — paginated SEO audit tool |
| `wmc/search-media` | Advanced filter: title/alt/desc search, MIME type, date range, attached/unattached, has-alt filter |
| `wmc/bulk-update-media` | Update alt text, title, description, caption for multiple items in one API call |
| `wmc/bulk-delete-media` | Delete multiple media items by ID array in one call |

---

## v2.3.0 — 2026-06-12

### Feature: Plugin Management, User Roles, WooCommerce & System Maintenance

**16 new abilities across 4 new categories:**

| Category | Abilities |
|---|---|
| **Plugin Management** | `wmc/get-plugins`, `wmc/activate-plugin`, `wmc/deactivate-plugin` |
| **User Roles & Permissions** | `wmc/get-roles`, `wmc/assign-role` |
| **WooCommerce** | `wmc/get-woo-products`, `wmc/create-woo-product`, `wmc/update-woo-product`, `wmc/get-woo-orders`, `wmc/update-woo-order-status`, `wmc/get-woo-customers` |
| **System / Maintenance** | `wmc/get-site-health`, `wmc/clear-cache`, `wmc/get-cron-jobs` |

---

## v2.2.3 — 2026-05-22

### Fix: Abilities now correctly register on WP 6.9+

Root cause identified: `wp_register_ability_category()` must run on `wp_abilities_api_categories_init`. The category was being registered on the wrong hook, causing all 42 ability registrations to be silently dropped.

**Changes:**
- `wmc_register_category()` now hooked exclusively on `wp_abilities_api_categories_init`
- `wmc_register_abilities()` hooked exclusively on `wp_abilities_api_init`
- Fallback hooks removed

---

## v2.2.2 — 2026-05-21

### Fix: Corrected ability registration keys

WP 6.9+ Abilities API expects `execute_callback` (not `callback`) and `meta.show_in_rest = true`. Added `WMC_Abilities::wmc_register()` wrapper that defaults these correctly.

---

## v2.2.1 — 2026-05-21

### Fix: Robust abilities registration + diagnostic endpoint

Added `GET /wp-json/wmc/v1/diagnose` endpoint for external inspection of plugin load state.

---

## v2.2.0 — 2026-05-21

### Feature: Post & Page Scheduling

New optional `date` parameter on `wmc/create-post`, `wmc/update-post`, `wmc/create-page`, `wmc/update-page`. Future date + `status: publish` schedules the post automatically.

---

## v2.1.0 — 2026-05-19

### Feature: SEO Meta Fields (Yoast, Rank Math, All in One SEO)

4 new abilities: `wmc/get-post-seo-meta`, `wmc/update-post-seo-meta`, `wmc/get-page-seo-meta`, `wmc/update-page-seo-meta`.

---

## v2.0.0 — 2026-05-15

### Feature: Settings, Menus, Widgets & Themes Management

11 new abilities: options, menus, widgets, themes, theme mods.

---

## v1.0.0 — Initial Release

Core WordPress CRUD: Posts, Pages, Categories, Tags, Media, Comments, Users.
