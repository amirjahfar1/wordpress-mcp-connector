<?php
/**
 * Plugin Name: WordPress MCP Connector
 * Plugin URI: https://nextbrainsolutions.com
 * Description: Exposes WordPress, WooCommerce, Elementor, Rank Math and WPBakery abilities via Abilities API for MCP integration. Full control over WordPress, WooCommerce, files, database, advanced SEO (meta, Open Graph, Twitter Card, Schema, Sitemap, Redirects, Robots), security, backups, activity log, undo, permalink/slug management, and product importing from other WooCommerce stores.
 * Version: 3.18.0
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
define( 'WMC_VERSION', '3.18.0' );

/**
 * Load the abilities and settings files
 */
require_once WMC_PLUGIN_DIR . 'includes/updater.php';
require_once WMC_PLUGIN_DIR . 'includes/settings.php';
require_once WMC_PLUGIN_DIR . 'includes/class-wmc-guard.php';
require_once WMC_PLUGIN_DIR . 'includes/class-wmc-site.php';
require_once WMC_PLUGIN_DIR . 'includes/class-wmc-history.php';
require_once WMC_PLUGIN_DIR . 'includes/class-wmc-log.php';
require_once WMC_PLUGIN_DIR . 'includes/class-wmc-guide.php';
require_once WMC_PLUGIN_DIR . 'includes/class-wmc-connections.php';
require_once WMC_PLUGIN_DIR . 'includes/class-wmc-oauth.php';
require_once WMC_PLUGIN_DIR . 'includes/admin/class-wmc-admin.php';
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
require_once WMC_PLUGIN_DIR . 'includes/theme-abilities.php';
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
require_once WMC_PLUGIN_DIR . 'includes/forms-abilities.php';
require_once WMC_PLUGIN_DIR . 'includes/class-wmc-modules.php';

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
 * What an AI client gets on connect: short instructions and five tools.
 *
 * Everything else is loaded when a task needs it, through wmc/find-tools and wmc/get-guide
 * (includes/class-wmc-guide.php). Some clients cut the instructions after about 2,000
 * characters, so they must stay below that.
 */
add_filter( 'mcp_adapter_default_server_config', function( $config ) {
	$config['server_name']        = 'WordPress MCP Connector';
	$config['server_description'] = wmc_get_system_prompt();
	$config['tools']              = array_merge( array( 'wmc/find-tools', 'wmc/get-guide' ), (array) ( $config['tools'] ?? array() ) );
	return $config;
} );

/** The instructions sent on connect. Tool names and advice for single areas do not belong here. */
function wmc_get_system_prompt(): string {
	return WMC_Guide::instructions();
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
			wp_redirect( admin_url( 'admin.php?page=wmc-settings&tab=connection' ) );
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
