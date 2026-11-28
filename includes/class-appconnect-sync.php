<?php
/**
 * What this site sends to the workspace, each part switched on separately on
 * the Sync tab:
 *
 * - New WordPress users (and, on request, every existing user).
 * - WooCommerce customers and orders (paid, refunded, cancelled).
 * - Submissions from Contact Form 7, Elementor Pro Forms, WPForms,
 *   Gravity Forms and Ninja Forms.
 *
 * Everything goes through the queue, so nothing here ever waits on the app.
 * Each item becomes a contact (matched by email) plus an event that the
 * workspace's workflows can start from ("Custom trigger" with the event name).
 *
 * @package AppConnect
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sync hooks.
 */
class AppConnect_Sync {

	const BACKFILL_HOOK   = 'appconnect_backfill_users';
	const BACKFILL_OPTION = 'appconnect_backfill';
	const BACKFILL_PAGE   = 200;

	/**
	 * The event names a workflow can listen for, with what they mean.
	 *
	 * @return array<string,string>
	 */
	public static function events() {
		return array(
			'wp_user_registered'  => __( 'Someone created an account on this site', 'agenekt' ),
			'wp_user_imported'    => __( 'An existing user was sent with "Send existing users"', 'agenekt' ),
			'woo_customer_created' => __( 'A WooCommerce customer account was created', 'agenekt' ),
			'woo_order_paid'      => __( 'A WooCommerce order was paid (processing or completed)', 'agenekt' ),
			'woo_order_refunded'  => __( 'A WooCommerce order was refunded', 'agenekt' ),
			'woo_order_cancelled' => __( 'A WooCommerce order was cancelled', 'agenekt' ),
			'form_submitted'      => __( 'A form from another plugin was submitted', 'agenekt' ),
		);
	}

	/**
	 * Hooks. Each listener checks its own switch, so the Sync tab takes effect
	 * immediately.
	 */
	public static function init() {
		add_action( 'user_register', array( __CLASS__, 'user_registered' ), 20 );
		add_action( self::BACKFILL_HOOK, array( __CLASS__, 'backfill_step' ) );
		add_action( 'admin_post_appconnect_backfill', array( __CLASS__, 'start_backfill' ) );

		add_action( 'woocommerce_created_customer', array( __CLASS__, 'woo_customer' ), 20 );
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'woo_order_status' ), 20, 4 );

		add_action( 'wpcf7_mail_sent', array( __CLASS__, 'cf7' ) );
		add_action( 'elementor_pro/forms/new_record', array( __CLASS__, 'elementor' ), 20, 2 );
		add_action( 'wpforms_process_complete', array( __CLASS__, 'wpforms' ), 20, 4 );
		add_action( 'gform_after_submission', array( __CLASS__, 'gravity' ), 20, 2 );
		add_action( 'ninja_forms_after_submission', array( __CLASS__, 'ninja' ), 20 );
	}

	/**
	 * Whether one part of the sync is on.
	 *
	 * @param string $key Setting key.
	 * @return bool
	 */
	private static function on( $key ) {
		return AppConnect_Connection::is_connected() && ! empty( AppConnect_Settings::get( $key ) );
	}

	/* ------------------------------------------------------------------ */
	/* WordPress users                                                     */
	/* ------------------------------------------------------------------ */

	/**
	 * Contact details of a WordPress user.
	 *
	 * @param WP_User $user User.
	 * @return array|null
	 */
	private static function user_contact( $user ) {
		if ( ! $user || ! is_email( $user->user_email ) ) {
			return null;
		}
		$contact = array(
			'email'     => $user->user_email,
			'firstName' => (string) get_user_meta( $user->ID, 'first_name', true ),
			'lastName'  => (string) get_user_meta( $user->ID, 'last_name', true ),
			'website'   => (string) $user->user_url,
			'tags'      => array( 'wordpress-user' ),
			'source'    => 'wordpress',
		);
		$phone = (string) get_user_meta( $user->ID, 'billing_phone', true );
		if ( '' !== $phone ) {
			$contact['phone'] = $phone;
		}
		$company = (string) get_user_meta( $user->ID, 'billing_company', true );
		if ( '' !== $company ) {
			$contact['company'] = $company;
		}
		return array_filter( $contact );
	}

	/**
	 * A new account was created.
	 *
	 * @param int $user_id User ID.
	 */
	public static function user_registered( $user_id ) {
		if ( ! self::on( 'sync_users' ) ) {
			return;
		}
		$user    = get_userdata( $user_id );
		$contact = self::user_contact( $user );
		if ( $contact ) {
			AppConnect_Queue::push(
				'wp_user_registered',
				$contact,
				array(
					'userId' => (int) $user_id,
					'roles'  => array_values( (array) $user->roles ),
				),
				'wordpress'
			);
		}
	}

	/**
	 * "Send existing users": queue every user, a page at a time in the background.
	 */
	public static function start_backfill() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'agenekt' ), 403 );
		}
		check_admin_referer( 'appconnect_backfill' );
		update_option(
			self::BACKFILL_OPTION,
			array(
				'offset'  => 0,
				'total'   => (int) count_users()['total_users'],
				'started' => time(),
			),
			false
		);
		wp_schedule_single_event( time(), self::BACKFILL_HOOK );
		spawn_cron();
		wp_safe_redirect( AppConnect_Connection::screen_url( array( 'tab' => 'sync', 'appconnect_notice' => 'backfill' ) ) );
		exit;
	}

	/**
	 * Queue the next page of existing users.
	 */
	public static function backfill_step() {
		$state = get_option( self::BACKFILL_OPTION );
		if ( ! is_array( $state ) || ! AppConnect_Connection::is_connected() ) {
			return;
		}
		$users = get_users(
			array(
				'number'  => self::BACKFILL_PAGE,
				'offset'  => (int) $state['offset'],
				'orderby' => 'ID',
				'order'   => 'ASC',
			)
		);
		foreach ( $users as $user ) {
			$contact = self::user_contact( $user );
			if ( $contact ) {
				AppConnect_Queue::push( 'wp_user_imported', $contact, array( 'userId' => (int) $user->ID ), 'wordpress' );
			}
		}
		$state['offset'] = (int) $state['offset'] + count( $users );
		if ( count( $users ) < self::BACKFILL_PAGE ) {
			$state['finished'] = time();
			update_option( self::BACKFILL_OPTION, $state, false );
			return;
		}
		update_option( self::BACKFILL_OPTION, $state, false );
		wp_schedule_single_event( time() + 30, self::BACKFILL_HOOK );
	}

	/* ------------------------------------------------------------------ */
	/* WooCommerce                                                         */
	/* ------------------------------------------------------------------ */

	/**
	 * A WooCommerce customer account was created.
	 *
	 * @param int $customer_id Customer (user) ID.
	 */
	public static function woo_customer( $customer_id ) {
		if ( ! self::on( 'sync_woo' ) ) {
			return;
		}
		$contact = self::user_contact( get_userdata( $customer_id ) );
		if ( $contact ) {
			$contact['tags'] = array( 'woocommerce-customer' );
			AppConnect_Queue::push( 'woo_customer_created', $contact, array( 'customerId' => (int) $customer_id ), 'woocommerce' );
		}
	}

	/**
	 * Order status changed: paid, refunded or cancelled orders are sent, each once.
	 *
	 * @param int      $order_id Order ID.
	 * @param string   $from     Old status.
	 * @param string   $to       New status.
	 * @param WC_Order $order    Order.
	 */
	public static function woo_order_status( $order_id, $from, $to, $order = null ) {
		if ( ! self::on( 'sync_woo' ) ) {
			return;
		}
		$map = array(
			'processing' => 'woo_order_paid',
			'completed'  => 'woo_order_paid',
			'refunded'   => 'woo_order_refunded',
			'cancelled'  => 'woo_order_cancelled',
		);
		if ( ! isset( $map[ $to ] ) ) {
			return;
		}
		$order = $order ? $order : ( function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null );
		if ( ! $order || ! is_email( $order->get_billing_email() ) ) {
			return;
		}
		$event = $map[ $to ];
		$flag  = '_appconnect_sent_' . $event;
		if ( $order->get_meta( $flag ) ) {
			return; // Completed after processing is still one paid order.
		}
		$order->update_meta_data( $flag, time() );
		$order->save_meta_data();

		$items = array();
		foreach ( $order->get_items() as $item ) {
			$items[] = array(
				'name'     => $item->get_name(),
				'quantity' => (int) $item->get_quantity(),
				'total'    => (float) $item->get_total(),
				'sku'      => ( is_callable( array( $item, 'get_product' ) ) && $item->get_product() ) ? (string) $item->get_product()->get_sku() : '',
			);
			if ( count( $items ) >= 50 ) {
				break;
			}
		}

		AppConnect_Queue::push(
			$event,
			array_filter(
				array(
					'email'     => $order->get_billing_email(),
					'firstName' => $order->get_billing_first_name(),
					'lastName'  => $order->get_billing_last_name(),
					'phone'     => $order->get_billing_phone(),
					'company'   => $order->get_billing_company(),
					'address'   => trim( $order->get_billing_address_1() . ' ' . $order->get_billing_address_2() ),
					'city'      => $order->get_billing_city(),
					'state'     => $order->get_billing_state(),
					'zipCode'   => $order->get_billing_postcode(),
					'country'   => $order->get_billing_country(),
					'tags'      => array( 'woocommerce-customer' ),
					'source'    => 'woocommerce',
				)
			),
			array(
				'orderId'     => (int) $order->get_id(),
				'orderNumber' => (string) $order->get_order_number(),
				'status'      => $to,
				'total'       => (float) $order->get_total(),
				'currency'    => $order->get_currency(),
				'items'       => $items,
				'orderUrl'    => $order->get_edit_order_url(),
			),
			'woocommerce'
		);
	}

	/* ------------------------------------------------------------------ */
	/* Form plugins                                                        */
	/* ------------------------------------------------------------------ */

	/**
	 * Turn a list of label => value pairs into a contact and safe field list.
	 *
	 * Fields that look like passwords or payment details are never sent.
	 *
	 * @param array  $fields   Label (or name) => value.
	 * @param string $plugin   Form plugin.
	 * @param string $form_id  Form ID.
	 * @param string $form     Form name.
	 */
	public static function capture( $fields, $plugin, $form_id, $form ) {
		if ( ! self::on( 'sync_forms' ) ) {
			return;
		}
		$clean   = array();
		$contact = array();
		foreach ( (array) $fields as $label => $value ) {
			if ( is_array( $value ) ) {
				$value = implode( ', ', array_map( 'strval', array_filter( $value, 'is_scalar' ) ) );
			}
			$label = trim( wp_strip_all_tags( (string) $label ) );
			$value = trim( wp_strip_all_tags( (string) $value ) );
			if ( '' === $label || '' === $value ) {
				continue;
			}
			$k = strtolower( preg_replace( '/[^a-z0-9]/i', '', $label ) );
			if ( preg_match( '/pass(word)?|card|cvv|cvc|iban|ssn|securitycode|captcha|nonce|token/', $k ) ) {
				continue;
			}
			if ( count( $clean ) < 50 ) {
				$clean[ substr( $label, 0, 100 ) ] = substr( $value, 0, 2000 );
			}

			if ( empty( $contact['email'] ) && ( false !== strpos( $k, 'email' ) || 'mail' === $k ) && is_email( $value ) ) {
				$contact['email'] = $value;
			} elseif ( preg_match( '/^(first|firstname|fname|givenname|prenom)$/', $k ) ) {
				$contact['firstName'] = $value;
			} elseif ( preg_match( '/^(last|lastname|lname|surname|familyname|nom)$/', $k ) ) {
				$contact['lastName'] = $value;
			} elseif ( empty( $contact['firstName'] ) && preg_match( '/^(name|yourname|fullname|nomcomplet)$/', $k ) ) {
				$parts                = preg_split( '/\s+/', $value, 2 );
				$contact['firstName'] = $parts[0];
				if ( isset( $parts[1] ) ) {
					$contact['lastName'] = $parts[1];
				}
			} elseif ( preg_match( '/phone|tel|mobile|telephone/', $k ) ) {
				$contact['phone'] = $value;
			} elseif ( preg_match( '/company|organi[sz]ation|business|entreprise/', $k ) ) {
				$contact['company'] = $value;
			}
		}
		// No email field by name: take the first value that is an email.
		if ( empty( $contact['email'] ) ) {
			foreach ( $clean as $value ) {
				if ( is_email( $value ) ) {
					$contact['email'] = $value;
					break;
				}
			}
		}
		if ( empty( $contact['email'] ) ) {
			return; // Nothing to attach it to in the CRM.
		}
		$contact['tags']   = array( 'website-form' );
		$contact['source'] = 'website-form';

		AppConnect_Queue::push(
			'form_submitted',
			$contact,
			array(
				'plugin'   => $plugin,
				'formId'   => (string) $form_id,
				'formName' => (string) $form,
				'pageUrl'  => isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '',
				'fields'   => $clean,
			),
			$plugin
		);
	}

	/**
	 * Contact Form 7.
	 *
	 * @param WPCF7_ContactForm $form Form.
	 */
	public static function cf7( $form ) {
		if ( ! class_exists( 'WPCF7_Submission' ) ) {
			return;
		}
		$submission = WPCF7_Submission::get_instance();
		if ( ! $submission ) {
			return;
		}
		$data   = (array) $submission->get_posted_data();
		$fields = array();
		foreach ( $data as $name => $value ) {
			if ( 0 === strpos( (string) $name, '_' ) ) {
				continue;
			}
			$fields[ str_replace( 'your-', '', (string) $name ) ] = $value;
		}
		self::capture( $fields, 'contact-form-7', $form->id(), $form->title() );
	}

	/**
	 * Elementor Pro Forms.
	 *
	 * @param \ElementorPro\Modules\Forms\Classes\Form_Record $record  Record.
	 * @param mixed                                           $handler Ajax handler.
	 */
	public static function elementor( $record, $handler ) {
		$fields = array();
		foreach ( (array) $record->get( 'fields' ) as $id => $field ) {
			$label            = ! empty( $field['title'] ) ? $field['title'] : $id;
			$fields[ $label ] = isset( $field['value'] ) ? $field['value'] : '';
			if ( isset( $field['type'] ) && 'email' === $field['type'] ) {
				$fields['email'] = $field['value'];
			}
		}
		self::capture( $fields, 'elementor-forms', $record->get_form_settings( 'id' ), $record->get_form_settings( 'form_name' ) );
	}

	/**
	 * WPForms.
	 *
	 * @param array $fields    Fields.
	 * @param array $entry     Entry.
	 * @param array $form_data Form data.
	 * @param int   $entry_id  Entry ID.
	 */
	public static function wpforms( $fields, $entry, $form_data, $entry_id ) {
		$out = array();
		foreach ( (array) $fields as $field ) {
			$label = ! empty( $field['name'] ) ? $field['name'] : ( isset( $field['id'] ) ? 'field_' . $field['id'] : '' );
			if ( isset( $field['type'] ) && 'name' === $field['type'] && ( ! empty( $field['first'] ) || ! empty( $field['last'] ) ) ) {
				$out['first'] = isset( $field['first'] ) ? $field['first'] : '';
				$out['last']  = isset( $field['last'] ) ? $field['last'] : '';
				continue;
			}
			if ( isset( $field['type'] ) && 'email' === $field['type'] ) {
				$out['email'] = isset( $field['value'] ) ? $field['value'] : '';
				continue;
			}
			$out[ $label ] = isset( $field['value'] ) ? $field['value'] : '';
		}
		self::capture( $out, 'wpforms', isset( $form_data['id'] ) ? $form_data['id'] : '', isset( $form_data['settings']['form_title'] ) ? $form_data['settings']['form_title'] : '' );
	}

	/**
	 * Gravity Forms.
	 *
	 * @param array $entry Entry.
	 * @param array $form  Form.
	 */
	public static function gravity( $entry, $form ) {
		$out = array();
		foreach ( (array) ( isset( $form['fields'] ) ? $form['fields'] : array() ) as $field ) {
			$type = isset( $field->type ) ? $field->type : '';
			if ( 'name' === $type ) {
				$out['first'] = rgar( $entry, $field->id . '.3' );
				$out['last']  = rgar( $entry, $field->id . '.6' );
				continue;
			}
			$value = is_callable( array( $field, 'get_value_export' ) ) ? $field->get_value_export( $entry ) : rgar( $entry, (string) $field->id );
			$label = 'email' === $type ? 'email' : ( ! empty( $field->label ) ? $field->label : 'field_' . $field->id );
			$out[ $label ] = $value;
		}
		self::capture( $out, 'gravity-forms', isset( $form['id'] ) ? $form['id'] : '', isset( $form['title'] ) ? $form['title'] : '' );
	}

	/**
	 * Ninja Forms.
	 *
	 * @param array $data Submission data.
	 */
	public static function ninja( $data ) {
		$out = array();
		foreach ( (array) ( isset( $data['fields'] ) ? $data['fields'] : array() ) as $field ) {
			$key   = isset( $field['key'] ) ? $field['key'] : '';
			$label = ! empty( $field['label'] ) ? $field['label'] : $key;
			if ( isset( $field['type'] ) && 'email' === $field['type'] ) {
				$label = 'email';
			}
			$out[ $label ] = isset( $field['value'] ) ? $field['value'] : '';
		}
		self::capture( $out, 'ninja-forms', isset( $data['form_id'] ) ? $data['form_id'] : '', isset( $data['settings']['title'] ) ? $data['settings']['title'] : '' );
	}

	/**
	 * Which supported form plugins are active, for the Sync tab.
	 *
	 * @return string[]
	 */
	public static function detected_form_plugins() {
		$found = array();
		if ( defined( 'WPCF7_VERSION' ) ) {
			$found[] = 'Contact Form 7';
		}
		if ( defined( 'ELEMENTOR_PRO_VERSION' ) ) {
			$found[] = 'Elementor Pro Forms';
		}
		if ( defined( 'WPFORMS_VERSION' ) ) {
			$found[] = 'WPForms';
		}
		if ( class_exists( 'GFForms' ) ) {
			$found[] = 'Gravity Forms';
		}
		if ( class_exists( 'Ninja_Forms' ) ) {
			$found[] = 'Ninja Forms';
		}
		return $found;
	}
}
