<?php
/**
 * Front-end embeds: forms, pages (funnels, stores, webinars, surveys,
 * quizzes, booking) and QR codes. Every block, shortcode and Elementor
 * widget calls the render functions here, so all three always produce
 * the same markup.
 *
 * @package Agenekt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Embed renderers and shortcodes.
 */
class Agenekt_Embeds {

	/**
	 * Form script handles waiting to be printed, with their data attributes.
	 *
	 * @var array
	 */
	private static $form_scripts = array();

	/**
	 * Page types that can be embedded, with the iframe permissions each needs.
	 *
	 * @return array
	 */
	public static function page_types() {
		return array(
			'funnel'  => array(
				'label' => __( 'Funnel or website page', 'agenekt' ),
				'allow' => 'payment; clipboard-write',
			),
			'store'   => array(
				'label' => __( 'Store', 'agenekt' ),
				'allow' => 'payment; clipboard-write',
			),
			'webinar' => array(
				'label' => __( 'Webinar', 'agenekt' ),
				'allow' => 'camera; microphone; autoplay; fullscreen; clipboard-write',
			),
			'survey'  => array(
				'label' => __( 'Survey', 'agenekt' ),
				'allow' => 'clipboard-write',
			),
			'quiz'    => array(
				'label' => __( 'Quiz', 'agenekt' ),
				'allow' => 'clipboard-write',
			),
			'booking' => array(
				'label' => __( 'Booking calendar', 'agenekt' ),
				'allow' => 'payment; clipboard-write',
			),
			'page'    => array(
				'label' => __( 'Other page', 'agenekt' ),
				'allow' => 'clipboard-write',
			),
		);
	}

	/**
	 * Hooks.
	 */
	/**
	 * Register a shortcode as agenekt_{name}.
	 *
	 * @param string   $name     Shortcode name without prefix.
	 * @param callable $callback Renderer.
	 */
	public static function add_shortcode( $name, $callback ) {
		add_shortcode( 'agenekt_' . $name, $callback );
	}

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_assets' ) );
		add_filter( 'script_loader_tag', array( __CLASS__, 'form_script_attributes' ), 10, 2 );

		self::add_shortcode( 'form', array( __CLASS__, 'shortcode_form' ) );
		self::add_shortcode( 'embed', array( __CLASS__, 'shortcode_embed' ) );
		self::add_shortcode( 'qr', array( __CLASS__, 'shortcode_qr' ) );

		// One-word aliases, so a shortcode reads like what it embeds.
		foreach ( array( 'funnel', 'store', 'webinar', 'survey', 'quiz', 'booking' ) as $type ) {
			if ( 'page' === $type ) {
				continue;
			}
			self::add_shortcode(
				$type,
				function ( $atts ) use ( $type ) {
					$atts         = is_array( $atts ) ? $atts : array();
					$atts['type'] = $type;
					return Agenekt_Embeds::shortcode_embed( $atts );
				}
			);
		}
	}

	/**
	 * Register (not enqueue) the shared assets. They are enqueued only by
	 * the embeds that need them, so pages without an embed load nothing.
	 */
	public static function register_assets() {
		wp_register_style( 'agenekt', AGENEKT_URL . 'assets/css/agenekt.css', array(), AGENEKT_VERSION );
		wp_register_script(
			'agenekt-frame',
			AGENEKT_URL . 'assets/js/agenekt-frame.js',
			array(),
			AGENEKT_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_register_script( 'agenekt-qrcode-lib', AGENEKT_URL . 'assets/js/vendor/qrcode.js', array(), '1.4.4', true );
		wp_register_script( 'agenekt-qr', AGENEKT_URL . 'assets/js/agenekt-qr.js', array( 'agenekt-qrcode-lib' ), AGENEKT_VERSION, true );
	}

	/**
	 * Make sure assets are registered even when a render runs before
	 * wp_enqueue_scripts (for example inside the block editor preview).
	 */
	private static function ensure_registered() {
		if ( ! wp_script_is( 'agenekt-frame', 'registered' ) ) {
			self::register_assets();
		}
	}

	/**
	 * A short notice for people who can edit the page; nothing for visitors.
	 *
	 * @param string $message Message.
	 * @return string
	 */
	public static function editor_notice( $message ) {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return '';
		}
		return '<div class="agenekt-notice">' . esc_html( Agenekt_Settings::brand_name() . ': ' . $message ) . '</div>';
	}

	/**
	 * Turn a full URL or a path into a safe https URL on an allowed host.
	 *
	 * @param string $value URL or path.
	 * @return string Empty string when the URL is not allowed.
	 */
	public static function resolve_url( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '';
		}
		if ( 0 === strpos( $value, '/' ) && 0 !== strpos( $value, '//' ) ) {
			$value = Agenekt_Settings::app_url() . $value;
		}
		$url = esc_url_raw( $value, array( 'https' ) );
		if ( '' === $url ) {
			return '';
		}
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( '' === $host || ! in_array( $host, Agenekt_Settings::allowed_hosts(), true ) ) {
			return '';
		}
		return $url;
	}

	/**
	 * Height value: "auto" or a number of pixels between 100 and 5000.
	 *
	 * @param mixed $height Raw height.
	 * @param int   $fallback Default pixels.
	 * @return array{auto:bool,px:int}
	 */
	private static function height( $height, $fallback ) {
		$height = strtolower( trim( (string) $height ) );
		if ( '' === $height || 'auto' === $height ) {
			return array(
				'auto' => true,
				'px'   => $fallback,
			);
		}
		$px = (int) $height;
		return array(
			'auto' => false,
			'px'   => max( 100, min( 5000, $px ? $px : $fallback ) ),
		);
	}

	/**
	 * Build an auto-resizing iframe.
	 *
	 * @param string $src   Frame URL.
	 * @param string $title Accessible title.
	 * @param array  $h     Height from height().
	 * @param string $allow Permissions policy.
	 * @param string $class Extra class.
	 * @return string
	 */
	private static function frame( $src, $title, $h, $allow, $class ) {
		self::ensure_registered();
		wp_enqueue_style( 'agenekt' );
		wp_enqueue_script( 'agenekt-frame' );

		$origin = wp_parse_url( $src, PHP_URL_SCHEME ) . '://' . wp_parse_url( $src, PHP_URL_HOST );
		$port   = wp_parse_url( $src, PHP_URL_PORT );
		if ( $port ) {
			$origin .= ':' . (int) $port;
		}

		return sprintf(
			'<div class="agenekt-embed %1$s"><iframe class="agenekt-frame" src="%2$s" title="%3$s" loading="lazy" allow="%4$s" style="height:%5$dpx" data-agenekt-origin="%6$s" data-agenekt-auto="%7$s" referrerpolicy="strict-origin-when-cross-origin"></iframe></div>',
			esc_attr( $class ),
			esc_url( $src ),
			esc_attr( $title ),
			esc_attr( $allow ),
			(int) $h['px'],
			esc_attr( $origin ),
			$h['auto'] ? '1' : '0'
		);
	}

	/* ------------------------------------------------------------------ */
	/* Forms                                                               */
	/* ------------------------------------------------------------------ */

	/**
	 * The language the form should be shown in.
	 *
	 * An explicit lang="" attribute wins. Otherwise the language of the page
	 * being viewed: WPML, then Polylang, then the site language. English
	 * returns '' so English pages keep the form exactly as authored; any other
	 * language is sent to the workspace, which shows the form's labels, options,
	 * buttons and messages in that language.
	 *
	 * @param string $explicit The shortcode/block lang attribute.
	 * @return string A language code such as "fr", "pt-br" or "zh-hans", or ''.
	 */
	public static function page_language( $explicit = '' ) {
		$lang = is_string( $explicit ) ? trim( $explicit ) : '';
		if ( '' === $lang ) {
			$wpml = apply_filters( 'wpml_current_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.
			if ( is_string( $wpml ) && '' !== $wpml && 'all' !== $wpml ) {
				$lang = $wpml;
			} elseif ( function_exists( 'pll_current_language' ) ) {
				$pll  = pll_current_language( 'locale' );
				$lang = is_string( $pll ) ? $pll : '';
			}
		}
		if ( '' === $lang ) {
			$lang = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
		}
		$lang = strtolower( str_replace( '_', '-', preg_replace( '/[^A-Za-z_-]/', '', (string) $lang ) ) );
		if ( '' === $lang || 'en' === $lang || 0 === strpos( $lang, 'en-' ) ) {
			return '';
		}
		return substr( $lang, 0, 20 );
	}

	/**
	 * Render a form.
	 *
	 * @param array $args {form, workspace, mode, trigger, delay, scroll, label, position, color, height}.
	 * @return string
	 */
	public static function render_form( $args ) {
		$args = wp_parse_args(
			$args,
			array(
				'form'      => '',
				'workspace' => '',
				'mode'      => 'inline',
				'trigger'   => '',
				'delay'     => '',
				'scroll'    => '',
				'label'     => '',
				'position'  => '',
				'color'     => '',
				'height'    => 'auto',
				'lang'      => '',
			)
		);

		$form      = Agenekt_Settings::slug( $args['form'] );
		$lang      = self::page_language( $args['lang'] );
		$workspace = Agenekt_Settings::slug( $args['workspace'] ? $args['workspace'] : Agenekt_Settings::get( 'workspace' ) );

		if ( '' === $form ) {
			return self::editor_notice( __( 'choose a form to show here.', 'agenekt' ) );
		}
		if ( '' === $workspace ) {
			return self::editor_notice( __( 'add your workspace in the plugin settings to show this form.', 'agenekt' ) );
		}

		$mode = in_array( $args['mode'], array( 'inline', 'popup', 'slide', 'button' ), true ) ? $args['mode'] : 'inline';
		$app  = Agenekt_Settings::app_url();

		// Inline forms are an iframe placed exactly where the block is.
		if ( 'inline' === $mode ) {
			$src = $app . '/form/' . rawurlencode( $workspace ) . '/' . rawurlencode( $form ) . '?embed=1';
			if ( '' !== $lang ) {
				$src .= '&lang=' . rawurlencode( $lang );
			}
			return self::frame( $src, __( 'Form', 'agenekt' ), self::height( $args['height'], 640 ), 'clipboard-write', 'agenekt-embed--form' );
		}

		// Popups, slide-ins and launcher buttons use the app's own embed
		// script, which reads the form's saved display settings.
		$attrs = array(
			'data-workspace' => $workspace,
			'data-form'      => $form,
			'data-mode'      => $mode,
		);
		if ( '' !== $lang ) {
			$attrs['data-lang'] = $lang;
		}
		if ( in_array( $args['trigger'], array( 'click', 'delay', 'scroll', 'exit' ), true ) ) {
			$attrs['data-trigger'] = $args['trigger'];
		}
		if ( '' !== (string) $args['delay'] ) {
			$attrs['data-delay'] = (string) absint( $args['delay'] );
		}
		if ( '' !== (string) $args['scroll'] ) {
			$attrs['data-scroll'] = (string) min( 100, absint( $args['scroll'] ) );
		}
		if ( '' !== $args['label'] ) {
			$attrs['data-label'] = sanitize_text_field( $args['label'] );
		}
		if ( in_array( $args['position'], array( 'left', 'right' ), true ) ) {
			$attrs['data-position'] = $args['position'];
		}
		$color = sanitize_hex_color( $args['color'] );
		if ( $color ) {
			$attrs['data-color'] = $color;
		}

		$handle = 'agenekt-form-' . substr( md5( $workspace . '/' . $form . '/' . $mode . '/' . $lang ), 0, 10 );
		if ( ! isset( self::$form_scripts[ $handle ] ) ) {
			self::$form_scripts[ $handle ] = $attrs;
			wp_enqueue_script(
				$handle,
				$app . '/form-embed.js',
				array(),
				null, // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- served by the app, which versions it.
				array(
					'in_footer' => true,
					'strategy'  => 'async',
				)
			);
		}

		// Popups have no on-page footprint, except a hint inside the editor.
		if ( ! ( ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || is_admin() ) ) {
			return '';
		}
		$hints = array(
			'popup'  => __( 'this form opens as a popup on the live page.', 'agenekt' ),
			'slide'  => __( 'this form slides in on the live page.', 'agenekt' ),
			'button' => __( 'this form opens from a floating button on the live page.', 'agenekt' ),
		);
		return self::editor_notice( $hints[ $mode ] );
	}

	/**
	 * Add the data attributes to the form embed script tags.
	 *
	 * @param string $tag    Script tag HTML.
	 * @param string $handle Script handle.
	 * @return string
	 */
	public static function form_script_attributes( $tag, $handle ) {
		if ( empty( self::$form_scripts[ $handle ] ) ) {
			return $tag;
		}
		$extra = '';
		foreach ( self::$form_scripts[ $handle ] as $name => $value ) {
			$extra .= ' ' . esc_attr( $name ) . '="' . esc_attr( $value ) . '"';
		}
		return preg_replace( '/<script\b/', '<script' . $extra, $tag, 1 );
	}

	/**
	 * [agenekt_form form="contact" mode="inline|popup|slide|button"]
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function shortcode_form( $atts ) {
		return self::render_form(
			shortcode_atts(
				array(
					'form'      => '',
					'workspace' => '',
					'mode'      => 'inline',
					'trigger'   => '',
					'delay'     => '',
					'scroll'    => '',
					'label'     => '',
					'position'  => '',
					'color'     => '',
					'height'    => 'auto',
					'lang'      => '',
				),
				$atts,
				'agenekt_form'
			)
		);
	}

	/* ------------------------------------------------------------------ */
	/* Pages: funnels, stores, webinars, surveys, quizzes, booking         */
	/* ------------------------------------------------------------------ */

	/**
	 * Render an embedded page.
	 *
	 * @param array $args {type, url, height, title}.
	 * @return string
	 */
	public static function render_embed( $args ) {
		$args  = wp_parse_args(
			$args,
			array(
				'type'   => 'page',
				'url'    => '',
				'height' => 'auto',
				'title'  => '',
			)
		);
		$types = self::page_types();
		$type  = isset( $types[ $args['type'] ] ) ? $args['type'] : 'page';

		if ( '' === trim( (string) $args['url'] ) ) {
			/* translators: %s: kind of page, e.g. "Survey". */
			return self::editor_notice( sprintf( __( 'paste the link of the %s to show here.', 'agenekt' ), strtolower( $types[ $type ]['label'] ) ) );
		}

		$src = self::resolve_url( $args['url'] );
		if ( '' === $src ) {
			return self::editor_notice( __( 'this link is not on your app address or an allowed domain, so it was not embedded. Check the link, or add its domain under Settings → Allowed domains.', 'agenekt' ) );
		}

		$title = '' !== $args['title'] ? sanitize_text_field( $args['title'] ) : $types[ $type ]['label'];
		return self::frame( $src, $title, self::height( $args['height'], 800 ), $types[ $type ]['allow'], 'agenekt-embed--' . $type );
	}

	/**
	 * [agenekt_embed type="survey" url="https://…" height="auto"]
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function shortcode_embed( $atts ) {
		return self::render_embed(
			shortcode_atts(
				array(
					'type'   => 'page',
					'url'    => '',
					'height' => 'auto',
					'title'  => '',
				),
				$atts,
				'agenekt_embed'
			)
		);
	}

	/* ------------------------------------------------------------------ */
	/* QR codes                                                            */
	/* ------------------------------------------------------------------ */

	/**
	 * Render a QR code (drawn in the browser, no external request).
	 *
	 * @param array $args {url, size, color, background, label, download}.
	 * @return string
	 */
	public static function render_qr( $args ) {
		$args = wp_parse_args(
			$args,
			array(
				'url'        => '',
				'size'       => 200,
				'color'      => '#0B1020',
				'background' => '#FFFFFF',
				'label'      => '',
				'download'   => 0,
			)
		);

		$text = trim( (string) $args['url'] );
		if ( '' === $text ) {
			$text = is_singular() ? get_permalink() : home_url( '/' );
		}
		$text = esc_url_raw( $text );
		if ( '' === $text ) {
			return self::editor_notice( __( 'the QR code needs a valid link.', 'agenekt' ) );
		}

		self::ensure_registered();
		wp_enqueue_style( 'agenekt' );
		wp_enqueue_script( 'agenekt-qr' );

		$size  = max( 64, min( 1024, absint( $args['size'] ) ) );
		$color = sanitize_hex_color( $args['color'] );
		$bg    = sanitize_hex_color( $args['background'] );
		$label = sanitize_text_field( $args['label'] );
		$dl    = filter_var( $args['download'], FILTER_VALIDATE_BOOLEAN );

		$html  = '<figure class="agenekt-qr" style="width:' . (int) $size . 'px">';
		$html .= sprintf(
			'<div class="agenekt-qr__code" role="img" aria-label="%1$s" data-text="%2$s" data-size="%3$d" data-color="%4$s" data-bg="%5$s"></div>',
			/* translators: %s: link encoded in the QR code. */
			esc_attr( sprintf( __( 'QR code for %s', 'agenekt' ), $text ) ),
			esc_attr( $text ),
			(int) $size,
			esc_attr( $color ? $color : '#0B1020' ),
			esc_attr( $bg ? $bg : '#FFFFFF' )
		);
		if ( '' !== $label ) {
			$html .= '<figcaption class="agenekt-qr__label">' . esc_html( $label ) . '</figcaption>';
		}
		if ( $dl ) {
			$html .= '<a class="agenekt-qr__download" href="#" download="qr-code.svg">' . esc_html__( 'Download QR code', 'agenekt' ) . '</a>';
		}
		$html .= '</figure>';
		return $html;
	}

	/**
	 * [agenekt_qr url="" size="200" label="Scan me" download="1"]
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function shortcode_qr( $atts ) {
		return self::render_qr(
			shortcode_atts(
				array(
					'url'        => '',
					'size'       => 200,
					'color'      => '#0B1020',
					'background' => '#FFFFFF',
					'label'      => '',
					'download'   => 0,
				),
				$atts,
				'agenekt_qr'
			)
		);
	}
}
