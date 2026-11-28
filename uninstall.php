<?php
/**
 * Remove everything the plugin stored when it is deleted from WordPress:
 * settings, the connection (the workspace is told to retire the site key)
 * and the outgoing queue. Content in the workspace is not touched.
 *
 * @package Agenekt
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

if ( ! defined( 'AGENEKT_VERSION' ) ) {
	define( 'AGENEKT_VERSION', 'uninstall' );
}
if ( ! defined( 'AGENEKT_DEFAULT_APP_URL' ) ) {
	define( 'AGENEKT_DEFAULT_APP_URL', 'https://connect.agenekt.com' );
}
if ( ! class_exists( 'Agenekt_Settings' ) ) {
	require_once __DIR__ . '/includes/class-agenekt-settings.php';
}
if ( ! class_exists( 'Agenekt_Connection' ) ) {
	require_once __DIR__ . '/includes/class-agenekt-connection.php';
}

/**
 * Clean one site.
 */
function agenekt_uninstall_site() {
	global $wpdb;
	if ( Agenekt_Connection::is_connected() ) {
		Agenekt_Connection::request( 'DELETE', '' ); // Best effort: retire the key in the workspace.
	}
	foreach ( array( 'agenekt_settings', 'agenekt_connection', 'agenekt_connect_state', 'agenekt_manifest_last', 'agenekt_revoked', 'agenekt_db_version', 'agenekt_queue_last_run', 'agenekt_backfill' ) as $option ) {
		delete_option( $option );
	}
	delete_transient( 'agenekt_manifest' );
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}agenekt_queue" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- removing the plugin's own table on uninstall.
	wp_clear_scheduled_hook( 'agenekt_process_queue' );
	wp_clear_scheduled_hook( 'agenekt_process_queue_soon' );
	wp_clear_scheduled_hook( 'agenekt_clean_queue' );
	wp_clear_scheduled_hook( 'agenekt_backfill_users' );
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids' ) ) as $agenekt_site_id ) {
		switch_to_blog( $agenekt_site_id );
		agenekt_uninstall_site();
		restore_current_blog();
	}
} else {
	agenekt_uninstall_site();
}
