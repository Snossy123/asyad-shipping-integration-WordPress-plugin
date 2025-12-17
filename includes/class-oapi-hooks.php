<?php
/**
 * WordPress/WooCommerce hooks class
 *
 * @package Order_API_Integration
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * OAPI_Hooks class
 *
 * Handles all WordPress and WooCommerce hooks
 */
class OAPI_Hooks {

	/**
	 * Plugin instance
	 *
	 * @var OAPI_Hooks
	 */
	private static $instance = null;

	/**
	 * Settings instance
	 *
	 * @var OAPI_Settings
	 */
	private $settings;

	/**
	 * Orders API instance
	 *
	 * @var OAPI_Orders
	 */
	private $orders;

	/**
	 * Get instance
	 *
	 * @return OAPI_Hooks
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
		$this->settings = new OAPI_Settings();
		
		// Initialize API classes
		$client = new OAPI_Client( $this->settings );
		$this->orders = new OAPI_Orders( $client, $this->settings );

		$this->init_hooks();
	}

	/**
	 * Initialize hooks
	 */
	private function init_hooks() {
		// Only proceed if plugin is enabled
		if ( ! $this->settings->is_enabled() ) {
			return;
		}

		// Hook into successful checkout to push order
		if ( $this->settings->is_auto_sync_enabled() ) {
			add_action( 'woocommerce_checkout_order_processed', array( $this, 'push_order_on_checkout' ), 10, 3 );
		}

		// Hook into order cancellation
		add_action( 'woocommerce_order_status_cancelled', array( $this, 'cancel_order_on_status_change' ), 10, 1 );

		// Add meta box for manual actions (legacy post type)
		add_action( 'add_meta_boxes', array( $this, 'add_order_meta_box' ) );

		// Add meta box for HPOS (High-Performance Order Storage)
		add_action( 'woocommerce_admin_order_data_after_order_details', array( $this, 'render_order_meta_box_hpos' ), 10, 1 );

		// Add order action buttons
		add_filter( 'woocommerce_order_actions', array( $this, 'add_order_actions' ), 10, 1 );
		
		// Add push order action to dropdown
		add_filter( 'woocommerce_order_actions', array( $this, 'add_push_order_action' ), 10, 1 );

		// Handle order action execution
		add_action( 'woocommerce_order_action_oapi_push_order', array( $this, 'handle_push_order_action' ) );
		add_action( 'woocommerce_order_action_oapi_track_order', array( $this, 'handle_track_order_action' ) );
		add_action( 'woocommerce_order_action_oapi_cancel_order', array( $this, 'handle_cancel_order_action' ) );
		add_action( 'woocommerce_order_action_oapi_view_pod', array( $this, 'handle_view_pod_action' ) );
		add_action( 'woocommerce_order_action_oapi_fetch_pod', array( $this, 'handle_view_pod_action' ) );

		// Handle AJAX actions
		add_action( 'wp_ajax_oapi_push_order', array( $this, 'ajax_push_order' ) );
		add_action( 'wp_ajax_oapi_track_order', array( $this, 'ajax_track_order' ) );
		add_action( 'wp_ajax_oapi_get_pod', array( $this, 'ajax_get_pod' ) );
		add_action( 'wp_ajax_oapi_cancel_order', array( $this, 'ajax_cancel_order' ) );

		// Schedule cron job for status syncing
		$this->schedule_status_sync();
		add_action( 'oapi_sync_order_statuses', array( $this, 'sync_all_order_statuses' ) );
	}

	/**
	 * Push order to API on successful checkout
	 *
	 * @param int    $order_id Order ID.
	 * @param array  $posted_data Posted checkout data.
	 * @param object $order Order object.
	 */
	public function push_order_on_checkout( $order_id, $posted_data = array(), $order = null ) {
		if ( ! $order ) {
			$order = wc_get_order( $order_id );
		}

		if ( ! $order ) {
			error_log( 'OAPI Checkout Error: Invalid order ID ' . $order_id );
			return;
		}

		// Check if order was already synced
		$already_synced = $order->get_meta( '_oapi_synced' );
		if ( $already_synced ) {
			return;
		}

		// Push order to API
		$result = $this->orders->push_order( $order );

		if ( ! is_wp_error( $result ) ) {
			$order->update_meta_data( '_oapi_synced', true );
			$order->update_meta_data( '_oapi_synced_at', current_time( 'mysql' ) );
			$order->save();

			error_log( 'OAPI Checkout: Order #' . $order_id . ' successfully pushed to API' );
			OAPI_Logger::log_order_operation( 'auto_push', $order_id, 'success', 'Order auto-pushed on checkout' );
		} else {
			error_log( 'OAPI Checkout Error: Failed to push order #' . $order_id . ' - ' . $result->get_error_message() );
			OAPI_Logger::log_order_operation( 'auto_push', $order_id, 'error', $result->get_error_message() );
		}
	}

	/**
	 * Cancel order in API when WooCommerce order is cancelled
	 *
	 * @param int $order_id Order ID.
	 */
	public function cancel_order_on_status_change( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		// Only cancel if order was previously synced
		$already_synced = $order->get_meta( '_oapi_synced' );
		if ( ! $already_synced ) {
			return;
		}

		$this->orders->cancel_order( $order, __( 'Order cancelled in WooCommerce', 'order-api-integration' ) );
	}

	/**
	 * Add meta box to order edit page (legacy post type)
	 *
	 * @param string $post_type Post type.
	 */
	public function add_order_meta_box( $post_type ) {
		if ( 'shop_order' !== $post_type ) {
			return;
		}

		add_meta_box(
			'oapi-order-actions',
			__( 'Order API Integration', 'order-api-integration' ),
			array( $this, 'render_order_meta_box' ),
			'shop_order',
			'side',
			'default'
		);
	}

	/**
	 * Render meta box for HPOS (High-Performance Order Storage)
	 *
	 * @param WC_Order $order Order object.
	 */
	public function render_order_meta_box_hpos( $order ) {
		if ( ! $order ) {
			return;
		}

		$synced = $order->get_meta( '_oapi_synced' );
		$external_id = $order->get_meta( '_oapi_external_order_id' );
		$tracking_status = $order->get_meta( '_oapi_tracking_status' );
		$tracking_number = $order->get_meta( '_oapi_tracking_number' );

		?>
		<div class="oapi-order-meta-box" style="background: #fff; border: 1px solid #ccd0d4; padding: 15px; margin: 20px 0; border-radius: 4px;">
			<h3 style="margin-top: 0;"><?php esc_html_e( 'Order API Integration', 'order-api-integration' ); ?></h3>
			
			<?php if ( $synced ) : ?>
				<p>
					<strong><?php esc_html_e( 'Status:', 'order-api-integration' ); ?></strong>
					<span style="color: green;"><?php esc_html_e( 'Synced', 'order-api-integration' ); ?></span>
				</p>
				<?php if ( $external_id ) : ?>
					<p>
						<strong><?php esc_html_e( 'External ID:', 'order-api-integration' ); ?></strong>
						<?php echo esc_html( $external_id ); ?>
					</p>
				<?php endif; ?>
			<?php else : ?>
				<p>
					<strong><?php esc_html_e( 'Status:', 'order-api-integration' ); ?></strong>
					<span style="color: orange;"><?php esc_html_e( 'Not Synced', 'order-api-integration' ); ?></span>
				</p>
			<?php endif; ?>

			<?php if ( $tracking_status ) : ?>
				<p>
					<strong><?php esc_html_e( 'Tracking Status:', 'order-api-integration' ); ?></strong>
					<?php echo esc_html( $tracking_status ); ?>
				</p>
			<?php endif; ?>

			<?php if ( $tracking_number ) : ?>
				<p>
					<strong><?php esc_html_e( 'Tracking Number:', 'order-api-integration' ); ?></strong>
					<?php echo esc_html( $tracking_number ); ?>
				</p>
			<?php endif; ?>
			
			<?php
			// Display product HS Codes if available (HPOS version)
			$order_items = $order->get_items();
			$has_hs_codes = false;
			foreach ( $order_items as $item ) {
				$product = $item->get_product();
				if ( $product && class_exists( 'OAPI_Product_Fields' ) ) {
					$hs_code = OAPI_Product_Fields::get_hs_code( $product );
					if ( ! empty( $hs_code ) ) {
						$has_hs_codes = true;
						break;
					}
				}
			}
			
			if ( $has_hs_codes ) : ?>
				<div style="margin-top: 15px; padding-top: 15px; border-top: 1px solid #ddd;">
					<strong><?php esc_html_e( 'Product HS Codes:', 'order-api-integration' ); ?></strong>
					<ul style="margin: 5px 0; padding-left: 20px;">
						<?php
						foreach ( $order_items as $item ) {
							$product = $item->get_product();
							if ( $product && class_exists( 'OAPI_Product_Fields' ) ) {
								$hs_code = OAPI_Product_Fields::get_hs_code( $product );
								if ( ! empty( $hs_code ) ) {
									echo '<li>' . esc_html( $item->get_name() ) . ': <code>' . esc_html( $hs_code ) . '</code></li>';
								}
							}
						}
						?>
					</ul>
				</div>
			<?php endif; ?>

			<p>
				<button type="button" class="button oapi-push-order" data-order-id="<?php echo esc_attr( $order->get_id() ); ?>">
					<?php esc_html_e( 'Push to API', 'order-api-integration' ); ?>
				</button>
			</p>

			<?php if ( $synced ) : ?>
				<p>
					<button type="button" class="button oapi-track-order" data-order-id="<?php echo esc_attr( $order->get_id() ); ?>">
						<?php esc_html_e( 'Track Order', 'order-api-integration' ); ?>
					</button>
				</p>
				<p>
					<button type="button" class="button oapi-get-pod" data-order-id="<?php echo esc_attr( $order->get_id() ); ?>">
						<?php esc_html_e( 'Get POD', 'order-api-integration' ); ?>
					</button>
				</p>
				<p>
					<button type="button" class="button oapi-cancel-order" data-order-id="<?php echo esc_attr( $order->get_id() ); ?>">
						<?php esc_html_e( 'Cancel in API', 'order-api-integration' ); ?>
					</button>
				</p>
			<?php endif; ?>
		</div>
		
		<script type="text/javascript">
		jQuery(document).ready(function($) {
			$('.oapi-push-order').on('click', function() {
				var $button = $(this);
				var orderId = $button.data('order-id');
				$button.prop('disabled', true).text('<?php esc_html_e( 'Pushing...', 'order-api-integration' ); ?>');
				
				$.ajax({
					url: ajaxurl,
					type: 'POST',
					data: {
						action: 'oapi_push_order',
						order_id: orderId,
						nonce: '<?php echo esc_js( wp_create_nonce( 'oapi_order_actions' ) ); ?>'
					},
					timeout: 60000, // 60 seconds timeout
					success: function(response) {
						if (response.success) {
							alert('<?php esc_html_e( 'Order pushed successfully!', 'order-api-integration' ); ?>');
							location.reload();
						} else {
							var errorMsg = response.data || '<?php esc_html_e( 'Unknown error occurred.', 'order-api-integration' ); ?>';
							alert('<?php esc_html_e( 'Error: ', 'order-api-integration' ); ?>' + errorMsg);
							$button.prop('disabled', false).text('<?php esc_html_e( 'Push to API', 'order-api-integration' ); ?>');
						}
					},
					error: function(xhr, status, error) {
						var errorMsg = '<?php esc_html_e( 'Network error. Please try again.', 'order-api-integration' ); ?>';
						
						if (status === 'timeout') {
							errorMsg = '<?php esc_html_e( 'Request timed out. Please check your connection and try again.', 'order-api-integration' ); ?>';
						} else if (xhr.responseJSON && xhr.responseJSON.data) {
							errorMsg = xhr.responseJSON.data;
						} else if (error) {
							errorMsg = error;
						}
						
						alert('<?php esc_html_e( 'Error: ', 'order-api-integration' ); ?>' + errorMsg);
						$button.prop('disabled', false).text('<?php esc_html_e( 'Push to API', 'order-api-integration' ); ?>');
					}
				});
			});

			$('.oapi-track-order').on('click', function() {
				var $button = $(this);
				var orderId = $button.data('order-id');
				$button.prop('disabled', true).text('<?php esc_html_e( 'Tracking...', 'order-api-integration' ); ?>');
				
				$.post(ajaxurl, {
					action: 'oapi_track_order',
					order_id: orderId,
					nonce: '<?php echo esc_js( wp_create_nonce( 'oapi_order_actions' ) ); ?>'
				}, function(response) {
					if (response.success) {
						alert('<?php esc_html_e( 'Tracking updated!', 'order-api-integration' ); ?>');
						location.reload();
					} else {
						alert('<?php esc_html_e( 'Error: ', 'order-api-integration' ); ?>' + response.data);
						$button.prop('disabled', false).text('<?php esc_html_e( 'Track Order', 'order-api-integration' ); ?>');
					}
				}).fail(function() {
					alert('<?php esc_html_e( 'Network error. Please try again.', 'order-api-integration' ); ?>');
					$button.prop('disabled', false).text('<?php esc_html_e( 'Track Order', 'order-api-integration' ); ?>');
				});
			});

			$('.oapi-get-pod').on('click', function() {
				var $button = $(this);
				var orderId = $button.data('order-id');
				$button.prop('disabled', true).text('<?php esc_html_e( 'Fetching...', 'order-api-integration' ); ?>');
				
				$.post(ajaxurl, {
					action: 'oapi_get_pod',
					order_id: orderId,
					nonce: '<?php echo esc_js( wp_create_nonce( 'oapi_order_actions' ) ); ?>'
				}, function(response) {
					if (response.success) {
						alert('<?php esc_html_e( 'POD retrieved!', 'order-api-integration' ); ?>');
						location.reload();
					} else {
						alert('<?php esc_html_e( 'Error: ', 'order-api-integration' ); ?>' + response.data);
						$button.prop('disabled', false).text('<?php esc_html_e( 'Get POD', 'order-api-integration' ); ?>');
					}
				}).fail(function() {
					alert('<?php esc_html_e( 'Network error. Please try again.', 'order-api-integration' ); ?>');
					$button.prop('disabled', false).text('<?php esc_html_e( 'Get POD', 'order-api-integration' ); ?>');
				});
			});

			$('.oapi-cancel-order').on('click', function() {
				if (!confirm('<?php esc_html_e( 'Are you sure you want to cancel this order in the API?', 'order-api-integration' ); ?>')) {
					return;
				}
				var $button = $(this);
				var orderId = $button.data('order-id');
				$button.prop('disabled', true).text('<?php esc_html_e( 'Cancelling...', 'order-api-integration' ); ?>');
				
				$.post(ajaxurl, {
					action: 'oapi_cancel_order',
					order_id: orderId,
					nonce: '<?php echo esc_js( wp_create_nonce( 'oapi_order_actions' ) ); ?>'
				}, function(response) {
					if (response.success) {
						alert('<?php esc_html_e( 'Order cancelled in API!', 'order-api-integration' ); ?>');
						location.reload();
					} else {
						alert('<?php esc_html_e( 'Error: ', 'order-api-integration' ); ?>' + response.data);
						$button.prop('disabled', false).text('<?php esc_html_e( 'Cancel in API', 'order-api-integration' ); ?>');
					}
				}).fail(function() {
					alert('<?php esc_html_e( 'Network error. Please try again.', 'order-api-integration' ); ?>');
					$button.prop('disabled', false).text('<?php esc_html_e( 'Cancel in API', 'order-api-integration' ); ?>');
				});
			});
		});
		</script>
		<?php
	}

	/**
	 * Render order meta box
	 *
	 * @param WP_Post $post Post object.
	 */
	public function render_order_meta_box( $post ) {
		$order = wc_get_order( $post->ID );
		if ( ! $order ) {
			return;
		}

		$synced = $order->get_meta( '_oapi_synced' );
		$external_id = $order->get_meta( '_oapi_external_order_id' );
		$tracking_status = $order->get_meta( '_oapi_tracking_status' );
		$tracking_number = $order->get_meta( '_oapi_tracking_number' );

		wp_nonce_field( 'oapi_order_actions', 'oapi_order_actions_nonce' );
		?>

		<div class="oapi-order-meta-box">
			<?php if ( $synced ) : ?>
				<p>
					<strong><?php esc_html_e( 'Status:', 'order-api-integration' ); ?></strong>
					<span style="color: green;"><?php esc_html_e( 'Synced', 'order-api-integration' ); ?></span>
				</p>
				<?php if ( $external_id ) : ?>
					<p>
						<strong><?php esc_html_e( 'External ID:', 'order-api-integration' ); ?></strong>
						<?php echo esc_html( $external_id ); ?>
					</p>
				<?php endif; ?>
			<?php else : ?>
				<p>
					<strong><?php esc_html_e( 'Status:', 'order-api-integration' ); ?></strong>
					<span style="color: orange;"><?php esc_html_e( 'Not Synced', 'order-api-integration' ); ?></span>
				</p>
			<?php endif; ?>

			<?php if ( $tracking_status ) : ?>
				<p>
					<strong><?php esc_html_e( 'Tracking Status:', 'order-api-integration' ); ?></strong>
					<?php echo esc_html( $tracking_status ); ?>
				</p>
			<?php endif; ?>

			<?php if ( $tracking_number ) : ?>
				<p>
					<strong><?php esc_html_e( 'Tracking Number:', 'order-api-integration' ); ?></strong>
					<?php echo esc_html( $tracking_number ); ?>
				</p>
			<?php endif; ?>
			
			<?php
			// Display product HS Codes if available (legacy version)
			$order_items = $order->get_items();
			$has_hs_codes = false;
			foreach ( $order_items as $item ) {
				$product = $item->get_product();
				if ( $product && class_exists( 'OAPI_Product_Fields' ) ) {
					$hs_code = OAPI_Product_Fields::get_hs_code( $product );
					if ( ! empty( $hs_code ) ) {
						$has_hs_codes = true;
						break;
					}
				}
			}
			
			if ( $has_hs_codes ) : ?>
				<div style="margin-top: 15px; padding-top: 15px; border-top: 1px solid #ddd;">
					<strong><?php esc_html_e( 'Product HS Codes:', 'order-api-integration' ); ?></strong>
					<ul style="margin: 5px 0; padding-left: 20px;">
						<?php
						foreach ( $order_items as $item ) {
							$product = $item->get_product();
							if ( $product && class_exists( 'OAPI_Product_Fields' ) ) {
								$hs_code = OAPI_Product_Fields::get_hs_code( $product );
								if ( ! empty( $hs_code ) ) {
									echo '<li>' . esc_html( $item->get_name() ) . ': <code>' . esc_html( $hs_code ) . '</code></li>';
								}
							}
						}
						?>
					</ul>
				</div>
			<?php endif; ?>

			<p>
				<button type="button" class="button oapi-push-order" data-order-id="<?php echo esc_attr( $post->ID ); ?>">
					<?php esc_html_e( 'Push to API', 'order-api-integration' ); ?>
				</button>
			</p>

			<?php if ( $synced ) : ?>
				<p>
					<button type="button" class="button oapi-track-order" data-order-id="<?php echo esc_attr( $post->ID ); ?>">
						<?php esc_html_e( 'Track Order', 'order-api-integration' ); ?>
					</button>
				</p>
				<p>
					<button type="button" class="button oapi-get-pod" data-order-id="<?php echo esc_attr( $post->ID ); ?>">
						<?php esc_html_e( 'Get POD', 'order-api-integration' ); ?>
					</button>
				</p>
				<p>
					<button type="button" class="button oapi-cancel-order" data-order-id="<?php echo esc_attr( $post->ID ); ?>">
						<?php esc_html_e( 'Cancel in API', 'order-api-integration' ); ?>
					</button>
				</p>
			<?php endif; ?>
		</div>

		<script type="text/javascript">
		jQuery(document).ready(function($) {
			$('.oapi-push-order').on('click', function() {
				var $button = $(this);
				var orderId = $button.data('order-id');
				$button.prop('disabled', true).text('<?php esc_html_e( 'Pushing...', 'order-api-integration' ); ?>');
				
				$.ajax({
					url: ajaxurl,
					type: 'POST',
					data: {
						action: 'oapi_push_order',
						order_id: orderId,
						nonce: '<?php echo esc_js( wp_create_nonce( 'oapi_order_actions' ) ); ?>'
					},
					timeout: 60000, // 60 seconds timeout
					success: function(response) {
						if (response.success) {
							alert('<?php esc_html_e( 'Order pushed successfully!', 'order-api-integration' ); ?>');
							location.reload();
						} else {
							var errorMsg = response.data || '<?php esc_html_e( 'Unknown error occurred.', 'order-api-integration' ); ?>';
							alert('<?php esc_html_e( 'Error: ', 'order-api-integration' ); ?>' + errorMsg);
							$button.prop('disabled', false).text('<?php esc_html_e( 'Push to API', 'order-api-integration' ); ?>');
						}
					},
					error: function(xhr, status, error) {
						var errorMsg = '<?php esc_html_e( 'Network error. Please try again.', 'order-api-integration' ); ?>';
						
						if (status === 'timeout') {
							errorMsg = '<?php esc_html_e( 'Request timed out. Please check your connection and try again.', 'order-api-integration' ); ?>';
						} else if (xhr.responseJSON && xhr.responseJSON.data) {
							errorMsg = xhr.responseJSON.data;
						} else if (error) {
							errorMsg = error;
						}
						
						alert('<?php esc_html_e( 'Error: ', 'order-api-integration' ); ?>' + errorMsg);
						$button.prop('disabled', false).text('<?php esc_html_e( 'Push to API', 'order-api-integration' ); ?>');
					}
				});
			});

			$('.oapi-track-order').on('click', function() {
				var $button = $(this);
				var orderId = $button.data('order-id');
				$button.prop('disabled', true).text('<?php esc_html_e( 'Tracking...', 'order-api-integration' ); ?>');
				
				$.post(ajaxurl, {
					action: 'oapi_track_order',
					order_id: orderId,
					nonce: '<?php echo esc_js( wp_create_nonce( 'oapi_order_actions' ) ); ?>'
				}, function(response) {
					if (response.success) {
						alert('<?php esc_html_e( 'Tracking updated!', 'order-api-integration' ); ?>');
						location.reload();
					} else {
						alert('<?php esc_html_e( 'Error: ', 'order-api-integration' ); ?>' + response.data);
						$button.prop('disabled', false).text('<?php esc_html_e( 'Track Order', 'order-api-integration' ); ?>');
					}
				}).fail(function() {
					alert('<?php esc_html_e( 'Network error. Please try again.', 'order-api-integration' ); ?>');
					$button.prop('disabled', false).text('<?php esc_html_e( 'Track Order', 'order-api-integration' ); ?>');
				});
			});

			$('.oapi-get-pod').on('click', function() {
				var $button = $(this);
				var orderId = $button.data('order-id');
				$button.prop('disabled', true).text('<?php esc_html_e( 'Fetching...', 'order-api-integration' ); ?>');
				
				$.post(ajaxurl, {
					action: 'oapi_get_pod',
					order_id: orderId,
					nonce: '<?php echo esc_js( wp_create_nonce( 'oapi_order_actions' ) ); ?>'
				}, function(response) {
					if (response.success) {
						alert('<?php esc_html_e( 'POD retrieved!', 'order-api-integration' ); ?>');
						location.reload();
					} else {
						alert('<?php esc_html_e( 'Error: ', 'order-api-integration' ); ?>' + response.data);
						$button.prop('disabled', false).text('<?php esc_html_e( 'Get POD', 'order-api-integration' ); ?>');
					}
				}).fail(function() {
					alert('<?php esc_html_e( 'Network error. Please try again.', 'order-api-integration' ); ?>');
					$button.prop('disabled', false).text('<?php esc_html_e( 'Get POD', 'order-api-integration' ); ?>');
				});
			});

			$('.oapi-cancel-order').on('click', function() {
				if (!confirm('<?php esc_html_e( 'Are you sure you want to cancel this order in the API?', 'order-api-integration' ); ?>')) {
					return;
				}
				var $button = $(this);
				var orderId = $button.data('order-id');
				$button.prop('disabled', true).text('<?php esc_html_e( 'Cancelling...', 'order-api-integration' ); ?>');
				
				$.post(ajaxurl, {
					action: 'oapi_cancel_order',
					order_id: orderId,
					nonce: '<?php echo esc_js( wp_create_nonce( 'oapi_order_actions' ) ); ?>'
				}, function(response) {
					if (response.success) {
						alert('<?php esc_html_e( 'Order cancelled in API!', 'order-api-integration' ); ?>');
						location.reload();
					} else {
						alert('<?php esc_html_e( 'Error: ', 'order-api-integration' ); ?>' + response.data);
						$button.prop('disabled', false).text('<?php esc_html_e( 'Cancel in API', 'order-api-integration' ); ?>');
					}
				}).fail(function() {
					alert('<?php esc_html_e( 'Network error. Please try again.', 'order-api-integration' ); ?>');
					$button.prop('disabled', false).text('<?php esc_html_e( 'Cancel in API', 'order-api-integration' ); ?>');
				});
			});
		});
		</script>
		<?php
	}

	/**
	 * AJAX handler: Push order
	 */
	public function ajax_push_order() {
		check_ajax_referer( 'oapi_order_actions', 'nonce' );

		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_send_json_error( __( 'Insufficient permissions.', 'order-api-integration' ) );
		}

		// Sanitize and validate order ID
		$order_id = isset( $_POST['order_id'] ) ? absint( wp_unslash( $_POST['order_id'] ) ) : 0;
		if ( ! $order_id ) {
			wp_send_json_error( __( 'Invalid order ID.', 'order-api-integration' ) );
		}

		// Check if plugin is enabled
		if ( ! $this->settings->is_enabled() ) {
			wp_send_json_error( __( 'Order API Integration is not enabled. Please enable it in settings.', 'order-api-integration' ) );
		}

		// Check API configuration
		$api_url = $this->settings->get_api_base_url();
		$api_token = $this->settings->get_api_token();
		
		if ( empty( $api_url ) ) {
			wp_send_json_error( __( 'API Base URL is not configured. Please configure it in Order API settings.', 'order-api-integration' ) );
		}
		
		if ( empty( $api_token ) ) {
			wp_send_json_error( __( 'API Token is not configured. Please login or configure it in Order API settings.', 'order-api-integration' ) );
		}

		$result = $this->orders->push_order( $order_id );

		if ( is_wp_error( $result ) ) {
			$error_message = $result->get_error_message();
			
			// Get more detailed error information
			$error_data = $result->get_error_data();
			if ( is_array( $error_data ) && isset( $error_data['response'] ) ) {
				$response = $error_data['response'];
				if ( is_array( $response ) && isset( $response['errors'] ) ) {
					if ( is_array( $response['errors'] ) ) {
						$error_message .= ' - ' . implode( ', ', $response['errors'] );
					} else {
						$error_message .= ' - ' . $response['errors'];
					}
				}
			}
			
			wp_send_json_error( $error_message );
		}

		wp_send_json_success( __( 'Order pushed successfully.', 'order-api-integration' ) );
	}

	/**
	 * AJAX handler: Track order
	 */
	public function ajax_track_order() {
		check_ajax_referer( 'oapi_order_actions', 'nonce' );

		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_send_json_error( __( 'Insufficient permissions.', 'order-api-integration' ) );
		}

		// Sanitize and validate order ID
		$order_id = isset( $_POST['order_id'] ) ? absint( wp_unslash( $_POST['order_id'] ) ) : 0;
		if ( ! $order_id ) {
			wp_send_json_error( __( 'Invalid order ID.', 'order-api-integration' ) );
		}

		$result = $this->orders->track_order( $order_id );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( $result->get_error_message() );
		}

		wp_send_json_success( __( 'Tracking updated.', 'order-api-integration' ) );
	}

	/**
	 * AJAX handler: Get POD
	 */
	public function ajax_get_pod() {
		check_ajax_referer( 'oapi_order_actions', 'nonce' );

		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_send_json_error( __( 'Insufficient permissions.', 'order-api-integration' ) );
		}

		// Sanitize and validate order ID
		$order_id = isset( $_POST['order_id'] ) ? absint( wp_unslash( $_POST['order_id'] ) ) : 0;
		if ( ! $order_id ) {
			wp_send_json_error( __( 'Invalid order ID.', 'order-api-integration' ) );
		}

		$result = $this->orders->get_pod( $order_id );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( $result->get_error_message() );
		}

		wp_send_json_success( __( 'POD retrieved.', 'order-api-integration' ) );
	}

	/**
	 * AJAX handler: Cancel order
	 */
	public function ajax_cancel_order() {
		check_ajax_referer( 'oapi_order_actions', 'nonce' );

		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_send_json_error( __( 'Insufficient permissions.', 'order-api-integration' ) );
		}

		// Sanitize and validate order ID
		$order_id = isset( $_POST['order_id'] ) ? absint( wp_unslash( $_POST['order_id'] ) ) : 0;
		if ( ! $order_id ) {
			wp_send_json_error( __( 'Invalid order ID.', 'order-api-integration' ) );
		}

		$result = $this->orders->cancel_order( $order_id );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( $result->get_error_message() );
		}

		wp_send_json_success( __( 'Order cancelled in API.', 'order-api-integration' ) );
	}

	/**
	 * Add push order action to dropdown (for non-synced orders)
	 *
	 * @param array $actions Existing order actions.
	 * @return array Modified actions.
	 */
	public function add_push_order_action( $actions ) {
		global $theorder;

		if ( ! $theorder ) {
			return $actions;
		}

		// Check if order is NOT synced - add push action
		$synced = $theorder->get_meta( '_oapi_synced' );
		if ( ! $synced ) {
			$actions['oapi_push_order'] = __( 'Push to API', 'order-api-integration' );
		}

		return $actions;
	}

	/**
	 * Add order actions to WooCommerce order actions dropdown
	 *
	 * @param array $actions Existing order actions.
	 * @return array Modified actions.
	 */
	public function add_order_actions( $actions ) {
		global $theorder;

		if ( ! $theorder ) {
			return $actions;
		}

		// Check if order is synced
		$synced = $theorder->get_meta( '_oapi_synced' );
		if ( ! $synced ) {
			return $actions;
		}

		// Add Track Order action
		$actions['oapi_track_order'] = __( 'Track Order (API)', 'order-api-integration' );

		// Add Cancel Order action (only if not already cancelled)
		if ( ! $theorder->has_status( 'cancelled' ) ) {
			$actions['oapi_cancel_order'] = __( 'Cancel Order (API)', 'order-api-integration' );
		}

		// Add View POD action
		$pod_url = $theorder->get_meta( '_oapi_pod_url' );
		if ( $pod_url ) {
			$actions['oapi_view_pod'] = __( 'View POD (API)', 'order-api-integration' );
		} else {
			// Allow fetching POD if not available
			$actions['oapi_fetch_pod'] = __( 'Fetch POD (API)', 'order-api-integration' );
		}

		return $actions;
	}

	/**
	 * Handle push order action
	 *
	 * @param WC_Order $order Order object.
	 */
	public function handle_push_order_action( $order ) {
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			return;
		}

		$result = $this->orders->push_order( $order );

		if ( is_wp_error( $result ) ) {
			$order->add_order_note(
				sprintf(
					/* translators: %s: Error message */
					__( 'Failed to push order to API: %s', 'order-api-integration' ),
					$result->get_error_message()
				)
			);
		} else {
			$order->update_meta_data( '_oapi_synced', true );
			$order->update_meta_data( '_oapi_synced_at', current_time( 'mysql' ) );
			$order->save();
			$order->add_order_note( __( 'Order pushed to API successfully.', 'order-api-integration' ) );
		}
	}

	/**
	 * Handle track order action
	 *
	 * @param WC_Order $order Order object.
	 */
	public function handle_track_order_action( $order ) {
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			return;
		}

		$result = $this->orders->track_order( $order );

		if ( is_wp_error( $result ) ) {
			$order->add_order_note(
				sprintf(
					/* translators: %s: Error message */
					__( 'Failed to track order: %s', 'order-api-integration' ),
					$result->get_error_message()
				)
			);
		} else {
			$order->add_order_note( __( 'Order tracking updated from API.', 'order-api-integration' ) );
		}
	}

	/**
	 * Handle cancel order action
	 *
	 * @param WC_Order $order Order object.
	 */
	public function handle_cancel_order_action( $order ) {
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			return;
		}

		$result = $this->orders->cancel_order( $order, __( 'Cancelled via WooCommerce admin', 'order-api-integration' ) );

		if ( is_wp_error( $result ) ) {
			$order->add_order_note(
				sprintf(
					/* translators: %s: Error message */
					__( 'Failed to cancel order in API: %s', 'order-api-integration' ),
					$result->get_error_message()
				)
			);
		}
	}

	/**
	 * Handle view POD action
	 *
	 * @param WC_Order $order Order object.
	 */
	public function handle_view_pod_action( $order ) {
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			return;
		}

		$pod_url = $order->get_meta( '_oapi_pod_url' );

		if ( $pod_url ) {
			// Redirect to POD URL
			wp_safe_redirect( esc_url_raw( $pod_url ) );
			exit;
		} else {
			// Try to fetch POD
			$result = $this->orders->get_pod( $order );

			if ( is_wp_error( $result ) ) {
				$order->add_order_note(
					sprintf(
						/* translators: %s: Error message */
						__( 'Failed to fetch POD: %s', 'order-api-integration' ),
						$result->get_error_message()
					)
				);
			} else {
				// Try to get POD URL again
				$pod_url = $order->get_meta( '_oapi_pod_url' );
				if ( $pod_url ) {
					wp_safe_redirect( esc_url_raw( $pod_url ) );
					exit;
				} else {
					$order->add_order_note( __( 'POD fetched but no URL available.', 'order-api-integration' ) );
				}
			}
		}
	}

	/**
	 * Schedule WP-Cron job for status syncing
	 */
	private function schedule_status_sync() {
		// Register custom cron interval
		add_filter( 'cron_schedules', array( $this, 'add_cron_interval' ) );

		// Schedule the event if not already scheduled
		if ( ! wp_next_scheduled( 'oapi_sync_order_statuses' ) ) {
			wp_schedule_event( time(), 'oapi_ten_minutes', 'oapi_sync_order_statuses' );
		}
	}

	/**
	 * Register custom cron interval (10 minutes)
	 *
	 * @param array $schedules Existing cron schedules.
	 * @return array Modified schedules.
	 */
	public function add_cron_interval( $schedules ) {
		$schedules['oapi_ten_minutes'] = array(
			'interval' => 600, // 10 minutes in seconds
			'display'  => __( 'Every 10 Minutes', 'order-api-integration' ),
		);
		return $schedules;
	}

	/**
	 * Sync all order statuses from API
	 * This is called by the cron job
	 */
	public function sync_all_order_statuses() {
		if ( ! $this->settings->is_enabled() ) {
			return;
		}

		error_log( 'OAPI Cron: Starting status sync for all orders' );
		OAPI_Logger::info( 'Cron: Starting status sync for all orders' );

		// Get all orders that have been synced to API
		$args = array(
			'limit'        => -1,
			'status'       => array( 'processing', 'on-hold', 'pending' ),
			'meta_key'     => '_oapi_synced',
			'meta_value'   => '1',
			'meta_compare' => '=',
			'return'       => 'ids',
		);

		$order_ids = wc_get_orders( $args );

		if ( empty( $order_ids ) ) {
			error_log( 'OAPI Cron: No orders found to sync' );
			return;
		}

		$synced_count = 0;
		$error_count = 0;

		foreach ( $order_ids as $order_id ) {
			$order = wc_get_order( $order_id );
			if ( ! $order ) {
				continue;
			}

			// Sync status for this order
			$result = $this->orders->sync_order_status( $order );

			if ( is_wp_error( $result ) ) {
				$error_count++;
				error_log( 'OAPI Cron Error: Failed to sync status for order #' . $order_id . ' - ' . $result->get_error_message() );
			} else {
				$synced_count++;
			}
		}

		error_log( sprintf( 'OAPI Cron: Status sync completed. Synced: %d, Errors: %d', $synced_count, $error_count ) );
		OAPI_Logger::info( sprintf( 'Cron: Status sync completed. Synced: %d, Errors: %d', $synced_count, $error_count ), array(
			'synced_count' => $synced_count,
			'error_count' => $error_count,
		) );
	}
}

