<?php
/**
 * Plugin Name: Order API Integration
 * Plugin URI: https://example.com/order-api-integration
 * Description: Integrates WordPress/WooCommerce with an external Order Management REST API for order synchronization, tracking, POD, and cancellation.
 * Version: 1.0.0
 * Author: Your Name
 * Author URI: https://example.com
 * Text Domain: order-api-integration
 * Domain Path: /languages
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * WC requires at least: 5.0.0
 * WC tested up to: 8.9.0
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Define plugin constants
define( 'OAPI_VERSION', '1.0.0' );
define( 'OAPI_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'OAPI_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'OAPI_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'OAPI_PLUGIN_FILE', __FILE__ );

/**
 * Main plugin class
 */
final class Order_API_Integration {

	/**
	 * Plugin instance
	 *
	 * @var Order_API_Integration
	 */
	private static $instance = null;

	/**
	 * Get plugin instance
	 *
	 * @return Order_API_Integration
	 */
	public static function instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor
	 */
	private function __construct() {
		$this->init();
	}

	/**
	 * Initialize plugin
	 */
	private function init() {
		// Load plugin textdomain
		add_action( 'plugins_loaded', array( $this, 'load_textdomain' ) );
		
		// Load core classes
		$this->load_dependencies();
		
		// Initialize hooks
		add_action( 'init', array( $this, 'init_hooks' ) );
	}

	/**
	 * Check if WooCommerce is active
	 */
	public function check_woocommerce() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( $this, 'woocommerce_missing_notice' ) );
			return false;
		}
		return true;
	}

	/**
	 * Display notice if WooCommerce is missing
	 */
	public function woocommerce_missing_notice() {
		?>
		<div class="error">
			<p>
				<strong><?php esc_html_e( 'Order API Integration', 'order-api-integration' ); ?></strong>
				<?php esc_html_e( 'requires WooCommerce to be installed and active.', 'order-api-integration' ); ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Load plugin textdomain
	 */
	public function load_textdomain() {
		load_plugin_textdomain(
			'order-api-integration',
			false,
			dirname( OAPI_PLUGIN_BASENAME ) . '/languages'
		);
	}

	/**
	 * Load plugin dependencies
	 */
	private function load_dependencies() {
		require_once OAPI_PLUGIN_DIR . 'includes/class-oapi-settings.php';
		require_once OAPI_PLUGIN_DIR . 'includes/class-oapi-logger.php';
		require_once OAPI_PLUGIN_DIR . 'includes/class-oapi-client.php';
		require_once OAPI_PLUGIN_DIR . 'includes/class-oapi-auth.php';
		require_once OAPI_PLUGIN_DIR . 'includes/class-oapi-orders.php';
		require_once OAPI_PLUGIN_DIR . 'includes/class-oapi-hooks.php';
		
		// Load product fields (requires WooCommerce)
		if ( class_exists( 'WooCommerce' ) ) {
			require_once OAPI_PLUGIN_DIR . 'includes/class-oapi-product-fields.php';
		}
		
		if ( is_admin() ) {
			require_once OAPI_PLUGIN_DIR . 'admin/settings-page.php';
		}
	}

	/**
	 * Initialize hooks
	 */
	public function init_hooks() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		// Enqueue admin assets
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );

		// Initialize hooks class
		OAPI_Hooks::instance();
	}

	/**
	 * Enqueue admin assets
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_admin_assets( $hook ) {
		$screen = get_current_screen();
		
		// Only load on order edit pages and WooCommerce settings
		$is_order_page = (
			'post.php' === $hook ||
			'woocommerce_page_wc-orders' === $screen->id ||
			'woocommerce_page_wc-settings' === $screen->id
		);
		
		if ( ! $is_order_page ) {
			return;
		}

		wp_enqueue_style(
			'oapi-admin',
			OAPI_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			OAPI_VERSION
		);

		wp_enqueue_script(
			'oapi-admin',
			OAPI_PLUGIN_URL . 'assets/js/admin.js',
			array( 'jquery' ),
			OAPI_VERSION,
			true
		);
	}

	/**
	 * Get plugin version
	 *
	 * @return string
	 */
	public function get_version() {
		return OAPI_VERSION;
	}
}

/**
 * Main plugin instance
 *
 * @return Order_API_Integration
 */
function OAPI() {
	return Order_API_Integration::instance();
}

// Declare WooCommerce feature compatibility (must be before woocommerce_init)
add_action( 'before_woocommerce_init', function() {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
	}
} );

// Initialize plugin only after WooCommerce is loaded
add_action( 'woocommerce_loaded', 'oapi_init_plugin' );

/**
 * Initialize plugin after WooCommerce is loaded
 */
function oapi_init_plugin() {
	// Double check WooCommerce is active
	if ( ! class_exists( 'WooCommerce' ) ) {
		return;
	}
	
	// Initialize plugin
	OAPI();
}

// Register activation and deactivation hooks
register_activation_hook( __FILE__, 'oapi_activate' );
register_deactivation_hook( __FILE__, 'oapi_deactivate' );

/**
 * Plugin activation hook
 */
function oapi_activate() {
	// Register custom cron interval
	add_filter( 'cron_schedules', 'oapi_add_cron_interval' );
	
	// Schedule cron job on activation
	if ( ! wp_next_scheduled( 'oapi_sync_order_statuses' ) ) {
		wp_schedule_event( time(), 'oapi_ten_minutes', 'oapi_sync_order_statuses' );
	}
}

/**
 * Add custom cron interval
 *
 * @param array $schedules Existing cron schedules.
 * @return array Modified schedules.
 */
function oapi_add_cron_interval( $schedules ) {
	$schedules['oapi_ten_minutes'] = array(
		'interval' => 600, // 10 minutes in seconds
		'display'  => __( 'Every 10 Minutes', 'order-api-integration' ),
	);
	return $schedules;
}

/**
 * Plugin deactivation hook
 */
function oapi_deactivate() {
	// Clear scheduled cron job on deactivation
	wp_clear_scheduled_hook( 'oapi_sync_order_statuses' );
}

