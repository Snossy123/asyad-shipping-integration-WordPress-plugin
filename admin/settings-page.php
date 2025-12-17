<?php
/**
 * Admin settings page
 *
 * @package Order_API_Integration
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Initialize admin menu and settings page
 */
class OAPI_Admin_Settings {

	/**
	 * Settings instance
	 *
	 * @var OAPI_Settings
	 */
	private $settings;

	/**
	 * Constructor
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );
		add_action( 'admin_init', array( $this, 'handle_form_submission' ) );
		add_action( 'admin_notices', array( $this, 'display_admin_notices' ) );
	}

	/**
	 * Add admin menu
	 */
	public function add_admin_menu() {
		add_menu_page(
			__( 'Order API', 'order-api-integration' ),
			__( 'Order API', 'order-api-integration' ),
			'manage_options',
			'order-api-integration',
			array( $this, 'render_settings_page' ),
			'dashicons-admin-generic',
			56
		);
	}

	/**
	 * Handle form submission
	 */
	public function handle_form_submission() {
		// Check if form was submitted
		if ( ! isset( $_POST['oapi_settings_submit'] ) ) {
			return;
		}

		// Verify nonce
		if ( ! isset( $_POST['oapi_settings_nonce'] ) || ! wp_verify_nonce( $_POST['oapi_settings_nonce'], 'oapi_settings_action' ) ) {
			wp_die( __( 'Security check failed.', 'order-api-integration' ) );
		}

		// Check user capabilities
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( __( 'You do not have sufficient permissions to access this page.', 'order-api-integration' ) );
		}

		$this->settings = new OAPI_Settings();

		// Handle login form submission
		if ( isset( $_POST['oapi_login_submit'] ) ) {
			$this->handle_login();
			return;
		}

		// Handle settings form submission
		$new_settings = array();

		// API Base URL - sanitize and validate URL
		if ( isset( $_POST['oapi_api_base_url'] ) ) {
			$api_url = esc_url_raw( trim( wp_unslash( $_POST['oapi_api_base_url'] ) ) );
			// Validate it's a proper URL
			if ( ! empty( $api_url ) && ! filter_var( $api_url, FILTER_VALIDATE_URL ) ) {
				set_transient( 'oapi_settings_notice', 'error', 30 );
				wp_safe_redirect( admin_url( 'admin.php?page=order-api-integration&settings-updated=0' ) );
				exit;
			}
			$new_settings['api_base_url'] = $api_url;
		}

		// API Token - sanitize text field
		if ( isset( $_POST['oapi_api_token'] ) ) {
			$new_settings['api_token'] = sanitize_text_field( trim( wp_unslash( $_POST['oapi_api_token'] ) ) );
		}

		// Enabled
		$new_settings['enabled'] = isset( $_POST['oapi_enabled'] ) ? true : false;

		// Auto Sync
		$new_settings['auto_sync'] = isset( $_POST['oapi_auto_sync'] ) ? true : false;

		// Debug Mode
		$new_settings['debug_mode'] = isset( $_POST['oapi_debug_mode'] ) ? true : false;
		
		// Warehouse Name
		if ( isset( $_POST['oapi_warehouse_name'] ) ) {
			$new_settings['warehouse_name'] = sanitize_text_field( trim( $_POST['oapi_warehouse_name'] ) );
		}

		// Save settings
		$result = $this->settings->update_settings( $new_settings );

		if ( $result ) {
			set_transient( 'oapi_settings_notice', 'success', 30 );
		} else {
			set_transient( 'oapi_settings_notice', 'error', 30 );
		}

		// Redirect to prevent form resubmission
		wp_safe_redirect( admin_url( 'admin.php?page=order-api-integration&settings-updated=1' ) );
		exit;
	}

	/**
	 * Handle login form submission
	 *
	 * Validates and sanitizes login credentials before API authentication.
	 * Password is not sanitized to preserve special characters.
	 */
	private function handle_login() {
		// Sanitize username/email input
		$username = isset( $_POST['oapi_username'] ) ? sanitize_text_field( wp_unslash( $_POST['oapi_username'] ) ) : '';
		
		// Password should not be sanitized to preserve special characters
		// But we validate it's not empty and is a string
		$password = isset( $_POST['oapi_password'] ) ? wp_unslash( $_POST['oapi_password'] ) : '';
		
		// Validate inputs
		if ( empty( $username ) || empty( $password ) || ! is_string( $password ) ) {
			set_transient( 'oapi_settings_notice', 'error_login_empty', 30 );
			return;
		}
		
		// Additional validation: username should be reasonable length
		if ( strlen( $username ) > 255 ) {
			set_transient( 'oapi_settings_notice', 'error_login_empty', 30 );
			return;
		}

		// Store username/password in settings for future use
		$this->settings->update_setting( 'api_username', $username );
		$this->settings->update_setting( 'api_password', $password );

		// Initialize API classes
		$client = new OAPI_Client( $this->settings );
		$auth = new OAPI_Auth( $client, $this->settings );

		// Attempt login
		$result = $auth->login( $username, $password );

		if ( is_wp_error( $result ) ) {
			set_transient( 'oapi_settings_notice', 'error_login_failed', 30 );
			set_transient( 'oapi_login_error_message', $result->get_error_message(), 30 );
		} else {
			set_transient( 'oapi_settings_notice', 'success_login', 30 );
		}
	}

	/**
	 * Display admin notices
	 */
	/**
	 * Display admin notices
	 *
	 * Shows success/error messages after form submissions.
	 * Only displays on the Order API settings page.
	 */
	public function display_admin_notices() {
		// Only show on our settings page - sanitize GET parameter
		$page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
		if ( 'order-api-integration' !== $page ) {
			return;
		}

		$notice = get_transient( 'oapi_settings_notice' );
		if ( false === $notice ) {
			return;
		}

		delete_transient( 'oapi_settings_notice' );

		switch ( $notice ) {
			case 'success':
				?>
				<div class="notice notice-success is-dismissible">
					<p><?php esc_html_e( 'Settings saved successfully.', 'order-api-integration' ); ?></p>
				</div>
				<?php
				break;

			case 'success_login':
				?>
				<div class="notice notice-success is-dismissible">
					<p><?php esc_html_e( 'Login successful! API token has been saved.', 'order-api-integration' ); ?></p>
				</div>
				<?php
				break;

			case 'error':
				?>
				<div class="notice notice-error is-dismissible">
					<p><?php esc_html_e( 'Error saving settings. Please try again.', 'order-api-integration' ); ?></p>
				</div>
				<?php
				break;

			case 'error_login_empty':
				?>
				<div class="notice notice-error is-dismissible">
					<p><?php esc_html_e( 'Please enter both username and password.', 'order-api-integration' ); ?></p>
				</div>
				<?php
				break;

			case 'error_login_failed':
				$error_message = get_transient( 'oapi_login_error_message' );
				delete_transient( 'oapi_login_error_message' );
				?>
				<div class="notice notice-error is-dismissible">
					<p>
						<strong><?php esc_html_e( 'Login failed:', 'order-api-integration' ); ?></strong>
						<?php echo esc_html( $error_message ? $error_message : __( 'Invalid credentials or API error.', 'order-api-integration' ) ); ?>
					</p>
				</div>
				<?php
				break;
		}
	}

	/**
	 * Render settings page
	 */
	public function render_settings_page() {
		// Check user capabilities
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( __( 'You do not have sufficient permissions to access this page.', 'order-api-integration' ) );
		}

		$this->settings = new OAPI_Settings();
		$current_settings = $this->settings->get_settings();

		// Get account info if authenticated
		$account_info = null;
		if ( ! empty( $current_settings['api_token'] ) && ! empty( $current_settings['api_base_url'] ) ) {
			$client = new OAPI_Client( $this->settings );
			$auth = new OAPI_Auth( $client, $this->settings );
			$account_result = $auth->get_account();
			if ( ! is_wp_error( $account_result ) && isset( $account_result['body'] ) ) {
				$account_info = $account_result['body'];
			}
		}
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<div class="oapi-settings-container" style="max-width: 800px;">
				<!-- Settings Form -->
				<div class="oapi-settings-section">
					<h2><?php esc_html_e( 'API Configuration', 'order-api-integration' ); ?></h2>
					
					<form method="post" action="">
						<?php wp_nonce_field( 'oapi_settings_action', 'oapi_settings_nonce' ); ?>
						
						<table class="form-table" role="presentation">
							<tbody>
								<tr>
									<th scope="row">
										<label for="oapi_enabled"><?php esc_html_e( 'Enable Integration', 'order-api-integration' ); ?></label>
									</th>
									<td>
										<label>
											<input type="checkbox" name="oapi_enabled" id="oapi_enabled" value="1" <?php checked( $current_settings['enabled'], true ); ?>>
											<?php esc_html_e( 'Enable Order API Integration', 'order-api-integration' ); ?>
										</label>
										<p class="description">
											<?php esc_html_e( 'Enable or disable the Order API Integration plugin.', 'order-api-integration' ); ?>
										</p>
									</td>
								</tr>
								<tr>
									<th scope="row">
										<label for="oapi_api_base_url"><?php esc_html_e( 'API Base URL', 'order-api-integration' ); ?></label>
									</th>
									<td>
										<input type="url" name="oapi_api_base_url" id="oapi_api_base_url" value="<?php echo esc_attr( $current_settings['api_base_url'] ); ?>" class="regular-text" placeholder="https://apix.stag.asyadexpress.com">
										<p class="description">
											<?php esc_html_e( 'The base URL for your Order Management API. Do not include trailing slash.', 'order-api-integration' ); ?>
										</p>
									</td>
								</tr>
								<tr>
									<th scope="row">
										<label for="oapi_api_token"><?php esc_html_e( 'API Token', 'order-api-integration' ); ?></label>
									</th>
									<td>
										<input type="password" name="oapi_api_token" id="oapi_api_token" value="<?php echo esc_attr( $current_settings['api_token'] ); ?>" class="regular-text">
										<p class="description">
											<?php esc_html_e( 'Your API authentication token. This will be used for Bearer token authentication.', 'order-api-integration' ); ?>
										</p>
									</td>
								</tr>
								<tr>
									<th scope="row">
										<label for="oapi_auto_sync"><?php esc_html_e( 'Auto Sync Orders', 'order-api-integration' ); ?></label>
									</th>
									<td>
										<label>
											<input type="checkbox" name="oapi_auto_sync" id="oapi_auto_sync" value="1" <?php checked( $current_settings['auto_sync'], true ); ?>>
											<?php esc_html_e( 'Automatically sync orders to API when payment is completed', 'order-api-integration' ); ?>
										</label>
										<p class="description">
											<?php esc_html_e( 'When enabled, orders will be automatically pushed to the API on checkout completion.', 'order-api-integration' ); ?>
										</p>
									</td>
								</tr>
								<tr>
									<th scope="row">
										<label for="oapi_warehouse_name"><?php esc_html_e( 'Warehouse Name', 'order-api-integration' ); ?></label>
									</th>
									<td>
										<input type="text" name="oapi_warehouse_name" id="oapi_warehouse_name" value="<?php echo esc_attr( $current_settings['warehouse_name'] ?? 'DUBAI_FC' ); ?>" class="regular-text" placeholder="DUBAI_FC">
										<p class="description">
											<?php esc_html_e( 'Warehouse name for order fulfillment (e.g., DUBAI_FC). Required by ASYAD API.', 'order-api-integration' ); ?>
										</p>
									</td>
								</tr>
								<tr>
									<th scope="row">
										<label for="oapi_debug_mode"><?php esc_html_e( 'Debug Mode', 'order-api-integration' ); ?></label>
									</th>
									<td>
										<label>
											<input type="checkbox" name="oapi_debug_mode" id="oapi_debug_mode" value="1" <?php checked( $current_settings['debug_mode'], true ); ?>>
											<?php esc_html_e( 'Enable debug logging', 'order-api-integration' ); ?>
										</label>
										<p class="description">
											<?php esc_html_e( 'When enabled, API requests and responses will be logged to PHP error log.', 'order-api-integration' ); ?>
										</p>
									</td>
								</tr>
							</tbody>
						</table>

						<?php submit_button( __( 'Save Settings', 'order-api-integration' ), 'primary', 'oapi_settings_submit' ); ?>
					</form>
				</div>

				<!-- Login Form -->
				<div class="oapi-settings-section" style="margin-top: 30px;">
					<h2><?php esc_html_e( 'API Login', 'order-api-integration' ); ?></h2>
					<p class="description">
						<?php esc_html_e( 'Login to get an API token automatically. The token will be saved after successful login.', 'order-api-integration' ); ?>
					</p>
					
					<form method="post" action="">
						<?php wp_nonce_field( 'oapi_settings_action', 'oapi_settings_nonce' ); ?>
						
						<table class="form-table" role="presentation">
							<tbody>
								<tr>
									<th scope="row">
										<label for="oapi_username"><?php esc_html_e( 'Username / Email', 'order-api-integration' ); ?></label>
									</th>
									<td>
										<input type="text" name="oapi_username" id="oapi_username" value="<?php echo esc_attr( $this->settings->get_setting( 'api_username', '' ) ); ?>" class="regular-text" required>
									</td>
								</tr>
								<tr>
									<th scope="row">
										<label for="oapi_password"><?php esc_html_e( 'Password', 'order-api-integration' ); ?></label>
									</th>
									<td>
										<input type="password" name="oapi_password" id="oapi_password" class="regular-text" required>
									</td>
								</tr>
							</tbody>
						</table>

						<?php submit_button( __( 'Login', 'order-api-integration' ), 'secondary', 'oapi_login_submit' ); ?>
					</form>
				</div>

				<!-- Account Info -->
				<?php if ( $account_info ) : ?>
				<div class="oapi-settings-section" style="margin-top: 30px;">
					<h2><?php esc_html_e( 'Account Information', 'order-api-integration' ); ?></h2>
					<div class="card" style="max-width: 600px;">
						<table class="form-table" role="presentation">
							<tbody>
								<?php if ( isset( $account_info['username'] ) || isset( $account_info['email'] ) ) : ?>
								<tr>
									<th scope="row"><?php esc_html_e( 'Username / Email', 'order-api-integration' ); ?></th>
									<td><?php echo esc_html( $account_info['username'] ?? $account_info['email'] ?? 'N/A' ); ?></td>
								</tr>
								<?php endif; ?>
								<?php if ( isset( $account_info['name'] ) || isset( $account_info['company'] ) ) : ?>
								<tr>
									<th scope="row"><?php esc_html_e( 'Name / Company', 'order-api-integration' ); ?></th>
									<td><?php echo esc_html( $account_info['name'] ?? $account_info['company'] ?? 'N/A' ); ?></td>
								</tr>
								<?php endif; ?>
								<?php if ( isset( $account_info['status'] ) ) : ?>
								<tr>
									<th scope="row"><?php esc_html_e( 'Status', 'order-api-integration' ); ?></th>
									<td><?php echo esc_html( $account_info['status'] ); ?></td>
								</tr>
								<?php endif; ?>
							</tbody>
						</table>
					</div>
				</div>
				<?php endif; ?>

				<!-- Status Sync Info -->
				<div class="oapi-settings-section" style="margin-top: 30px;">
					<h2><?php esc_html_e( 'Status Synchronization', 'order-api-integration' ); ?></h2>
					<div class="card" style="max-width: 600px;">
						<p>
							<?php esc_html_e( 'Order statuses are automatically synced from the API every 10 minutes via WP-Cron.', 'order-api-integration' ); ?>
						</p>
						<p>
							<strong><?php esc_html_e( 'Status Mapping:', 'order-api-integration' ); ?></strong>
						</p>
						<ul>
							<li><code>CREATED</code> → <?php esc_html_e( 'Processing', 'order-api-integration' ); ?></li>
							<li><code>IN_TRANSIT</code> → <?php esc_html_e( 'On Hold', 'order-api-integration' ); ?></li>
							<li><code>DELIVERED</code> → <?php esc_html_e( 'Completed', 'order-api-integration' ); ?></li>
							<li><code>CANCELLED</code> → <?php esc_html_e( 'Cancelled', 'order-api-integration' ); ?></li>
						</ul>
						<?php
						$next_sync = wp_next_scheduled( 'oapi_sync_order_statuses' );
						if ( $next_sync ) {
							?>
							<p>
								<strong><?php esc_html_e( 'Next sync:', 'order-api-integration' ); ?></strong>
								<?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $next_sync ) ); ?>
							</p>
							<?php
						}
						?>
					</div>
				</div>
			</div>
		</div>
		<?php
	}
}

// Initialize admin settings
new OAPI_Admin_Settings();
