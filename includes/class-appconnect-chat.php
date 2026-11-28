<?php
/**
 * Chat widget: site-wide floating launcher, or inline inside a page.
 *
 * @package AppConnect
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Chat widget loader.
 */
class AppConnect_Chat {

	const HANDLE = 'appconnect-chat';

	/**
	 * Inline container requested on this page, if any.
	 *
	 * @var array|null {widget, selector}
	 */
	private static $inline = null;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_shortcode( 'appconnect_chat', array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_footer', array( __CLASS__, 'maybe_print' ), 1 );
	}

	/**
	 * Is the site-wide launcher switched off for the current page?
	 *
	 * The exclude list takes page IDs, slugs or paths, one per line or
	 * separated by commas.
	 *
	 * @return bool
	 */
	private static function excluded_here() {
		$list = preg_split( '/[\s,]+/', (string) AppConnect_Settings::get( 'chat_exclude' ) );
		$list = array_filter( array_map( 'trim', (array) $list ) );
		if ( empty( $list ) ) {
			return false;
		}
		$id   = get_queried_object_id();
		$post = $id ? get_post( $id ) : null;
		$path = isset( $_SERVER['REQUEST_URI'] ) ? wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) : '';
		$path = '/' . trim( (string) $path, '/' ) . '/';

		foreach ( $list as $item ) {
			if ( ctype_digit( $item ) && (int) $item === $id ) {
				return true;
			}
			if ( $post && $item === $post->post_name ) {
				return true;
			}
			if ( 0 === strpos( $item, '/' ) && '/' . trim( $item, '/' ) . '/' === $path ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Print the widget config and script in the footer when needed.
	 */
	public static function maybe_print() {
		$site_widget = AppConnect_Settings::get( 'chat_widget' );
		$site_wide   = AppConnect_Settings::get( 'chat_enabled' ) && '' !== $site_widget && ! self::excluded_here();

		if ( ! self::$inline && ! $site_wide ) {
			return;
		}
		if ( apply_filters( 'appconnect_chat_disabled', false ) ) {
			return;
		}

		$config = array(
			'widgetId' => self::$inline ? self::$inline['widget'] : $site_widget,
			'apiBase'  => AppConnect_Settings::app_url(),
		);
		if ( self::$inline ) {
			$config['inline'] = self::$inline['selector'];
		}

		wp_enqueue_script(
			self::HANDLE,
			AppConnect_Settings::app_url() . '/embed/appconnect-chat-widget.js',
			array(),
			null, // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- served and versioned by the app.
			array(
				'in_footer' => true,
				'strategy'  => 'async',
			)
		);
		wp_add_inline_script( self::HANDLE, 'window.AppConnectChat = ' . wp_json_encode( $config ) . ';', 'before' );
	}

	/**
	 * Render the chat inline (always open, fills its box).
	 *
	 * @param array $args {widget, height}.
	 * @return string
	 */
	public static function render_inline( $args ) {
		$args   = wp_parse_args(
			$args,
			array(
				'widget' => '',
				'height' => 600,
			)
		);
		$widget = AppConnect_Settings::token( $args['widget'] ? $args['widget'] : AppConnect_Settings::get( 'chat_widget' ) );
		if ( '' === $widget ) {
			return AppConnect_Embeds::editor_notice( __( 'add a chat widget ID in the plugin settings or in this block.', 'agenekt' ) );
		}
		if ( self::$inline ) {
			return AppConnect_Embeds::editor_notice( __( 'only one inline chat can be shown per page.', 'agenekt' ) );
		}

		$id           = 'appconnect-chat-' . substr( md5( $widget ), 0, 8 );
		self::$inline = array(
			'widget'   => $widget,
			'selector' => '#' . $id,
		);
		$height       = max( 300, min( 1200, absint( $args['height'] ) ) );

		wp_enqueue_style( 'appconnect' );
		return '<div id="' . esc_attr( $id ) . '" class="appconnect-chat-inline" style="height:' . (int) $height . 'px"></div>';
	}

	/**
	 * [appconnect_chat height="600"]
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		return self::render_inline(
			shortcode_atts(
				array(
					'widget' => '',
					'height' => 600,
				),
				$atts,
				'appconnect_chat'
			)
		);
	}
}
