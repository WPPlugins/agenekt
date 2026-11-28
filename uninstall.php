<?php
/**
 * Remove everything the plugin stored when it is deleted from WordPress:
 * settings, the connection (the workspace is told to retire the site key)
 * and the outgoing queue. Content in the workspace is not touched.
 *
 * @package AppConnect
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/*
 * Another copy of this plugin is still installed (the folder was renamed in
 * 1.0.4 and again in 1.0.7). It uses the same settings and the
 * same connection, so leave them in place for it.
 */
$appconnect_copies = array(
	'appconnect'                              => 'appconnect.php',
	'getappconnect'                           => 'appconnect.php',
	'agenekt'                                 => 'agenekt.php',
);
foreach ( $appconnect_copies as $appconnect_folder => $appconnect_main ) {
	if ( basename( __DIR__ ) !== $appconnect_folder && file_exists( WP_PLUGIN_DIR . '/' . $appconnect_folder . '/' . $appconnect_main ) ) {
		return;
	}
}

if ( ! defined( 'APPCONNECT_VERSION' ) ) {
	define( 'APPCONNECT_VERSION', 'uninstall' );
}
if ( ! defined( 'APPCONNECT_DEFAULT_APP_URL' ) ) {
	define( 'APPCONNECT_DEFAULT_APP_URL', 'https://connect.getappconnect.com' );
}
if ( ! class_exists( 'AppConnect_Settings' ) ) {
	require_once __DIR__ . '/includes/class-appconnect-settings.php';
}
if ( ! class_exists( 'AppConnect_Connection' ) ) {
	require_once __DIR__ . '/includes/class-appconnect-connection.php';
}

/**
 * Clean one site.
 */
function appconnect_uninstall_site() {
	global $wpdb;
	if ( AppConnect_Connection::is_connected() ) {
		AppConnect_Connection::request( 'DELETE', '' ); // Best effort: retire the key in the workspace.
	}
	foreach ( array( 'appconnect_settings', 'appconnect_connection', 'appconnect_connect_state', 'appconnect_manifest_last', 'appconnect_revoked', 'appconnect_db_version', 'appconnect_queue_last_run', 'appconnect_backfill' ) as $option ) {
		delete_option( $option );
	}
	delete_transient( 'appconnect_manifest' );
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}appconnect_queue" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- removing the plugin's own table on uninstall.
	wp_clear_scheduled_hook( 'appconnect_process_queue' );
	wp_clear_scheduled_hook( 'appconnect_process_queue_soon' );
	wp_clear_scheduled_hook( 'appconnect_clean_queue' );
	wp_clear_scheduled_hook( 'appconnect_backfill_users' );
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids' ) ) as $appconnect_site_id ) {
		switch_to_blog( $appconnect_site_id );
		appconnect_uninstall_site();
		restore_current_blog();
	}
} else {
	appconnect_uninstall_site();
}
