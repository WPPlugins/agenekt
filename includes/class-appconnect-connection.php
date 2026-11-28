<?php
/**
 * The connection to the workspace: one-click Connect, the site key, the
 * manifest (what the workspace has) and every request the server makes to it.
 *
 * How Connect works:
 * 1. The administrator presses Connect. The plugin stores a random "state"
 *    and opens {app}/connect/wordpress/{payload} in the same tab.
 * 2. A signed-in workspace administrator approves it there. The app sends
 *    the browser back to this screen with a one-time code (valid 10 minutes).
 * 3. This site exchanges the code for a site key, server to server. The key
 *    is stored encrypted and is never shown to anyone.
 *
 * @package AppConnect
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Connection, key storage and API client.
 */
class AppConnect_Connection {

	const OPTION        = 'appconnect_connection';
	const STATE_OPTION  = 'appconnect_connect_state';
	const MANIFEST_KEY  = 'appconnect_manifest';
	const MANIFEST_TTL  = 600; // Ten minutes; the editors re-read it on demand.
	const KEY_PREFIX    = 'rsk_site_';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'handle_return' ) );
		add_action( 'admin_post_appconnect_connect', array( __CLASS__, 'start_connect' ) );
		add_action( 'admin_post_appconnect_disconnect', array( __CLASS__, 'disconnect' ) );
		add_action( 'admin_post_appconnect_manual_key', array( __CLASS__, 'save_manual_key' ) );
		add_action( 'admin_post_appconnect_refresh', array( __CLASS__, 'refresh' ) );
	}

	/* ------------------------------------------------------------------ */
	/* State                                                               */
	/* ------------------------------------------------------------------ */

	/**
	 * Stored connection details (never includes the plain key).
	 *
	 * @return array
	 */
	public static function data() {
		$data = get_option( self::OPTION, array() );
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Whether a site key is stored.
	 *
	 * @return bool
	 */
	public static function is_connected() {
		return '' !== self::key();
	}

	/**
	 * The workspace this site is connected to, as the app described it.
	 *
	 * @return array{type?:string,name?:string,label?:string,brandName?:string,logoUrl?:string}
	 */
	public static function workspace() {
		$data = self::data();
		return isset( $data['workspace'] ) && is_array( $data['workspace'] ) ? $data['workspace'] : array();
	}

	/* ------------------------------------------------------------------ */
	/* Key storage: encrypted with this site's own salts                   */
	/* ------------------------------------------------------------------ */

	/**
	 * Encryption key derived from the site's salts (wp-config.php), so a
	 * database dump alone does not reveal the site key.
	 *
	 * @return string 32 raw bytes.
	 */
	private static function secret() {
		$salt = ( defined( 'AUTH_KEY' ) ? AUTH_KEY : '' ) . ( defined( 'SECURE_AUTH_SALT' ) ? SECURE_AUTH_SALT : '' );
		if ( '' === $salt ) {
			$salt = wp_salt( 'auth' );
		}
		return hash( 'sha256', 'appconnect|' . $salt, true );
	}

	/**
	 * Encrypt a value for storage.
	 *
	 * @param string $plain Value.
	 * @return string
	 */
	private static function encrypt( $plain ) {
		if ( function_exists( 'openssl_encrypt' ) ) {
			$iv     = random_bytes( 12 );
			$tag    = '';
			$cipher = openssl_encrypt( $plain, 'aes-256-gcm', self::secret(), OPENSSL_RAW_DATA, $iv, $tag );
			if ( false !== $cipher ) {
				return 'v1:' . base64_encode( $iv . $tag . $cipher ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- binary ciphertext.
			}
		}
		// No OpenSSL: store as-is rather than lose the connection. Rare on modern hosts.
		return 'p:' . $plain;
	}

	/**
	 * Decrypt a stored value.
	 *
	 * @param string $stored Stored value.
	 * @return string Empty when it cannot be read (for example after the salts changed).
	 */
	private static function decrypt( $stored ) {
		$stored = (string) $stored;
		if ( 0 === strpos( $stored, 'p:' ) ) {
			return substr( $stored, 2 );
		}
		if ( 0 !== strpos( $stored, 'v1:' ) || ! function_exists( 'openssl_decrypt' ) ) {
			return '';
		}
		$raw = base64_decode( substr( $stored, 3 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- binary ciphertext.
		if ( false === $raw || strlen( $raw ) < 29 ) {
			return '';
		}
		$plain = openssl_decrypt( substr( $raw, 28 ), 'aes-256-gcm', self::secret(), OPENSSL_RAW_DATA, substr( $raw, 0, 12 ), substr( $raw, 12, 16 ) );
		return false === $plain ? '' : $plain;
	}

	/**
	 * The plain site key, or ''.
	 *
	 * @return string
	 */
	public static function key() {
		$data = self::data();
		if ( empty( $data['key'] ) ) {
			return '';
		}
		$key = self::decrypt( $data['key'] );
		return 0 === strpos( $key, self::KEY_PREFIX ) ? $key : '';
	}

	/**
	 * Store a new connection and adopt the workspace's details.
	 *
	 * @param string $key       Site key.
	 * @param array  $workspace Workspace description from the app.
	 */
	private static function store( $key, $workspace ) {
		update_option(
			self::OPTION,
			array(
				'key'          => self::encrypt( $key ),
				'key_hint'     => substr( $key, 0, strlen( self::KEY_PREFIX ) + 4 ) . '…',
				'workspace'    => is_array( $workspace ) ? $workspace : array(),
				'connected_at' => time(),
				'app_url'      => AppConnect_Settings::app_url(),
			),
			false
		);
		delete_transient( self::MANIFEST_KEY );

		// Fill in what the settings screen used to ask for by hand.
		$settings = AppConnect_Settings::all();
		if ( ! empty( $workspace['label'] ) ) {
			$settings['workspace'] = AppConnect_Settings::slug( $workspace['label'] );
		}
		update_option( AppConnect_Settings::OPTION, $settings );
	}

	/* ------------------------------------------------------------------ */
	/* Connect flow                                                        */
	/* ------------------------------------------------------------------ */

	/**
	 * Settings screen URL.
	 *
	 * @param array $args Extra query args.
	 * @return string
	 */
	public static function screen_url( $args = array() ) {
		return add_query_arg( $args, admin_url( 'admin.php?page=' . AppConnect_Admin::PAGE ) );
	}

	/**
	 * Send the administrator to the app to approve the connection.
	 */
	public static function start_connect() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to connect this site.', 'agenekt' ), 403 );
		}
		check_admin_referer( 'appconnect_connect' );

		$state = wp_generate_password( 32, false, false );
		update_option(
			self::STATE_OPTION,
			array(
				'state'   => $state,
				'user'    => get_current_user_id(),
				'expires' => time() + 30 * MINUTE_IN_SECONDS,
			),
			false
		);

		$payload = wp_json_encode(
			array(
				'site'  => untrailingslashit( home_url() ),
				'name'  => wp_strip_all_tags( get_bloginfo( 'name' ) ),
				'ret'   => self::screen_url(),
				'state' => $state,
			)
		);
		$encoded = rtrim( strtr( base64_encode( $payload ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- URL payload.

		// The app is a different host on purpose, so wp_safe_redirect does not apply.
		wp_redirect( AppConnect_Settings::app_url() . '/connect/wordpress/' . $encoded ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- the administrator's own app address.
		exit;
	}

	/**
	 * Back from the app with ?appconnect_code=…&state=… — exchange the code.
	 */
	public static function handle_return() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the one-time state below is the CSRF check for this redirect.
		if ( ! isset( $_GET['page'], $_GET['appconnect_code'] ) || AppConnect_Admin::PAGE !== $_GET['page'] ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$code  = preg_replace( '/[^a-f0-9]/', '', strtolower( sanitize_text_field( wp_unslash( $_GET['appconnect_code'] ) ) ) );
		$state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
		// phpcs:enable

		$saved = get_option( self::STATE_OPTION, array() );
		delete_option( self::STATE_OPTION );
		if (
			! is_array( $saved ) || empty( $saved['state'] ) || ! hash_equals( (string) $saved['state'], $state ) ||
			(int) $saved['user'] !== get_current_user_id() || (int) $saved['expires'] < time()
		) {
			self::finish( 'state' );
		}
		if ( '' === $code ) {
			self::finish( 'code' );
		}

		$res = wp_remote_post(
			AppConnect_Settings::app_url() . '/api/partner/v1/site/exchange',
			array(
				'timeout' => 15,
				'headers' => array(
					'Content-Type'         => 'application/json',
					'X-AppConnect-Version' => APPCONNECT_VERSION,
				),
				'body'    => wp_json_encode(
					array(
						'code'    => $code,
						'siteUrl' => untrailingslashit( home_url() ),
					)
				),
			)
		);
		$body = is_wp_error( $res ) ? null : json_decode( wp_remote_retrieve_body( $res ), true );
		$key  = isset( $body['data']['key'] ) ? (string) $body['data']['key'] : '';
		if ( 0 !== strpos( $key, self::KEY_PREFIX ) ) {
			if ( is_wp_error( $res ) ) {
				self::finish( 'unreachable' );
			}
			set_transient( 'appconnect_notice_detail', isset( $body['error'] ) ? sanitize_text_field( $body['error'] ) : '', 120 );
			self::finish( 'exchange' );
		}

		self::store( $key, isset( $body['data']['workspace'] ) ? $body['data']['workspace'] : array() );
		self::manifest( true );
		self::finish( 'connected' );
	}

	/**
	 * Back to the settings screen with a message, then stop.
	 *
	 * @param string $notice Notice code (see AppConnect_Admin::notices()).
	 */
	private static function finish( $notice ) {
		wp_safe_redirect( self::screen_url( array( 'appconnect_notice' => $notice ) ) );
		exit;
	}

	/**
	 * Manual fallback: paste a site key (for sites whose admin cannot be
	 * reached by redirect, for example behind a staging password).
	 */
	public static function save_manual_key() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to connect this site.', 'agenekt' ), 403 );
		}
		check_admin_referer( 'appconnect_manual_key' );
		$key = isset( $_POST['appconnect_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['appconnect_key'] ) ) ) : '';
		if ( 0 !== strpos( $key, self::KEY_PREFIX ) ) {
			self::finish( 'manual_format' );
		}
		$res = self::request( 'GET', '/manifest', null, $key );
		if ( ! $res['ok'] ) {
			self::finish( 'manual_rejected' );
		}
		self::store( $key, isset( $res['data']['workspace'] ) ? $res['data']['workspace'] : array() );
		set_transient( self::MANIFEST_KEY, $res['data'], self::MANIFEST_TTL );
		update_option( 'appconnect_manifest_last', $res['data'], false );
		self::finish( 'connected' );
	}

	/**
	 * Disconnect: retire the key on the app (best effort) and forget it here.
	 */
	public static function disconnect() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to disconnect this site.', 'agenekt' ), 403 );
		}
		check_admin_referer( 'appconnect_disconnect' );
		if ( self::is_connected() ) {
			self::request( 'DELETE', '' );
		}
		self::forget();
		self::finish( 'disconnected' );
	}

	/**
	 * Forget the connection locally.
	 */
	public static function forget() {
		delete_option( self::OPTION );
		delete_transient( self::MANIFEST_KEY );
		delete_option( 'appconnect_manifest_last' );
	}

	/**
	 * Re-read the manifest now (the "Refresh" button).
	 */
	public static function refresh() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'agenekt' ), 403 );
		}
		check_admin_referer( 'appconnect_refresh' );
		$manifest = self::manifest( true );
		self::finish( $manifest ? 'refreshed' : 'refresh_failed' );
	}

	/* ------------------------------------------------------------------ */
	/* API client                                                          */
	/* ------------------------------------------------------------------ */

	/**
	 * Call the site API.
	 *
	 * @param string     $method HTTP method.
	 * @param string     $path   Path under /api/partner/v1/site (e.g. "/contacts").
	 * @param array|null $body   JSON body.
	 * @param string     $key    Key to use instead of the stored one.
	 * @return array{ok:bool,status:int,data:mixed,error:string,retry:bool}
	 */
	public static function request( $method, $path, $body = null, $key = '' ) {
		$stored = '' === $key;
		$key    = $stored ? self::key() : $key;
		if ( '' === $key ) {
			return array(
				'ok'     => false,
				'status' => 0,
				'data'   => null,
				'error'  => __( 'This site is not connected.', 'agenekt' ),
				'retry'  => false,
			);
		}
		$args = array(
			'method'  => $method,
			'timeout' => 15,
			'headers' => array(
				'Authorization'        => 'Bearer ' . $key,
				'Content-Type'         => 'application/json',
				'X-AppConnect-Version' => APPCONNECT_VERSION,
			),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}
		$res = wp_remote_request( AppConnect_Settings::app_url() . '/api/partner/v1/site' . $path, $args );
		if ( is_wp_error( $res ) ) {
			return array(
				'ok'     => false,
				'status' => 0,
				'data'   => null,
				'error'  => $res->get_error_message(),
				'retry'  => true,
			);
		}
		$status = (int) wp_remote_retrieve_response_code( $res );
		$json   = json_decode( wp_remote_retrieve_body( $res ), true );
		$ok     = $status >= 200 && $status < 300 && is_array( $json ) && ! empty( $json['ok'] );

		// The key was revoked in the app (Settings → Websites → Disconnect).
		if ( 401 === $status && $stored ) {
			update_option( 'appconnect_revoked', time(), false );
		}

		return array(
			'ok'     => $ok,
			'status' => $status,
			'data'   => $ok && isset( $json['data'] ) ? $json['data'] : null,
			'error'  => $ok ? '' : ( is_array( $json ) && isset( $json['error'] ) ? (string) $json['error'] : sprintf( /* translators: %d: HTTP status. */ __( 'The app answered %d.', 'agenekt' ), $status ) ),
			'retry'  => ! $ok && ( 0 === $status || 429 === $status || $status >= 500 ),
		);
	}

	/**
	 * What the workspace has: modules and the items to pick from.
	 *
	 * Cached for ten minutes; the last good copy is kept so the editors still
	 * work while the app cannot be reached.
	 *
	 * @param bool $force Skip the cache.
	 * @return array|null
	 */
	public static function manifest( $force = false ) {
		if ( ! self::is_connected() ) {
			return null;
		}
		if ( ! $force ) {
			$cached = get_transient( self::MANIFEST_KEY );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}
		$res = self::request( 'GET', '/manifest' );
		if ( $res['ok'] && is_array( $res['data'] ) ) {
			delete_option( 'appconnect_revoked' );
			set_transient( self::MANIFEST_KEY, $res['data'], self::MANIFEST_TTL );
			update_option( 'appconnect_manifest_last', $res['data'], false );
			if ( ! empty( $res['data']['workspace'] ) ) {
				$data              = self::data();
				$data['workspace'] = $res['data']['workspace'];
				update_option( self::OPTION, $data, false );
			}
			return $res['data'];
		}
		$last = get_option( 'appconnect_manifest_last' );
		if ( is_array( $last ) ) {
			// Try again in a minute rather than on every page load.
			set_transient( self::MANIFEST_KEY, $last, MINUTE_IN_SECONDS );
			return $last;
		}
		return null;
	}

	/**
	 * Items of one kind from the manifest (forms, surveys, calendars, …).
	 *
	 * @param string $kind Manifest items key.
	 * @return array[]
	 */
	public static function items( $kind ) {
		$manifest = self::manifest();
		return isset( $manifest['items'][ $kind ] ) && is_array( $manifest['items'][ $kind ] ) ? $manifest['items'][ $kind ] : array();
	}

	/**
	 * Whether a module is switched on for the workspace. When the manifest is
	 * unknown (not connected) everything stays available, as before.
	 *
	 * @param string $module Module key from the manifest.
	 * @return bool
	 */
	public static function module_active( $module ) {
		$manifest = self::manifest();
		if ( ! is_array( $manifest ) || empty( $manifest['modules'] ) ) {
			return true;
		}
		foreach ( (array) $manifest['modules'] as $m ) {
			if ( isset( $m['key'] ) && $module === $m['key'] ) {
				return ! empty( $m['active'] );
			}
		}
		return true;
	}
}
