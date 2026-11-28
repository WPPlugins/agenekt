<?php
/**
 * Plugin Name:       Agenekt
 * Plugin URI:        https://agenekt.com
 * Description:       Connect this site to your Agenekt workspace in one click: embed its chat, forms, surveys, quizzes, booking calendars, funnels, stores, webinars, reviews and QR codes, and send it your users, WooCommerce orders, form submissions and support requests.
 * Version:           1.1.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Velocity Automation, Corp.
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       agenekt
 * Domain Path:       /languages
 *
 * @package Agenekt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * Load once. If another copy of this plugin is already loaded (for example the
 * older "agenekt" folder next to this one), stop here instead of declaring
 * everything twice, which would stop the site with a fatal error.
 */
if ( defined( 'AGENEKT_VERSION' ) ) {
	return;
}

define( 'AGENEKT_VERSION', '1.1.0' );
define( 'AGENEKT_FILE', __FILE__ );
define( 'AGENEKT_DIR', plugin_dir_path( __FILE__ ) );
define( 'AGENEKT_URL', plugin_dir_url( __FILE__ ) );

/**
 * The default application address. Agencies replace it with their own
 * white-label domain on the settings screen.
 */
define( 'AGENEKT_DEFAULT_APP_URL', 'https://connect.agenekt.com' );

require_once AGENEKT_DIR . 'includes/class-agenekt-settings.php';
require_once AGENEKT_DIR . 'includes/class-agenekt-connection.php';
require_once AGENEKT_DIR . 'includes/class-agenekt-queue.php';
require_once AGENEKT_DIR . 'includes/class-agenekt-sync.php';
require_once AGENEKT_DIR . 'includes/class-agenekt-support.php';
require_once AGENEKT_DIR . 'includes/class-agenekt-embeds.php';
require_once AGENEKT_DIR . 'includes/class-agenekt-chat.php';
require_once AGENEKT_DIR . 'includes/class-agenekt-blocks.php';
require_once AGENEKT_DIR . 'includes/class-agenekt-admin.php';

/**
 * Boot the plugin.
 */
function agenekt_boot() {
	Agenekt_Connection::init();
	Agenekt_Queue::init();
	Agenekt_Sync::init();
	Agenekt_Support::init();
	Agenekt_Embeds::init();
	Agenekt_Chat::init();
	Agenekt_Blocks::init();

	if ( is_admin() ) {
		Agenekt_Admin::init();
	}

	// Elementor widgets load only when Elementor is active.
	add_action( 'elementor/widgets/register', 'agenekt_register_elementor_widgets' );
	add_action( 'elementor/elements/categories_registered', 'agenekt_register_elementor_category' );
}
add_action( 'plugins_loaded', 'agenekt_boot' );

/**
 * Activation: create the queue table and schedule background sending.
 */
function agenekt_activate() {
	// Hooks have not run during activation: register the schedule first.
	add_filter( 'cron_schedules', array( 'Agenekt_Queue', 'schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.ChangeDetected -- five minutes, see Agenekt_Queue.
	Agenekt_Queue::install();
	Agenekt_Queue::maybe_install();
}
register_activation_hook( __FILE__, 'agenekt_activate' );

/**
 * Deactivation: stop background jobs (the connection and data are kept).
 */
function agenekt_deactivate() {
	Agenekt_Queue::unschedule();
	wp_clear_scheduled_hook( Agenekt_Sync::BACKFILL_HOOK );
}
register_deactivation_hook( __FILE__, 'agenekt_deactivate' );

/**
 * Add the plugin category to the Elementor panel.
 *
 * @param \Elementor\Elements_Manager $elements_manager Elementor elements manager.
 */
function agenekt_register_elementor_category( $elements_manager ) {
	$elements_manager->add_category(
		'agenekt',
		array(
			'title' => Agenekt_Settings::brand_name(),
			'icon'  => 'eicon-plug',
		)
	);
}

/**
 * Register the Elementor widgets.
 *
 * @param \Elementor\Widgets_Manager $widgets_manager Elementor widgets manager.
 */
function agenekt_register_elementor_widgets( $widgets_manager ) {
	require_once AGENEKT_DIR . 'includes/elementor/class-agenekt-elementor-base.php';
	require_once AGENEKT_DIR . 'includes/elementor/class-agenekt-elementor-widgets.php';

	$widgets_manager->register( new Agenekt_Elementor_Form() );
	$widgets_manager->register( new Agenekt_Elementor_Embed() );
	$widgets_manager->register( new Agenekt_Elementor_Chat() );
	$widgets_manager->register( new Agenekt_Elementor_QR() );
	$widgets_manager->register( new Agenekt_Elementor_Support() );
	$widgets_manager->register( new Agenekt_Elementor_Reviews() );
}

/**
 * Settings link on the Plugins screen.
 *
 * @param array $links Existing action links.
 * @return array
 */
function agenekt_action_links( $links ) {
	$url = admin_url( 'admin.php?page=agenekt' );
	array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'agenekt' ) . '</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'agenekt_action_links' );
