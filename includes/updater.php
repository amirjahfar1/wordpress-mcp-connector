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
