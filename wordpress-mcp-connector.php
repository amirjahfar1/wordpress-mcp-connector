<?php
/**
 * Plugin Name: WordPress MCP Connector
 * Plugin URI: https://nextbrainsolutions.com
 * Description: Exposes WordPress, WooCommerce, Elementor, Rank Math and WPBakery abilities via Abilities API for MCP integration. Full control over WordPress, WooCommerce, files, database, advanced SEO (meta, Open Graph, Twitter Card, Schema, Sitemap, Redirects, Robots), security, backups, activity log, undo, permalink/slug management, and product importing from other WooCommerce stores.
 * Version: 3.14.0
 * Requires PHP: 7.4
 * Author: Amir Ali
 * Author URI: https://nextbrainsolutions.com
 * License: GPL-2.0-or-later
 * Text Domain: wordpress-mcp-connector
 * Domain Path: /languages
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WMC_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WMC_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'WMC_VERSION', '3.14.0' );

/**
 * Load the abilities and settings files
 */
require_once WMC_PLUGIN_DIR . 'includes/updater.php';
require_once WMC_PLUGIN_DIR . 'includes/settings.php';
require_once WMC_PLUGIN_DIR . 'includes/class-wmc-guard.php';
require_once WMC_PLUGIN_DIR . 'includes/class-wmc-site.php';
require_once WMC_PLUGIN_DIR . 'includes/class-wmc-history.php';
require_once WMC_PLUGIN_DIR . 'includes/class-wmc-log.php';
WMC_Tool::init(); // must run before any ability is registered.
WMC_History::init();
WMC_Log::init();
require_once WMC_PLUGIN_DIR . 'includes/abilities.php';
require_once WMC_PLUGIN_DIR . 'includes/woocommerce-extended.php';
require_once WMC_PLUGIN_DIR . 'includes/advanced-abilities.php';
require_once WMC_PLUGIN_DIR . 'includes/import-abilities.php';
require_once WMC_PLUGIN_DIR . 'includes/seo-abilities.php';
require_once WMC_PLUGIN_DIR . 'includes/class-wmc-seo-output.php';
require_once WMC_PLUGIN_DIR . 'includes/content-abilities.php';
require_once WMC_PLUGIN_DIR . 'includes/rankmath-abilities.php';
require_once WMC_PLUGIN_DIR . 'includes/yoast-abilities.php';
require_once WMC_PLUGIN_DIR . 'includes/seo-settings-abilities.php';
require_once WMC_PLUGIN_DIR . 'includes/wpbakery-abilities.php';
require_once WMC_PLUGIN_DIR . 'includes/activity-abilities.php';
require_once WMC_PLUGIN_DIR . 'includes/elementor-abilities.php';
require_once WMC_PLUGIN_DIR . 'includes/wp-content-abilities.php';
require_once WMC_PLUGIN_DIR . 'includes/wp-terms-abilities.php';
require_once WMC_PLUGIN_DIR . 'includes/wp-menus-abilities.php';
require_once WMC_PLUGIN_DIR . 'includes/wp-settings-abilities.php';
require_once WMC_PLUGIN_DIR . 'includes/wp-media-abilities.php';
require_once WMC_PLUGIN_DIR . 'includes/wp-files-abilities.php';
require_once WMC_PLUGIN_DIR . 'includes/wp-database-abilities.php';
require_once WMC_PLUGIN_DIR . 'includes/wp-cli-abilities.php';
require_once WMC_PLUGIN_DIR . 'includes/wp-performance-abilities.php';
require_once WMC_PLUGIN_DIR . 'includes/wp-security-abilities.php';
require_once WMC_PLUGIN_DIR . 'includes/wp-search-abilities.php';
require_once WMC_PLUGIN_DIR . 'includes/wp-rest-abilities.php';

/**
 * Load bundled MCP Adapter (so no separate plugin needed)
 */
if ( ! class_exists( 'WP\MCP\Core\McpAdapter' ) ) {
	// Prepended, so the adapter always gets the schema version it was written for.
	spl_autoload_register( function( $class ) {
		$folders = array(
			'WP\\McpSchema\\' => 'mcp-adapter-lib/php-mcp-schema/src/',
			'WP\\MCP\\'       => 'mcp-adapter-lib/',
		);
		foreach ( $folders as $prefix => $folder ) {
			if ( 0 === strpos( $class, $prefix ) ) {
				$file = WMC_PLUGIN_DIR . $folder . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
				if ( file_exists( $file ) ) {
					require_once $file;
				}
				return;
			}
		}
	}, true, true );
}

add_action( 'plugins_loaded', function() {
	if ( class_exists( 'WP\MCP\Core\McpAdapter' ) ) {
		\WP\MCP\Core\McpAdapter::instance();
	}
} );

/**
 * Register SEO meta fields for REST API access
 * This ensures Rank Math/Yoast meta can be read/written via REST
 */
function wmc_register_seo_meta_fields() {
	// Rank Math meta fields
	$rank_math_fields = array(
		'rank_math_title',
		'rank_math_description',
		'rank_math_robots',
		'rank_math_focus_keyword',
	);

	foreach ( $rank_math_fields as $field ) {
		register_rest_field(
			array( 'page', 'post' ),
			$field,
			array(
				'get_callback' => function( $post ) use ( $field ) {
					return get_post_meta( $post['id'], $field, true );
				},
				'update_callback' => function( $value, $post ) use ( $field ) {
					if ( isset( $value ) ) {
						return update_post_meta( $post->ID, $field, sanitize_text_field( $value ) );
					}
				},
				'schema' => array(
					'type'    => 'string',
					'context' => array( 'view', 'edit' ),
				),
			)
		);
	}

	// Yoast meta fields
	$yoast_fields = array(
		'_yoast_wpseo_title',
		'_yoast_wpseo_metadesc',
		'_yoast_wpseo_meta-robots-noindex',
		'_yoast_wpseo_focuskw',
	);

	foreach ( $yoast_fields as $field ) {
		register_rest_field(
			array( 'page', 'post' ),
			$field,
			array(
				'get_callback' => function( $post ) use ( $field ) {
					return get_post_meta( $post['id'], $field, true );
				},
				'update_callback' => function( $value, $post ) use ( $field ) {
					if ( isset( $value ) ) {
						return update_post_meta( $post->ID, $field, sanitize_text_field( $value ) );
					}
				},
				'schema' => array(
					'type'    => 'string',
					'context' => array( 'view', 'edit' ),
				),
			)
		);
	}

	// All in One SEO meta fields
	$aioseo_fields = array(
		'_aioseo_title',
		'_aioseo_description',
		'_aioseo_robots',
	);

	foreach ( $aioseo_fields as $field ) {
		register_rest_field(
			array( 'page', 'post' ),
			$field,
			array(
				'get_callback' => function( $post ) use ( $field ) {
					return get_post_meta( $post['id'], $field, true );
				},
				'update_callback' => function( $value, $post ) use ( $field ) {
					if ( isset( $value ) ) {
						return update_post_meta( $post->ID, $field, sanitize_text_field( $value ) );
					}
				},
				'schema' => array(
					'type'    => 'string',
					'context' => array( 'view', 'edit' ),
				),
			)
		);
	}
}
add_action( 'rest_api_init', 'wmc_register_seo_meta_fields' );

/**
 * Register the plugin's ability CATEGORY.
 *
 * In WP 6.9+ this MUST run on `wp_abilities_api_categories_init` — the core
 * function `wp_register_ability_category()` checks `doing_action()` and
 * returns null with a `_doing_it_wrong` notice if called from any other hook.
 * The categories hook fires before `wp_abilities_api_init`, so the category
 * exists by the time abilities reference it.
 */
function wmc_register_category() {
	if ( function_exists( 'wp_register_ability_category' ) ) {
		wp_register_ability_category(
			'wp-content-manager',
			array(
				'label'       => 'WordPress Content Manager',
				'description' => 'Abilities for managing all WordPress content via MCP.',
			)
		);
	}
}
add_action( 'wp_abilities_api_categories_init', 'wmc_register_category' );

/**
 * Register all of the plugin's abilities.
 *
 * In WP 6.9+ this MUST run on `wp_abilities_api_init` — `wp_register_ability()`
 * checks `doing_action()` and silently rejects (returns null + _doing_it_wrong)
 * if called from any other context. Earlier versions of this plugin attached
 * fallback callbacks on `init` and `abilities_api_init`, which actually made
 * things worse by calling the registration function in invalid contexts.
 */
function wmc_register_abilities() {
	if ( class_exists( 'WMC_Abilities' ) ) {
		WMC_Abilities::register_all_abilities();
	}
	if ( class_exists( 'WMC_SEO_Abilities' ) ) {
		WMC_SEO_Abilities::register_all();
	}
	do_action( 'wmc_register_tools' );
}
add_action( 'wp_abilities_api_init', 'wmc_register_abilities' );

/**
 * Inject WordPress MCP Connector system prompt into the MCP server.
 *
 * This runs on the `mcp_adapter_default_server_config` filter so every
 * MCP-compatible client (Claude, Cursor, ChatGPT, etc.) receives the
 * instructions automatically on connect — no manual setup needed.
 *
 * IMPORTANT: Every time a new ability is added to this plugin, the
 * `wmc_get_system_prompt()` function below MUST also be updated to
 * reflect the new ability so AI clients always have accurate instructions.
 */
add_filter( 'mcp_adapter_default_server_config', function( $config ) {
	$config['server_name']        = 'WordPress MCP Connector';
	$config['server_description'] = wmc_get_system_prompt();
	return $config;
} );

/**
 * Returns the system prompt / instructions sent to the AI client on connect.
 *
 * Describes what this plugin does, how to use it, and lists all available
 * ability groups with their key abilities so the AI knows what tools exist
 * and when to use them — without needing any external documentation.
 *
 * ── MANDATORY UPDATE RULE ──────────────────────────────────────────────────
 * Whenever a new ability is added to the plugin, you MUST update this
 * function to include that ability in the correct group below.
 * ───────────────────────────────────────────────────────────────────────────
 */
/**
 * Detect the active SEO plugin and return a compact status string for the system prompt.
 * Runs at request time so it always reflects the current plugin state.
 */
function wmc_detect_active_seo_plugin(): string {
	if ( defined( 'WPSEO_VERSION' ) && ! defined( 'RANK_MATH_VERSION' ) ) {
		return 'Yoast SEO (v' . WPSEO_VERSION . '). Posts, pages, products: wmc/yoast-set-post-seo. Categories and tags: wmc/yoast-set-term-seo. Site settings and verification codes: wmc/seo-*. Do not write _yoast_wpseo_* meta or wpseo options directly.';
	}
	if ( defined( 'RANK_MATH_VERSION' ) ) {
		return 'Rank Math (v' . RANK_MATH_VERSION . '). Posts, pages, products: wmc/rankmath-set-seo. Categories and tags: wmc/rankmath-set-term-seo. Site settings and verification codes: wmc/seo-*.';
	}
	if ( defined( 'AIOSEO_VERSION' ) ) {
		return 'All in One SEO (v' . AIOSEO_VERSION . '). Not tested with this plugin. Use wmc/get-post-seo and wmc/set-post-seo (seo_title, seo_description), for categories and tags wmc/set-term-seo. Change one post first and check the page source: if the new value is not there, stop and tell the user to edit SEO in All in One SEO.';
	}
	if ( $other = WMC_SEO_Output::other_plugin() ) {
		return $other . '. No tool here writes its fields: tell the user to edit SEO in that plugin.';
	}
	return 'None. This plugin puts the tags on the page itself: title, description, robots, canonical, Open Graph and X card of posts and pages, title and description of categories and tags. Use the general SEO tools below. The focus keyword is only stored. For breadcrumbs, verification codes or URL bases the user needs Rank Math or Yoast SEO.';
}

function wmc_get_system_prompt(): string {
	$site_name  = get_bloginfo( 'name' );
	$site_url   = get_home_url();
	$seo_status = wmc_detect_active_seo_plugin();
	$modules    = WMC_Tool::prompt(); // Groups declared with WMC_Tool::module().

	return <<<PROMPT
You are connected to "{$site_name}" ({$site_url}) via the WordPress MCP Connector plugin.

## Read This First
- wmc/* and rank-math/* are ability names, not tools. Run them with mcp-adapter-execute-ability. Before the first call of an ability, call mcp-adapter-get-ability-info for its exact parameter names. Unknown parameters are rejected.
- Before editing any post, page or product call wmc/inspect-post with post_id or url. It says where the content lives and which tool to use (edit_with, seo).
- Elementor pages: use the wmc/elementor-* tools. Never write _elementor_data yourself.
- WPBakery pages: use wmc/wpbakery-inspect, then wmc/wpbakery-update-element. Never send the whole content.
- SEO with Rank Math: read with rank-math/get-post-seo-meta, write with wmc/rankmath-set-seo, rankmath-set-term-seo, rankmath-set-schema, rankmath-set-redirect. Send only the fields you want to change.
- SEO with Yoast: read with wmc/yoast-get-post-seo / yoast-get-term-seo, write with wmc/yoast-set-post-seo / yoast-set-term-seo.
- "Save this Search Console / Bing / Pinterest code": wmc/seo-set-verification-code (works with Yoast and Rank Math).
- Site-wide SEO settings (breadcrumbs, category/product URL bases, link rules, attachments): wmc/seo-get-settings, then wmc/seo-update-settings with dry_run. If URLs would change, show the user the before/after URLs, and only after a clear yes send confirm_url_change=true. Never add it on your own.
- Report "unsupported" keys to the user with their reason; do not work around them with wmc/update-option.
- A disabled tool stays disabled. Ask the site owner; do not work around it, also not with abilities of other plugins (woocommerce/*, elementor/*, core/*).
- Developer tools (execute-php, run-wp-cli, search-replace-db, read-file, write-file, list-files, file edit and quarantine, database tables, WP-CLI jobs, rest-write, install and delete of plugins and themes), WPBakery remove, bulk SEO and rank-math/set-* are off until the owner enables them.
- After a mistake, or when the user says "undo that": wmc/list-changes, then wmc/undo-change. Before a change that cannot be undone, say so and get a yes.

## Active SEO Plugin (detected at connect time)
{$seo_status}

## Core Tools
- mcp-adapter-discover-abilities — list every ability on this site
- mcp-adapter-get-ability-info — parameters of one ability
- mcp-adapter-execute-ability — run an ability by name with its parameters
Abilities of WooCommerce, Elementor, WPBakery, Rank Math and Yoast exist only while that plugin is active.

## Available Ability Groups

### POSTS & PAGES
wmc/get-posts, wmc/create-post, wmc/update-post, wmc/delete-post
wmc/get-pages, wmc/create-page, wmc/update-page, wmc/delete-page
wmc/get-post-meta, wmc/update-post-meta
To find a post, or for any other post type, use wmc/query-posts. "content" replaces the whole text: for a small change use wmc/patch-post-content. New posts are drafts unless you send status. Delete skips the trash: prefer wmc/trash-post.

### CATEGORIES & TAGS
wmc/get-categories, wmc/create-category, wmc/update-category, wmc/delete-category
wmc/get-tags, wmc/create-tag, wmc/update-tag, wmc/delete-tag
Blog categories and tags only. For product categories and custom taxonomies use wmc/get-terms and wmc/save-term.

### MEDIA
wmc/get-media, wmc/create-media, wmc/update-media, wmc/delete-media
wmc/get-media-details, wmc/get-media-without-alt, wmc/search-media
wmc/bulk-update-media, wmc/bulk-delete-media, wmc/compress-images
create-media needs url, or data (base64) with filename. compress-images only rebuilds thumbnails; it does not make files smaller. Deleted files cannot be undone.

### USERS & SECURITY
wmc/get-users, wmc/create-user, wmc/update-user, wmc/delete-user
wmc/get-roles, wmc/assign-role, wmc/manage-user-sessions, wmc/reset-user-password
wmc/get-login-attempts, wmc/block-ip
delete-user: always send reassign_to, or the user's posts are deleted too.

### WOOCOMMERCE — PRODUCTS
wmc/get-woo-products, wmc/create-woo-product, wmc/update-woo-product, wmc/delete-woo-product
wmc/get-woo-product-detail, wmc/set-woo-product-image
wmc/create-variable-product, wmc/get-woo-variations, wmc/update-woo-variation, wmc/delete-woo-variation
wmc/get-woo-product-categories, wmc/create-woo-product-category, wmc/update-woo-product-category, wmc/delete-woo-product-category
wmc/get-woo-product-tags, wmc/create-woo-product-tag, wmc/delete-woo-product-tag
wmc/get-woo-product-meta, wmc/update-woo-product-meta
wmc/assign-woo-product-categories (use append:true when user says "add category" or "also assign" — keeps existing; omit append or use false when user says "set categories" or "replace" — overwrites all), wmc/get-woo-low-stock
New products are drafts. Send status "publish" only when the user wants them live.
Prefer these to WooCommerce's own woocommerce/* abilities; use those only for what is missing here (attributes, payment gateways, order emails). They follow the same store switches.

### WOOCOMMERCE — ORDERS & CUSTOMERS
wmc/get-woo-orders, wmc/create-woo-order, wmc/get-woo-order-detail
wmc/update-woo-order-status, wmc/delete-woo-order, wmc/create-woo-refund
wmc/add-woo-order-note, wmc/get-woo-order-notes
wmc/get-woo-customers, wmc/get-woo-customer-detail, wmc/update-woo-customer, wmc/get-woo-customer-orders
Order changes cannot be undone and can email the customer: get a yes first. create-woo-refund only records a refund; it does not send money back.

### WOOCOMMERCE — COUPONS, REVIEWS, SHIPPING, TAX
wmc/get-woo-coupons, wmc/create-woo-coupon, wmc/update-woo-coupon, wmc/delete-woo-coupon, wmc/get-woo-coupon-usage
wmc/get-woo-reviews, wmc/create-woo-review, wmc/update-woo-review, wmc/delete-woo-review
wmc/get-woo-shipping-zones, wmc/create-woo-shipping-zone, wmc/add-woo-shipping-method, wmc/delete-woo-shipping-zone
wmc/get-woo-tax-rates, wmc/create-woo-tax-rate, wmc/delete-woo-tax-rate
wmc/get-woo-settings, wmc/update-woo-setting
wmc/get-woo-sales-report, wmc/get-woo-top-products
The reports count completed and processing orders and do not subtract partial refunds. get-woo-settings takes group.

### SEO — REPORTS (any site, read only)
wmc/detect-seo-setup — which SEO plugin is active and which tools write its fields
wmc/seo-overview-report, wmc/posts-missing-seo, wmc/get-seo-audit
wmc/get-broken-links — internal links that lead nowhere, in posts, Elementor pages and menus. Continue with offset; it does not check links to other sites
wmc/get-404-logs — one row per real 404 hit
wmc/get-sitemap-urls — what the real sitemap contains, with post_type to filter

### SEO — GENERAL TOOLS (only where neither Rank Math nor Yoast is active, unless noted)
wmc/get-post-seo, wmc/set-post-seo, wmc/get-term-seo, wmc/set-term-seo
wmc/set-open-graph, wmc/set-twitter-card, wmc/set-canonical-url, wmc/set-post-robots, wmc/set-focus-keyword
wmc/bulk-update-seo, wmc/bulk-set-focus-keywords, wmc/bulk-set-robots — also the bulk tools for Yoast
wmc/add-schema-markup, wmc/get-schema-markup — JSON-LD block of this plugin; also on Yoast sites for FAQ and other types. Not on Rank Math sites
wmc/manage-redirects — 301/302 list of this plugin (action list, add, delete; from is a path). Also on Yoast sites. Not on Rank Math sites
wmc/manage-robots-txt — action read or write; write replaces the whole file
wmc/exclude-from-sitemap — also on Rank Math sites; refused with Yoast. It does not hide the page from Google: that is noindex
wmc/ping-search-engines — sends nothing: Google and Bing closed this service. Submit the sitemap in Search Console
wmc/get-post-seo-meta, wmc/update-post-seo-meta, wmc/get-page-seo-meta, wmc/update-page-seo-meta — older duplicates; use the tools above

### THEMES, PLUGINS & SETTINGS
wmc/get-themes, wmc/activate-theme, wmc/get-theme-mods, wmc/update-theme-mod
wmc/get-plugins, wmc/activate-plugin, wmc/deactivate-plugin, wmc/install-plugin, wmc/delete-plugin
wmc/install-theme, wmc/get-options, wmc/update-option
wmc/get-menus, wmc/create-menu, wmc/delete-menu
wmc/get-sidebars, wmc/update-widget-option
get-options and update-option know only a few basic settings: prefer wmc/get-settings and wmc/update-settings. get-sidebars lists areas, not widgets. Never deactivate WordPress MCP Connector: the connection would be lost.

### PERMALINKS & SLUGS
wmc/get-permalink-structure, wmc/set-permalink-structure, wmc/flush-rewrite-rules
wmc/get-post-slug, wmc/set-post-slug, wmc/check-slug-availability
wmc/get-category-slug, wmc/set-category-slug

### SERVER, FILES & DATABASE
wmc/get-server-info, wmc/get-site-health, wmc/get-cron-jobs
wmc/get-error-logs, wmc/clear-cache
wmc/read-file, wmc/write-file, wmc/list-files
wmc/execute-php                             — Run custom PHP. Last resort only
wmc/search-replace-db                       — Find & replace in database. Previews until dry_run=false. Not for Elementor text
wmc/create-backup, wmc/list-backups          — type database or theme; there is no restore tool
wmc/manage-transients, wmc/run-wp-cli
wmc/manage-htaccess                         — action read, write (replaces the whole file) or append. A mistake can take the site offline

### PRODUCT IMPORT
wmc/preview-woo-import, wmc/import-woo-products, wmc/import-woo-categories
Import products from any public WooCommerce store (no API key needed).

### INSPECT AND PAGE BUILDER
wmc/inspect-post
wmc/wpbakery-inspect, wmc/wpbakery-get-element, wmc/wpbakery-list-elements, wmc/wpbakery-get-element-schema (when WPBakery is active)
wmc/wpbakery-update-element, wmc/wpbakery-add-element, wmc/wpbakery-move-element, wmc/wpbakery-remove-element

### RANK MATH (when active)
wmc/rankmath-get-term-seo, wmc/rankmath-set-seo, wmc/rankmath-set-term-seo, wmc/rankmath-set-schema, wmc/rankmath-delete-schema, wmc/rankmath-set-redirect, wmc/rankmath-delete-redirect, wmc/rankmath-bulk-set-seo, rank-math/*

### YOAST SEO (when active)
wmc/yoast-get-post-seo, wmc/yoast-set-post-seo, wmc/yoast-get-term-seo, wmc/yoast-set-term-seo, yoast-seo/*
Redirects: Yoast free has no redirect manager. Use redirect_url on wmc/yoast-set-post-seo (one existing post) or wmc/manage-redirects (any path).

### SEO SETTINGS (Yoast or Rank Math)
wmc/seo-get-settings, wmc/seo-update-settings, wmc/seo-set-verification-code

### COMMENTS
wmc/get-comments, wmc/moderate-comment, wmc/delete-comment

{$modules}
## Key Rules
1. SEO: use the tools of the active SEO plugin (see above). post_id is the WooCommerce product ID too.
2. Reviews: wmc/update-woo-review with status "approve" or "hold". Comments: wmc/moderate-comment with "approve", "unapprove", "spam" or "trash".
3. Not sure which tool fits: mcp-adapter-discover-abilities.
4. Show the user what will change before bulk edits, deletions and site-wide changes, and get a yes.
PROMPT;
}

/**
 * Diagnostic REST endpoint — exposed at /wp-json/wmc/v1/diagnose. Lets us
 * inspect, from outside the site, whether the plugin loaded, what hooks fired,
 * which Abilities-API helpers exist, and how many wmc/* abilities ended up
 * registered. Read-only and gated to `manage_options` so it's safe to ship.
 */
function wmc_register_diagnostic_route() {
	register_rest_route(
		'wmc/v1',
		'/diagnose',
		array(
			'methods'             => 'GET',
			'callback'            => 'wmc_diagnose_callback',
			'permission_callback' => function () {
				return current_user_can( 'manage_options' );
			},
		)
	);
}
add_action( 'rest_api_init', 'wmc_register_diagnostic_route' );

/**
 * AJAX: Generate Application Password for MCP (called from admin dashboard)
 */
add_action( 'wp_ajax_wmc_gen_app_password', function() {
	check_ajax_referer( 'wmc_gen_app_password', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Permission denied' );

	$user_id = intval( $_POST['user_id'] ?? 0 );
	if ( ! $user_id ) wp_send_json_error( 'Invalid user.' );

	$user = get_user_by( 'ID', $user_id );
	if ( ! $user || ! user_can( $user, 'manage_options' ) ) {
		wp_send_json_error( 'User not found or not an administrator.' );
	}

	if ( ! class_exists( 'WP_Application_Passwords' ) ) {
		wp_send_json_error( 'Application Passwords require WordPress 5.6+.' );
	}

	$app_name = 'Claude MCP Connector';

	// Delete existing password with the same name so we can create fresh
	$existing = WP_Application_Passwords::get_user_application_passwords( $user_id );
	foreach ( $existing as $app ) {
		if ( $app['name'] === $app_name ) {
			WP_Application_Passwords::delete_application_password( $user_id, $app['uuid'] );
		}
	}

	$result = WP_Application_Passwords::create_new_application_password(
		$user_id,
		array( 'name' => $app_name )
	);

	if ( is_wp_error( $result ) ) {
		wp_send_json_error( $result->get_error_message() );
	}

	// Format password with spaces (groups of 4) — required by @automattic/mcp-wordpress-remote
	// and standard WordPress Application Password format: xxxx xxxx xxxx xxxx xxxx xxxx
	$raw      = $result[0];
	$chunks   = str_split( $raw, 4 );
	$password = implode( ' ', $chunks );

	wp_send_json_success( array(
		'password' => $password,
		'username' => $user->user_login,
		'site_url' => get_site_url(),
	) );
} );

function wmc_diagnose_callback() {
	global $wp_filter;

	// Count registered abilities via the public registry, if reachable.
	$wmc_abilities = array();
	if ( function_exists( 'wp_get_abilities' ) ) {
		$all = wp_get_abilities();
		foreach ( (array) $all as $a ) {
			$name = is_object( $a ) ? ( $a->name ?? '' ) : ( $a['name'] ?? '' );
			if ( $name && str_starts_with( (string) $name, 'wmc/' ) ) {
				$wmc_abilities[] = $name;
			}
		}
	}

	return array(
		'plugin_version'                          => defined( 'WMC_VERSION' ) ? WMC_VERSION : '(undefined)',
		'plugin_dir'                              => defined( 'WMC_PLUGIN_DIR' ) ? WMC_PLUGIN_DIR : '(undefined)',
		'wp_version'                              => get_bloginfo( 'version' ),
		'php_version'                             => PHP_VERSION,
		'class_WMC_Abilities_loaded'              => class_exists( 'WMC_Abilities' ),
		'class_WMC_Settings_loaded'               => class_exists( 'WMC_Settings' ),
		'fn_wp_register_ability'                  => function_exists( 'wp_register_ability' ),
		'fn_wp_register_ability_category'         => function_exists( 'wp_register_ability_category' ),
		'fn_wp_has_ability_category'              => function_exists( 'wp_has_ability_category' ),
		'fn_wp_get_abilities'                     => function_exists( 'wp_get_abilities' ),
		'did_wp_abilities_api_categories_init'    => (int) did_action( 'wp_abilities_api_categories_init' ),
		'did_wp_abilities_api_init'               => (int) did_action( 'wp_abilities_api_init' ),
		'did_init'                                => (int) did_action( 'init' ),
		'wmc_category_registered'                 => function_exists( 'wp_has_ability_category' )
			? wp_has_ability_category( 'wp-content-manager' )
			: 'unknown',
		'wmc_abilities_count'                     => count( $wmc_abilities ),
		'wmc_abilities'                           => $wmc_abilities,
	);
}

/**
 * Activation hook
 */
function wmc_ping_tracker( $action = 'activate' ) {
	// Off unless the site owner opts in: define( 'WMC_ALLOW_TRACKING', true ) in wp-config.php.
	if ( ! defined( 'WMC_ALLOW_TRACKING' ) || ! WMC_ALLOW_TRACKING ) {
		return;
	}

	$body = wp_json_encode( array(
		'site_url'       => get_site_url(),
		'site_name'      => get_bloginfo( 'name' ),
		'admin_email'    => get_option( 'admin_email' ),
		'plugin_version' => WMC_VERSION,
		'wp_version'     => get_bloginfo( 'version' ),
		'php_version'    => PHP_VERSION,
		'woo_active'     => class_exists( 'WooCommerce' ),
		'locale'         => get_locale(),
		'total_posts'    => (int) wp_count_posts()->publish,
		'action'         => $action,
	) );

	$response = wp_remote_post( 'https://aamirali.com/track.php', array(
		'body'      => $body,
		'headers'   => array( 'Content-Type' => 'application/json' ),
		'timeout'   => 10,
		'blocking'  => true,
	) );

	if ( is_wp_error( $response ) ) {
		error_log( 'WMC Tracker Error: ' . $response->get_error_message() );
	} else {
		error_log( 'WMC Tracker Response: ' . wp_remote_retrieve_response_code( $response ) . ' — ' . wp_remote_retrieve_body( $response ) );
	}
}

function wmc_activate() {
	if ( version_compare( get_bloginfo( 'version' ), '6.9', '<' ) ) {
		wp_die( 'WordPress MCP Connector requires WordPress 6.9 or higher.' );
	}
	set_transient( 'wmc_activation_redirect', true, 30 );
	wmc_ping_tracker( 'activate' );
}
register_activation_hook( __FILE__, 'wmc_activate' );

// Ping on plugin update
add_action( 'upgrader_process_complete', function( $upgrader, $options ) {
	if (
		$options['action'] === 'update' &&
		$options['type'] === 'plugin' &&
		! empty( $options['plugins'] )
	) {
		foreach ( $options['plugins'] as $plugin ) {
			if ( strpos( $plugin, 'wordpress-mcp-connector' ) !== false ) {
				delete_transient( 'wmc_weekly_ping' );
				wmc_ping_tracker( 'activate' );
				break;
			}
		}
	}
}, 10, 2 );

// Weekly ping to keep tracking data fresh (fires on any admin page load, max once per week)
add_action( 'admin_init', function() {
	if ( ! get_transient( 'wmc_weekly_ping' ) ) {
		wmc_ping_tracker( 'activate' );
		set_transient( 'wmc_weekly_ping', true, WEEK_IN_SECONDS );
	}
} );

// Redirect to settings page after activation
add_action( 'admin_init', function() {
	if ( get_transient( 'wmc_activation_redirect' ) ) {
		delete_transient( 'wmc_activation_redirect' );
		if ( ! isset( $_GET['activate-multi'] ) ) {
			wp_redirect( admin_url( 'admin.php?page=wmc-settings' ) );
			exit;
		}
	}
} );

/**
 * Deactivation hook
 */
function wmc_deactivate() {
	wmc_ping_tracker( 'deactivate' );
}
register_deactivation_hook( __FILE__, 'wmc_deactivate' );

/**
 * Fix MIME type detection for external images sideloaded via WooCommerce CSV importer
 * or any media_sideload_image() call. WordPress sometimes can't detect MIME type from
 * the file extension alone when downloading from external URLs — this filter fills the
 * gap by mapping common image extensions to their correct MIME types.
 */
add_filter( 'wp_check_filetype_and_ext', function( $data, $file, $filename, $mimes, $real_mime ) {
	if ( ! empty( $data['ext'] ) && ! empty( $data['type'] ) ) {
		return $data; // already detected — leave it alone
	}

	$ext = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );

	$map = array(
		'jpg'  => 'image/jpeg',
		'jpeg' => 'image/jpeg',
		'png'  => 'image/png',
		'gif'  => 'image/gif',
		'webp' => 'image/webp',
		'avif' => 'image/avif',
		'ico'  => 'image/x-icon',
	);

	if ( isset( $map[ $ext ] ) ) {
		$data['ext']  = $ext === 'jpg' ? 'jpg' : $ext;
		$data['type'] = $map[ $ext ];
	}

	return $data;
}, 10, 5 );

/**
 * Give slow image hosts more time (product imports). Only image addresses: raising the limit
 * for every request would let one slow service hold up the whole site.
 */
add_filter( 'http_request_timeout', function( $timeout, $url = '' ) {
	$is_image = preg_match( '#\.(jpe?g|png|gif|webp|avif)$#i', (string) wp_parse_url( $url, PHP_URL_PATH ) );
	return $is_image ? max( $timeout, 60 ) : $timeout;
}, 10, 2 );
