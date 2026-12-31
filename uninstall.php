<?php
/**
 * Runs when the plugin is deleted: removes the call log, the change history and the sign-ins of AI apps.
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
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}wmc_log, {$wpdb->prefix}wmc_changes, {$wpdb->prefix}wmc_oauth" );
	delete_option( 'wmc_db_version' );
	delete_option( 'wmc_log_cleaned' );
	delete_option( 'wmc_oauth_db' );
	delete_option( 'wmc_signin' );
	foreach ( array( 'wmc_block_index', 'wmc_demo_run', 'wmc_demo_before', 'wmc_demo_created', 'wmc_theme_notes' ) as $wmc_option ) {
		delete_option( $wmc_option );
	}
	if ( $wmc_site ) {
		restore_current_blog();
	}
}
