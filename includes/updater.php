<?php
/**
 * Plugin updates from GitHub releases.
 *
 * WordPress shows "Update now" (and supports auto-updates) when the latest published
 * GitHub release has a higher version than the installed one. Only the zip attached to
 * that release is installed, never a bare tag or the current state of a branch.
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once WMC_PLUGIN_DIR . 'plugin-update-checker/plugin-update-checker.php';

$wmc_update_checker = \YahnisElsts\PluginUpdateChecker\v6\PucFactory::buildUpdateChecker(
	'https://github.com/amirjahfar1/wordpress-mcp-connector/',
	WMC_PLUGIN_DIR . 'wordpress-mcp-connector.php',
	'wordpress-mcp-connector'
);

// The library only looks at releases when the branch is "main" or "master".
$wmc_update_checker->setBranch( 'main' );

// Without this, the library falls back to the highest tag, then to the branch itself.
add_filter(
	$wmc_update_checker->getUniqueName( 'vcs_update_detection_strategies' ),
	function ( $strategies ) {
		return array_intersect_key( $strategies, array( 'latest_release' => true ) );
	}
);

$wmc_update_checker->getVcsApi()->enableReleaseAssets(
	'/^wordpress-mcp-connector\.zip$/',
	\YahnisElsts\PluginUpdateChecker\v6p0\Vcs\Api::REQUIRE_RELEASE_ASSETS
);

define( 'WMC_PLUGIN_FILE', plugin_basename( WMC_PLUGIN_DIR . 'wordpress-mcp-connector.php' ) );

/**
 * Is this plugin on WordPress's own list of auto-updated plugins?
 */
function wmc_auto_update_is_on() {
	return in_array( WMC_PLUGIN_FILE, (array) get_site_option( 'auto_update_plugins', array() ), true );
}

/**
 * Add the plugin to, or remove it from, that list. The Plugins screen uses the same one.
 */
function wmc_set_auto_update( $on ) {
	$plugins = array_diff( (array) get_site_option( 'auto_update_plugins', array() ), array( WMC_PLUGIN_FILE ) );
	if ( $on ) {
		$plugins[] = WMC_PLUGIN_FILE;
	}
	update_site_option( 'auto_update_plugins', array_values( $plugins ) );
}

// Auto-updates start switched on. This runs once, so turning them off stays off.
add_action(
	'init',
	function () {
		if ( ! get_site_option( 'wmc_auto_update_initialized' ) ) {
			wmc_set_auto_update( true );
			update_site_option( 'wmc_auto_update_initialized', 1 );
		}
	}
);

// The newer version waiting to be installed, or null. Reads the stored result, no request to GitHub.
add_filter(
	'wmc_available_update',
	function () use ( $wmc_update_checker ) {
		return $wmc_update_checker->getUpdate();
	}
);

/**
 * Warning with an "Update now" link.
 */
function wmc_render_update_notice( $version, $class = '' ) {
	$url = wp_nonce_url(
		self_admin_url( 'update.php?action=upgrade-plugin&plugin=' . rawurlencode( WMC_PLUGIN_FILE ) ),
		'upgrade-plugin_' . WMC_PLUGIN_FILE
	);
	printf(
		'<div class="notice notice-warning %s"><p><strong>MCP Connector:</strong> version %s is available. %s<a href="%s">Update now</a></p></div>',
		esc_attr( $class ),
		esc_html( $version ),
		wmc_auto_update_is_on() ? 'It will be installed automatically, or you can do it now. ' : '',
		esc_url( $url )
	);
}

// Notice on every other admin screen. The settings page shows its own below.
add_action(
	'admin_notices',
	function () {
		$screen = get_current_screen();
		if ( ! current_user_can( 'update_plugins' ) || ! $screen || in_array( $screen->id, array( 'toplevel_page_wmc-settings', 'update' ), true ) ) {
			return;
		}
		$update = apply_filters( 'wmc_available_update', null );
		if ( $update ) {
			wmc_render_update_notice( $update->version );
		}
	}
);

// "Check for updates" button on the settings page.
add_action(
	'admin_post_wmc_check_update',
	function () use ( $wmc_update_checker ) {
		if ( ! current_user_can( 'update_plugins' ) ) {
			wp_die( 'You are not allowed to update plugins.' );
		}
		check_admin_referer( 'wmc_check_update' );

		$update = $wmc_update_checker->checkForUpdates();
		if ( $update ) {
			$result = 'available';
		} elseif ( $wmc_update_checker->getLastRequestApiErrors() ) {
			$result = 'failed';
		} else {
			$result = 'latest';
		}

		wp_safe_redirect( admin_url( 'admin.php?page=wmc-settings&wmc_update_check=' . $result ) );
		exit;
	}
);

// Auto-update on/off link on the settings page.
add_action(
	'admin_post_wmc_auto_update',
	function () {
		if ( ! current_user_can( 'update_plugins' ) ) {
			wp_die( 'You are not allowed to update plugins.' );
		}
		check_admin_referer( 'wmc_auto_update' );

		wmc_set_auto_update( ! empty( $_GET['enable'] ) );

		wp_safe_redirect( admin_url( 'admin.php?page=wmc-settings' ) );
		exit;
	}
);

add_action(
	'wmc_settings_notices',
	function () {
		if ( ! current_user_can( 'update_plugins' ) ) {
			return;
		}

		$on = wmc_auto_update_is_on();
		printf(
			'<p>Automatic updates: <strong>%s</strong> &middot; <a href="%s">%s</a></p>',
			$on ? 'On' : 'Off',
			esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=wmc_auto_update&enable=' . ( $on ? '0' : '1' ) ), 'wmc_auto_update' ) ),
			$on ? 'Turn off' : 'Turn on'
		);

		// Shown on every visit while an update is waiting, not only after a check.
		$update = apply_filters( 'wmc_available_update', null );
		if ( $update ) {
			wmc_render_update_notice( $update->version, 'inline' );
			return;
		}

		$result = isset( $_GET['wmc_update_check'] ) ? sanitize_key( $_GET['wmc_update_check'] ) : '';
		if ( 'latest' === $result ) {
			echo '<div class="notice notice-success inline"><p>You have the latest version.</p></div>';
		} elseif ( 'failed' === $result ) {
			echo '<div class="notice notice-error inline"><p>Could not reach GitHub to check for updates. Please try again later.</p></div>';
		}
	}
);
