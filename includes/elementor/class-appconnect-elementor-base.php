<?php
/**
 * Shared base for the AppConnect Elementor widgets.
 *
 * @package AppConnect
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Base widget.
 */
abstract class AppConnect_Elementor_Base extends \Elementor\Widget_Base {

	/**
	 * Category.
	 *
	 * @return string[]
	 */
	public function get_categories() {
		return array( 'appconnect' );
	}

	/**
	 * Icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-plug';
	}

	/**
	 * Styles.
	 *
	 * @return string[]
	 */
	public function get_style_depends() {
		return array( 'appconnect' );
	}

	/**
	 * Keep the widget's markup out of Elementor's element cache, since the
	 * output depends on live settings.
	 *
	 * @return bool
	 */
	protected function is_dynamic_content(): bool {
		return true;
	}

	/**
	 * Add a plain text control.
	 *
	 * @param string $id      Control ID.
	 * @param string $label   Label.
	 * @param string $default Default.
	 * @param string $help    Description.
	 */
	protected function text_control( $id, $label, $default = '', $help = '' ) {
		$this->add_control(
			$id,
			array(
				'label'       => $label,
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => $default,
				'description' => $help,
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
			)
		);
	}

	/**
	 * A list of workspace items to choose from (when connected), with a typed
	 * value as the fallback: the text control shows when nothing is chosen.
	 *
	 * @param string $id           Text control ID (the typed value).
	 * @param string $label        Picker label.
	 * @param string $kind         Manifest items key (forms, calendars, …).
	 * @param string $value_key    Item field used as the value (slug, url, id).
	 * @param string $manual_label Label of the typed fallback.
	 * @param string $help         Help for the typed fallback.
	 * @param array  $condition    Extra Elementor condition for both controls.
	 */
	protected function pick_control( $id, $label, $kind, $value_key, $manual_label, $help, $condition = array() ) {
		$options = array();
		foreach ( AppConnect_Connection::items( $kind ) as $item ) {
			if ( ! empty( $item[ $value_key ] ) && ! empty( $item['name'] ) ) {
				$state = isset( $item['status'] ) && ! in_array( strtolower( (string) $item['status'] ), array( 'published', 'active', 'live', 'scheduled' ), true ) ? ' (' . $item['status'] . ')' : '';
				$options[ (string) $item[ $value_key ] ] = $item['name'] . $state;
			}
		}
		if ( $options ) {
			$this->add_control(
				'pick_' . $id . ( isset( $condition['type'] ) ? '_' . $condition['type'] : '' ),
				array(
					'label'       => $label,
					'type'        => \Elementor\Controls_Manager::SELECT,
					'default'     => '',
					'options'     => array( '' => esc_html__( 'Other (type it below)', 'agenekt' ) ) + $options,
					'label_block' => true,
					'condition'   => $condition,
				)
			);
		}
		$text_condition = $options ? $condition + array( 'pick_' . $id . ( isset( $condition['type'] ) ? '_' . $condition['type'] : '' ) => '' ) : $condition;
		$this->add_control(
			$id . ( isset( $condition['type'] ) ? '_' . $condition['type'] : '' ),
			array(
				'label'       => $manual_label,
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => '',
				'description' => $help,
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
				'condition'   => $text_condition,
			)
		);
	}

	/**
	 * The value of a pick_control: the chosen item, else the typed value.
	 *
	 * @param array  $s    Settings.
	 * @param string $id   Control ID.
	 * @param string $type Embed type when the picker was per type.
	 * @return string
	 */
	protected function picked( $s, $id, $type = '' ) {
		$suffix = '' !== $type ? '_' . $type : '';
		if ( ! empty( $s[ 'pick_' . $id . $suffix ] ) ) {
			return (string) $s[ 'pick_' . $id . $suffix ];
		}
		if ( isset( $s[ $id . $suffix ] ) && '' !== $s[ $id . $suffix ] ) {
			return (string) $s[ $id . $suffix ];
		}
		return isset( $s[ $id ] ) ? (string) $s[ $id ] : ''; // Widgets saved before 1.0.
	}
}
