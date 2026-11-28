<?php
/**
 * The AppConnect Elementor widgets. Each one calls the same renderer as the
 * matching block and shortcode.
 *
 * @package AppConnect
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Elementor\Controls_Manager;

/**
 * Form widget.
 */
class AppConnect_Elementor_Form extends AppConnect_Elementor_Base {

	/** @return string */
	public function get_name() {
		return 'appconnect-form';
	}

	/** @return string */
	public function get_title() {
		return esc_html__( 'Form', 'agenekt' );
	}

	/** @return string */
	public function get_icon() {
		return 'eicon-form-horizontal';
	}

	/** @return string[] */
	public function get_keywords() {
		return array( 'form', 'lead', 'appconnect' );
	}

	/** Controls. */
	protected function register_controls() {
		$this->start_controls_section( 'content', array( 'label' => esc_html__( 'Form', 'agenekt' ) ) );
		$this->pick_control( 'form', esc_html__( 'Form', 'agenekt' ), 'forms', 'slug', esc_html__( 'Form slug', 'agenekt' ), esc_html__( 'The last part of the form link, e.g. "contact-us".', 'agenekt' ) );
		$this->add_control(
			'mode',
			array(
				'label'   => esc_html__( 'Display', 'agenekt' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'inline',
				'options' => array(
					'inline' => esc_html__( 'In the page', 'agenekt' ),
					'popup'  => esc_html__( 'Popup', 'agenekt' ),
					'slide'  => esc_html__( 'Slide-in', 'agenekt' ),
					'button' => esc_html__( 'Floating button', 'agenekt' ),
				),
			)
		);
		$this->text_control( 'height', esc_html__( 'Height', 'agenekt' ), 'auto', esc_html__( '"auto" or a height in pixels.', 'agenekt' ) );
		$this->end_controls_section();
	}

	/** Output. */
	protected function render() {
		$s = $this->get_settings_for_display();
		$html = AppConnect_Embeds::render_form(
			array(
				'form'   => $this->picked( $s, 'form' ),
				'mode'   => $s['mode'],
				'height' => $s['height'],
			)
		);
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the renderer escapes every value it outputs.
	}
}

/**
 * Page embed widget (funnel, store, webinar, survey, quiz, booking).
 */
class AppConnect_Elementor_Embed extends AppConnect_Elementor_Base {

	/** @return string */
	public function get_name() {
		return 'appconnect-embed';
	}

	/** @return string */
	public function get_title() {
		return esc_html__( 'Funnel, store, webinar, survey or quiz', 'agenekt' );
	}

	/** @return string */
	public function get_icon() {
		return 'eicon-frame-expand';
	}

	/** @return string[] */
	public function get_keywords() {
		return array( 'funnel', 'store', 'webinar', 'survey', 'quiz', 'booking', 'appconnect' );
	}

	/** Controls. */
	protected function register_controls() {
		$types = array();
		foreach ( AppConnect_Embeds::page_types() as $key => $type ) {
			$types[ $key ] = $type['label'];
		}
		$this->start_controls_section( 'content', array( 'label' => esc_html__( 'What to embed', 'agenekt' ) ) );
		$this->add_control(
			'type',
			array(
				'label'   => esc_html__( 'Type', 'agenekt' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'funnel',
				'options' => $types,
			)
		);
		$kinds = array(
			'funnel'  => 'funnels',
			'store'   => 'stores',
			'webinar' => 'webinars',
			'survey'  => 'surveys',
			'quiz'    => 'quizzes',
			'booking' => 'calendars',
		);
		foreach ( $types as $key => $label ) {
			if ( isset( $kinds[ $key ] ) ) {
				$this->pick_control( 'url', $label, $kinds[ $key ], 'url', esc_html__( 'Link', 'agenekt' ), esc_html__( 'Paste the public link from your workspace.', 'agenekt' ), array( 'type' => $key ) );
			} else {
				$this->pick_control( 'url', $label, '', 'url', esc_html__( 'Link', 'agenekt' ), esc_html__( 'Paste the public link from your workspace.', 'agenekt' ), array( 'type' => $key ) );
			}
		}
		$this->text_control( 'height', esc_html__( 'Height', 'agenekt' ), 'auto', esc_html__( '"auto" or a height in pixels.', 'agenekt' ) );
		$this->text_control( 'title', esc_html__( 'Accessible title', 'agenekt' ) );
		$this->end_controls_section();
	}

	/** Output. */
	protected function render() {
		$s = $this->get_settings_for_display();
		$html = AppConnect_Embeds::render_embed(
			array(
				'type'   => $s['type'],
				'url'    => $this->picked( $s, 'url', (string) $s['type'] ),
				'height' => $s['height'],
				'title'  => $s['title'],
			)
		);
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the renderer escapes every value it outputs.
	}
}

/**
 * Inline chat widget.
 */
class AppConnect_Elementor_Chat extends AppConnect_Elementor_Base {

	/** @return string */
	public function get_name() {
		return 'appconnect-chat';
	}

	/** @return string */
	public function get_title() {
		return esc_html__( 'Chat (inline)', 'agenekt' );
	}

	/** @return string */
	public function get_icon() {
		return 'eicon-comments';
	}

	/** @return string[] */
	public function get_keywords() {
		return array( 'chat', 'support', 'ai', 'appconnect' );
	}

	/** Controls. */
	protected function register_controls() {
		$this->start_controls_section( 'content', array( 'label' => esc_html__( 'Chat', 'agenekt' ) ) );
		$this->pick_control( 'widget', esc_html__( 'Chat widget', 'agenekt' ), 'chatWidgets', 'id', esc_html__( 'Widget ID (optional)', 'agenekt' ), esc_html__( 'Leave empty to use the widget from the plugin settings.', 'agenekt' ) );
		$this->add_control(
			'height',
			array(
				'label'   => esc_html__( 'Height (px)', 'agenekt' ),
				'type'    => Controls_Manager::NUMBER,
				'default' => 600,
				'min'     => 300,
				'max'     => 1200,
			)
		);
		$this->end_controls_section();
	}

	/** Output. */
	protected function render() {
		$s = $this->get_settings_for_display();
		if ( \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
			echo AppConnect_Embeds::editor_notice( esc_html__( 'the chat appears here on the live page.', 'agenekt' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in editor_notice().
			return;
		}
		$html = AppConnect_Chat::render_inline(
			array(
				'widget' => $this->picked( $s, 'widget' ),
				'height' => $s['height'],
			)
		);
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the renderer escapes every value it outputs.
	}
}

/**
 * QR code widget.
 */
class AppConnect_Elementor_QR extends AppConnect_Elementor_Base {

	/** @return string */
	public function get_name() {
		return 'appconnect-qr';
	}

	/** @return string */
	public function get_title() {
		return esc_html__( 'QR code', 'agenekt' );
	}

	/** @return string */
	public function get_icon() {
		return 'eicon-barcode';
	}

	/** @return string[] */
	public function get_keywords() {
		return array( 'qr', 'code', 'scan', 'appconnect' );
	}

	/** @return string[] */
	public function get_script_depends() {
		return array( 'appconnect-qr' );
	}

	/** Controls. */
	protected function register_controls() {
		$this->start_controls_section( 'content', array( 'label' => esc_html__( 'QR code', 'agenekt' ) ) );
		$this->text_control( 'url', esc_html__( 'Link', 'agenekt' ), '', esc_html__( 'Leave empty to use this page\'s address.', 'agenekt' ) );
		$this->add_control(
			'size',
			array(
				'label'   => esc_html__( 'Size (px)', 'agenekt' ),
				'type'    => Controls_Manager::NUMBER,
				'default' => 200,
				'min'     => 64,
				'max'     => 1024,
			)
		);
		$this->add_control(
			'color',
			array(
				'label'   => esc_html__( 'Color', 'agenekt' ),
				'type'    => Controls_Manager::COLOR,
				'default' => '#0B1020',
			)
		);
		$this->text_control( 'label', esc_html__( 'Caption', 'agenekt' ) );
		$this->add_control(
			'download',
			array(
				'label'        => esc_html__( 'Download link', 'agenekt' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => '1',
				'default'      => '',
			)
		);
		$this->end_controls_section();
	}

	/** Output. */
	protected function render() {
		$s = $this->get_settings_for_display();
		$html = AppConnect_Embeds::render_qr(
			array(
				'url'      => $s['url'],
				'size'     => $s['size'],
				'color'    => $s['color'],
				'label'    => $s['label'],
				'download' => $s['download'],
			)
		);
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the renderer escapes every value it outputs.
	}
}

/**
 * Support request form widget.
 */
class AppConnect_Elementor_Support extends AppConnect_Elementor_Base {

	/** @return string */
	public function get_name() {
		return 'appconnect-support';
	}

	/** @return string */
	public function get_title() {
		return esc_html__( 'Support request form', 'agenekt' );
	}

	/** @return string */
	public function get_icon() {
		return 'eicon-help-o';
	}

	/** @return string[] */
	public function get_keywords() {
		return array( 'support', 'ticket', 'help', 'contact', 'appconnect' );
	}

	/** Controls. */
	protected function register_controls() {
		$this->start_controls_section( 'content', array( 'label' => esc_html__( 'Support form', 'agenekt' ) ) );
		$this->text_control( 'title', esc_html__( 'Heading', 'agenekt' ), esc_html__( 'How can we help?', 'agenekt' ) );
		$this->text_control( 'button', esc_html__( 'Button text', 'agenekt' ), esc_html__( 'Send request', 'agenekt' ) );
		foreach ( array(
			'phone'   => esc_html__( 'Ask for a phone number', 'agenekt' ),
			'company' => esc_html__( 'Ask for a company', 'agenekt' ),
		) as $id => $label ) {
			$this->add_control(
				$id,
				array(
					'label'        => $label,
					'type'         => Controls_Manager::SWITCHER,
					'return_value' => '1',
					'default'      => '',
				)
			);
		}
		$this->end_controls_section();
	}

	/** Output. */
	protected function render() {
		$s = $this->get_settings_for_display();
		$html = AppConnect_Support::render_support(
			array(
				'title'   => $s['title'],
				'button'  => $s['button'],
				'phone'   => '1' === $s['phone'] ? '1' : '0',
				'company' => '1' === $s['company'] ? '1' : '0',
			)
		);
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the renderer escapes every value it outputs.
	}
}

/**
 * Reviews widget.
 */
class AppConnect_Elementor_Reviews extends AppConnect_Elementor_Base {

	/** @return string */
	public function get_name() {
		return 'appconnect-reviews';
	}

	/** @return string */
	public function get_title() {
		return esc_html__( 'Reviews', 'agenekt' );
	}

	/** @return string */
	public function get_icon() {
		return 'eicon-rating';
	}

	/** @return string[] */
	public function get_keywords() {
		return array( 'reviews', 'testimonials', 'rating', 'stars', 'appconnect' );
	}

	/** Controls. */
	protected function register_controls() {
		$this->start_controls_section( 'content', array( 'label' => esc_html__( 'Reviews', 'agenekt' ) ) );
		$this->pick_control( 'widget', esc_html__( 'Reviews widget', 'agenekt' ), 'reviewWidgets', 'id', esc_html__( 'Widget key', 'agenekt' ), esc_html__( 'Starts with rw_. Copy it from the reviews widget screen in your workspace.', 'agenekt' ) );
		$this->end_controls_section();
	}

	/** Output. */
	protected function render() {
		if ( \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
			echo AppConnect_Embeds::editor_notice( esc_html__( 'your reviews appear here on the live page.', 'agenekt' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in editor_notice().
			return;
		}
		echo AppConnect_Support::render_reviews( array( 'widget' => $this->picked( $this->get_settings_for_display(), 'widget' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the renderer.
	}
}
