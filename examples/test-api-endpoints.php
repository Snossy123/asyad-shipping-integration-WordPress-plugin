<?php
/**
 * Example: Test ASYAD Express API Endpoints
 * 
 * This file demonstrates how to test all ASYAD Express API endpoints
 * according to the API documentation v2.1c
 * 
 * Usage:
 * 1. Place this file in your WordPress root directory
 * 2. Configure your API credentials in the settings below
 * 3. Access via browser: https://yoursite.com/test-api-endpoints.php
 * 
 * @package Order_API_Integration
 */

// Load WordPress
require_once( dirname( __FILE__ ) . '/../wp-load.php' );

// Check if user is admin (for security)
if ( ! current_user_can( 'manage_options' ) ) {
	die( 'Access denied. Admin privileges required.' );
}

// API Configuration
$api_config = array(
	'base_url' => 'https://apix.stag.asyadexpress.com',
	'username' => 'YOUR_USERNAME', // Replace with your username
	'password' => 'YOUR_PASSWORD', // Replace with your password
	'token'    => '', // Will be fetched after login
);

/**
 * Test 1: Login API
 * POST https://apix.stag.asyadexpress.com/login
 */
function test_login( $config ) {
	$url = $config['base_url'] . '/login';
	
	$body = array(
		'username' => $config['username'],
		'password' => $config['password'],
	);
	
	$response = wp_remote_post( $url, array(
		'headers' => array(
			'Content-Type' => 'application/json',
		),
		'body' => wp_json_encode( $body ),
		'timeout' => 30,
	));
	
	if ( is_wp_error( $response ) ) {
		return array(
			'success' => false,
			'message' => 'Request failed: ' . $response->get_error_message(),
		);
	}
	
	$code = wp_remote_retrieve_response_code( $response );
	$body = json_decode( wp_remote_retrieve_body( $response ), true );
	
	if ( $code === 302 && isset( $body['data']['token'] ) ) {
		return array(
			'success' => true,
			'token'   => $body['data']['token'],
			'data'    => $body['data'],
			'message' => 'Login successful!',
		);
	}
	
	return array(
		'success' => false,
		'code'    => $code,
		'body'    => $body,
		'message' => isset( $body['message'] ) ? $body['message'] : 'Login failed',
	);
}

/**
 * Test 2: Get Account Information
 * GET https://apix.stag.asyadexpress.com/me
 */
function test_get_account( $config ) {
	if ( empty( $config['token'] ) ) {
		return array(
			'success' => false,
			'message' => 'Token required. Please login first.',
		);
	}
	
	$url = $config['base_url'] . '/me';
	
	$response = wp_remote_get( $url, array(
		'headers' => array(
			'Content-Type'  => 'application/json',
			'Authorization' => $config['token'], // According to docs, just token, not Bearer
		),
		'timeout' => 30,
	));
	
	if ( is_wp_error( $response ) ) {
		return array(
			'success' => false,
			'message' => 'Request failed: ' . $response->get_error_message(),
		);
	}
	
	$code = wp_remote_retrieve_response_code( $response );
	$body = json_decode( wp_remote_retrieve_body( $response ), true );
	
	if ( $code === 302 ) {
		return array(
			'success' => true,
			'data'    => $body['data'],
			'message' => 'Account information retrieved successfully!',
		);
	}
	
	return array(
		'success' => false,
		'code'    => $code,
		'body'    => $body,
		'message' => isset( $body['message'] ) ? $body['message'] : 'Failed to get account info',
	);
}

/**
 * Test 3: Push Order (Create Order)
 * POST https://apix.stag.asyadexpress.com/v2/orders/fulfillment
 */
function test_push_order( $config, $order_id = null ) {
	if ( empty( $config['token'] ) ) {
		return array(
			'success' => false,
			'message' => 'Token required. Please login first.',
		);
	}
	
	// If order_id provided, get order from WooCommerce
	if ( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return array(
				'success' => false,
				'message' => 'Order not found',
			);
		}
		
		// Use plugin's order preparation
		if ( class_exists( 'OAPI_Orders' ) ) {
			$settings = new OAPI_Settings();
			$client = new OAPI_Client( $settings );
			$orders_api = new OAPI_Orders( $client, $settings );
			
			// Get prepared order data
			$reflection = new ReflectionClass( $orders_api );
			$method = $reflection->getMethod( 'prepare_order_data' );
			$method->setAccessible( true );
			$order_data = $method->invoke( $orders_api, $order );
		} else {
			return array(
				'success' => false,
				'message' => 'OAPI_Orders class not found. Plugin may not be active.',
			);
		}
	} else {
		// Sample order data according to API docs
		$order_data = array(
			'ClientOrderRef' => 'TEST_' . time(),
			'Description'    => 'COSMETICS',
			'PaymentType'    => 'COD',
			'TotalAmount'    => 123.23,
			'TotalShipmentValue' => 123.23,
			'comments'       => 'Test order from WooCommerce',
			'ShipmentProduct' => 'EXPRESS',
			'ShipmentService' => 'ALL_DAY',
			'JourneyOptions' => array(
				'AdditionalInfo' => '',
				'NOReturn'       => false,
				'Extra'          => array(
					'Instructions' => 'Please process returns to asyad wh',
				),
			),
			'Consignee' => array(
				'Name'         => 'Azar',
				'MobileNo'     => '96823332211',
				'PhoneNo'      => '048105000',
				'Email'        => 'n.azarudeen@iqrobotics.com',
				'What3Words'   => '',
				'NationalId'   => '',
				'ReferenceNo'  => 'B443',
				'CompanyName'  => '',
				'AddressLine1' => 'Panorma Mall somerse',
				'AddressLine2' => '',
				'Area'         => 'Al Ghubra',
				'City'         => 'Muscat',
				'Region'       => 'Muscat',
				'Country'      => 'Oman',
				'ZipCode'      => '111',
				'Latitude'     => '',
				'Longitude'    => '',
				'Instruction' => 'Please delivery',
				'Vattaxcode'   => '',
				'Eorinumber'   => '',
			),
			'items' => array(
				array(
					'quantity' => 1,
					'sku'      => 'test_sku1',
				),
				array(
					'quantity' => 1,
					'sku'      => '001',
				),
			),
		);
	}
	
	$url = $config['base_url'] . '/v2/orders/fulfillment';
	
	$response = wp_remote_post( $url, array(
		'headers' => array(
			'Content-Type'  => 'application/json',
			'Authorization' => 'Bearer ' . $config['token'],
		),
		'body' => wp_json_encode( $order_data ),
		'timeout' => 30,
	));
	
	if ( is_wp_error( $response ) ) {
		return array(
			'success' => false,
			'message' => 'Request failed: ' . $response->get_error_message(),
		);
	}
	
	$code = wp_remote_retrieve_response_code( $response );
	$body = json_decode( wp_remote_retrieve_body( $response ), true );
	
	if ( $code === 201 && isset( $body['data'] ) ) {
		return array(
			'success' => true,
			'data'    => $body['data'],
			'message' => 'Order created successfully!',
		);
	}
	
	return array(
		'success' => false,
		'code'    => $code,
		'body'    => $body,
		'message' => isset( $body['message'] ) ? $body['message'] : 'Failed to create order',
	);
}

/**
 * Test 4: Track Order
 * GET https://apix.stag.asyadexpress.com/v2/orders/{TRACKING_ID}/track
 */
function test_track_order( $config, $tracking_id ) {
	if ( empty( $config['token'] ) ) {
		return array(
			'success' => false,
			'message' => 'Token required. Please login first.',
		);
	}
	
	if ( empty( $tracking_id ) ) {
		return array(
			'success' => false,
			'message' => 'Tracking ID required',
		);
	}
	
	$url = $config['base_url'] . '/v2/orders/' . urlencode( $tracking_id ) . '/track';
	
	$response = wp_remote_get( $url, array(
		'headers' => array(
			'Content-Type'  => 'application/json',
			'Authorization' => 'Bearer ' . $config['token'],
		),
		'timeout' => 30,
	));
	
	if ( is_wp_error( $response ) ) {
		return array(
			'success' => false,
			'message' => 'Request failed: ' . $response->get_error_message(),
		);
	}
	
	$code = wp_remote_retrieve_response_code( $response );
	$body = json_decode( wp_remote_retrieve_body( $response ), true );
	
	if ( $code === 200 && isset( $body['data'] ) ) {
		return array(
			'success' => true,
			'data'    => $body['data'],
			'message' => 'Tracking data retrieved successfully!',
		);
	}
	
	return array(
		'success' => false,
		'code'    => $code,
		'body'    => $body,
		'message' => isset( $body['message'] ) ? $body['message'] : 'Failed to track order',
	);
}

/**
 * Test 5: Get POD (Proof of Delivery)
 * GET https://apix.stag.asyadexpress.com/v2/orders/{TRACKING_ID}/pod
 */
function test_get_pod( $config, $tracking_id ) {
	if ( empty( $config['token'] ) ) {
		return array(
			'success' => false,
			'message' => 'Token required. Please login first.',
		);
	}
	
	if ( empty( $tracking_id ) ) {
		return array(
			'success' => false,
			'message' => 'Tracking ID required',
		);
	}
	
	$url = $config['base_url'] . '/v2/orders/' . urlencode( $tracking_id ) . '/pod';
	
	$response = wp_remote_get( $url, array(
		'headers' => array(
			'Content-Type'  => 'application/json',
			'Authorization' => 'Bearer ' . $config['token'],
		),
		'timeout' => 30,
	));
	
	if ( is_wp_error( $response ) ) {
		return array(
			'success' => false,
			'message' => 'Request failed: ' . $response->get_error_message(),
		);
	}
	
	$code = wp_remote_retrieve_response_code( $response );
	$body = json_decode( wp_remote_retrieve_body( $response ), true );
	
	if ( $code === 200 && isset( $body['data'] ) ) {
		return array(
			'success' => true,
			'data'    => $body['data'],
			'message' => 'POD retrieved successfully!',
		);
	}
	
	return array(
		'success' => false,
		'code'    => $code,
		'body'    => $body,
		'message' => isset( $body['message'] ) ? $body['message'] : 'Failed to get POD',
	);
}

/**
 * Test 6: Cancel Order
 * DELETE https://apix.stag.asyadexpress.com/v2/orders/{TRACKING_ID}
 */
function test_cancel_order( $config, $tracking_id ) {
	if ( empty( $config['token'] ) ) {
		return array(
			'success' => false,
			'message' => 'Token required. Please login first.',
		);
	}
	
	if ( empty( $tracking_id ) ) {
		return array(
			'success' => false,
			'message' => 'Tracking ID required',
		);
	}
	
	$url = $config['base_url'] . '/v2/orders/' . urlencode( $tracking_id );
	
	$response = wp_remote_request( $url, array(
		'method'  => 'DELETE',
		'headers' => array(
			'Content-Type'  => 'application/json',
			'Authorization' => 'Bearer ' . $config['token'],
		),
		'timeout' => 30,
	));
	
	if ( is_wp_error( $response ) ) {
		return array(
			'success' => false,
			'message' => 'Request failed: ' . $response->get_error_message(),
		);
	}
	
	$code = wp_remote_retrieve_response_code( $response );
	$body = json_decode( wp_remote_retrieve_body( $response ), true );
	
	if ( $code === 200 && isset( $body['success'] ) && $body['success'] ) {
		return array(
			'success' => true,
			'data'    => $body['data'],
			'message' => 'Order cancelled successfully!',
		);
	}
	
	return array(
		'success' => false,
		'code'    => $code,
		'body'    => $body,
		'message' => isset( $body['message'] ) ? $body['message'] : 'Failed to cancel order',
	);
}

// Execute tests
if ( ! defined( 'WP_CLI' ) && php_sapi_name() !== 'cli' ) {
	?>
	<!DOCTYPE html>
	<html>
	<head>
		<title>Test ASYAD Express API - Endpoints</title>
		<style>
			body { font-family: Arial, sans-serif; max-width: 1200px; margin: 50px auto; padding: 20px; }
			.test-section { background: #f9f9f9; border: 1px solid #ddd; padding: 20px; margin: 20px 0; border-radius: 5px; }
			.success { background: #d4edda; border: 1px solid #c3e6cb; color: #155724; padding: 15px; border-radius: 5px; margin: 10px 0; }
			.error { background: #f8d7da; border: 1px solid #f5c6cb; color: #721c24; padding: 15px; border-radius: 5px; margin: 10px 0; }
			.info { background: #d1ecf1; border: 1px solid #bee5eb; color: #0c5460; padding: 15px; border-radius: 5px; margin: 10px 0; }
			pre { background: #f4f4f4; padding: 15px; border-radius: 5px; overflow-x: auto; }
			.button { display: inline-block; padding: 10px 20px; background: #0073aa; color: white; text-decoration: none; border-radius: 5px; margin: 5px; }
			.button:hover { background: #005a87; }
			.warning { background: #fff3cd; border: 1px solid #ffeeba; color: #856404; padding: 15px; border-radius: 5px; margin: 10px 0; }
		</style>
	</head>
	<body>
		<h1>🧪 Test ASYAD Express API Endpoints</h1>
		
		<div class="warning">
			<strong>⚠️ Important:</strong> Update your API credentials in the PHP file before testing!
			Edit <code>test-api-endpoints.php</code> and set your username and password.
		</div>
		
		<?php
		// Test 1: Login
		?>
		<div class="test-section">
			<h2>1. Login API</h2>
			<p><strong>Endpoint:</strong> POST /login</p>
			<?php
			$login_result = test_login( $api_config );
			if ( $login_result['success'] ) {
				$api_config['token'] = $login_result['token'];
				?>
				<div class="success">
					<strong>✅ Success!</strong><br>
					<?php echo esc_html( $login_result['message'] ); ?><br>
					<strong>Token:</strong> <?php echo esc_html( substr( $login_result['token'], 0, 20 ) ); ?>...<br>
					<strong>Merchant Code:</strong> <?php echo esc_html( $login_result['data']['merchant_code'] ?? 'N/A' ); ?>
				</div>
				<?php
			} else {
				?>
				<div class="error">
					<strong>❌ Failed</strong><br>
					<?php echo esc_html( $login_result['message'] ); ?><br>
					<?php if ( isset( $login_result['code'] ) ) : ?>
						<strong>HTTP Code:</strong> <?php echo esc_html( $login_result['code'] ); ?><br>
					<?php endif; ?>
					<pre><?php echo esc_html( print_r( $login_result, true ) ); ?></pre>
				</div>
				<?php
			}
			?>
		</div>
		
		<?php
		// Test 2: Get Account (only if login succeeded)
		if ( ! empty( $api_config['token'] ) ) {
			?>
			<div class="test-section">
				<h2>2. Get Account Information</h2>
				<p><strong>Endpoint:</strong> GET /me</p>
				<?php
				$account_result = test_get_account( $api_config );
				if ( $account_result['success'] ) {
					?>
					<div class="success">
						<strong>✅ Success!</strong><br>
						<?php echo esc_html( $account_result['message'] ); ?><br>
						<pre><?php echo esc_html( print_r( $account_result['data'], true ) ); ?></pre>
					</div>
					<?php
				} else {
					?>
					<div class="error">
						<strong>❌ Failed</strong><br>
						<?php echo esc_html( $account_result['message'] ); ?>
					</div>
					<?php
				}
				?>
			</div>
			
			<?php
			// Test 3: Push Order
			?>
			<div class="test-section">
				<h2>3. Push Order (Create Order)</h2>
				<p><strong>Endpoint:</strong> POST /v2/orders/fulfillment</p>
				<?php
				$push_result = test_push_order( $api_config );
				if ( $push_result['success'] ) {
					$tracking_id = $push_result['data']['order_awb_number'] ?? $push_result['data']['order_number'] ?? null;
					?>
					<div class="success">
						<strong>✅ Success!</strong><br>
						<?php echo esc_html( $push_result['message'] ); ?><br>
						<pre><?php echo esc_html( print_r( $push_result['data'], true ) ); ?></pre>
					</div>
					<?php
				} else {
					?>
					<div class="error">
						<strong>❌ Failed</strong><br>
						<?php echo esc_html( $push_result['message'] ); ?><br>
						<?php if ( isset( $push_result['code'] ) ) : ?>
							<strong>HTTP Code:</strong> <?php echo esc_html( $push_result['code'] ); ?><br>
						<?php endif; ?>
						<pre><?php echo esc_html( print_r( $push_result['body'] ?? array(), true ) ); ?></pre>
					</div>
					<?php
				}
				?>
			</div>
			
			<?php
			// Test 4: Track Order (if we have a tracking ID)
			if ( isset( $tracking_id ) && ! empty( $tracking_id ) ) {
				?>
				<div class="test-section">
					<h2>4. Track Order</h2>
					<p><strong>Endpoint:</strong> GET /v2/orders/{TRACKING_ID}/track</p>
					<p><strong>Tracking ID:</strong> <?php echo esc_html( $tracking_id ); ?></p>
					<?php
					$track_result = test_track_order( $api_config, $tracking_id );
					if ( $track_result['success'] ) {
						?>
						<div class="success">
							<strong>✅ Success!</strong><br>
							<?php echo esc_html( $track_result['message'] ); ?><br>
							<pre><?php echo esc_html( print_r( $track_result['data'], true ) ); ?></pre>
						</div>
						<?php
					} else {
						?>
						<div class="error">
							<strong>❌ Failed</strong><br>
							<?php echo esc_html( $track_result['message'] ); ?>
						</div>
						<?php
					}
					?>
				</div>
				<?php
			}
			?>
			
			<div class="info">
				<h3>📝 Additional Tests</h3>
				<p>To test POD and Cancel Order endpoints, you need a valid tracking ID from a previously created order.</p>
				<p>You can test these manually by calling:</p>
				<ul>
					<li><strong>Get POD:</strong> test_get_pod( $api_config, 'TRACKING_ID' )</li>
					<li><strong>Cancel Order:</strong> test_cancel_order( $api_config, 'TRACKING_ID' )</li>
				</ul>
			</div>
			<?php
		}
		?>
	</body>
	</html>
	<?php
}

