<?php
/**
 * Block editor (Gutenberg) blocks. Each block is rendered on the server by
 * the same functions the shortcodes use.
 *
 * @package AppConnect
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Block registration.
 */
class AppConnect_Blocks {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_filter( 'block_categories_all', array( __CLASS__, 'category' ) );
	}

	/**
	 * Block category.
	 *
	 * @param array $categories Existing categories.
	 * @return array
	 */
	public static function category( $categories ) {
		array_unshift(
			$categories,
			array(
				'slug'  => 'appconnect',
				'title' => AppConnect_Settings::brand_name(),
			)
		);
		return $categories;
	}

	/**
	 * Register the editor script and the blocks.
	 */
	public static function register() {
		wp_register_script(
			'appconnect-blocks',
			APPCONNECT_URL . 'assets/js/blocks.js',
			array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render', 'wp-i18n', 'wp-api-fetch' ),
			APPCONNECT_VERSION,
			true
		);
		wp_localize_script(
			'appconnect-blocks',
			'AppConnectBlocks',
			array(
				'brand'     => AppConnect_Settings::brand_name(),
				'workspace' => AppConnect_Settings::get( 'workspace' ),
				'connected' => AppConnect_Connection::is_connected(),
				'types'     => array_map(
					function ( $t ) {
						return $t['label'];
					},
					AppConnect_Embeds::page_types()
				),
			)
		);
		wp_set_script_translations( 'appconnect-blocks', 'agenekt', APPCONNECT_DIR . 'languages' );

		$common = array(
			'editor_script' => 'appconnect-blocks',
			'style'         => 'appconnect',
			'category'      => 'appconnect',
		);

		register_block_type(
			'appconnect/form',
			$common + array(
				'attributes'      => array(
					'form'   => array(
						'type'    => 'string',
						'default' => '',
					),
					'mode'   => array(
						'type'    => 'string',
						'default' => 'inline',
					),
					'height' => array(
						'type'    => 'string',
						'default' => 'auto',
					),
				),
				'render_callback' => function ( $a ) {
					return AppConnect_Embeds::render_form( $a );
				},
			)
		);

		register_block_type(
			'appconnect/embed',
			$common + array(
				'attributes'      => array(
					'type'   => array(
						'type'    => 'string',
						'default' => 'funnel',
					),
					'url'    => array(
						'type'    => 'string',
						'default' => '',
					),
					'height' => array(
						'type'    => 'string',
						'default' => 'auto',
					),
					'title'  => array(
						'type'    => 'string',
						'default' => '',
					),
				),
				'render_callback' => function ( $a ) {
					return AppConnect_Embeds::render_embed( $a );
				},
			)
		);

		register_block_type(
			'appconnect/chat',
			$common + array(
				'attributes'      => array(
					'widget' => array(
						'type'    => 'string',
						'default' => '',
					),
					'height' => array(
						'type'    => 'number',
						'default' => 600,
					),
				),
				'render_callback' => function ( $a ) {
					// The editor preview is a REST request: the chat script only
					// runs on the live page, so show a hint instead of an empty box.
					if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
						return AppConnect_Embeds::editor_notice( __( 'the chat appears here on the live page.', 'agenekt' ) );
					}
					return AppConnect_Chat::render_inline( $a );
				},
			)
		);

		register_block_type(
			'appconnect/qr',
			$common + array(
				'attributes'      => array(
					'url'      => array(
						'type'    => 'string',
						'default' => '',
					),
					'size'     => array(
						'type'    => 'number',
						'default' => 200,
					),
					'color'    => array(
						'type'    => 'string',
						'default' => '#0B1020',
					),
					'label'    => array(
						'type'    => 'string',
						'default' => '',
					),
					'download' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
				'render_callback' => function ( $a ) {
					return AppConnect_Embeds::render_qr( $a );
				},
			)
		);

		register_block_type(
			'appconnect/support',
			$common + array(
				'attributes'      => array(
					'title'   => array(
						'type'    => 'string',
						'default' => __( 'How can we help?', 'agenekt' ),
					),
					'button'  => array(
						'type'    => 'string',
						'default' => __( 'Send request', 'agenekt' ),
					),
					'phone'   => array(
						'type'    => 'boolean',
						'default' => false,
					),
					'company' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
				'render_callback' => function ( $a ) {
					$a['phone']   = empty( $a['phone'] ) ? '0' : '1';
					$a['company'] = empty( $a['company'] ) ? '0' : '1';
					return AppConnect_Support::render_support( $a );
				},
			)
		);

		register_block_type(
			'appconnect/reviews',
			$common + array(
				'attributes'      => array(
					'widget' => array(
						'type'    => 'string',
						'default' => '',
					),
				),
				'render_callback' => function ( $a ) {
					return AppConnect_Support::render_reviews( $a );
				},
			)
		);
	}
}
