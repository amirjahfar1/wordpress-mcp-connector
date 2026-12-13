# WordPress MCP Connector

A WordPress plugin that gives Claude **190 tools** to fully control your WordPress site — posts, pages, media, WooCommerce, plugins, themes, Rank Math, Yoast SEO, WPBakery, security, backups, and more. A site only shows the tools for the plugins it runs.

Connects via the [WordPress Abilities API](https://developer.wordpress.org/abilities-api/) and the `@automattic/mcp-wordpress-remote` MCP adapter.

**Version:** 3.11.0 &nbsp;|&nbsp; **Requires:** WordPress 6.9+ &nbsp;|&nbsp; **PHP:** 7.4+ &nbsp;|&nbsp; **WooCommerce:** 5.0+ (optional)

---

New here? The full non-technical walkthrough — including installing Node.js and troubleshooting — is in **[SETUP.md](SETUP.md)**. The steps below are the short version.

## What's new in 3.10.0

- **Updates from the Plugins screen:** new releases show as **Update now**, and you can turn on auto-updates. See [Updating](#updating).

## What's new in 3.9.0

- **Rank Math and Yoast SEO:** edit post, page, product and category SEO, and site-wide settings such as verification codes, breadcrumbs and URL bases.
- **WPBakery:** change one element on a page without touching the rest of the layout.
- **Fewer mistakes:** `wmc/inspect-post` tells the AI where content lives, unknown parameters are rejected and failures are reported as errors.
- **Safer defaults:** risky tools are off until you enable them.

Updating from 3.7.0 or older? Read [Updating](#updating) first.

---

## Quick Start

### Step 1 — Install the Plugin

1. Go to [Releases](https://github.com/amirjahfar1/wordpress-mcp-connector/releases) → download **wordpress-mcp-connector.zip** from the latest release (not "Source code")
2. **WordPress Admin → Plugins → Add New → Upload Plugin**
3. Upload the ZIP → **Activate**
4. The plugin opens the **Settings page automatically**

---

### Step 2 — Generate Application Password

On the Settings page you'll see the **"Connect Claude Code to Your Site"** card:

1. Select your administrator account from the dropdown
2. Click **⚡ Generate**
3. Your credentials appear — **copy the JSON config shown**

The generated JSON looks like this:

```json
{
  "mcpServers": {
    "wordpress-yoursite-com": {
      "command": "npx",
      "args": ["-y", "@automattic/mcp-wordpress-remote@latest"],
      "env": {
        "WP_API_URL": "https://yoursite.com/wp-json/mcp/mcp-adapter-default-server",
        "WP_API_USERNAME": "your-username",
        "WP_API_PASSWORD": "xxxx xxxx xxxx xxxx xxxx xxxx"
      }
    }
  }
}
```

---

### Step 3 — Connect Claude Code

**Option A — Tell Claude directly:**
> Paste the JSON and say: *"Update my MCP config with this"*

Claude will update your `.mcp.json` file automatically.

**Option B — Paste manually:**

Add the JSON to `.mcp.json` in your project root, or to `claude_desktop_config.json`:

```
C:\Users\YourName\AppData\Roaming\Claude\claude_desktop_config.json   (Windows)
~/Library/Application Support/Claude/claude_desktop_config.json        (Mac)
```

Then **restart Claude Code**.

---

### Done!

Claude is now connected to your WordPress site. You never need to reconnect unless you revoke the password.

**To disconnect:** WordPress Admin → Users → Your Profile → Application Passwords → Delete "Claude MCP Connector"

---

## How to use the new tools

You do not need to name tools. Say what you want; the AI receives the usage rules from the plugin when it connects.

| You say | What happens |
|---|---|
| "Here is my Search Console code, save it: `<meta ...>`" | Saved in Rank Math or Yoast, whichever is active, then checked on the home page |
| "Set the title and description of the About page" | Finds the page, shows current and new values, writes, verifies |
| "Set SEO for the Hoodies category" | Term SEO in Rank Math or Yoast |
| "Remove the category base from URLs" | Shows old and new URLs first and waits for your yes |
| "Turn on breadcrumbs" / "nofollow external links" | Changes the SEO plugin setting, or says it is not supported |
| "Add FAQ schema to this post" (Rank Math) | Reads, writes and verifies the schema |
| "Redirect /old-page to /new-page" | Rank Math redirection, or this plugin's redirect list on Yoast |
| "Change the heading on the home page" (WPBakery) | Edits only that element; asks before touching the front page |

### Rank Math and Yoast differences

| Feature | Rank Math | Yoast (free) |
|---|---|---|
| Verification codes, post and category SEO, breadcrumbs, strip category base | Yes | Yes |
| Remove product base completely | Yes | No, the base can only be changed |
| Nofollow external links | Yes | No |
| Redirect manager | Yes | No (Premium only) |

The Rank Math plugin also ships its own `rank-math/*` abilities (reading, audits, settings). They arrive through the same connection, so no separate Rank Math MCP server is needed. Rank Math's setup wizard must be completed or skipped.

### Changing public URLs

Changing a category or product base breaks old links unless they redirect. The AI must show the before and after URLs and send `confirm_url_change`. For a hard stop, turn off "Change URL structure" in the plugin settings.

## Skills

Skills are step-by-step instructions that chain tools into one workflow. To use them in Claude Code, copy the folders you want from [`skills/`](skills/) into your project's `.claude/skills/` folder.

| Skill | What it does |
|---|---|
| [`rankmath-seo`](skills/rankmath-seo/SKILL.md) | Edit SEO on a Rank Math site |
| [`yoast-seo`](skills/yoast-seo/SKILL.md) | Edit SEO on a Yoast site |
| [`seo-settings`](skills/seo-settings/SKILL.md) | Verification codes, breadcrumbs, URL bases and other site-wide settings |
| [`wpbakery-page-editing`](skills/wpbakery-page-editing/SKILL.md) | Edit WPBakery pages safely |
| [`on-page-seo-audit`](skills/on-page-seo-audit/SKILL.md) | Deep SEO audit of a single post/page/product |
| [`meta-bulk-optimizer`](skills/meta-bulk-optimizer/SKILL.md) | Bulk-generate missing SEO titles/descriptions/keywords |
| [`duplicate-content-canonical-check`](skills/duplicate-content-canonical-check/SKILL.md) | Find and fix duplicate meta with rewrites or canonical URLs |
| [`site-wide-seo-health-check`](skills/site-wide-seo-health-check/SKILL.md) | Full-site scan for missing/duplicate meta, broken links, 404s, sitemap gaps |
| [`indexability-audit`](skills/indexability-audit/SKILL.md) | Find pages accidentally blocked by noindex, robots.txt, or sitemap exclusion |
| [`broken-link-redirect-fixer`](skills/broken-link-redirect-fixer/SKILL.md) | Detect broken links/404s and set up 301 redirects |
| [`slug-permalink-audit`](skills/slug-permalink-audit/SKILL.md) | Flag non-SEO-friendly slugs and fix permalink structure |
| [`error-log-diagnostics`](skills/error-log-diagnostics/SKILL.md) | Diagnose PHP errors/site health issues causing SEO regressions |
| [`image-seo-fixer`](skills/image-seo-fixer/SKILL.md) | Add missing alt text and compress oversized images |
| [`schema-markup-builder`](skills/schema-markup-builder/SKILL.md) | Add/verify JSON-LD schema (Article, Product, FAQ, HowTo, etc.) |
| [`social-preview-optimizer`](skills/social-preview-optimizer/SKILL.md) | Fix Open Graph/Twitter Card previews for social sharing |
| [`woocommerce-product-seo-optimizer`](skills/woocommerce-product-seo-optimizer/SKILL.md) | SEO audit/fixes for product pages and categories |
| [`weekly-technical-seo-report`](skills/weekly-technical-seo-report/SKILL.md) | Master skill — chains the others into one prioritized report |

---

## All tools

Every tool is listed below. WooCommerce, Rank Math, Yoast and WPBakery tools appear only when that plugin is active. Run them through `mcp-adapter-execute-ability`; `mcp-adapter-get-ability-info` shows each tool's parameters.

### Start here (1)

| Tool | What it does |
|---|---|
| `wmc/inspect-post` | CALL THIS FIRST before editing any post, page or product. Takes post_id or url. Returns the editor type, where the content is stored, which tool to use, the full... |

### Rank Math (8)

| Tool | What it does |
|---|---|
| `wmc/rankmath-bulk-set-seo` | Set SEO fields on up to 100 posts or terms. dry_run is true by default and only shows current and new values; review them, then send dry_run=false. |
| `wmc/rankmath-delete-redirect` | Move a redirection to the trash (it stops working but can be restored). Pass permanent=true to delete it for good. |
| `wmc/rankmath-delete-schema` | Permanently delete one schema from a post. Rank Math also switches off the post's default rich snippet. |
| `wmc/rankmath-get-term-seo` | Read the stored Rank Math SEO fields of a category, tag, product category or other term. Empty values mean the Rank Math default template applies. |
| `wmc/rankmath-set-redirect` | Create a redirection, or update one by id (read ids with rank-math/get-redirections). On update only the fields you send change. |
| `wmc/rankmath-set-schema` | Add a Rank Math schema to a post, or replace an existing one by passing its schema_id (read it with rank-math/get-post-schema). The whole schema object is replaced on... |
| `wmc/rankmath-set-seo` | Set Rank Math SEO fields on a post, page, product or custom post type. Only the fields you send change; an empty string (or empty robots array) resets that field to... |
| `wmc/rankmath-set-term-seo` | Set Rank Math SEO fields on a category, tag, product category or other term. Only the fields you send change; an empty string resets that field. The term's own name... |

### Yoast SEO (4)

| Tool | What it does |
|---|---|
| `wmc/yoast-get-post-seo` | Read the stored Yoast SEO fields of a post, page, product or custom post type. Empty values mean the Yoast template applies. |
| `wmc/yoast-get-term-seo` | Read the stored Yoast SEO fields of a category, tag, product category or other term. |
| `wmc/yoast-set-post-seo` | Set Yoast SEO fields on a post, page, product or custom post type. Only the fields you send change; an empty string (or empty list) resets a field. Returns stored... |
| `wmc/yoast-set-term-seo` | Set Yoast SEO fields on a category, tag, product category or other term. The term's own name and description are never touched. Only the fields you send change; an... |

### Site-wide SEO settings (3)

| Tool | What it does |
|---|---|
| `wmc/seo-get-settings` | Read the site-wide settings of the active SEO plugin (Rank Math or Yoast) and the WooCommerce permalink bases. Lists the keys this site does not support, with the reason. |
| `wmc/seo-set-verification-code` | Save a Google Search Console, Bing, Yandex, Baidu or Pinterest verification code in the active SEO plugin and check that it appears on the home page. Accepts the code... |
| `wmc/seo-update-settings` | Change site-wide SEO settings (Rank Math or Yoast) and WooCommerce permalink bases. Only the keys you send change. Use dry_run first. Keys that change public URLs... |

### WPBakery (8)

| Tool | What it does |
|---|---|
| `wmc/wpbakery-add-element` | Insert one new element. Rows are created with one empty column. |
| `wmc/wpbakery-get-element` | Full raw shortcode, attributes and inner content of one element. |
| `wmc/wpbakery-get-element-schema` | Parameters of one element type. |
| `wmc/wpbakery-inspect` | Read a WPBakery page as a tree of elements with path ids, attributes, text preview and the content_hash needed for writes. |
| `wmc/wpbakery-list-elements` | Elements available on this site. |
| `wmc/wpbakery-move-element` | Move one element (with its children) to another place on the same page. |
| `wmc/wpbakery-remove-element` | Remove one element and everything inside it. |
| `wmc/wpbakery-update-element` | Change attributes and/or inner text of ONE element. Run wpbakery-inspect first. |

### Posts and pages (10)

| Tool | What it does |
|---|---|
| `wmc/create-page` | Create a new WordPress page, optionally scheduled via "date" |
| `wmc/create-post` | Create a new blog post with title, content, status, categories, tags, and optional scheduled date |
| `wmc/delete-page` | Permanently delete a WordPress page (Admin/Editor only) |
| `wmc/delete-post` | Permanently delete a blog post (Admin/Editor only) |
| `wmc/get-pages` | Retrieve all WordPress pages |
| `wmc/get-post-meta` | Read custom fields / ACF fields for any post or page |
| `wmc/get-posts` | Retrieve published blog posts with pagination, search, and filtering capabilities |
| `wmc/update-page` | Update an existing WordPress page, including rescheduling via "date" |
| `wmc/update-post` | Update an existing blog post, including rescheduling via the optional "date" field |
| `wmc/update-post-meta` | Set or update a custom field on any post or page |

### Categories and tags (8)

| Tool | What it does |
|---|---|
| `wmc/create-category` | Create a new post category |
| `wmc/create-tag` | Create a new post tag |
| `wmc/delete-category` | Delete a post category (Admin/Editor only) |
| `wmc/delete-tag` | Delete a post tag (Admin/Editor only) |
| `wmc/get-categories` | Retrieve all post categories |
| `wmc/get-tags` | Retrieve all post tags |
| `wmc/update-category` | Update a post category |
| `wmc/update-tag` | Update a post tag |

### Media (10)

| Tool | What it does |
|---|---|
| `wmc/bulk-delete-media` | Delete multiple media files in one call |
| `wmc/bulk-update-media` | Update alt text, title, description, and caption for multiple media items in one call |
| `wmc/compress-images` | Regenerate WordPress image thumbnails for selected media items |
| `wmc/create-media` | Upload a new media file (image, document, etc.) |
| `wmc/delete-media` | Delete a media file (Admin/Editor only) |
| `wmc/get-media` | Retrieve uploaded media files |
| `wmc/get-media-details` | Get full metadata of a single media item (alt text, caption, description, dimensions, file size, attached post) |
| `wmc/get-media-without-alt` | Find all images missing alt text — useful for SEO audits and bulk fixing |
| `wmc/search-media` | Advanced media search and filter by title, alt text, description, MIME type, date range, or attached/unattached status |
| `wmc/update-media` | Update media file metadata |

### Comments (3)

| Tool | What it does |
|---|---|
| `wmc/delete-comment` | Permanently delete a comment (Admin/Editor only) |
| `wmc/get-comments` | Retrieve post comments |
| `wmc/moderate-comment` | Approve, unapprove, or trash a comment |

### Users and security (10)

| Tool | What it does |
|---|---|
| `wmc/assign-role` | Assign a role to a WordPress user |
| `wmc/block-ip` | Add or remove an IP from the WordPress blocked list (stored in wp_options) |
| `wmc/create-user` | Create a new WordPress user (Admin only) |
| `wmc/delete-user` | Delete a WordPress user (Admin only) |
| `wmc/get-login-attempts` | List recent failed login attempts tracked by WordPress |
| `wmc/get-roles` | List all WordPress user roles with their capabilities |
| `wmc/get-users` | Retrieve WordPress user list with basic information |
| `wmc/manage-user-sessions` | List all active sessions for a user, or terminate all sessions |
| `wmc/reset-user-password` | Set a new password for a WordPress user |
| `wmc/update-user` | Update a WordPress user (Admin only) |

### Plugins and themes (10)

| Tool | What it does |
|---|---|
| `wmc/activate-plugin` | Activate an installed WordPress plugin |
| `wmc/activate-theme` | Switch the active WordPress theme |
| `wmc/deactivate-plugin` | Deactivate an active WordPress plugin |
| `wmc/delete-plugin` | Deactivate and permanently delete an installed plugin |
| `wmc/get-plugins` | List all installed WordPress plugins with their status |
| `wmc/get-theme-mods` | Retrieve current theme customization settings |
| `wmc/get-themes` | Retrieve all installed themes and current theme info |
| `wmc/install-plugin` | Install a plugin from WordPress.org by slug, or from a ZIP URL |
| `wmc/install-theme` | Install a theme from WordPress.org by slug, or from a ZIP URL |
| `wmc/update-theme-mod` | Modify theme customization options |

### Menus, widgets and options (9)

| Tool | What it does |
|---|---|
| `wmc/create-menu` | Create a new WordPress menu |
| `wmc/delete-menu` | Delete a WordPress menu |
| `wmc/get-cron-jobs` | List all scheduled WordPress cron jobs |
| `wmc/get-menus` | Retrieve all registered menus and their items |
| `wmc/get-options` | Retrieve WordPress settings (General, Reading, Writing, Discussion, Media) |
| `wmc/get-sidebars` | Retrieve all widget areas/sidebars and their widgets |
| `wmc/manage-transients` | Get, set, or delete WordPress transients |
| `wmc/update-option` | Modify WordPress settings |
| `wmc/update-widget-option` | Modify widget options/settings |

### SEO (works with any SEO plugin) (30)

| Tool | What it does |
|---|---|
| `wmc/add-schema-markup` | Add JSON-LD schema markup to a post/page (Article, Product, FAQ, HowTo, LocalBusiness, BreadcrumbList, etc.) |
| `wmc/bulk-set-focus-keywords` | Set focus keywords for multiple posts at once |
| `wmc/bulk-set-robots` | Set noindex/nofollow for multiple posts at once |
| `wmc/bulk-update-seo` | Update SEO title and description for multiple posts/pages at once (Yoast, Rank Math, AIOSEO) |
| `wmc/detect-seo-setup` | ALWAYS call this first before any SEO read/write operation. Returns which SEO plugin is active (Yoast/RankMath/AIOSEO/none), its version, supported content types,... |
| `wmc/exclude-from-sitemap` | Include or exclude a specific post/page from the XML sitemap |
| `wmc/get-404-logs` | List recent 404 errors tracked by WordPress (stored in transient/option) |
| `wmc/get-broken-links` | Scan post content for internal broken links (404 pages) |
| `wmc/get-page-seo-meta` | Retrieve SEO metadata (title, description) from Yoast, Rank Math, or All in One SEO plugins for pages |
| `wmc/get-post-seo` | Get full SEO data for a post/page: title, description, focus keyword, robots, canonical URL, Open Graph, Twitter Card |
| `wmc/get-post-seo-meta` | Retrieve SEO metadata (title, description) from Yoast, Rank Math, or All in One SEO plugins |
| `wmc/get-schema-markup` | Get the current JSON-LD schema markup saved for a post/page |
| `wmc/get-seo-audit` | Run an SEO health check on a post: title length, description length, keyword density, headings, image alt tags, internal links |
| `wmc/get-sitemap-urls` | List all URLs registered in the WordPress sitemap (via SEO plugin or core sitemap) |
| `wmc/get-term-seo` | Get SEO title and description for a category, tag, or product category/tag |
| `wmc/manage-htaccess` | Read or write the .htaccess file |
| `wmc/manage-redirects` | Get, add, or delete 301/302 redirects (stored in wp_options) |
| `wmc/manage-robots-txt` | Read or write the robots.txt file |
| `wmc/ping-search-engines` | Send sitemap ping to Google and Bing to request re-indexing |
| `wmc/posts-missing-seo` | List posts/pages that are missing SEO title, description, or focus keyword |
| `wmc/seo-overview-report` | Get a full SEO status report for all posts: which ones are missing title, description, keyword, or have duplicate meta |
| `wmc/set-canonical-url` | Set or clear the canonical URL for a post/page to prevent duplicate content issues |
| `wmc/set-focus-keyword` | Set the focus/target keyword for a post/page in Rank Math, Yoast, or AIOSEO |
| `wmc/set-open-graph` | Set Facebook/WhatsApp Open Graph title, description, and image for a post/page |
| `wmc/set-post-robots` | Set robots directives for a single post/page (noindex, nofollow, noarchive, etc.) |
| `wmc/set-post-seo` | Set SEO title, description, focus keyword, canonical, robots for a post/page (auto-detects SEO plugin) |
| `wmc/set-term-seo` | Set SEO title, description, and focus keyword for a category, tag, or product category/tag (Yoast, Rank Math, AIOSEO) |
| `wmc/set-twitter-card` | Set Twitter/X Card title, description, and image for a post/page |
| `wmc/update-page-seo-meta` | Update SEO metadata (title, description) for pages in Yoast, Rank Math, or All in One SEO |
| `wmc/update-post-seo-meta` | Update SEO metadata (title, description) for posts in Yoast, Rank Math, or All in One SEO |

### Permalinks and slugs (8)

| Tool | What it does |
|---|---|
| `wmc/check-slug-availability` | Check if a slug is already in use on this site |
| `wmc/flush-rewrite-rules` | Flush WordPress rewrite rules (same as saving Permalinks settings page) |
| `wmc/get-category-slug` | Get the slug of a category, tag, or custom taxonomy term |
| `wmc/get-permalink-structure` | Get the current site-wide permalink structure setting |
| `wmc/get-post-slug` | Get the current slug (URL name) of a post or page |
| `wmc/set-category-slug` | Change the slug of a category, tag, or custom taxonomy term |
| `wmc/set-permalink-structure` | Change the site-wide permalink structure. Flushes rewrite rules automatically. |
| `wmc/set-post-slug` | Change the slug (URL name) of a post or page |

### WooCommerce and product import (55)

| Tool | What it does |
|---|---|
| `wmc/add-woo-order-note` | Add a note to an order (customer-visible or private) |
| `wmc/add-woo-shipping-method` | Add flat_rate, free_shipping, or local_pickup to a shipping zone |
| `wmc/assign-woo-product-categories` | Set or append categories for a product. Pass append:true to add to existing categories instead of replacing them. |
| `wmc/create-woo-coupon` | Create a discount coupon (percentage, fixed cart, free shipping) |
| `wmc/create-woo-order` | Manually create a new WooCommerce order |
| `wmc/create-woo-product` | Create a new WooCommerce product |
| `wmc/create-woo-product-category` | Create a new product category |
| `wmc/create-woo-product-tag` | Create a new product tag |
| `wmc/create-woo-refund` | Refund an order partially or fully |
| `wmc/create-woo-review` | Add a review to a product |
| `wmc/create-woo-shipping-zone` | Create a new shipping zone |
| `wmc/create-woo-tax-rate` | Add a new tax rate |
| `wmc/delete-woo-coupon` | Delete a coupon permanently |
| `wmc/delete-woo-order` | Permanently delete a WooCommerce order |
| `wmc/delete-woo-product` | Permanently delete a WooCommerce product |
| `wmc/delete-woo-product-category` | Delete a product category |
| `wmc/delete-woo-product-tag` | Delete a product tag |
| `wmc/delete-woo-review` | Delete a product review |
| `wmc/delete-woo-shipping-zone` | Delete a shipping zone |
| `wmc/delete-woo-tax-rate` | Delete a tax rate by ID |
| `wmc/delete-woo-variation` | Delete a specific variation from a variable product |
| `wmc/get-woo-coupon-usage` | Get how many times a coupon has been used |
| `wmc/get-woo-coupons` | List all coupons with details |
| `wmc/get-woo-customer-detail` | Get full details of a customer including order history and total spent |
| `wmc/get-woo-customer-orders` | Get all orders placed by a specific customer |
| `wmc/get-woo-customers` | List WooCommerce customers |
| `wmc/get-woo-low-stock` | List products that are low in stock or out of stock |
| `wmc/get-woo-order-detail` | Get full details of a single order including items, billing, shipping, notes |
| `wmc/get-woo-order-notes` | Get all notes for a specific order |
| `wmc/get-woo-orders` | List WooCommerce orders with filtering |
| `wmc/get-woo-product-categories` | List all product categories with hierarchy |
| `wmc/get-woo-product-detail` | Get full details of a single product including images, categories, tags, attributes, meta |
| `wmc/get-woo-product-meta` | Get custom meta fields of a product (ACF, custom fields, etc.) |
| `wmc/get-woo-product-tags` | List all product tags |
| `wmc/get-woo-products` | List WooCommerce products (requires WooCommerce) |
| `wmc/get-woo-reviews` | List product reviews with filtering |
| `wmc/get-woo-sales-report` | Get sales data — total revenue, orders count, average order value by date range |
| `wmc/get-woo-settings` | Read WooCommerce settings: currency, tax, checkout, account, email options |
| `wmc/get-woo-shipping-zones` | List all shipping zones and their methods |
| `wmc/get-woo-tax-rates` | List all tax rates |
| `wmc/get-woo-top-products` | Get best-selling products by sales count or revenue |
| `wmc/get-woo-variations` | List all variations of a variable product |
| `wmc/import-woo-categories` | Import product categories from any public WooCommerce store |
| `wmc/import-woo-products` | Import products from any public WooCommerce store including images, prices, categories, descriptions |
| `wmc/preview-woo-import` | Preview products available to import from a WooCommerce store (no API key needed) |
| `wmc/set-woo-product-image` | Set featured image and gallery images for a product using media IDs |
| `wmc/update-woo-coupon` | Update an existing coupon |
| `wmc/update-woo-customer` | Update customer billing/shipping address or details |
| `wmc/update-woo-order-status` | Change the status of a WooCommerce order |
| `wmc/update-woo-product` | Update an existing WooCommerce product |
| `wmc/update-woo-product-category` | Update a product category |
| `wmc/update-woo-product-meta` | Set or update a custom meta field on a product |
| `wmc/update-woo-review` | Approve, hold, edit or update rating of a review |
| `wmc/update-woo-setting` | Update a specific WooCommerce setting by option name |
| `wmc/update-woo-variation` | Update price, stock, SKU, or status of a specific variation |

### Server, files, database and backups (13)

| Tool | What it does |
|---|---|
| `wmc/clear-cache` | Clear WordPress object cache and common caching plugins |
| `wmc/create-backup` | Export WordPress database as SQL file to wp-content/uploads/wmc-backups/ |
| `wmc/create-variable-product` | Create a variable product with attributes and variations (e.g. Size, Color) |
| `wmc/execute-php` | Run custom PHP code on the server and return the output. Use with caution. |
| `wmc/get-error-logs` | Read PHP error log or WordPress debug.log |
| `wmc/get-server-info` | PHP version, memory limit, disk space, WordPress config, active extensions |
| `wmc/get-site-health` | Retrieve WordPress site health information |
| `wmc/list-backups` | List all backup files created by the MCP Connector |
| `wmc/list-files` | List files and directories in a given path |
| `wmc/read-file` | Read contents of a theme or plugin file |
| `wmc/run-wp-cli` | Execute a WP-CLI command on the server (requires WP-CLI installed) |
| `wmc/search-replace-db` | Find and replace text in WordPress database tables (handles serialized data). Useful for URL migration. |
| `wmc/write-file` | Write or overwrite a file (theme/plugin). Creates file if not exists. |

## Settings

**WP Admin -> MCP Connector** turns tools or whole groups on and off, generates the Application Password and gives the MCP config JSON.

**Off until you enable them:** execute PHP, read and write files, WP-CLI, database search-replace, install or delete plugins and themes, WPBakery remove element, Rank Math and Yoast bulk editing and their plugin-wide abilities, Rank Math auto-fix and AI visibility.

## Updating

From 3.10.0 on, a new GitHub release appears on the **Plugins** screen as **Update now**. From 3.11.0 auto-updates are **on by default**; turn them off on the MCP Connector settings page or the Plugins screen. A waiting update shows as a notice in wp-admin and a count on the **MCP Connector** menu. WordPress checks about twice a day; **Check for updates**, under the plugin or on the MCP Connector settings page, checks at once.

To move from 3.9.0 or older, install the zip by hand once:

1. Back up the site.
2. Download `wordpress-mcp-connector.zip` from the [latest release](https://github.com/amirjahfar1/wordpress-mcp-connector/releases/latest).
3. **Plugins -> Add New -> Upload Plugin**, then choose **Replace current with uploaded**.
4. If WordPress offers to install a second copy instead (the old folder has another name), deactivate and delete the old plugin first, then install the zip. Your settings are kept.
5. Restart your AI client so it reloads the tools.

After updating from 3.7.0 or older, check these:

- The risky tools listed above are now off.
- Unknown parameters are rejected and failed operations return errors.
- Usage tracking is off unless `wp-config.php` has `define( 'WMC_ALLOW_TRACKING', true );`.
- On Yoast sites the older SEO writers use the new Yoast tools, bulk editing is off, and `wmc/exclude-from-sitemap` returns an error (Yoast never read that value).

See [CHANGELOG.md](CHANGELOG.md) for the full list. The plugin does not update itself.

## Tested with

WordPress 7.2 and PHP 8.3 on a local test site, with Yoast SEO 29.0, Rank Math 1.0.284 (free) and WooCommerce 11.4 beta. **WPBakery editing was tested with a stand-in, not the real WPBakery plugin**, and nothing was tested on a live site. Try an update on a staging site first.

---

## Requirements

| Requirement | Minimum |
|---|---|
| WordPress | 6.9+ |
| PHP | 7.4+ |
| WooCommerce | 5.0+ (optional — only for WooCommerce abilities) |

---

## Troubleshooting

**"Abilities not showing up in Claude"**
- Restart Claude Code after updating `.mcp.json`
- Verify the plugin is active at `WP Admin → Plugins`

**"Authentication failed"**
- The Application Password shown at generation time cannot be retrieved again — generate a new one from Settings page
- Make sure `WP_API_USERNAME` matches exactly the WordPress username (case-sensitive)

**"WooCommerce abilities not working"**
- Ensure WooCommerce is installed and active
- Check `WP Admin → MCP Connector` that WooCommerce abilities are enabled

**Diagnose endpoint:**
```
https://yoursite.com/wp-json/wmc/v1/diagnose
```
Returns plugin version, ability count, WordPress version, and PHP version.

---

## Developer

Built by **Amir Ali** — WordPress & AI Integration Specialist

- GitHub: [github.com/amirjahfar1](https://github.com/amirjahfar1/)
- LinkedIn: [linkedin.com/in/scalewithaamir](https://www.linkedin.com/in/scalewithaamir/)
- Facebook: [facebook.com/DigitalAamirAli](https://www.facebook.com/DigitalAamirAli)

---

## License

GPL-2.0-or-later
