<?php
/**
 * Outgoing queue. Contacts and events from this site are written to a small
 * table first and sent in the background, so a slow or unreachable app never
 * slows a visitor down or loses a lead. Failed sends are retried with
 * back-off and listed on the Activity tab with a Retry button.
 *
 * @package AppConnect
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Background queue.
 */
class AppConnect_Queue {

	const DB_VERSION = '1';
	const CRON_HOOK  = 'appconnect_process_queue';
	const CLEAN_HOOK = 'appconnect_clean_queue';
	const BATCH      = 50;

	/** Minutes to wait before attempt N+1. After the last one an item is marked failed. */
	const BACKOFF = array( 1, 5, 30, 120, 720 );

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'cron_schedules', array( __CLASS__, 'schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.ChangeDetected -- five minutes is the queue's heartbeat.
		add_action( self::CRON_HOOK, array( __CLASS__, 'process' ) );
		add_action( self::CRON_HOOK . '_soon', array( __CLASS__, 'process' ) );
		add_action( self::CLEAN_HOOK, array( __CLASS__, 'clean' ) );
		add_action( 'init', array( __CLASS__, 'maybe_install' ) );
		add_action( 'admin_post_appconnect_retry', array( __CLASS__, 'retry_failed' ) );
		add_action( 'admin_post_appconnect_send_now', array( __CLASS__, 'send_now' ) );
	}

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'appconnect_queue';
	}

	/**
	 * A five-minute schedule for the queue.
	 *
	 * @param array $schedules Schedules.
	 * @return array
	 */
	public static function schedules( $schedules ) {
		$schedules['appconnect_five_minutes'] = array(
			'interval' => 5 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every five minutes (Agenekt)', 'agenekt' ),
		);
		return $schedules;
	}

	/**
	 * Create or upgrade the table and schedule the jobs.
	 */
	public static function maybe_install() {
		if ( get_option( 'appconnect_db_version' ) !== self::DB_VERSION ) {
			self::install();
		}
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, 'appconnect_five_minutes', self::CRON_HOOK );
		}
		if ( ! wp_next_scheduled( self::CLEAN_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CLEAN_HOOK );
		}
	}

	/**
	 * Create the table.
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$table   = self::table();
		dbDelta(
			"CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				event varchar(64) NOT NULL,
				source varchar(40) NOT NULL DEFAULT '',
				payload longtext NOT NULL,
				status varchar(12) NOT NULL DEFAULT 'pending',
				attempts smallint(5) unsigned NOT NULL DEFAULT 0,
				next_at datetime NOT NULL,
				last_error text NULL,
				contact_id varchar(64) NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY status_next (status, next_at),
				KEY created_at (created_at)
			) {$charset};"
		);
		update_option( 'appconnect_db_version', self::DB_VERSION );
	}

	/**
	 * Unschedule the jobs (plugin deactivated).
	 */
	public static function unschedule() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
		wp_clear_scheduled_hook( self::CLEAN_HOOK );
		wp_clear_scheduled_hook( self::CRON_HOOK . '_soon' );
	}

	/**
	 * Queue one event. Does nothing while the site is not connected.
	 *
	 * @param string     $event   Event name (letters, digits, - and _).
	 * @param array|null $contact Contact to create or update first (needs an email).
	 * @param array      $data    Event details.
	 * @param string     $source  Where it came from, for the Activity list.
	 * @return bool
	 */
	public static function push( $event, $contact = null, $data = array(), $source = '' ) {
		if ( ! AppConnect_Connection::is_connected() ) {
			return false;
		}
		$event = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $event );
		if ( '' === $event ) {
			return false;
		}
		global $wpdb;
		$now = gmdate( 'Y-m-d H:i:s' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- the plugin's own queue table.
		$wpdb->insert(
			self::table(),
			array(
				'event'      => substr( $event, 0, 64 ),
				'source'     => substr( sanitize_key( $source ), 0, 40 ),
				'payload'    => wp_json_encode(
					array(
						'event'   => $event,
						'contact' => $contact,
						'data'    => $data,
					)
				),
				'status'     => 'pending',
				'next_at'    => $now,
				'created_at' => $now,
				'updated_at' => $now,
			)
		);
		// Send soon, not in this request.
		if ( ! wp_next_scheduled( self::CRON_HOOK . '_soon' ) ) {
			wp_schedule_single_event( time() + 15, self::CRON_HOOK . '_soon' );
		}
		return true;
	}

	/**
	 * Send what is due, in batches.
	 *
	 * @return int Number of items handled.
	 */
	public static function process() {
		if ( ! AppConnect_Connection::is_connected() || get_option( 'appconnect_revoked' ) ) {
			return 0;
		}
		if ( get_transient( 'appconnect_queue_lock' ) ) {
			return 0;
		}
		set_transient( 'appconnect_queue_lock', 1, 2 * MINUTE_IN_SECONDS );

		global $wpdb;
		$table   = self::table();
		$handled = 0;
		for ( $round = 0; $round < 4; $round++ ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, fresh read each round.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, payload, attempts FROM %i WHERE status = 'pending' AND next_at <= %s ORDER BY id ASC LIMIT %d", $table, gmdate( 'Y-m-d H:i:s' ), self::BATCH ) );
			if ( empty( $rows ) ) {
				break;
			}
			$events = array();
			foreach ( $rows as $row ) {
				$item     = json_decode( $row->payload, true );
				$events[] = is_array( $item ) ? $item : array( 'event' => 'invalid' );
			}
			$res = AppConnect_Connection::request( 'POST', '/events', array( 'events' => $events ) );

			foreach ( $rows as $i => $row ) {
				if ( $res['ok'] && isset( $res['data']['results'][ $i ] ) ) {
					$r = $res['data']['results'][ $i ];
					if ( ! empty( $r['ok'] ) ) {
						self::mark( $row, 'done', '', isset( $r['contactId'] ) ? $r['contactId'] : null );
					} else {
						self::fail( $row, isset( $r['error'] ) ? $r['error'] : '', ! empty( $r['retry'] ) );
					}
				} else {
					self::fail( $row, $res['error'], $res['retry'] );
				}
				++$handled;
			}
			if ( ! $res['ok'] ) {
				break; // The app is unreachable or refused the batch: wait for the next run.
			}
		}
		delete_transient( 'appconnect_queue_lock' );
		update_option( 'appconnect_queue_last_run', time(), false );
		return $handled;
	}

	/**
	 * Record a final state.
	 *
	 * @param object      $row        Queue row.
	 * @param string      $status     done|failed.
	 * @param string      $error      Error message.
	 * @param string|null $contact_id Contact the app matched or created.
	 */
	private static function mark( $row, $status, $error = '', $contact_id = null ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		$wpdb->update(
			self::table(),
			array(
				'status'     => $status,
				'attempts'   => (int) $row->attempts + 1,
				'last_error' => '' !== $error ? substr( $error, 0, 500 ) : null,
				'contact_id' => $contact_id ? substr( (string) $contact_id, 0, 64 ) : null,
				'updated_at' => gmdate( 'Y-m-d H:i:s' ),
			),
			array( 'id' => (int) $row->id )
		);
	}

	/**
	 * A send failed: retry later, or give up when it will never succeed.
	 *
	 * @param object $row   Queue row.
	 * @param string $error Error message.
	 * @param bool   $retry Whether trying again can help.
	 */
	private static function fail( $row, $error, $retry ) {
		$attempts = (int) $row->attempts + 1;
		if ( ! $retry || $attempts > count( self::BACKOFF ) ) {
			self::mark( $row, 'failed', $error );
			return;
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		$wpdb->update(
			self::table(),
			array(
				'attempts'   => $attempts,
				'last_error' => substr( (string) $error, 0, 500 ),
				'next_at'    => gmdate( 'Y-m-d H:i:s', time() + self::BACKOFF[ $attempts - 1 ] * MINUTE_IN_SECONDS ),
				'updated_at' => gmdate( 'Y-m-d H:i:s' ),
			),
			array( 'id' => (int) $row->id )
		);
	}

	/**
	 * Keep sent items a week and failed ones a month.
	 */
	public static function clean() {
		global $wpdb;
		$table = self::table();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE status = 'done' AND updated_at < %s", $table, gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS ) ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE status = 'failed' AND updated_at < %s", $table, gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ) ) );
		// phpcs:enable
	}

	/**
	 * Counts by status.
	 *
	 * @return array{pending:int,done:int,failed:int}
	 */
	public static function counts() {
		global $wpdb;
		$table = self::table();
		$out   = array(
			'pending' => 0,
			'done'    => 0,
			'failed'  => 0,
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT status, COUNT(*) AS n FROM %i GROUP BY status", $table ) );
		foreach ( (array) $rows as $row ) {
			if ( isset( $out[ $row->status ] ) ) {
				$out[ $row->status ] = (int) $row->n;
			}
		}
		return $out;
	}

	/**
	 * Most recent items for the Activity tab.
	 *
	 * @param int    $limit  How many.
	 * @param string $status Optional status filter.
	 * @return object[]
	 */
	public static function recent( $limit = 50, $status = '' ) {
		global $wpdb;
		$table = self::table();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		if ( '' !== $status ) {
			return (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, event, source, status, attempts, last_error, created_at, updated_at FROM %i WHERE status = %s ORDER BY id DESC LIMIT %d", $table, $status, $limit ) );
		}
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, event, source, status, attempts, last_error, created_at, updated_at FROM %i ORDER BY id DESC LIMIT %d", $table, $limit ) );
		// phpcs:enable
	}

	/**
	 * Put every failed item back in line (the Retry button).
	 */
	public static function retry_failed() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'agenekt' ), 403 );
		}
		check_admin_referer( 'appconnect_retry' );
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'pending', attempts = 0, next_at = %s WHERE status = 'failed'", $table, gmdate( 'Y-m-d H:i:s' ) ) );
		delete_option( 'appconnect_revoked' );
		self::process();
		wp_safe_redirect( AppConnect_Connection::screen_url( array( 'tab' => 'activity', 'appconnect_notice' => 'retried' ) ) );
		exit;
	}

	/**
	 * Send what is waiting right now (the Send now button).
	 */
	public static function send_now() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'agenekt' ), 403 );
		}
		check_admin_referer( 'appconnect_send_now' );
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET next_at = %s WHERE status = 'pending'", $table, gmdate( 'Y-m-d H:i:s' ) ) );
		delete_option( 'appconnect_revoked' );
		self::process();
		wp_safe_redirect( AppConnect_Connection::screen_url( array( 'tab' => 'activity', 'appconnect_notice' => 'sent' ) ) );
		exit;
	}
}
