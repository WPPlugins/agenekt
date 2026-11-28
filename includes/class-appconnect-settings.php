<?php
/**
 * Stored settings and the rules for reading them safely.
 *
 * @package AppConnect
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings access. Everything that reads an option goes through here, so
 * defaults and validation live in one place.
 */
class AppConnect_Settings {

	/**
	 * Former default addresses, replaced by the current default when read.
	 */
	const LEGACY_APP_URLS = array( 'https://connect.getappconnect.com' );


	const OPTION = 'appconnect_settings';

	/**
	 * Default values.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'app_url'       => APPCONNECT_DEFAULT_APP_URL,
			'workspace'     => '',
			'chat_enabled'  => 0,
			'chat_widget'   => '',
			'chat_exclude'  => '',
			'allowed_hosts' => '',
			'sync_users'    => 0,
			'sync_woo'      => 0,
			'sync_forms'    => 0,
		);
	}

	/**
	 * All settings merged with defaults.
	 *
	 * @return array
	 */
	public static function all() {
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		// Before 1.0.8 the default address was on the retired domain.
		if ( isset( $saved['app_url'] ) && in_array( untrailingslashit( (string) $saved['app_url'] ), self::LEGACY_APP_URLS, true ) ) {
			$saved['app_url'] = APPCONNECT_DEFAULT_APP_URL;
		}
		return wp_parse_args( $saved, self::defaults() );
	}

	/**
	 * One setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Application base URL without a trailing slash.
	 *
	 * @return string
	 */
	public static function app_url() {
		$url = untrailingslashit( (string) self::get( 'app_url' ) );
		return $url ? $url : APPCONNECT_DEFAULT_APP_URL;
	}

	/**
	 * Name shown in wp-admin and the editors. Agenekt is already the
	 * neutral (white-label) name, so it is fixed.
	 *
	 * @return string
	 */
	public static function brand_name() {
		return 'Agenekt';
	}

	/**
	 * Hosts an embed may point at: the application host plus any extra hosts
	 * the administrator listed (for example a funnel on a custom domain).
	 *
	 * @return string[]
	 */
	public static function allowed_hosts() {
		$hosts   = array();
		$app     = wp_parse_url( self::app_url(), PHP_URL_HOST );
		$hosts[] = $app ? strtolower( $app ) : '';
		$extra   = preg_split( '/[\s,]+/', (string) self::get( 'allowed_hosts' ) );
		foreach ( (array) $extra as $host ) {
			$host = strtolower( trim( $host ) );
			if ( '' !== $host ) {
				$hosts[] = $host;
			}
		}
		return array_values( array_unique( array_filter( $hosts ) ) );
	}

	/**
	 * Sanitize everything coming from the settings form.
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		// The settings screen has tabs, each saving only its own fields: start
		// from what is stored so saving one tab never resets another.
		$out = self::all();

		if ( array_key_exists( 'app_url', $input ) ) {
			$app_url = esc_url_raw( trim( (string) $input['app_url'] ), array( 'https' ) );
			if ( '' === $app_url ) {
				add_settings_error( self::OPTION, 'app_url', __( 'The app address must start with https://. The previous address was kept.', 'agenekt' ) );
			} else {
				$out['app_url'] = untrailingslashit( $app_url );
			}
		}
		if ( array_key_exists( 'workspace', $input ) ) {
			$out['workspace'] = self::slug( $input['workspace'] );
		}
		foreach ( array( 'chat_enabled', 'sync_users', 'sync_woo', 'sync_forms' ) as $flag ) {
			if ( array_key_exists( $flag, $input ) ) {
				$out[ $flag ] = empty( $input[ $flag ] ) ? 0 : 1;
			}
		}
		if ( array_key_exists( 'chat_widget', $input ) ) {
			$out['chat_widget'] = self::token( $input['chat_widget'] );
		}
		if ( array_key_exists( 'chat_exclude', $input ) ) {
			$out['chat_exclude'] = sanitize_textarea_field( $input['chat_exclude'] );
		}
		if ( array_key_exists( 'allowed_hosts', $input ) ) {
			$hosts = array();
			foreach ( preg_split( '/[\s,]+/', (string) $input['allowed_hosts'] ) as $host ) {
				$host = strtolower( trim( $host ) );
				$host = preg_replace( '#^https?://#', '', $host );
				$host = preg_replace( '#/.*$#', '', $host );
				if ( '' !== $host && preg_match( '/^[a-z0-9.-]+\.[a-z]{2,}$/', $host ) ) {
					$hosts[] = $host;
				}
			}
			$out['allowed_hosts'] = implode( "\n", array_unique( $hosts ) );
		}

		if ( array_key_exists( 'chat_enabled', $input ) && $out['chat_enabled'] && '' === $out['chat_widget'] ) {
			add_settings_error( self::OPTION, 'chat_widget', __( 'The chat is switched on but no widget is chosen, so it will not show until you pick one.', 'agenekt' ), 'warning' );
		}

		return $out;
	}

	/**
	 * A workspace, form or page slug: lowercase letters, digits, dashes and underscores.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	public static function slug( $value ) {
		return preg_replace( '/[^a-z0-9_-]/', '', strtolower( trim( (string) $value ) ) );
	}

	/**
	 * An opaque identifier such as a widget ID.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	public static function token( $value ) {
		return preg_replace( '/[^A-Za-z0-9_-]/', '', trim( (string) $value ) );
	}
}
