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

add_action(
	'wmc_settings_notices',
	function () use ( $wmc_update_checker ) {
		if ( ! current_user_can( 'update_plugins' ) ) {
			return;
		}

		// Shown on every visit while an update is waiting, not only after a check.
		$update = $wmc_update_checker->getUpdate();
		if ( $update ) {
			$file = plugin_basename( WMC_PLUGIN_DIR . 'wordpress-mcp-connector.php' );
			$url  = wp_nonce_url(
				self_admin_url( 'update.php?action=upgrade-plugin&plugin=' . rawurlencode( $file ) ),
				'upgrade-plugin_' . $file
			);
			printf(
				'<div class="notice notice-warning inline"><p>Version %s is available. <a href="%s">Update now</a></p></div>',
				esc_html( $update->version ),
				esc_url( $url )
			);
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
