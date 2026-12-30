<?php
/**
 * Runs when the plugin is deleted: removes the call log and the change history.
 * Settings are kept, so installing it again does not switch anything back on.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

foreach ( is_multisite() ? get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) : array( 0 ) as $wmc_site ) {
	if ( $wmc_site ) {
		switch_to_blog( $wmc_site );
	}
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}wmc_log, {$wpdb->prefix}wmc_changes" );
	delete_option( 'wmc_db_version' );
	delete_option( 'wmc_log_cleaned' );
	if ( $wmc_site ) {
		restore_current_blog();
	}
}
