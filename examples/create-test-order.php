<?php
/**
 * Example: Create Test Order in WooCommerce
 * 
 * This file demonstrates how to create a WooCommerce order programmatically
 * that can be used to test the ASYAD Express API integration.
 * 
 * Usage:
 * 1. Place this file in your WordPress root directory
 * 2. Access it via browser: https://yoursite.com/create-test-order.php
 * 3. Or run via WP-CLI: wp eval-file create-test-order.php
 * 
 * @package Order_API_Integration
 */

// Load WordPress
require_once( dirname( __FILE__ ) . '/../wp-load.php' );

// Check if WooCommerce is active
if ( ! class_exists( 'WooCommerce' ) ) {
	die( 'WooCommerce is not active!' );
}

// Check if user is admin (for security)
if ( ! current_user_can( 'manage_options' ) ) {
	die( 'Access denied. Admin privileges required.' );
}

/**
 * Create a test order with sample data
 */
function create_test_order() {
	// Create order object
	$order = wc_create_order();
	
	if ( is_wp_error( $order ) ) {
		return array(
			'success' => false,
			'message' => 'Failed to create order: ' . $order->get_error_message(),
		);
	}

	// Example 1: COD Order (Cash on Delivery) - Oman
	$order_data = array(
		'customer' => array(
			'first_name' => 'Ahmed',
			'last_name'  => 'Al-Mazroui',
			'email'      => 'ahmed.almazroui@example.com',
			'phone'      => '96891234567',
		),
		'billing' => array(
			'first_name' => 'Ahmed',
			'last_name'  => 'Al-Mazroui',
			'company'    => '',
			'address_1'  => 'Al Ghubra Street',
			'address_2'  => 'Building 123, Apartment 45',
			'city'       => 'Muscat',
			'state'      => 'Muscat',
			'postcode'   => '111',
			'country'    => 'OM',
			'email'      => 'ahmed.almazroui@example.com',
			'phone'      => '96891234567',
		),
		'shipping' => array(
			'first_name' => 'Ahmed',
			'last_name'  => 'Al-Mazroui',
			'company'    => '',
			'address_1'  => 'Al Ghubra Street',
			'address_2'  => 'Building 123, Apartment 45',
			'city'       => 'Muscat',
			'state'      => 'Muscat',
			'postcode'   => '111',
			'country'    => 'OM',
			'phone'      => '96891234567',
		),
		'payment_method' => 'cod', // COD for Cash on Delivery
		'customer_note'   => 'Please deliver before 2 PM',
	);

	// Set customer details
	$order->set_billing_first_name( $order_data['billing']['first_name'] );
	$order->set_billing_last_name( $order_data['billing']['last_name'] );
	$order->set_billing_company( $order_data['billing']['company'] );
	$order->set_billing_address_1( $order_data['billing']['address_1'] );
	$order->set_billing_address_2( $order_data['billing']['address_2'] );
	$order->set_billing_city( $order_data['billing']['city'] );
	$order->set_billing_state( $order_data['billing']['state'] );
	$order->set_billing_postcode( $order_data['billing']['postcode'] );
	$order->set_billing_country( $order_data['billing']['country'] );
	$order->set_billing_email( $order_data['billing']['email'] );
	$order->set_billing_phone( $order_data['billing']['phone'] );

	// Set shipping details
	$order->set_shipping_first_name( $order_data['shipping']['first_name'] );
	$order->set_shipping_last_name( $order_data['shipping']['last_name'] );
	$order->set_shipping_company( $order_data['shipping']['company'] );
	$order->set_shipping_address_1( $order_data['shipping']['address_1'] );
	$order->set_shipping_address_2( $order_data['shipping']['address_2'] );
	$order->set_shipping_city( $order_data['shipping']['city'] );
	$order->set_shipping_state( $order_data['shipping']['state'] );
	$order->set_shipping_postcode( $order_data['shipping']['postcode'] );
	$order->set_shipping_country( $order_data['shipping']['country'] );
	$order->set_shipping_phone( $order_data['shipping']['phone'] );

	// Set payment method
	$order->set_payment_method( $order_data['payment_method'] );
	$order->set_payment_method_title( 'Cash on Delivery' );

	// Add customer note
	$order->set_customer_note( $order_data['customer_note'] );

	// Add products to order
	// Example: Add product by ID (replace with actual product IDs from your store)
	$products = array(
		array(
			'product_id' => 1, // Replace with your product ID
			'quantity'   => 2,
			'subtotal'   => 23.60, // Price per item
			'total'      => 23.60,
		),
	);

	// If no products exist, create a simple line item
	if ( empty( $products ) || ! wc_get_product( $products[0]['product_id'] ) ) {
		// Add a simple line item
		$item = new WC_Order_Item_Product();
		$item->set_name( 'Test Product - Wild Honey (Quarter Kilo)' );
		$item->set_quantity( 2 );
		$item->set_total( 23.60 );
		$item->set_subtotal( 23.60 );
		$order->add_item( $item );
	} else {
		// Add products
		foreach ( $products as $product_data ) {
			$product = wc_get_product( $product_data['product_id'] );
			if ( $product ) {
				$item = new WC_Order_Item_Product();
				$item->set_product( $product );
				$item->set_quantity( $product_data['quantity'] );
				$item->set_subtotal( $product_data['subtotal'] );
				$item->set_total( $product_data['total'] );
				$order->add_item( $item );
			}
		}
	}

	// Calculate totals
	$order->calculate_totals();

	// Set order status
	$order->set_status( 'pending' );

	// Save order
	$order_id = $order->save();

	if ( ! $order_id ) {
		return array(
			'success' => false,
			'message' => 'Failed to save order',
		);
	}

	return array(
		'success'  => true,
		'order_id' => $order_id,
		'order_number' => $order->get_order_number(),
		'message'  => sprintf( 'Order #%s created successfully!', $order->get_order_number() ),
		'order_url' => admin_url( 'admin.php?page=wc-orders&action=edit&id=' . $order_id ),
	);
}

// Execute if accessed directly
if ( ! defined( 'WP_CLI' ) && php_sapi_name() !== 'cli' ) {
	// HTML output for browser
	?>
	<!DOCTYPE html>
	<html>
	<head>
		<title>Create Test Order - ASYAD Express</title>
		<style>
			body { font-family: Arial, sans-serif; max-width: 800px; margin: 50px auto; padding: 20px; }
			.success { background: #d4edda; border: 1px solid #c3e6cb; color: #155724; padding: 15px; border-radius: 5px; }
			.error { background: #f8d7da; border: 1px solid #f5c6cb; color: #721c24; padding: 15px; border-radius: 5px; }
			.info { background: #d1ecf1; border: 1px solid #bee5eb; color: #0c5460; padding: 15px; border-radius: 5px; margin: 20px 0; }
			.button { display: inline-block; padding: 10px 20px; background: #0073aa; color: white; text-decoration: none; border-radius: 5px; }
			.button:hover { background: #005a87; }
		</style>
	</head>
	<body>
		<h1>Create Test Order for ASYAD Express</h1>
		
		<?php
		$result = create_test_order();
		
		if ( $result['success'] ) {
			?>
			<div class="success">
				<h2>✅ Success!</h2>
				<p><strong><?php echo esc_html( $result['message'] ); ?></strong></p>
				<p><strong>Order ID:</strong> <?php echo esc_html( $result['order_id'] ); ?></p>
				<p><strong>Order Number:</strong> <?php echo esc_html( $result['order_number'] ); ?></p>
				<p>
					<a href="<?php echo esc_url( $result['order_url'] ); ?>" class="button">
						View Order in WooCommerce
					</a>
				</p>
			</div>
			
			<div class="info">
				<h3>Next Steps:</h3>
				<ol>
					<li>Go to the order page in WooCommerce</li>
					<li>Look for "Order API Integration" section</li>
					<li>Click "Push to API" button to send order to ASYAD Express</li>
					<li>Or use "Push to API" from Order Actions dropdown</li>
				</ol>
			</div>
			<?php
		} else {
			?>
			<div class="error">
				<h2>❌ Error</h2>
				<p><?php echo esc_html( $result['message'] ); ?></p>
			</div>
			<?php
		}
		?>
	</body>
	</html>
	<?php
} else {
	// CLI output
	$result = create_test_order();
	
	if ( $result['success'] ) {
		echo "✅ " . $result['message'] . "\n";
		echo "Order ID: " . $result['order_id'] . "\n";
		echo "Order Number: " . $result['order_number'] . "\n";
		echo "Order URL: " . $result['order_url'] . "\n";
	} else {
		echo "❌ Error: " . $result['message'] . "\n";
		exit( 1 );
	}
}

