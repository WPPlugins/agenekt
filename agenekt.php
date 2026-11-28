<?php
/**
 * Plugin Name:       Agenekt
 * Plugin URI:        https://agenekt.com
 * Description:       Connect this site to your Agenekt workspace in one click: embed its chat, forms, surveys, quizzes, booking calendars, funnels, stores, webinars, reviews and QR codes, and send it your users, WooCommerce orders, form submissions and support requests.
 * Version:           1.0.7
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Velocity Automation, Corp.
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       agenekt
 * Domain Path:       /languages
 *
 * @package AppConnect
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * Load once. If another copy of this plugin is already loaded (for example the
 * older "appconnect" folder next to this one), stop here instead of declaring
 * everything twice, which would stop the site with a fatal error.
 */
if ( defined( 'APPCONNECT_VERSION' ) ) {
	return;
}

define( 'APPCONNECT_VERSION', '1.0.7' );
define( 'APPCONNECT_FILE', __FILE__ );
define( 'APPCONNECT_DIR', plugin_dir_path( __FILE__ ) );
define( 'APPCONNECT_URL', plugin_dir_url( __FILE__ ) );

/**
 * The default application address. Agencies replace it with their own
 * white-label domain on the settings screen.
 */
define( 'APPCONNECT_DEFAULT_APP_URL', 'https://connect.getappconnect.com' );

require_once APPCONNECT_DIR . 'includes/class-appconnect-settings.php';
require_once APPCONNECT_DIR . 'includes/class-appconnect-connection.php';
require_once APPCONNECT_DIR . 'includes/class-appconnect-queue.php';
require_once APPCONNECT_DIR . 'includes/class-appconnect-sync.php';
require_once APPCONNECT_DIR . 'includes/class-appconnect-support.php';
require_once APPCONNECT_DIR . 'includes/class-appconnect-embeds.php';
require_once APPCONNECT_DIR . 'includes/class-appconnect-chat.php';
require_once APPCONNECT_DIR . 'includes/class-appconnect-blocks.php';
require_once APPCONNECT_DIR . 'includes/class-appconnect-admin.php';

/**
 * Boot the plugin.
 */
function appconnect_boot() {
	AppConnect_Connection::init();
	AppConnect_Queue::init();
	AppConnect_Sync::init();
	AppConnect_Support::init();
	AppConnect_Embeds::init();
	AppConnect_Chat::init();
	AppConnect_Blocks::init();

	if ( is_admin() ) {
		AppConnect_Admin::init();
	}

	// Elementor widgets load only when Elementor is active.
	add_action( 'elementor/widgets/register', 'appconnect_register_elementor_widgets' );
	add_action( 'elementor/elements/categories_registered', 'appconnect_register_elementor_category' );
}
add_action( 'plugins_loaded', 'appconnect_boot' );

/**
 * Activation: create the queue table and schedule background sending.
 */
function appconnect_activate() {
	// Hooks have not run during activation: register the schedule first.
	add_filter( 'cron_schedules', array( 'AppConnect_Queue', 'schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.ChangeDetected -- five minutes, see AppConnect_Queue.
	AppConnect_Queue::install();
	AppConnect_Queue::maybe_install();
}
register_activation_hook( __FILE__, 'appconnect_activate' );

/**
 * Deactivation: stop background jobs (the connection and data are kept).
 */
function appconnect_deactivate() {
	AppConnect_Queue::unschedule();
	wp_clear_scheduled_hook( AppConnect_Sync::BACKFILL_HOOK );
}
register_deactivation_hook( __FILE__, 'appconnect_deactivate' );

/**
 * Add the plugin category to the Elementor panel.
 *
 * @param \Elementor\Elements_Manager $elements_manager Elementor elements manager.
 */
function appconnect_register_elementor_category( $elements_manager ) {
	$elements_manager->add_category(
		'appconnect',
		array(
			'title' => AppConnect_Settings::brand_name(),
			'icon'  => 'eicon-plug',
		)
	);
}

/**
 * Register the Elementor widgets.
 *
 * @param \Elementor\Widgets_Manager $widgets_manager Elementor widgets manager.
 */
function appconnect_register_elementor_widgets( $widgets_manager ) {
	require_once APPCONNECT_DIR . 'includes/elementor/class-appconnect-elementor-base.php';
	require_once APPCONNECT_DIR . 'includes/elementor/class-appconnect-elementor-widgets.php';

	$widgets_manager->register( new AppConnect_Elementor_Form() );
	$widgets_manager->register( new AppConnect_Elementor_Embed() );
	$widgets_manager->register( new AppConnect_Elementor_Chat() );
	$widgets_manager->register( new AppConnect_Elementor_QR() );
	$widgets_manager->register( new AppConnect_Elementor_Support() );
	$widgets_manager->register( new AppConnect_Elementor_Reviews() );
}

/**
 * Settings link on the Plugins screen.
 *
 * @param array $links Existing action links.
 * @return array
 */
function appconnect_action_links( $links ) {
	$url = admin_url( 'admin.php?page=appconnect' );
	array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'agenekt' ) . '</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'appconnect_action_links' );
