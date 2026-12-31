# WordPress MCP Connector

A WordPress plugin that gives Claude **288 tools** to fully control your WordPress site — posts, pages, media, WooCommerce, plugins, themes, Elementor, WPBakery, Rank Math, Yoast SEO, undo, security, backups, and more. A site only shows the tools for the plugins it runs.

Connects via the [WordPress Abilities API](https://developer.wordpress.org/abilities-api/) and the `@automattic/mcp-wordpress-remote` MCP adapter.

**Version:** 3.14.0 &nbsp;|&nbsp; **Requires:** WordPress 6.9+ &nbsp;|&nbsp; **PHP:** 7.4+ &nbsp;|&nbsp; **WooCommerce:** 5.0+ (optional)

---

New here? The full non-technical walkthrough — including troubleshooting — is in **[SETUP.md](SETUP.md)**. The steps below are the short version.

## What's new in 3.16.0

- **Much lighter for the AI.** It gets short instructions on connect and looks up tools and guides when a task needs them, instead of loading everything at once.
- **Built-in guides for every app.** The skills below now also reach Claude on the web, Cursor and others by themselves.
- **7 skills instead of 23**, with separate reference files that are read only when needed.

## What's new in 3.15.0

- **Connect by signing in.** Give Claude the address of your site, sign in and press Allow. Works on claude.ai, in the desktop app and on the phone, without Node.js and without copying a password.
- **One connection per app.** A new one no longer disconnects the others. The page lists them all, tests them, and removes a single one.
- **New admin page** with Dashboard, Connection, Tools, Modules and Activity. Tools can be searched, and three ready-made choices set the switches.
- **See and undo AI changes in wp-admin**, field by field.
- **Modules:** redirects with a list of missing pages, smaller images (WebP), safe SVG uploads, header and footer code.
- **Contact Form 7** tools.

## What's new in 3.14.0

- **All WordPress content:** posts of any type, terms of any taxonomy, menu items, site settings and plugin options. One sentence in a long page can change without sending the whole page.
- **Find a text anywhere** on the site, with the tool that edits it.
- **Performance report, security scan and hardening switches.**
- **Files, database tables, WP-CLI jobs and other plugins' REST routes** for experts. Everything that writes there is off until you enable it.
- **SEO without an SEO plugin:** saved titles, descriptions, noindex and social previews now appear on the page. If you saved such values earlier, check them before you update.
- New WooCommerce products are drafts, and sales reports count all orders.

## What's new in 3.13.0

- **Elementor.** The AI can build complete Elementor pages, change any element, replace text across the site and update site colors and fonts. Pages stay fully editable in Elementor. New pages start as drafts, and every change can be undone.

## What's new in 3.12.0

- **Undo.** Say "undo that" and the AI puts posts, pages, products, menus, categories, settings, custom fields and files back to how they were. Changes are kept for 30 days. Not covered: orders and refunds, deleted media files, plugin installs, WP-CLI and database search-replace.
- **Activity log.** Ask "what was changed today?" or "what failed?". Every call is recorded with tool, client, user and error.
- Pages built with Elementor, Bricks or WPBakery are protected from edits that would do nothing or break the layout.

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
4. The plugin opens its **Connection** page

---

### Step 2 — Connect your app

Choose your app under **MCP Connector → Connection**:

| App | How it connects |
|---|---|
| Claude Desktop for a local site, other apps | A config that uses [Node.js](SETUP.md) |
| Claude (website, desktop, phone) | Press **Allow sign-in**, copy the address, add it in Claude under **Customize → Connectors → Add custom connector**, sign in and press **Allow**. The site must be reachable from the internet over HTTPS |
| Claude Code | One command to paste into a terminal |
| Cursor, VS Code | A few lines for the config file |

For everything but Claude's sign-in, give the connection a name and press **Create connection**. The page shows what to paste, once, and tests the connection right away.

---

### Done!

Every app has its own connection, listed on the same page. **Disconnect** removes one and leaves the others alone.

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
| "Build a landing page for ..." (Elementor) | Builds the whole page as a draft that you can edit in Elementor |
| "Our phone number changed, fix it everywhere" | Finds every place, shows the list, changes each after your yes |
| "What did you change today?" / "Undo that" | Lists the changes; puts them back after your yes |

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

Skills are step-by-step instructions for one kind of work. Every connected app can read them with `wmc/get-guide`, so there is nothing to set up. In Claude Code you can also copy the folders from [`skills/`](skills/) to `.claude/skills/`, with their `references` folders.

Each skill is a short main file. Details are in `references/` and are read only when the task needs them.

| Skill | What it covers |
|---|---|
| [`wordpress-content-editing`](skills/wordpress-content-editing/SKILL.md) | Posts, pages, images, categories, comments: which tool for which page |
| [`theme-customizing`](skills/theme-customizing/SKILL.md) | Theme options, header, footer, child theme, demo import, for any theme |
| [`elementor-page-building`](skills/elementor-page-building/SKILL.md) | New Elementor pages, changes, templates |
| [`wpbakery-page-editing`](skills/wpbakery-page-editing/SKILL.md) | Edit WPBakery pages safely |
| [`wordpress-seo`](skills/wordpress-seo/SKILL.md) | Rank Math, Yoast or no SEO plugin: titles, noindex, schema, redirects, slugs, alt text, audits, weekly report |
| [`woocommerce-store-management`](skills/woocommerce-store-management/SKILL.md) | Products, orders, coupons, reports, import |
| [`site-maintenance`](skills/site-maintenance/SKILL.md) | Users, plugins, menus, settings, speed, errors, security check, developer tools |
| [`undo-and-activity`](skills/undo-and-activity/SKILL.md) | See what was changed and undo it |

---

## All tools

Every tool is listed below. WooCommerce, Elementor, WPBakery, Rank Math and Yoast tools appear only when that plugin is active. Run them through `mcp-adapter-execute-ability`; `mcp-adapter-get-ability-info` shows each tool's parameters.

### Start here (3)

| Tool | What it does |
|---|---|
| `wmc/find-tools` | Describe a task, get the fitting tools with parameters and advice |
| `wmc/get-guide` | Read a skill or one of its reference files |
| `wmc/inspect-post` | Use first before any edit. Takes `post_id` or `url`; returns the editor, where the content is stored, which tool to use, the content and the SEO plugin |

### Activity and undo (4)

| Tool | What it does |
|---|---|
| `wmc/get-activity` | Recent calls: tool, client, user, duration, error |
| `wmc/list-changes` | What was created, updated or deleted |
| `wmc/get-change` | One change, before and after |
| `wmc/undo-change` | Undo one change, one call or a whole session |

### Rank Math (8)

| Tool | What it does |
|---|---|
| `wmc/rankmath-bulk-set-seo` | Set SEO fields on up to 100 posts or terms. dry_run is true by default and only shows current and new values; review them, then send dry_run=false. |
| `wmc/rankmath-delete-redirect` | Move a redirection to the trash (it stops working but can be restored). Pass permanent=true to delete it for good. |
| `wmc/rankmath-delete-schema` | Permanently delete one schema from a post. Rank Math also switches off the post's default rich snippet. |
| `wmc/rankmath-get-term-seo` | Read the stored Rank Math SEO fields of a category, tag, product category or other term. Empty values mean the Rank Math default template applies. |
| `wmc/rankmath-set-redirect` | Create a redirection, or update one by id (read ids with rank-math/get-redirections). On update only the fields you send change. |
| `wmc/rankmath-set-schema` | Add a Rank Math schema to a post, or replace one by `schema_id` (read it with `rank-math/get-post-schema`) |
| `wmc/rankmath-set-seo` | Set Rank Math SEO fields on a post, page or product. Only the fields you send change; an empty string resets a field |
| `wmc/rankmath-set-term-seo` | The same for a category, tag or product category. The name and description of the term stay as they are |

### Yoast SEO (4)

| Tool | What it does |
|---|---|
| `wmc/yoast-get-post-seo` | Read the stored Yoast SEO fields of a post, page, product or custom post type. Empty values mean the Yoast template applies. |
| `wmc/yoast-get-term-seo` | Read the stored Yoast SEO fields of a category, tag, product category or other term. |
| `wmc/yoast-set-post-seo` | Set Yoast SEO fields on a post, page or product. Only the fields you send change; an empty string resets a field |
| `wmc/yoast-set-term-seo` | The same for a category, tag or product category. The name and description of the term stay as they are |

### Site-wide SEO settings (3)

| Tool | What it does |
|---|---|
| `wmc/seo-get-settings` | Read the site-wide settings of the active SEO plugin (Rank Math or Yoast) and the WooCommerce permalink bases. Lists the keys this site does not support, with the reason. |
| `wmc/seo-set-verification-code` | Save a Google, Bing, Yandex, Baidu or Pinterest verification code and check that it appears on the home page |
| `wmc/seo-update-settings` | Change site-wide SEO settings and WooCommerce URL bases. `dry_run` first; keys that change public URLs need `confirm_url_change` |

### Active theme (6)

Works with whatever theme is active; nothing is written for single themes.

| Tool | What it does |
|---|---|
| `wmc/theme-inspect` | What the theme, or one page of the site, is made of: header, footer, options that apply, widgets, demos, problems |
| `wmc/theme-get-options` | Theme options with type, choices and conditions (Codestar, Redux, Customizer) |
| `wmc/theme-set-options` | Change them, checked first; reports whether the change shows |
| `wmc/theme-save-note` | Remember a fact about the theme for later sessions |
| `wmc/theme-create-child` | Child theme, tried before switching |
| `wmc/theme-demo` | Import a demo of the theme (One Click Demo Import), put settings back, repair |

### Elementor (30, when Elementor is active)

| Tool | What it does |
|---|---|
| `wmc/elementor-status` | Version, which editor the site uses, breakpoints |
| `wmc/elementor-inspect` | Element tree of a page |
| `wmc/elementor-get-element` | All settings of one element |
| `wmc/elementor-list-widgets` | Widgets on this site |
| `wmc/elementor-get-widget-schema` | Settings of a widget, a container, a page or the site design |
| `wmc/elementor-list-choices` | Search icon, font and animation names |
| `wmc/elementor-check-page` | Design mistakes of a page: contrast, phone sizes, alt texts, sample texts |
| `wmc/elementor-find-text` | Find words or links on all Elementor pages |
| `wmc/elementor-get-kit` | Site colors and fonts |
| `wmc/elementor-list-templates` | Saved templates |
| `wmc/elementor-list-blocks` | Ready-made blocks in the library of the theme or an addon |
| `wmc/elementor-import-blocks` | Insert those blocks into a page, with their pictures |
| `wmc/elementor-export-page` | Page as Elementor JSON |
| `wmc/elementor-build-page` | Create a whole page in one call |
| `wmc/elementor-duplicate-page` | Copy a page as a draft |
| `wmc/elementor-import-page` | Create a draft from Elementor JSON |
| `wmc/elementor-save-template` | Save a page or section as a template |
| `wmc/elementor-add-elements` | Add containers or widgets |
| `wmc/elementor-update-elements` | Change one or more elements |
| `wmc/elementor-edit-page` | Add, change, move and copy in one save |
| `wmc/elementor-move-element` | Move an element |
| `wmc/elementor-duplicate-element` | Copy an element |
| `wmc/elementor-remove-element` | Remove an element |
| `wmc/elementor-update-page-settings` | Title, status, layout, background |
| `wmc/elementor-replace-text` | Replace words or links |
| `wmc/elementor-apply-template` | Insert a template, or a section of another page |
| `wmc/elementor-regenerate-css` | Rebuild generated styles |
| `wmc/elementor-update-colors` | Site colors |
| `wmc/elementor-update-fonts` | Site fonts |
| `wmc/elementor-update-site-settings` | Default buttons, headings, links, layout |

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
| `wmc/get-pages` | List published pages |
| `wmc/get-post-meta` | Read custom fields / ACF fields for any post or page. Keys and passwords are hidden |
| `wmc/get-posts` | List blog posts by status, page by page. To search use `wmc/query-posts` |
| `wmc/update-page` | Update an existing WordPress page, including rescheduling via "date" |
| `wmc/update-post` | Update an existing blog post, including rescheduling via the optional "date" field |
| `wmc/update-post-meta` | Set or update a custom field on any post or page |

### Content of any type (10)

| Tool | What it does |
|---|---|
| `wmc/duplicate-post` | Copy a post as a draft |
| `wmc/get-page-html` | What a visitor really gets, as HTML or text |
| `wmc/list-post-types` | Post types of the site |
| `wmc/list-taxonomies` | Taxonomies of the site |
| `wmc/patch-post-content` | Change a piece of text without sending the whole content |
| `wmc/query-posts` | Find posts of any type by text, date, author, term or custom field |
| `wmc/restore-post` | Bring posts back from the trash |
| `wmc/save-post` | Create or change a post of any type, with terms, custom fields and featured image |
| `wmc/search-content` | Find a text in posts, page builder data, custom fields, terms, menus and widgets |
| `wmc/trash-post` | Move posts to the trash |

### Terms of any taxonomy (4)

| Tool | What it does |
|---|---|
| `wmc/delete-term` | Delete a term |
| `wmc/get-terms` | List or search terms |
| `wmc/save-term` | Create or change a term |
| `wmc/set-post-terms` | Add, replace or remove the terms of posts |

### Menu items (5)

| Tool | What it does |
|---|---|
| `wmc/delete-menu-item` | Remove an item |
| `wmc/get-menu` | A menu as a tree, or all menus with their locations |
| `wmc/reorder-menu` | Change the order and nesting |
| `wmc/save-menu-item` | Add or change an item |
| `wmc/update-menu` | Rename a menu or give it a theme location |

### Site settings and options (4)

| Tool | What it does |
|---|---|
| `wmc/get-option` | Read an option of a plugin or theme, or search option names |
| `wmc/get-settings` | Everything on the Settings screens |
| `wmc/patch-option` | Change single keys inside an option |
| `wmc/update-settings` | Change settings, home page, logo and icon |

### Images and user details (3)

| Tool | What it does |
|---|---|
| `wmc/get-user` | Details of one user |
| `wmc/resize-media` | Make a resized, cropped or converted copy |
| `wmc/set-featured-image` | Set or remove a featured image |

### Performance and security (5)

| Tool | What it does |
|---|---|
| `wmc/get-hardening` | Which protection switches are on |
| `wmc/performance-report` | Load time, size, caching and heavy options, measured from the server |
| `wmc/search-access-log` | Search the access log of the server |
| `wmc/security-scan` | Changed core files, suspicious files, risky settings, outdated software, users |
| `wmc/set-hardening` | Six protection switches, such as blocking XML-RPC |

### Modules (4)

These appear when the module is switched on under **MCP Connector → Modules**.

| Tool | What it does |
|---|---|
| `wmc/get-image-savings` | How many images have a smaller WebP copy, and what that saves |
| `wmc/get-site-code` | The code printed on every page |
| `wmc/optimize-images` | Make WebP copies of older images. Originals stay |
| `wmc/update-site-code` | Change the header and footer code. Off by default |

### Contact Form 7 (4, when it is active)

| Tool | What it does |
|---|---|
| `wmc/get-form` | One form: fields, e-mails, texts, shortcode, problems |
| `wmc/get-form-messages` | Messages visitors sent. Needs the plugin Flamingo. Off by default |
| `wmc/list-forms` | All forms with shortcode and recipient |
| `wmc/save-form` | Create or change a form |

### Expert tools (17)

All are off until you enable them, except `rest-discover` and `rest-get`.

| Tool | What it does |
|---|---|
| `wmc/delete-file` | Delete a file |
| `wmc/delete-rows` | Delete table rows |
| `wmc/describe-table` | Columns of a table |
| `wmc/edit-file` | Change part of a file; a PHP error is refused |
| `wmc/get-wp-cli-job` | Result of a background job |
| `wmc/insert-row` | Add a table row |
| `wmc/list-quarantine` | Files in quarantine |
| `wmc/list-tables` | Database tables |
| `wmc/quarantine-file` | Put a suspicious file out of use |
| `wmc/query-db` | Read-only database query |
| `wmc/rest-discover` | REST routes of the site |
| `wmc/rest-get` | Read from a REST route |
| `wmc/rest-write` | Write to a REST route |
| `wmc/restore-quarantined-file` | Put a file back |
| `wmc/search-files` | Search inside files |
| `wmc/start-wp-cli-job` | Run a long WP-CLI command in the background |
| `wmc/update-rows` | Change table rows |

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
| `wmc/compress-images` | Rebuild thumbnail sizes. Does not make files smaller |
| `wmc/create-media` | Upload an image, PDF or other allowed file from a URL or as base64, optionally as featured image |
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
| `wmc/moderate-comment` | Approve or unapprove a comment, or move it to spam or trash |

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
| `wmc/get-options` | Read options by name. Passwords and API keys are hidden |
| `wmc/get-sidebars` | List widget areas (without the widgets in them) |
| `wmc/manage-transients` | Get, set, or delete WordPress transients |
| `wmc/update-option` | Change basic settings such as site title, tagline and posts per page. Other options are refused |
| `wmc/update-widget-option` | Modify widget options/settings |

### SEO, general tools (30)

The reports work on every site. For writing on Rank Math and Yoast sites the tools above are used instead. Without an SEO plugin this plugin prints the saved title, description, robots, canonical and social tags itself; the focus keyword is only stored. With SEOPress, The SEO Framework, Slim SEO or Squirrly the writing tools refuse. All in One SEO is not tested.

| Tool | What it does |
|---|---|
| `wmc/add-schema-markup` | Add JSON-LD schema markup to a post/page (Article, Product, FAQ, HowTo, LocalBusiness, BreadcrumbList, etc.) |
| `wmc/bulk-set-focus-keywords` | Set focus keywords for multiple posts at once |
| `wmc/bulk-set-robots` | Set noindex/nofollow for multiple posts at once |
| `wmc/bulk-update-seo` | Update SEO title and description for multiple posts/pages at once (Yoast, Rank Math, AIOSEO) |
| `wmc/detect-seo-setup` | Which SEO plugin is active and which tools write its fields |
| `wmc/exclude-from-sitemap` | Leave a post out of the sitemap, or put it back. Refused with Yoast, which has no such setting |
| `wmc/get-404-logs` | Addresses visitors asked for that do not exist, with the number of requests |
| `wmc/get-broken-links` | Internal links that lead nowhere, in posts, Elementor pages and menus |
| `wmc/get-page-seo-meta` | Older version of `wmc/get-post-seo` |
| `wmc/get-post-seo` | Get full SEO data for a post/page: title, description, focus keyword, robots, canonical URL, Open Graph, Twitter Card |
| `wmc/get-post-seo-meta` | Older version of `wmc/get-post-seo` |
| `wmc/get-schema-markup` | Read the JSON-LD added by `wmc/add-schema-markup` |
| `wmc/get-seo-audit` | Run an SEO health check on a post: title length, description length, keyword density, headings, image alt tags, internal links |
| `wmc/get-sitemap-urls` | List the URLs in the real sitemap |
| `wmc/get-term-seo` | Get SEO title and description for a category, tag, or product category/tag |
| `wmc/manage-htaccess` | Read, replace or append to the .htaccess file |
| `wmc/manage-redirects` | List, add or delete 301/302 redirects of this plugin |
| `wmc/manage-robots-txt` | Read or replace the robots.txt file |
| `wmc/ping-search-engines` | Sends nothing: Google and Bing closed this service. Says what to do instead |
| `wmc/posts-missing-seo` | List posts/pages that are missing SEO title, description, or focus keyword |
| `wmc/seo-overview-report` | Missing title, description or keyword, lengths and duplicate titles for a post type |
| `wmc/set-canonical-url` | Set or clear the canonical URL for a post/page to prevent duplicate content issues |
| `wmc/set-focus-keyword` | Set the focus/target keyword for a post/page in Rank Math, Yoast, or AIOSEO |
| `wmc/set-open-graph` | Set Facebook/WhatsApp Open Graph title, description, and image for a post/page |
| `wmc/set-post-robots` | Set robots directives for a single post/page (noindex, nofollow, noarchive, etc.) |
| `wmc/set-post-seo` | Set SEO title, description, focus keyword, canonical, robots for a post/page (auto-detects SEO plugin) |
| `wmc/set-term-seo` | Set SEO title, description, and focus keyword for a category, tag, or product category/tag (Yoast, Rank Math, AIOSEO) |
| `wmc/set-twitter-card` | Set Twitter/X Card title, description, and image for a post/page |
| `wmc/update-page-seo-meta` | Older version of `wmc/set-post-seo` |
| `wmc/update-post-seo-meta` | Older version of `wmc/set-post-seo` |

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

### WooCommerce and product import (56)

| Tool | What it does |
|---|---|
| `wmc/add-woo-order-note` | Add a note to an order (customer-visible or private) |
| `wmc/add-woo-shipping-method` | Add flat_rate, free_shipping, or local_pickup to a shipping zone |
| `wmc/assign-woo-product-categories` | Set or append categories for a product. Pass append:true to add to existing categories instead of replacing them. |
| `wmc/create-variable-product` | Create a variable product with attributes and variations (e.g. Size, Color) |
| `wmc/create-woo-coupon` | Create a discount coupon (percentage, fixed cart, free shipping) |
| `wmc/create-woo-order` | Manually create a new WooCommerce order |
| `wmc/create-woo-product` | Create a product. Published at once unless you ask for a draft |
| `wmc/create-woo-product-category` | Create a new product category |
| `wmc/create-woo-product-tag` | Create a new product tag |
| `wmc/create-woo-refund` | Record a full or partial refund. Does not send the money back |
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
| `wmc/get-woo-sales-report` | Revenue, order count and average order by date. Partial refunds are not subtracted |
| `wmc/get-woo-settings` | Read one group of store settings: general, products, tax, shipping, checkout, account or email |
| `wmc/get-woo-shipping-zones` | List all shipping zones and their methods |
| `wmc/get-woo-tax-rates` | List all tax rates |
| `wmc/get-woo-top-products` | Best-selling products by quantity, with revenue |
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

### Server, files, database and backups (12)

| Tool | What it does |
|---|---|
| `wmc/clear-cache` | Clear WordPress object cache and common caching plugins |
| `wmc/create-backup` | Back up the database or the theme to wp-content/uploads/wmc-backups/ |
| `wmc/execute-php` | Run custom PHP code on the server and return the output. Use with caution. |
| `wmc/get-error-logs` | Read PHP error log or WordPress debug.log |
| `wmc/get-server-info` | PHP version, memory limit, disk space, WordPress config, active extensions |
| `wmc/get-site-health` | WordPress, PHP and database versions and limits |
| `wmc/list-backups` | List all backup files created by the MCP Connector |
| `wmc/list-files` | List files and directories in a given path |
| `wmc/read-file` | Read a theme or plugin file, whole or in parts |
| `wmc/run-wp-cli` | Execute a WP-CLI command on the server (requires WP-CLI installed) |
| `wmc/search-replace-db` | Find and replace text in the database. Previews by default |
| `wmc/write-file` | Write or overwrite a file (theme/plugin). Creates file if not exists. |

## Settings

**WP Admin -> MCP Connector** has five tabs:

- **Dashboard:** connected apps, calls of the last week, latest changes, updates.
- **Connection:** connect, test and disconnect apps.
- **Tools:** what AI apps may do. Start from *Only read*, *Everyday work* or *Full control*, then switch whole groups or single tools. The boxes on top count what is enabled. Powerful tools ask before they go on.
- **Modules:** redirects and missing pages, smaller images, SVG uploads, header and footer code.
- **Activity:** every call, what it changed, and **Undo**.

**Off until you enable them:** execute PHP, all file tools, WP-CLI, database tables and search-replace, writing to REST routes, install or delete plugins and themes, WPBakery remove element, Rank Math and Yoast bulk editing and their plugin-wide abilities, Rank Math auto-fix and AI visibility, Elementor's own Atomic Editor tools, changing the header and footer code, and reading form messages. The modules are off too, except redirects.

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

After updating from 3.13.0 or older **without an SEO plugin**: open a few pages and check title and robots. SEO values saved earlier are now printed.

See [CHANGELOG.md](CHANGELOG.md) for the full list.

## Tested with

WordPress 7.2 with PHP 8.3 and MySQL 8.4 on a local test site, with Elementor 4.4.6 (free), Yoast SEO 29.0, Rank Math 1.0.284 (free) and WooCommerce 11.4 beta. **WPBakery editing was tested with a stand-in, not the real plugin.** Contact Form 7 6.2.6 was tested on PHP 8.4. The sign-in was tested with Claude Code, not yet with claude.ai, which needs a public site. Not tested with Elementor Pro, All in One SEO, on multisite or on a live site. Try an update on a staging site first.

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
- Restart the app after changing its config
- Press **Test the connection** under `MCP Connector → Connection`; it names the problem and the fix
- Verify the plugin is active at `WP Admin → Plugins`

**"Authentication failed"**
- A connection's password is shown only once. Create a new connection and remove the old one
- Some security plugins switch off Application Passwords; the Connection page says so

**"WooCommerce abilities not working"**
- Ensure WooCommerce is installed and active
- Check `WP Admin → MCP Connector` that WooCommerce abilities are enabled

**Diagnose endpoint:**
```
https://yoursite.com/wp-json/wmc/v1/diagnose
```
With your user name and Application Password it returns the versions and the ability count. In a browser it answers "401"; that is normal.

---

## Developer

Built by **Amir Ali** — WordPress & AI Integration Specialist

- GitHub: [github.com/amirjahfar1](https://github.com/amirjahfar1/)
- LinkedIn: [linkedin.com/in/scalewithaamir](https://www.linkedin.com/in/scalewithaamir/)
- Facebook: [facebook.com/DigitalAamirAli](https://www.facebook.com/DigitalAamirAli)

---

## License

GPL-2.0-or-later
