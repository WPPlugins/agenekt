<?php
/**
 * The support request form and the reviews widget, plus the REST routes the
 * editors and the form use.
 *
 * - [appconnect_support] / Support form block: a ticket in the workspace's
 *   Support Hub. The visitor posts to THIS site, which forwards the request
 *   with the site key, so no key or app address appears in the page.
 * - [appconnect_reviews widget="rw_…"] / Reviews block: the workspace's
 *   review widget (read-only public key, safe in page source).
 *
 * @package AppConnect
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Support form, reviews widget and REST routes.
 */
class AppConnect_Support {

	const PER_MINUTE = 3;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_shortcode( 'appconnect_support', array( __CLASS__, 'shortcode_support' ) );
		add_shortcode( 'appconnect_reviews', array( __CLASS__, 'shortcode_reviews' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
	}

	/**
	 * Register (not enqueue) the front-end script; it loads only where a form is.
	 */
	public static function register_assets() {
		wp_register_script( 'appconnect-support', APPCONNECT_URL . 'assets/js/appconnect-support.js', array(), APPCONNECT_VERSION, true );
	}

	/**
	 * REST routes.
	 */
	public static function routes() {
		register_rest_route(
			'appconnect/v1',
			'/support',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'submit' ),
				'permission_callback' => '__return_true', // Public on purpose: visitors send support requests. Honeypot, timing and a per-visitor rate limit below.
			)
		);
		register_rest_route(
			'appconnect/v1',
			'/manifest',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'manifest' ),
				'permission_callback' => function () {
					return current_user_can( 'edit_posts' );
				},
				'args'                => array(
					'refresh' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);
	}

	/**
	 * What the editors' pickers list (editors only).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function manifest( $request ) {
		if ( ! AppConnect_Connection::is_connected() ) {
			return new WP_REST_Response( array( 'connected' => false ), 200 );
		}
		$manifest = AppConnect_Connection::manifest( (bool) $request->get_param( 'refresh' ) );
		return new WP_REST_Response(
			array(
				'connected' => true,
				'workspace' => AppConnect_Connection::workspace(),
				'modules'   => isset( $manifest['modules'] ) ? $manifest['modules'] : array(),
				'items'     => isset( $manifest['items'] ) ? $manifest['items'] : array(),
			),
			200
		);
	}

	/**
	 * Visitor's IP address, as WordPress sees it.
	 *
	 * @return string
	 */
	private static function visitor_ip() {
		return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	}

	/**
	 * A support request from the form.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function submit( $request ) {
		$p = $request->get_json_params();
		$p = is_array( $p ) ? $p : $request->get_body_params();

		// Bots fill the hidden field or submit faster than a person can type.
		$started = isset( $p['started'] ) ? (int) $p['started'] : 0;
		if ( ! empty( $p['website_url'] ) || ( $started > 0 && ( time() * 1000 - $started ) < 2500 ) ) {
			return new WP_REST_Response( array( 'ok' => true, 'reference' => 'TICK-' . strtoupper( wp_generate_password( 6, false, false ) ) ), 200 ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		}

		$ip     = self::visitor_ip();
		$bucket = 'appconnect_sup_' . md5( $ip );
		$count  = (int) get_transient( $bucket );
		if ( $count >= self::PER_MINUTE ) {
			return new WP_REST_Response( array( 'ok' => false, 'error' => __( 'Too many requests. Wait a minute and try again.', 'agenekt' ) ), 429 ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		}
		set_transient( $bucket, $count + 1, MINUTE_IN_SECONDS );

		if ( ! AppConnect_Connection::is_connected() ) {
			return new WP_REST_Response( array( 'ok' => false, 'error' => __( 'Support requests are not available right now. Please email us instead.', 'agenekt' ) ), 503 ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		}

		$field = function ( $key, $max ) use ( $p ) {
			return isset( $p[ $key ] ) ? substr( sanitize_textarea_field( (string) $p[ $key ] ), 0, $max ) : '';
		};
		$body  = array(
			'name'      => $field( 'name', 200 ),
			'email'     => sanitize_email( isset( $p['email'] ) ? (string) $p['email'] : '' ),
			'subject'   => $field( 'subject', 200 ),
			'message'   => $field( 'message', 5000 ),
			'phone'     => $field( 'phone', 50 ),
			'company'   => $field( 'company', 200 ),
			'sourceUrl' => isset( $p['sourceUrl'] ) ? esc_url_raw( (string) $p['sourceUrl'] ) : '',
			'language'  => substr( get_locale(), 0, 10 ),
			'visitorIp' => $ip,
		);

		$res = AppConnect_Connection::request( 'POST', '/support-tickets', $body );
		if ( ! $res['ok'] ) {
			$status = $res['status'] >= 400 && $res['status'] < 500 ? $res['status'] : 503;
			$error  = 400 === $res['status'] && '' !== $res['error'] ? $res['error'] : __( 'Your request could not be sent just now. Please try again in a moment.', 'agenekt' );
			return new WP_REST_Response( array( 'ok' => false, 'error' => $error ), $status ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		}
		return new WP_REST_Response(
			array(
				'ok'        => true,
				'reference' => isset( $res['data']['reference'] ) ? $res['data']['reference'] : '',
			),
			200
		);
	}

	/**
	 * The support form.
	 *
	 * @param array $atts Attributes: title, button, phone (0/1), company (0/1).
	 * @return string
	 */
	public static function render_support( $atts ) {
		$a = shortcode_atts(
			array(
				'title'   => __( 'How can we help?', 'agenekt' ),
				'button'  => __( 'Send request', 'agenekt' ),
				'phone'   => '0',
				'company' => '0',
			),
			(array) $atts,
			'appconnect_support'
		);
		if ( ! AppConnect_Connection::is_connected() ) {
			return current_user_can( 'manage_options' ) ? AppConnect_Embeds::editor_notice( __( 'connect this site on the AppConnect settings screen to receive support requests.', 'agenekt' ) ) : '';
		}
		wp_enqueue_script( 'appconnect-support' );
		wp_enqueue_style( 'appconnect' );
		wp_localize_script(
			'appconnect-support',
			'AppConnectSupport',
			array(
				'endpoint' => esc_url_raw( rest_url( 'appconnect/v1/support' ) ),
				/* translators: %s: ticket reference, e.g. TICK-1A2B3C. */
				'sent'     => __( 'Thank you — your request was received. Your reference is %s. We have emailed you a copy.', 'agenekt' ),
				'error'    => __( 'Your request could not be sent. Please try again.', 'agenekt' ),
				'sending'  => __( 'Sending…', 'agenekt' ),
			)
		);
		$id = 'appconnect-support-' . wp_unique_id();
		ob_start();
		?>
		<form class="appconnect-support" id="<?php echo esc_attr( $id ); ?>" novalidate>
			<?php if ( '' !== $a['title'] ) : ?>
				<h3 class="appconnect-support__title"><?php echo esc_html( $a['title'] ); ?></h3>
			<?php endif; ?>
			<p class="appconnect-support__row">
				<label for="<?php echo esc_attr( $id ); ?>-name"><?php esc_html_e( 'Your name', 'agenekt' ); ?> *</label>
				<input type="text" id="<?php echo esc_attr( $id ); ?>-name" name="name" required autocomplete="name" maxlength="200" />
			</p>
			<p class="appconnect-support__row">
				<label for="<?php echo esc_attr( $id ); ?>-email"><?php esc_html_e( 'Email', 'agenekt' ); ?> *</label>
				<input type="email" id="<?php echo esc_attr( $id ); ?>-email" name="email" required autocomplete="email" maxlength="254" />
			</p>
			<?php if ( '1' === (string) $a['phone'] ) : ?>
				<p class="appconnect-support__row">
					<label for="<?php echo esc_attr( $id ); ?>-phone"><?php esc_html_e( 'Phone', 'agenekt' ); ?></label>
					<input type="tel" id="<?php echo esc_attr( $id ); ?>-phone" name="phone" autocomplete="tel" maxlength="50" />
				</p>
			<?php endif; ?>
			<?php if ( '1' === (string) $a['company'] ) : ?>
				<p class="appconnect-support__row">
					<label for="<?php echo esc_attr( $id ); ?>-company"><?php esc_html_e( 'Company', 'agenekt' ); ?></label>
					<input type="text" id="<?php echo esc_attr( $id ); ?>-company" name="company" autocomplete="organization" maxlength="200" />
				</p>
			<?php endif; ?>
			<p class="appconnect-support__row">
				<label for="<?php echo esc_attr( $id ); ?>-subject"><?php esc_html_e( 'Subject', 'agenekt' ); ?></label>
				<input type="text" id="<?php echo esc_attr( $id ); ?>-subject" name="subject" maxlength="200" />
			</p>
			<p class="appconnect-support__row">
				<label for="<?php echo esc_attr( $id ); ?>-message"><?php esc_html_e( 'How can we help?', 'agenekt' ); ?> *</label>
				<textarea id="<?php echo esc_attr( $id ); ?>-message" name="message" rows="6" required maxlength="5000"></textarea>
			</p>
			<p class="appconnect-hp" aria-hidden="true">
				<label><?php esc_html_e( 'Leave this empty', 'agenekt' ); ?> <input type="text" name="website_url" tabindex="-1" autocomplete="off" /></label>
			</p>
			<p class="appconnect-support__actions">
				<button type="submit" class="appconnect-support__button"><?php echo esc_html( $a['button'] ); ?></button>
			</p>
			<div class="appconnect-support__status" role="status" aria-live="polite"></div>
		</form>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Shortcode wrapper.
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function shortcode_support( $atts ) {
		return self::render_support( $atts );
	}

	/**
	 * The reviews widget.
	 *
	 * @param array $atts Attributes: widget (rw_…).
	 * @return string
	 */
	public static function render_reviews( $atts ) {
		$a      = shortcode_atts( array( 'widget' => '' ), (array) $atts, 'appconnect_reviews' );
		$widget = AppConnect_Settings::token( $a['widget'] );
		if ( 0 !== strpos( $widget, 'rw_' ) ) {
			return current_user_can( 'edit_posts' ) ? AppConnect_Embeds::editor_notice( __( 'choose a reviews widget.', 'agenekt' ) ) : '';
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return AppConnect_Embeds::editor_notice( __( 'your reviews appear here on the live page.', 'agenekt' ) );
		}
		wp_enqueue_script( 'appconnect-reviews', AppConnect_Settings::app_url() . '/widgets/appconnect-reviews.js', array(), APPCONNECT_VERSION, array( 'in_footer' => true, 'strategy' => 'async' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		return '<div class="appconnect-reviews" data-appconnect-reviews="' . esc_attr( $widget ) . '"></div>';
	}

	/**
	 * Shortcode wrapper.
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function shortcode_reviews( $atts ) {
		return self::render_reviews( $atts );
	}
}
