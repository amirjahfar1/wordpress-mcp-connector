# Project structure

| Path | Purpose |
|---|---|
| `wordpress-mcp-connector.php` | Main file: loads everything, registers the abilities |
| `uninstall.php` | Removes the activity log and undo history when the plugin is deleted |
| `includes/abilities.php` | Posts, pages, terms, media, comments, users, options, menus, widgets, themes, plugins, basic WooCommerce |
| `includes/advanced-abilities.php` | Developer, server, backup and security tools, permalinks and slugs |
| `includes/content-abilities.php` | `wmc/inspect-post` |
| `includes/activity-abilities.php` | Activity and undo. The shortest example of a module |
| `includes/theme-abilities.php`, `includes/theme/` | Active theme: options, page tracer, demo import, child theme |
| `includes/elementor-abilities.php`, `includes/elementor/` | Elementor tools, settings checker, safe save, page check and theme block libraries |
| `includes/wpbakery-abilities.php` | WPBakery tools |
| `includes/rankmath-abilities.php`, `includes/yoast-abilities.php` | Rank Math and Yoast tools |
| `includes/seo-abilities.php`, `includes/seo-settings-abilities.php` | General SEO tools, site-wide SEO settings |
| `includes/class-wmc-seo-output.php` | SEO tags on sites without an SEO plugin, posts left out of the sitemap, reading the sitemap |
| `includes/wp-*-abilities.php` | One module each: content, terms, menus, settings, media and users, files, database, WP-CLI jobs, performance, security, search, REST |
| `includes/class-wmc-site.php` | Shared helpers: hiding secrets, loading own pages, which files may be touched |
| `includes/woocommerce-extended.php`, `includes/import-abilities.php` | WooCommerce, product import |
| `includes/class-wmc-guard.php` | `WMC_Tool`: toggles, permissions and parameter checks for every ability; `register()` and `module()` for new ones |
| `includes/class-wmc-history.php`, `includes/class-wmc-log.php` | Undo history and call log, with their tables `wmc_changes` and `wmc_log` |
| `includes/settings.php` | The switches for tools and their defaults (option `wmc_abilities_config`) |
| `includes/admin/` | The page in wp-admin: `class-wmc-admin.php`, `admin.css`, `admin.js`. No build step |
| `includes/class-wmc-guide.php` | What AI clients get: short instructions, `wmc/find-tools`, `wmc/get-guide`, the shortened list of abilities |
| `includes/class-wmc-connections.php` | Creating, listing, testing and removing connections of AI apps |
| `includes/class-wmc-oauth.php` | Sign-in for AI apps (OAuth), with its table `wmc_oauth` |
| `includes/class-wmc-modules.php`, `includes/modules/` | Modules: redirects, smaller images, SVG uploads, header and footer code (option `wmc_modules`) |
| `includes/forms-abilities.php` | Contact Form 7 tools |
| `includes/updater.php`, `plugin-update-checker/` | Updates from GitHub releases |
| `mcp-adapter-lib/` | MCP Adapter and schema library, unmodified |
| `skills/` | Instructions for AI agents, one folder per task |
| `.github/workflows/release.yml` | Builds the release ZIP when a tag is pushed |
| `CLAUDE.md` | Rules for changing the code, and how to release |

## How a call works

1. The AI client runs `mcp-adapter-execute-ability` with an ability name and its parameters.
2. WordPress checks the parameters against the ability's schema; unknown ones are rejected.
3. `WMC_Tool` checks the toggle and the user's permission for that object.
4. The ability runs. The call is logged and its changes are recorded for undo.

Ability names are `wmc/{action}-{thing}`, for example `wmc/get-posts`.
