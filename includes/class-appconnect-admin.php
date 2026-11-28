<?php
/**
 * The settings screen (tabs: Connection, Chat, Sync, Activity, Add to pages)
 * and the dashboard widget.
 *
 * @package AppConnect
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin screens.
 */
class AppConnect_Admin {

	const PAGE = 'appconnect';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'wp_ajax_appconnect_test', array( __CLASS__, 'ajax_test' ) );
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'dashboard_widget' ) );
		add_action( 'admin_notices', array( __CLASS__, 'global_notice' ) );
	}

	/**
	 * Tabs: slug => label.
	 *
	 * @return array<string,string>
	 */
	private static function tabs() {
		return array(
			'connection' => __( 'Connection', 'agenekt' ),
			'chat'       => __( 'Chat', 'agenekt' ),
			'sync'       => __( 'Sync', 'agenekt' ),
			'activity'   => __( 'Activity', 'agenekt' ),
			'embeds'     => __( 'Add to pages', 'agenekt' ),
		);
	}

	/**
	 * Current tab.
	 *
	 * @return string
	 */
	private static function tab() {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'connection'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- navigation only.
		return array_key_exists( $tab, self::tabs() ) ? $tab : 'connection';
	}

	/**
	 * Top-level menu with the plugin mark.
	 */
	public static function menu() {
		$icon = 'data:image/svg+xml;base64,' . base64_encode( // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- menu icon data URI.
			'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><g fill="none" stroke="black" stroke-width="2"><rect x="3" y="6" width="7" height="12" rx="2"/><rect x="14" y="6" width="7" height="12" rx="2"/><path d="M10 12h4" stroke-linecap="round"/></g></svg>'
		);
		add_menu_page(
			AppConnect_Settings::brand_name(),
			AppConnect_Settings::brand_name(),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render_page' ),
			$icon,
			81
		);
	}

	/**
	 * Register the option.
	 */
	public static function register_settings() {
		register_setting(
			'appconnect',
			AppConnect_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'AppConnect_Settings', 'sanitize' ),
				'default'           => AppConnect_Settings::defaults(),
			)
		);
	}

	/* ------------------------------------------------------------------ */
	/* Field helpers                                                       */
	/* ------------------------------------------------------------------ */

	/**
	 * Field name for a setting.
	 *
	 * @param string $key Setting key.
	 * @return string
	 */
	private static function name( $key ) {
		return AppConnect_Settings::OPTION . '[' . $key . ']';
	}

	/**
	 * A labelled row in a form table.
	 *
	 * @param string $label Label.
	 * @param string $for   Field ID.
	 * @param string $html  Field HTML (already escaped).
	 * @param string $help  Help text.
	 */
	private static function row( $label, $for, $html, $help = '' ) {
		echo '<tr><th scope="row"><label for="' . esc_attr( $for ) . '">' . esc_html( $label ) . '</label></th><td>';
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts by the callers below.
		if ( '' !== $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}
		echo '</td></tr>';
	}

	/**
	 * Text input.
	 *
	 * @param string $key  Setting key.
	 * @param string $type Input type.
	 * @return string
	 */
	private static function input( $key, $type = 'text' ) {
		return sprintf(
			'<input type="%1$s" class="regular-text" id="appconnect_%2$s" name="%3$s" value="%4$s" />',
			esc_attr( $type ),
			esc_attr( $key ),
			esc_attr( self::name( $key ) ),
			esc_attr( (string) AppConnect_Settings::get( $key ) )
		);
	}

	/**
	 * Textarea.
	 *
	 * @param string $key Setting key.
	 * @return string
	 */
	private static function textarea( $key ) {
		return sprintf(
			'<textarea class="large-text code" rows="4" id="appconnect_%1$s" name="%2$s">%3$s</textarea>',
			esc_attr( $key ),
			esc_attr( self::name( $key ) ),
			esc_textarea( (string) AppConnect_Settings::get( $key ) )
		);
	}

	/**
	 * Checkbox that saves 0 when unticked.
	 *
	 * @param string $key   Setting key.
	 * @param string $label Label.
	 * @return string
	 */
	private static function checkbox( $key, $label ) {
		return sprintf(
			'<input type="hidden" name="%2$s" value="0" /><label><input type="checkbox" id="appconnect_%1$s" name="%2$s" value="1" %3$s /> %4$s</label>',
			esc_attr( $key ),
			esc_attr( self::name( $key ) ),
			checked( 1, (int) AppConnect_Settings::get( $key ), false ),
			esc_html( $label )
		);
	}

	/**
	 * A button that posts to admin-post.php with a nonce.
	 *
	 * @param string $action  Action name.
	 * @param string $label   Button label.
	 * @param string $class   Button classes.
	 * @param string $confirm Confirmation question, or ''.
	 */
	private static function action_button( $action, $label, $class = 'button', $confirm = '' ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin:0 8px 8px 0"';
		if ( '' !== $confirm ) {
			echo ' data-appconnect-confirm="' . esc_attr( $confirm ) . '"';
		}
		echo '>';
		echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '" />';
		wp_nonce_field( $action );
		echo '<button type="submit" class="' . esc_attr( $class ) . '">' . esc_html( $label ) . '</button></form>';
	}

	/* ------------------------------------------------------------------ */
	/* Page                                                                */
	/* ------------------------------------------------------------------ */

	/**
	 * Messages shown after an action.
	 *
	 * @return array<string,array{0:string,1:string}> code => [type, message]
	 */
	private static function notices() {
		return array(
			'connected'       => array( 'success', __( 'Connected. Your forms, calendars, chat and more now appear in the block editor and Elementor.', 'agenekt' ) ),
			'disconnected'    => array( 'success', __( 'Disconnected. Embeds already on your pages keep working; contacts, events and support requests stop until you connect again.', 'agenekt' ) ),
			'state'           => array( 'error', __( 'That connect link expired or was started by someone else. Press Connect again.', 'agenekt' ) ),
			'code'            => array( 'error', __( 'The app did not send a connect code. Press Connect again.', 'agenekt' ) ),
			'unreachable'     => array( 'error', __( 'This site could not reach the app to finish connecting. Check the app address, or ask your host whether outgoing connections are blocked.', 'agenekt' ) ),
			'exchange'        => array( 'error', __( 'The app refused the connect code. Codes are valid for 10 minutes and work once — press Connect again.', 'agenekt' ) ),
			'manual_format'   => array( 'error', __( 'A site key starts with rsk_site_. Check what you pasted.', 'agenekt' ) ),
			'manual_rejected' => array( 'error', __( 'The app did not accept that site key. It may have been disconnected — use Connect instead.', 'agenekt' ) ),
			'refreshed'       => array( 'success', __( 'Up to date with your workspace.', 'agenekt' ) ),
			'refresh_failed'  => array( 'error', __( 'Your workspace could not be read just now. The last copy is still used.', 'agenekt' ) ),
			'retried'         => array( 'success', __( 'Failed items were put back in line and sent again.', 'agenekt' ) ),
			'sent'            => array( 'success', __( 'Waiting items were sent.', 'agenekt' ) ),
			'backfill'        => array( 'success', __( 'Your existing users are being sent in the background. Progress shows below.', 'agenekt' ) ),
		);
	}

	/**
	 * The settings page.
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$brand = AppConnect_Settings::brand_name();
		$tab   = self::tab();
		?>
		<div class="wrap appconnect-admin">
			<h1><?php echo esc_html( $brand ); ?></h1>
			<?php
			settings_errors( AppConnect_Settings::OPTION );
			$code = isset( $_GET['appconnect_notice'] ) ? sanitize_key( wp_unslash( $_GET['appconnect_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
			$all  = self::notices();
			if ( isset( $all[ $code ] ) ) {
				$detail = 'exchange' === $code ? (string) get_transient( 'appconnect_notice_detail' ) : '';
				printf(
					'<div class="notice notice-%1$s is-dismissible"><p>%2$s%3$s</p></div>',
					esc_attr( $all[ $code ][0] ),
					esc_html( $all[ $code ][1] ),
					'' !== $detail ? ' ' . esc_html( $detail ) : ''
				);
			}
			?>
			<nav class="nav-tab-wrapper">
				<?php foreach ( self::tabs() as $slug => $label ) : ?>
					<a href="<?php echo esc_url( AppConnect_Connection::screen_url( array( 'tab' => $slug ) ) ); ?>" class="nav-tab <?php echo $slug === $tab ? 'nav-tab-active' : ''; ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
			<div style="max-width:980px;margin-top:16px">
				<?php
				switch ( $tab ) {
					case 'chat':
						self::tab_chat();
						break;
					case 'sync':
						self::tab_sync();
						break;
					case 'activity':
						self::tab_activity();
						break;
					case 'embeds':
						self::tab_embeds();
						break;
					default:
						self::tab_connection();
				}
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * Open a settings form that returns to the current tab.
	 */
	private static function settings_form_open() {
		echo '<form action="options.php" method="post">';
		settings_fields( 'appconnect' );
		echo '<input type="hidden" name="_wp_http_referer" value="' . esc_attr( AppConnect_Connection::screen_url( array( 'tab' => self::tab() ) ) ) . '" />';
		echo '<table class="form-table" role="presentation"><tbody>';
	}

	/**
	 * Close a settings form.
	 */
	private static function settings_form_close() {
		echo '</tbody></table>';
		submit_button();
		echo '</form>';
	}

	/* Connection -------------------------------------------------------- */

	/**
	 * Connection tab.
	 */
	private static function tab_connection() {
		$app = AppConnect_Settings::app_url();
		if ( ! AppConnect_Connection::is_connected() ) {
			?>
			<div class="card" style="max-width:none;padding:20px 24px">
				<h2 style="margin-top:0"><?php esc_html_e( 'Connect this site to your workspace', 'agenekt' ); ?></h2>
				<p>
				<?php
				/* translators: %s: app host. */
				echo esc_html( sprintf( __( 'You will sign in at %s and approve the connection. It takes about ten seconds and no API key is needed.', 'agenekt' ), wp_parse_url( $app, PHP_URL_HOST ) ) );
				?>
				</p>
				<?php self::action_button( 'appconnect_connect', __( 'Connect', 'agenekt' ), 'button button-primary button-hero' ); ?>
				<p class="description"><?php esc_html_e( 'Once connected, your forms, booking calendars, chat widgets and other items appear in pickers in the block editor and Elementor, and you can send contacts, orders and support requests to your workspace.', 'agenekt' ); ?></p>
			</div>

			<h2><?php esc_html_e( 'App address', 'agenekt' ); ?></h2>
			<?php
			self::settings_form_open();
			self::row( __( 'App address', 'agenekt' ), 'appconnect_app_url', self::input( 'app_url', 'url' ), __( 'Where you sign in. Keep the default unless your agency gave you its own address. Save before pressing Connect.', 'agenekt' ) );
			self::settings_form_close();
			?>

			<details style="margin-top:12px">
				<summary><strong><?php esc_html_e( 'Cannot use the Connect button?', 'agenekt' ); ?></strong></summary>
				<p><?php esc_html_e( 'Embeds also work without connecting: enter your workspace slug (the part after /form/ in your form links) and use shortcodes. Contacts, events, support requests and pickers need a connection.', 'agenekt' ); ?></p>
				<?php
				self::settings_form_open();
				self::row( __( 'Workspace slug', 'agenekt' ), 'appconnect_workspace', self::input( 'workspace' ) );
				self::settings_form_close();
				?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="appconnect_manual_key" />
					<?php wp_nonce_field( 'appconnect_manual_key' ); ?>
					<p>
						<label for="appconnect_key"><?php esc_html_e( 'Or paste a site key from your workspace support team:', 'agenekt' ); ?></label><br />
						<input type="password" id="appconnect_key" name="appconnect_key" class="regular-text" autocomplete="off" placeholder="rsk_site_…" />
						<button type="submit" class="button"><?php esc_html_e( 'Connect with key', 'agenekt' ); ?></button>
					</p>
				</form>
			</details>
			<?php
			return;
		}

		$data      = AppConnect_Connection::data();
		$workspace = AppConnect_Connection::workspace();
		$manifest  = AppConnect_Connection::manifest();
		$types     = array(
			'platform'    => __( 'Platform workspace', 'agenekt' ),
			'agency'      => __( 'Agency', 'agenekt' ),
			'sub-account' => __( 'Client account', 'agenekt' ),
		);
		if ( get_option( 'appconnect_revoked' ) ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'The workspace no longer accepts this site\'s key — it was probably disconnected from the workspace\'s settings. Disconnect here, then press Connect again.', 'agenekt' ) . '</p></div>';
		}
		?>
		<div class="card" style="max-width:none;padding:20px 24px">
			<h2 style="margin-top:0">✅ <?php esc_html_e( 'Connected', 'agenekt' ); ?></h2>
			<table class="widefat striped" style="max-width:720px">
				<tbody>
					<tr><th><?php esc_html_e( 'Workspace', 'agenekt' ); ?></th><td><strong><?php echo esc_html( isset( $workspace['name'] ) ? $workspace['name'] : '—' ); ?></strong> <?php echo isset( $workspace['type'], $types[ $workspace['type'] ] ) ? '(' . esc_html( $types[ $workspace['type'] ] ) . ')' : ''; ?></td></tr>
					<tr><th><?php esc_html_e( 'App address', 'agenekt' ); ?></th><td><a href="<?php echo esc_url( AppConnect_Settings::app_url() ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( AppConnect_Settings::app_url() ); ?></a></td></tr>
					<tr><th><?php esc_html_e( 'Connected since', 'agenekt' ); ?></th><td><?php echo esc_html( ! empty( $data['connected_at'] ) ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $data['connected_at'] ) : '—' ); ?></td></tr>
					<tr><th><?php esc_html_e( 'Site key', 'agenekt' ); ?></th><td><code><?php echo esc_html( isset( $data['key_hint'] ) ? $data['key_hint'] : '' ); ?></code> <span class="description"><?php esc_html_e( 'stored encrypted', 'agenekt' ); ?></span></td></tr>
				</tbody>
			</table>
			<p style="margin-top:16px">
				<?php
				self::action_button( 'appconnect_refresh', __( 'Refresh from workspace', 'agenekt' ) );
				echo '<button type="button" class="button" id="appconnect-test" style="margin:0 8px 8px 0">' . esc_html__( 'Check connection', 'agenekt' ) . '</button>';
				self::action_button( 'appconnect_disconnect', __( 'Disconnect', 'agenekt' ), 'button button-link-delete', __( 'Disconnect this site? Embeds keep working, but contacts, events and support requests stop.', 'agenekt' ) );
				?>
			</p>
			<div id="appconnect-test-result" aria-live="polite"></div>
		</div>

		<?php if ( is_array( $manifest ) && ! empty( $manifest['modules'] ) ) : ?>
			<h2><?php esc_html_e( 'What your workspace offers here', 'agenekt' ); ?></h2>
			<table class="widefat striped" style="max-width:720px">
				<thead><tr><th><?php esc_html_e( 'Feature', 'agenekt' ); ?></th><th><?php esc_html_e( 'Available', 'agenekt' ); ?></th><th><?php esc_html_e( 'Items', 'agenekt' ); ?></th></tr></thead>
				<tbody>
				<?php
				$counts = array(
					'forms'       => 'forms',
					'surveys'     => 'surveys',
					'quizzes'     => 'quizzes',
					'stores'      => 'stores',
					'webinars'    => 'webinars',
					'funnels'     => 'funnels',
					'calendars'   => 'calendars',
					'chat-widget' => 'chatWidgets',
					'reputation'  => 'reviewWidgets',
				);
				foreach ( (array) $manifest['modules'] as $m ) {
					$key   = isset( $m['key'] ) ? $m['key'] : '';
					$items = isset( $counts[ $key ] ) ? count( AppConnect_Connection::items( $counts[ $key ] ) ) : null;
					printf(
						'<tr><td>%1$s</td><td>%2$s</td><td>%3$s</td></tr>',
						esc_html( isset( $m['label'] ) ? $m['label'] : $key ),
						! empty( $m['active'] ) ? esc_html__( 'Yes', 'agenekt' ) : esc_html__( 'Not yet', 'agenekt' ),
						null === $items ? '—' : esc_html( (string) $items )
					);
				}
				?>
				</tbody>
			</table>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Embeds', 'agenekt' ); ?></h2>
		<?php
		self::settings_form_open();
		self::row( __( 'Extra domains', 'agenekt' ), 'appconnect_allowed_hosts', self::textarea( 'allowed_hosts' ), __( 'For safety only links on your app address can be embedded. Add any custom domains your funnels or stores use, one per line.', 'agenekt' ) );
		self::settings_form_close();
	}

	/* Chat -------------------------------------------------------------- */

	/**
	 * Chat tab.
	 */
	private static function tab_chat() {
		$widgets = AppConnect_Connection::items( 'chatWidgets' );
		$current = (string) AppConnect_Settings::get( 'chat_widget' );
		echo '<p>' . esc_html__( 'Show your AI chat as a floating button on every page, or place it inside a page with the Chat block.', 'agenekt' ) . '</p>';
		self::settings_form_open();
		self::row( __( 'Show on every page', 'agenekt' ), 'appconnect_chat_enabled', self::checkbox( 'chat_enabled', __( 'Show the floating chat button across the site', 'agenekt' ) ) );
		if ( $widgets ) {
			$options = '<option value="">' . esc_html__( '— Choose a chat widget —', 'agenekt' ) . '</option>';
			$found   = false;
			foreach ( $widgets as $w ) {
				$found    = $found || $w['id'] === $current;
				$options .= sprintf( '<option value="%1$s" %2$s>%3$s%4$s</option>', esc_attr( $w['id'] ), selected( $current, $w['id'], false ), esc_html( $w['name'] ), 'active' === $w['status'] ? '' : ' (' . esc_html( $w['status'] ) . ')' );
			}
			if ( '' !== $current && ! $found ) {
				$options .= sprintf( '<option value="%1$s" selected>%1$s</option>', esc_attr( $current ) );
			}
			$html = '<select id="appconnect_chat_widget" name="' . esc_attr( self::name( 'chat_widget' ) ) . '">' . $options . '</select>';
			self::row( __( 'Chat widget', 'agenekt' ), 'appconnect_chat_widget', $html, __( 'Add this site\'s domain to the widget\'s allowed domains in your workspace. A widget marked draft or inactive will not show.', 'agenekt' ) );
		} else {
			self::row( __( 'Chat widget ID', 'agenekt' ), 'appconnect_chat_widget', self::input( 'chat_widget' ), AppConnect_Connection::is_connected() ? __( 'Your workspace has no chat widget yet. Create one in the app, then press Refresh on the Connection tab.', 'agenekt' ) : __( 'Copy it from the chat widget\'s install screen, or connect this site to pick it from a list.', 'agenekt' ) );
		}
		self::row( __( 'Hide on these pages', 'agenekt' ), 'appconnect_chat_exclude', self::textarea( 'chat_exclude' ), __( 'Page IDs, slugs or paths (like /checkout/), one per line.', 'agenekt' ) );
		self::settings_form_close();
	}

	/* Sync -------------------------------------------------------------- */

	/**
	 * Sync tab.
	 */
	private static function tab_sync() {
		if ( ! AppConnect_Connection::is_connected() ) {
			echo '<div class="notice notice-info inline"><p>' . esc_html__( 'Connect this site first (Connection tab). Then choose here what it sends to your workspace.', 'agenekt' ) . '</p></div>';
			return;
		}
		$forms = AppConnect_Sync::detected_form_plugins();
		echo '<p>' . esc_html__( 'Choose what this site sends to your workspace. People are matched by email: an existing contact is updated, a new one is created. Sending never subscribes anyone to marketing.', 'agenekt' ) . '</p>';
		self::settings_form_open();
		self::row( __( 'Website users', 'agenekt' ), 'appconnect_sync_users', self::checkbox( 'sync_users', __( 'Send people who create an account on this site', 'agenekt' ) ) );
		self::row(
			__( 'WooCommerce', 'agenekt' ),
			'appconnect_sync_woo',
			self::checkbox( 'sync_woo', __( 'Send customers, and orders when they are paid, refunded or cancelled', 'agenekt' ) ),
			class_exists( 'WooCommerce' ) ? '' : __( 'WooCommerce is not active on this site.', 'agenekt' )
		);
		self::row(
			__( 'Other form plugins', 'agenekt' ),
			'appconnect_sync_forms',
			self::checkbox( 'sync_forms', __( 'Send submissions that include an email address', 'agenekt' ) ),
			$forms
				/* translators: %s: list of form plugins. */
				? sprintf( __( 'Found: %s. Password and payment fields are never sent.', 'agenekt' ), implode( ', ', $forms ) )
				: __( 'Works with Contact Form 7, Elementor Pro Forms, WPForms, Gravity Forms and Ninja Forms. None is active right now.', 'agenekt' )
		);
		self::settings_form_close();

		echo '<h2>' . esc_html__( 'Send existing users', 'agenekt' ) . '</h2>';
		$state = get_option( AppConnect_Sync::BACKFILL_OPTION );
		if ( is_array( $state ) ) {
			if ( ! empty( $state['finished'] ) ) {
				/* translators: %d: number of users. */
				echo '<p>' . esc_html( sprintf( __( 'Done: %d users were queued. See the Activity tab for what was sent.', 'agenekt' ), (int) $state['offset'] ) ) . '</p>';
			} else {
				/* translators: 1: users queued so far, 2: total users. */
				echo '<p>' . esc_html( sprintf( __( 'In progress: %1$d of %2$d users queued.', 'agenekt' ), (int) $state['offset'], (int) $state['total'] ) ) . '</p>';
			}
		}
		echo '<p>' . esc_html__( 'Adds everyone who already has an account on this site to your workspace. Safe to run again: people already there are updated, not duplicated.', 'agenekt' ) . '</p>';
		self::action_button( 'appconnect_backfill', __( 'Send existing users', 'agenekt' ), 'button', __( 'Send every user of this site to your workspace?', 'agenekt' ) );

		echo '<h2>' . esc_html__( 'Start workflows from this site', 'agenekt' ) . '</h2>';
		echo '<p>' . esc_html__( 'In your workspace, create a workflow and choose the "Website Activity" trigger. Pick what should start it — a form submission, a new account, a new customer, or an order paid, refunded or cancelled — and optionally this website or a form name. The contact is created or matched by email before the workflow runs.', 'agenekt' ) . '</p>';
		echo '<p class="description">' . esc_html__( 'Forms, surveys, quizzes and booking calendars from your workspace that you embed here already start their own triggers (such as "Form Submitted") — no setup needed on this tab.', 'agenekt' ) . '</p>';
		echo '<details><summary>' . esc_html__( 'Advanced: event names for the "Custom Trigger" start', 'agenekt' ) . '</summary>';
		echo '<table class="widefat striped" style="max-width:720px;margin-top:8px"><tbody>';
		foreach ( AppConnect_Sync::events() as $name => $meaning ) {
			echo '<tr><td><code>' . esc_html( $name ) . '</code></td><td>' . esc_html( $meaning ) . '</td></tr>';
		}
		echo '</tbody></table></details>';
	}

	/* Activity ---------------------------------------------------------- */

	/**
	 * Activity tab: what was sent, what is waiting, what failed.
	 */
	private static function tab_activity() {
		$counts = AppConnect_Queue::counts();
		$last   = (int) get_option( 'appconnect_queue_last_run' );
		$filter = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- filter only.
		$filter = in_array( $filter, array( 'pending', 'done', 'failed' ), true ) ? $filter : '';
		$labels = array(
			'pending' => __( 'Waiting', 'agenekt' ),
			'done'    => __( 'Sent', 'agenekt' ),
			'failed'  => __( 'Failed', 'agenekt' ),
		);
		?>
		<p>
			<?php
			foreach ( $labels as $status => $label ) {
				printf(
					'<a href="%1$s" class="button %4$s" style="margin-right:6px">%2$s: <strong>%3$d</strong></a>',
					esc_url( AppConnect_Connection::screen_url( array( 'tab' => 'activity', 'status' => $status ) ) ),
					esc_html( $label ),
					(int) $counts[ $status ],
					$filter === $status ? 'button-primary' : ''
				);
			}
			if ( '' !== $filter ) {
				echo '<a href="' . esc_url( AppConnect_Connection::screen_url( array( 'tab' => 'activity' ) ) ) . '">' . esc_html__( 'Show all', 'agenekt' ) . '</a>';
			}
			?>
		</p>
		<p class="description">
			<?php
			echo esc_html(
				$last
					/* translators: %s: time since the last run. */
					? sprintf( __( 'Sent automatically every few minutes. Last run %s ago. Sent items are kept for 7 days, failed ones for 30.', 'agenekt' ), human_time_diff( $last ) )
					: __( 'Sent automatically every few minutes. Sent items are kept for 7 days, failed ones for 30.', 'agenekt' )
			);
			?>
		</p>
		<p>
			<?php
			if ( $counts['pending'] ) {
				self::action_button( 'appconnect_send_now', __( 'Send waiting items now', 'agenekt' ) );
			}
			if ( $counts['failed'] ) {
				self::action_button( 'appconnect_retry', __( 'Retry failed items', 'agenekt' ), 'button button-primary' );
			}
			?>
		</p>
		<?php
		$rows = AppConnect_Queue::recent( 100, $filter );
		if ( ! $rows ) {
			echo '<div class="card" style="max-width:none"><p>' . esc_html__( 'Nothing sent yet. Turn on what to send on the Sync tab — new sign-ups, orders and form submissions then show up here.', 'agenekt' ) . '</p></div>';
			return;
		}
		$events = AppConnect_Sync::events();
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'When', 'agenekt' ) . '</th><th>' . esc_html__( 'What', 'agenekt' ) . '</th><th>' . esc_html__( 'From', 'agenekt' ) . '</th><th>' . esc_html__( 'Status', 'agenekt' ) . '</th><th>' . esc_html__( 'Details', 'agenekt' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$status = isset( $labels[ $row->status ] ) ? $labels[ $row->status ] : $row->status;
			if ( 'pending' === $row->status && (int) $row->attempts > 0 ) {
				/* translators: %d: attempts so far. */
				$status .= ' ' . sprintf( __( '(retrying, %d tries)', 'agenekt' ), (int) $row->attempts );
			}
			printf(
				'<tr><td>%1$s</td><td>%2$s</td><td>%3$s</td><td>%4$s</td><td>%5$s</td></tr>',
				esc_html( human_time_diff( strtotime( $row->created_at . ' UTC' ) ) . ' ' . __( 'ago', 'agenekt' ) ),
				esc_html( isset( $events[ $row->event ] ) ? $events[ $row->event ] : $row->event ),
				esc_html( $row->source ),
				esc_html( $status ),
				esc_html( (string) $row->last_error )
			);
		}
		echo '</tbody></table>';
	}

	/* Add to pages ------------------------------------------------------ */

	/**
	 * Reference for blocks, widgets and shortcodes.
	 */
	private static function tab_embeds() {
		$brand = AppConnect_Settings::brand_name();
		?>
		<p>
		<?php
		/* translators: %s: brand name. */
		echo esc_html( sprintf( __( 'In the block editor or Elementor, look for the "%s" category: pick a form, calendar or page from the list. Or use these shortcodes anywhere:', 'agenekt' ), $brand ) );
		?>
		</p>
		<table class="widefat striped">
			<tbody>
				<tr><td><code>[appconnect_form form="contact-us"]</code></td><td><?php esc_html_e( 'A form in the page. Add mode="popup", "slide" or "button" for other displays.', 'agenekt' ); ?></td></tr>
				<tr><td><code>[appconnect_booking url="https://…"]</code></td><td><?php esc_html_e( 'A booking calendar. Same for appconnect_survey, appconnect_quiz, appconnect_funnel, appconnect_store and appconnect_webinar.', 'agenekt' ); ?></td></tr>
				<tr><td><code>[appconnect_embed type="page" url="https://…" height="900"]</code></td><td><?php esc_html_e( 'Any other public page from your workspace.', 'agenekt' ); ?></td></tr>
				<tr><td><code>[appconnect_chat height="600"]</code></td><td><?php esc_html_e( 'The chat inside the page instead of the floating button.', 'agenekt' ); ?></td></tr>
				<tr><td><code>[appconnect_support phone="1" company="0"]</code></td><td><?php esc_html_e( 'A support request form. Requests arrive as tickets in your workspace (needs a connection).', 'agenekt' ); ?></td></tr>
				<tr><td><code>[appconnect_reviews widget="rw_…"]</code></td><td><?php esc_html_e( 'Your reviews widget.', 'agenekt' ); ?></td></tr>
				<tr><td><code>[appconnect_qr label="Scan me" download="1"]</code></td><td><?php esc_html_e( 'A QR code for this page. Add url="…" for any other link.', 'agenekt' ); ?></td></tr>
			</tbody>
		</table>
		<?php
	}

	/* Connection check -------------------------------------------------- */

	/**
	 * Load the settings screen script (the "Check connection" button and
	 * the confirmation questions) on this plugin's screen only.
	 *
	 * @param string $hook Current admin screen.
	 */
	public static function enqueue_assets( $hook ) {
		if ( 'toplevel_page_appconnect' !== $hook ) {
			return;
		}
		wp_enqueue_script( 'appconnect-admin', APPCONNECT_URL . 'assets/js/appconnect-admin.js', array(), APPCONNECT_VERSION, true );
		wp_localize_script(
			'appconnect-admin',
			'appconnectAdmin',
			array(
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'appconnect_test' ),
				'checking' => __( 'Checking…', 'agenekt' ),
				'failed'   => __( 'The check could not run. Reload the page and try again.', 'agenekt' ),
			)
		);
	}

	/**
	 * Connection check (admins only).
	 */
	public static function ajax_test() {
		check_ajax_referer( 'appconnect_test' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'checks' => array() ), 403 );
		}

		$checks = array();
		$app    = AppConnect_Settings::app_url();

		$ping = AppConnect_Connection::request( 'GET', '' );
		if ( $ping['ok'] ) {
			delete_option( 'appconnect_revoked' );
		}
		$checks[] = array(
			'ok'      => $ping['ok'],
			'message' => $ping['ok']
				? __( 'The workspace accepts this site\'s key.', 'agenekt' )
				: ( 401 === $ping['status']
					? __( 'The workspace no longer accepts this site\'s key. Disconnect, then press Connect again.', 'agenekt' )
					/* translators: %s: app address. */
					: sprintf( __( 'This site cannot reach %s. Check the address, or ask your host whether outgoing connections are blocked.', 'agenekt' ), $app ) ),
		);

		$counts   = AppConnect_Queue::counts();
		$checks[] = array(
			'ok'      => 0 === $counts['failed'],
			/* translators: %d: failed items. */
			'message' => 0 === $counts['failed'] ? __( 'Nothing failed to send.', 'agenekt' ) : sprintf( _n( '%d item failed to send — see the Activity tab.', '%d items failed to send — see the Activity tab.', $counts['failed'], 'agenekt' ), $counts['failed'] ),
		);

		$cron_ok  = ! ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) || (int) get_option( 'appconnect_queue_last_run' ) > time() - HOUR_IN_SECONDS;
		$checks[] = array(
			'ok'      => $cron_ok,
			'message' => $cron_ok ? __( 'Background sending is running.', 'agenekt' ) : __( 'WordPress background tasks (WP-Cron) are switched off and no server task has run them in the last hour, so nothing is sent. Ask your host to run wp-cron.php every few minutes.', 'agenekt' ),
		);

		$widget = AppConnect_Settings::get( 'chat_widget' );
		if ( '' !== $widget ) {
			$res      = wp_remote_get( add_query_arg( 'widgetId', rawurlencode( $widget ), $app . '/api/v1/chat-widget/embed' ), array( 'timeout' => 8 ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			$code     = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
			$body     = is_wp_error( $res ) ? null : json_decode( wp_remote_retrieve_body( $res ), true );
			$ok       = 200 === $code && is_array( $body ) && ! empty( $body['success'] );
			$checks[] = array(
				'ok'      => $ok,
				'message' => $ok ? __( 'The chat widget was found and is active.', 'agenekt' ) : __( 'The chat widget was not found or is not active. Check that it is switched on in your workspace.', 'agenekt' ),
			);
		}

		wp_send_json_success( array( 'checks' => $checks ) );
	}

	/* Dashboard and notices --------------------------------------------- */

	/**
	 * Dashboard widget for administrators.
	 */
	public static function dashboard_widget() {
		if ( current_user_can( 'manage_options' ) ) {
			wp_add_dashboard_widget( 'appconnect_status', AppConnect_Settings::brand_name(), array( __CLASS__, 'render_dashboard_widget' ) );
		}
	}

	/**
	 * Dashboard widget body.
	 */
	public static function render_dashboard_widget() {
		if ( ! AppConnect_Connection::is_connected() ) {
			echo '<p>' . esc_html__( 'This site is not connected to your workspace yet.', 'agenekt' ) . '</p>';
			echo '<p><a class="button button-primary" href="' . esc_url( AppConnect_Connection::screen_url() ) . '">' . esc_html__( 'Connect now', 'agenekt' ) . '</a></p>';
			return;
		}
		$workspace = AppConnect_Connection::workspace();
		$counts    = AppConnect_Queue::counts();
		/* translators: %s: workspace name. */
		echo '<p>✅ ' . esc_html( sprintf( __( 'Connected to %s.', 'agenekt' ), isset( $workspace['name'] ) ? $workspace['name'] : '' ) ) . '</p>';
		echo '<ul>';
		/* translators: %d: count. */
		echo '<li>' . esc_html( sprintf( __( 'Sent in the last 7 days: %d', 'agenekt' ), $counts['done'] ) ) . '</li>';
		/* translators: %d: count. */
		echo '<li>' . esc_html( sprintf( __( 'Waiting to send: %d', 'agenekt' ), $counts['pending'] ) ) . '</li>';
		if ( $counts['failed'] ) {
			/* translators: %d: count. */
			echo '<li><strong style="color:#b32d2e">' . esc_html( sprintf( __( 'Failed: %d', 'agenekt' ), $counts['failed'] ) ) . '</strong></li>';
		}
		echo '</ul>';
		echo '<p><a href="' . esc_url( AppConnect_Connection::screen_url( array( 'tab' => 'activity' ) ) ) . '">' . esc_html__( 'See activity', 'agenekt' ) . '</a> · <a href="' . esc_url( AppConnect_Settings::app_url() ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Open workspace', 'agenekt' ) . '</a></p>';
	}

	/**
	 * One site-wide warning when the workspace stopped accepting the key.
	 */
	public static function global_notice() {
		if ( ! current_user_can( 'manage_options' ) || ! get_option( 'appconnect_revoked' ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( $screen && false !== strpos( (string) $screen->id, self::PAGE ) ) {
			return; // The settings screen explains it already.
		}
		printf(
			'<div class="notice notice-warning"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
			/* translators: %s: brand name. */
			esc_html( sprintf( __( '%s: your workspace no longer accepts this site, so contacts and support requests are not being sent.', 'agenekt' ), AppConnect_Settings::brand_name() ) ),
			esc_url( AppConnect_Connection::screen_url() ),
			esc_html__( 'Reconnect', 'agenekt' )
		);
	}
}
