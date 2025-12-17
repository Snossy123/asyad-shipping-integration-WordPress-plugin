<?php
/**
 * Orders API class
 *
 * @package Order_API_Integration
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * OAPI_Orders class
 *
 * Handles all order-related API operations
 */
class OAPI_Orders {

	/**
	 * API client instance
	 *
	 * @var OAPI_Client
	 */
	private $client;

	/**
	 * Settings instance
	 *
	 * @var OAPI_Settings
	 */
	private $settings;

	/**
	 * Constructor
	 *
	 * @param OAPI_Client   $client API client instance.
	 * @param OAPI_Settings $settings Settings instance.
	 */
	public function __construct( $client, $settings ) {
		$this->client   = $client;
		$this->settings = $settings;
	}

	/**
	 * Push order to external API
	 *
	 * Endpoint: POST /v2/orders/fulfillment
	 * Requires: Bearer token authentication
	 * API Documentation: ASYADExpress MW v2.1c
	 *
	 * @param int|WC_Order $order WooCommerce order ID or order object.
	 * @return array|WP_Error Response with order data or WP_Error on failure.
	 */
	public function push_order( $order ) {
		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order );
		}

		if ( ! $order ) {
			$error_msg = __( 'Invalid order.', 'order-api-integration' );
			error_log( 'OAPI Push Order Error: ' . $error_msg );
			OAPI_Logger::log_order_operation( 'push', 0, 'error', $error_msg );
			return new WP_Error( 'invalid_order', $error_msg );
		}

		// Prepare order data according to API schema
		$order_data = $this->prepare_order_data( $order );
		
		// Log prepared order data in debug mode
		if ( $this->settings->is_debug_mode() ) {
			OAPI_Logger::debug( 'Prepared Order Data', array(
				'order_id' => $order->get_id(),
				'order_data_keys' => array_keys( $order_data ),
				'has_client_order_ref' => isset( $order_data['ClientOrderRef'] ),
				'has_warehouse_name' => isset( $order_data['WarehouseName'] ),
				'has_description' => isset( $order_data['Description'] ),
				'has_payment_type' => isset( $order_data['PaymentType'] ),
				'has_total_amount' => isset( $order_data['TotalAmount'] ),
				'has_consignee' => isset( $order_data['Consignee'] ),
				'has_items' => isset( $order_data['items'] ),
				'items_count' => isset( $order_data['items'] ) ? count( $order_data['items'] ) : 0,
				'order_data_preview' => array(
					'ClientOrderRef' => $order_data['ClientOrderRef'] ?? 'MISSING',
					'WarehouseName' => $order_data['WarehouseName'] ?? 'MISSING',
					'Description' => isset( $order_data['Description'] ) ? substr( $order_data['Description'], 0, 50 ) : 'MISSING',
					'PaymentType' => $order_data['PaymentType'] ?? 'MISSING',
					'TotalAmount' => $order_data['TotalAmount'] ?? 'MISSING',
					'Consignee' => isset( $order_data['Consignee'] ) ? ( is_array( $order_data['Consignee'] ) ? array_keys( $order_data['Consignee'] ) : 'NOT_ARRAY' ) : 'MISSING',
					'items' => isset( $order_data['items'] ) ? count( $order_data['items'] ) : 'MISSING',
				),
			) );
		}

		// Endpoint: POST /v2/orders/fulfillment (per API documentation v2.1c)
		$endpoint = '/v2/orders/fulfillment';

		$response = $this->client->post( $endpoint, $order_data );

		if ( is_wp_error( $response ) ) {
			// Log error with more details
			$error_data = $response->get_error_data();
			$error_details = '';
			
			if ( is_array( $error_data ) ) {
				// Extract detailed error information from API response
				if ( isset( $error_data['response'] ) && is_array( $error_data['response'] ) ) {
					if ( isset( $error_data['response']['errors'] ) ) {
						$error_details = is_array( $error_data['response']['errors'] ) 
							? implode( ', ', $error_data['response']['errors'] )
							: (string) $error_data['response']['errors'];
					} elseif ( isset( $error_data['response']['message'] ) ) {
						$error_details = $error_data['response']['message'];
					}
				}
				
				// Log raw response for debugging
				if ( $this->settings->is_debug_mode() && isset( $error_data['raw_body'] ) ) {
					error_log( 'OAPI Push Order Raw Response: ' . $error_data['raw_body'] );
				}
			}
			
			$error_msg = sprintf(
				/* translators: %s: Error message */
				__( 'Failed to push order to API: %s', 'order-api-integration' ),
				$response->get_error_message()
			);
			
			if ( ! empty( $error_details ) && $error_details !== $response->get_error_message() ) {
				$error_msg .= ' - ' . $error_details;
			}
			
			error_log( 'OAPI Push Order Error: ' . $error_msg );
			$order->add_order_note( $error_msg );
			
			// Log to WooCommerce logger
			$error_data = $response->get_error_data();
			
			// Check if error is related to Warehouse/Storer
			$is_warehouse_error = false;
			$is_sku_error = false;
			$invalid_skus = array();
			
			if ( is_array( $error_data ) && isset( $error_data['response'] ) ) {
				$response_data = $error_data['response'];
				if ( is_array( $response_data ) && isset( $response_data['data']['errors'] ) ) {
					$errors_text = is_string( $response_data['data']['errors'] ) 
						? $response_data['data']['errors'] 
						: wp_json_encode( $response_data['data']['errors'] );
					
					// Check for warehouse/storer errors
					if ( false !== strpos( strtolower( $errors_text ), 'storer' ) ||
						 false !== strpos( strtolower( $errors_text ), 'warehouse' ) ||
						 false !== strpos( strtolower( $errors_text ), 'is null' ) ) {
						$is_warehouse_error = true;
						
						// Get warehouse name from settings
						$warehouse_name = $this->settings->get_setting( 'warehouse_name', 'DUBAI_FC' );
						
						$warehouse_error_note = sprintf(
							__( 'API Error: Warehouse configuration issue detected. The warehouse name "%s" may not be valid or activated for your ASYAD account.', 'order-api-integration' ),
							$warehouse_name
						);
						
						$warehouse_error_note .= "\n\n" . __( 'Possible Solutions:', 'order-api-integration' ) . "\n";
						$warehouse_error_note .= __( '1. Contact ASYAD Express support to verify your warehouse configuration.', 'order-api-integration' ) . "\n";
						$warehouse_error_note .= __( '2. Verify the correct warehouse name for your account (e.g., DUBAI_FC, MUSCAT_FC).', 'order-api-integration' ) . "\n";
						$warehouse_error_note .= __( '3. Update the warehouse name in WooCommerce → Settings → Order API Integration → Warehouse Name.', 'order-api-integration' ) . "\n";
						$warehouse_error_note .= __( '4. Ensure your ASYAD account has access to the specified warehouse.', 'order-api-integration' );
						
						$order->add_order_note( $warehouse_error_note );
					}
					
					// Check for SKU errors
					if ( false !== strpos( strtolower( $errors_text ), 'owner/item is not valid' ) ||
						 false !== strpos( strtolower( $errors_text ), 'sku' ) ||
						 false !== strpos( strtolower( $errors_text ), 'item is not valid' ) ) {
						$is_sku_error = true;
						
						// Extract invalid SKU from error message
						// Format: "15:01721:Owner/Item is not valid 220022/SKU"
						if ( preg_match( '/Owner\/Item is not valid\s+\d+\/([^\s"\'\)]+)/i', $errors_text, $matches ) ) {
							$invalid_skus[] = trim( $matches[1] );
						}
						
						// Also try alternative format
						if ( preg_match( '/\/([A-Z0-9_-]+)\s*["\']?/i', $errors_text, $matches ) ) {
							$potential_sku = trim( $matches[1] );
							if ( ! in_array( $potential_sku, $invalid_skus, true ) && strlen( $potential_sku ) < 50 ) {
								$invalid_skus[] = $potential_sku;
							}
						}
						
						// Remove duplicates
						$invalid_skus = array_unique( $invalid_skus );
						
						// Get product names for invalid SKUs
						$product_names = array();
						foreach ( $order->get_items() as $item ) {
							$product = $item->get_product();
							$item_sku = $product ? $product->get_sku() : '';
							
							// Try HS Code if SKU is empty
							$item_identifier = $item_sku;
							if ( empty( $item_identifier ) && class_exists( 'OAPI_Product_Fields' ) ) {
								$item_identifier = OAPI_Product_Fields::get_hs_code( $product );
							}
							
							// Check if this item has the invalid SKU
							if ( in_array( $item_sku, $invalid_skus, true ) || 
								 ( ! empty( $item_identifier ) && in_array( $item_identifier, $invalid_skus, true ) ) ) {
								$product_names[] = sprintf(
									'%s (Product ID: %d, SKU: %s)',
									$item->get_name(),
									$item->get_product_id(),
									$item_sku ?: ( $item_identifier ?: 'N/A' )
								);
							}
						}
						
						// Add helpful note to order with product details
						$invalid_skus_list = implode( ', ', array_unique( $invalid_skus ) );
						$sku_error_note = sprintf(
							__( 'API Error: Invalid SKU detected. The following SKU(s) are not valid in ASYAD Master SKU List: %s', 'order-api-integration' ),
							$invalid_skus_list
						);
						
						if ( ! empty( $product_names ) ) {
							$sku_error_note .= "\n\n" . __( 'Affected Products:', 'order-api-integration' ) . "\n" . implode( "\n", $product_names );
						}
						
						$sku_error_note .= "\n\n" . __( 'IMPORTANT:', 'order-api-integration' ) . "\n";
						$sku_error_note .= __( '• Custom SKUs (like HB-250-001) will NOT work. API only accepts SKUs from ASYAD Master SKU List.', 'order-api-integration' ) . "\n";
						$sku_error_note .= __( '• You must contact ASYAD Express to add these SKUs to your Master SKU List.', 'order-api-integration' ) . "\n";
						$sku_error_note .= __( '• OR use HS Code as temporary SKU (add HS Code in Product Data → General).', 'order-api-integration' ) . "\n";
						$sku_error_note .= __( '• OR use a valid SKU from your existing Master SKU List.', 'order-api-integration' );
						
						$order->add_order_note( $sku_error_note );
					}
				}
			}
			
			OAPI_Logger::log_order_operation( 'push', $order->get_id(), 'error', $error_msg, array(
				'error_code' => $response->get_error_code(),
				'error_data' => $error_data,
				'is_warehouse_error' => $is_warehouse_error,
				'is_sku_error' => $is_sku_error,
				'invalid_skus' => $invalid_skus,
			) );
			
			return $response;
		}

		// Parse response - API may return order ID in different fields
		$external_order_id = null;
		
		if ( is_array( $response['body'] ) ) {
			// Try common ID field names
			if ( isset( $response['body']['id'] ) ) {
				$external_order_id = $response['body']['id'];
			} elseif ( isset( $response['body']['orderId'] ) ) {
				$external_order_id = $response['body']['orderId'];
			} elseif ( isset( $response['body']['OrderId'] ) ) {
				$external_order_id = $response['body']['OrderId'];
			} elseif ( isset( $response['body']['data']['id'] ) ) {
				$external_order_id = $response['body']['data']['id'];
			} elseif ( isset( $response['body']['ClientOrderRef'] ) ) {
				$external_order_id = $response['body']['ClientOrderRef'];
			}
		}

		if ( $external_order_id ) {
			$order->update_meta_data( '_oapi_external_order_id', sanitize_text_field( $external_order_id ) );
			// Also store in _remote_order_id as requested
			$order->update_meta_data( '_remote_order_id', sanitize_text_field( $external_order_id ) );
			$order->save();
		}

		// Add success note
		$success_msg = __( 'Order successfully pushed to external API.', 'order-api-integration' );
		if ( $external_order_id ) {
			$success_msg .= ' ' . sprintf( __( 'External Order ID: %s', 'order-api-integration' ), $external_order_id );
		}
		$order->add_order_note( $success_msg );

		error_log( 'OAPI Push Order Success: Order #' . $order->get_id() . ' pushed to API' );
		
		// Log to WooCommerce logger
		OAPI_Logger::log_order_operation( 'push', $order->get_id(), 'success', sprintf( 'External Order ID: %s', $external_order_id ), array(
			'external_order_id' => $external_order_id,
		) );

		return $response;
	}

	/**
	 * Track order status
	 *
	 * Endpoint: GET /v2/orders/{id}/track
	 * Requires: Bearer token authentication (may be optional based on API)
	 *
	 * @param int|WC_Order $order WooCommerce order ID or order object.
	 * @return array|WP_Error Response with tracking data or WP_Error on failure.
	 */
	public function track_order( $order ) {
		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order );
		}

		if ( ! $order ) {
			$error_msg = __( 'Invalid order.', 'order-api-integration' );
			error_log( 'OAPI Track Order Error: ' . $error_msg );
			return new WP_Error( 'invalid_order', $error_msg );
		}

		// Get external order ID
		$external_order_id = $order->get_meta( '_oapi_external_order_id' );
		
		if ( empty( $external_order_id ) ) {
			$error_msg = __( 'External order ID not found. Please push the order to API first.', 'order-api-integration' );
			error_log( 'OAPI Track Order Error: ' . $error_msg );
			return new WP_Error( 'no_external_id', $error_msg );
		}

		// Endpoint: GET /v2/orders/{id}/track
		$endpoint = sprintf( '/v2/orders/%s/track', urlencode( $external_order_id ) );

		// Track endpoint may not require auth - try without first, then with
		$response = $this->client->get( $endpoint, array(), false );

		// If unauthorized, try with auth
		if ( is_wp_error( $response ) && false !== strpos( $response->get_error_message(), '401' ) ) {
			$response = $this->client->get( $endpoint );
		}

		if ( is_wp_error( $response ) ) {
			error_log( 'OAPI Track Order Error: ' . $response->get_error_message() );
			return $response;
		}

		// Update order meta with tracking information
		if ( is_array( $response['body'] ) ) {
			// Store full tracking response
			$order->update_meta_data( '_oapi_tracking_data', $response['body'] );

			// Extract common fields
			if ( isset( $response['body']['status'] ) ) {
				$order->update_meta_data( '_oapi_tracking_status', sanitize_text_field( $response['body']['status'] ) );
			}

			if ( isset( $response['body']['tracking_number'] ) ) {
				$order->update_meta_data( '_oapi_tracking_number', sanitize_text_field( $response['body']['tracking_number'] ) );
			} elseif ( isset( $response['body']['trackingNumber'] ) ) {
				$order->update_meta_data( '_oapi_tracking_number', sanitize_text_field( $response['body']['trackingNumber'] ) );
			}

			if ( isset( $response['body']['updates'] ) ) {
				$order->update_meta_data( '_oapi_tracking_updates', $response['body']['updates'] );
			} elseif ( isset( $response['body']['trackingUpdates'] ) ) {
				$order->update_meta_data( '_oapi_tracking_updates', $response['body']['trackingUpdates'] );
			}
		}

		$order->save();

		error_log( 'OAPI Track Order Success: Tracking data retrieved for order #' . $order->get_id() );
		OAPI_Logger::log_order_operation( 'track', $order->get_id(), 'success', 'Tracking data retrieved' );

		return $response;
	}

	/**
	 * Cancel order in external API
	 *
	 * Endpoint: DELETE /v2/orders/{id}
	 * Requires: Bearer token authentication
	 *
	 * @param int|WC_Order $order WooCommerce order ID or order object.
	 * @param string       $reason Cancellation reason (optional, may not be used by API).
	 * @return array|WP_Error Response or WP_Error on failure.
	 */
	public function cancel_order( $order, $reason = '' ) {
		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order );
		}

		if ( ! $order ) {
			$error_msg = __( 'Invalid order.', 'order-api-integration' );
			error_log( 'OAPI Cancel Order Error: ' . $error_msg );
			return new WP_Error( 'invalid_order', $error_msg );
		}

		// Get external order ID
		$external_order_id = $order->get_meta( '_oapi_external_order_id' );
		
		if ( empty( $external_order_id ) ) {
			$error_msg = __( 'External order ID not found. Cannot cancel order in API.', 'order-api-integration' );
			error_log( 'OAPI Cancel Order Error: ' . $error_msg );
			return new WP_Error( 'no_external_id', $error_msg );
		}

		// Endpoint: DELETE /v2/orders/{id}
		$endpoint = sprintf( '/v2/orders/%s', urlencode( $external_order_id ) );

		$response = $this->client->delete( $endpoint );

		if ( is_wp_error( $response ) ) {
			// Log error
			$error_msg = sprintf(
				/* translators: %s: Error message */
				__( 'Failed to cancel order in API: %s', 'order-api-integration' ),
				$response->get_error_message()
			);
			error_log( 'OAPI Cancel Order Error: ' . $error_msg );
			$order->add_order_note( $error_msg );
			return $response;
		}

		// Add success note
		$success_msg = __( 'Order successfully cancelled in external API.', 'order-api-integration' );
		if ( ! empty( $reason ) ) {
			$success_msg .= ' ' . sprintf( __( 'Reason: %s', 'order-api-integration' ), $reason );
		}
		$order->add_order_note( $success_msg );

		error_log( 'OAPI Cancel Order Success: Order #' . $order->get_id() . ' cancelled in API' );
		OAPI_Logger::log_order_operation( 'cancel', $order->get_id(), 'success', 'Order cancelled in API' );

		return $response;
	}

	/**
	 * Get Proof of Delivery (POD)
	 *
	 * Endpoint: GET /v2/orders/{id}/pod
	 * Requires: Bearer token authentication (may be optional based on API)
	 *
	 * @param int|WC_Order $order WooCommerce order ID or order object.
	 * @return array|WP_Error Response with POD data or WP_Error on failure.
	 */
	public function get_pod( $order ) {
		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order );
		}

		if ( ! $order ) {
			$error_msg = __( 'Invalid order.', 'order-api-integration' );
			error_log( 'OAPI Get POD Error: ' . $error_msg );
			return new WP_Error( 'invalid_order', $error_msg );
		}

		// Get external order ID
		$external_order_id = $order->get_meta( '_oapi_external_order_id' );
		
		if ( empty( $external_order_id ) ) {
			$error_msg = __( 'External order ID not found. Please push the order to API first.', 'order-api-integration' );
			error_log( 'OAPI Get POD Error: ' . $error_msg );
			return new WP_Error( 'no_external_id', $error_msg );
		}

		// Endpoint: GET /v2/orders/{id}/pod
		$endpoint = sprintf( '/v2/orders/%s/pod', urlencode( $external_order_id ) );

		// POD endpoint may not require auth - try without first, then with
		$response = $this->client->get( $endpoint, array(), false );

		// If unauthorized, try with auth
		if ( is_wp_error( $response ) && false !== strpos( $response->get_error_message(), '401' ) ) {
			$response = $this->client->get( $endpoint );
		}

		if ( is_wp_error( $response ) ) {
			error_log( 'OAPI Get POD Error: ' . $response->get_error_message() );
			return $response;
		}

		// Store POD data in order meta per API documentation
		// Response structure: { "status": 200, "message": "...", "data": { "awb": "...", "pod_sign": "...", "pod_image": "...", "pod_name": "..." } }
		if ( is_array( $response['body'] ) ) {
			// Store full POD response
			$order->update_meta_data( '_oapi_pod_data', $response['body'] );

			// Extract POD fields from data object per API docs
			$pod_data = isset( $response['body']['data'] ) ? $response['body']['data'] : $response['body'];

			if ( isset( $pod_data['awb'] ) ) {
				$order->update_meta_data( '_oapi_pod_awb', sanitize_text_field( $pod_data['awb'] ) );
			}

			if ( isset( $pod_data['pod_sign'] ) ) {
				$order->update_meta_data( '_oapi_pod_sign', sanitize_text_field( $pod_data['pod_sign'] ) );
			}

			if ( isset( $pod_data['pod_image'] ) ) {
				// POD image might be base64 or URL
				if ( filter_var( $pod_data['pod_image'], FILTER_VALIDATE_URL ) ) {
					$order->update_meta_data( '_oapi_pod_url', esc_url_raw( $pod_data['pod_image'] ) );
				} else {
					$order->update_meta_data( '_oapi_pod_image', $pod_data['pod_image'] ); // Base64 image
				}
			}

			if ( isset( $pod_data['pod_name'] ) ) {
				$order->update_meta_data( '_oapi_pod_name', sanitize_text_field( $pod_data['pod_name'] ) );
			}

			// Fallback for other response formats
			if ( isset( $response['body']['pod_url'] ) ) {
				$order->update_meta_data( '_oapi_pod_url', esc_url_raw( $response['body']['pod_url'] ) );
			}
		}

		$order->save();

		error_log( 'OAPI Get POD Success: POD data retrieved for order #' . $order->get_id() );
		OAPI_Logger::log_order_operation( 'get_pod', $order->get_id(), 'success', 'POD data retrieved' );

		return $response;
	}

	/**
	 * Sync order status from API and update WooCommerce order
	 *
	 * Endpoint: GET /v2/orders/{id}/track
	 * This method fetches the order status from API and updates WooCommerce order status accordingly
	 *
	 * @param int|WC_Order $order WooCommerce order ID or order object.
	 * @return array|WP_Error Response with status data or WP_Error on failure.
	 */
	public function sync_order_status( $order ) {
		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order );
		}

		if ( ! $order ) {
			$error_msg = __( 'Invalid order.', 'order-api-integration' );
			error_log( 'OAPI Sync Status Error: ' . $error_msg );
			return new WP_Error( 'invalid_order', $error_msg );
		}

		// Get external order ID
		$external_order_id = $order->get_meta( '_oapi_external_order_id' );
		
		if ( empty( $external_order_id ) ) {
			// Try _remote_order_id as fallback
			$external_order_id = $order->get_meta( '_remote_order_id' );
		}

		if ( empty( $external_order_id ) ) {
			$error_msg = __( 'External order ID not found. Cannot sync status.', 'order-api-integration' );
			error_log( 'OAPI Sync Status Error: ' . $error_msg );
			return new WP_Error( 'no_external_id', $error_msg );
		}

		// Get tracking data which contains status
		$response = $this->track_order( $order );

		if ( is_wp_error( $response ) ) {
			error_log( 'OAPI Sync Status Error: ' . $response->get_error_message() );
			return $response;
		}

		// Extract status from response
		$external_status = $this->extract_order_status( $response );

		if ( empty( $external_status ) ) {
			error_log( 'OAPI Sync Status: No status found in API response for order #' . $order->get_id() );
			return $response; // Return response even if status not found
		}

		// Map external status to WooCommerce status
		$wc_status = $this->map_external_status_to_wc( $external_status );

		if ( empty( $wc_status ) ) {
			error_log( 'OAPI Sync Status: Unknown external status "' . $external_status . '" for order #' . $order->get_id() );
			return $response; // Return response even if mapping not found
		}

		// Get current WooCommerce order status
		$current_status = $order->get_status();

		// Only update if status has changed
		if ( $current_status !== $wc_status ) {
			// Update order status
			$order->update_status( $wc_status, sprintf(
				/* translators: 1: External status, 2: WooCommerce status */
				__( 'Status synced from API: %1$s → %2$s', 'order-api-integration' ),
				$external_status,
				wc_get_order_status_name( $wc_status )
			) );

			// Store external status in meta
			$order->update_meta_data( '_oapi_external_status', sanitize_text_field( $external_status ) );
			$order->update_meta_data( '_oapi_status_synced_at', current_time( 'mysql' ) );
			$order->save();

			error_log( sprintf(
				'OAPI Sync Status: Order #%d status updated from "%s" to "%s" (external: %s)',
				$order->get_id(),
				$current_status,
				$wc_status,
				$external_status
			) );
			OAPI_Logger::log_order_operation( 'sync_status', $order->get_id(), 'success', sprintf( 'Status updated: %s → %s', $current_status, $wc_status ), array(
				'external_status' => $external_status,
				'wc_status' => $wc_status,
			) );
		} else {
			// Update sync timestamp even if status hasn't changed
			$order->update_meta_data( '_oapi_status_synced_at', current_time( 'mysql' ) );
			$order->save();
		}

		return $response;
	}

	/**
	 * Extract order status from API response
	 *
	 * Per API documentation, track response structure:
	 * { "status": 200, "message": "...", "data": [ { "status": "...", "statusTime": "...", "remarks": "...", "statusCode": "..." } ] }
	 * The first item in the data array is the current/latest status.
	 *
	 * @param array $response API response.
	 * @return string|null External order status or null if not found.
	 */
	private function extract_order_status( $response ) {
		if ( ! is_array( $response ) || ! isset( $response['body'] ) ) {
			return null;
		}

		$body = $response['body'];

		// Per API docs: status is in data array, first item is current status
		if ( isset( $body['data'] ) && is_array( $body['data'] ) && ! empty( $body['data'] ) ) {
			$first_status = $body['data'][0];
			if ( isset( $first_status['status'] ) ) {
				return strtoupper( trim( sanitize_text_field( $first_status['status'] ) ) );
			}
			if ( isset( $first_status['statusCode'] ) ) {
				// Map status code to status name if needed
				return strtoupper( trim( sanitize_text_field( $first_status['statusCode'] ) ) );
			}
		}

		// Fallback for other response formats
		if ( isset( $body['status'] ) && is_string( $body['status'] ) ) {
			return strtoupper( trim( sanitize_text_field( $body['status'] ) ) );
		} elseif ( isset( $body['data']['status'] ) ) {
			return strtoupper( trim( sanitize_text_field( $body['data']['status'] ) ) );
		}

		return null;
	}

	/**
	 * Map external API status to WooCommerce order status
	 *
	 * Status mapping:
	 * CREATED     → processing
	 * IN_TRANSIT → on-hold
	 * DELIVERED  → completed
	 * CANCELLED  → cancelled
	 *
	 * @param string $external_status External API status.
	 * @return string|null WooCommerce order status or null if no mapping found.
	 */
	public function map_external_status_to_wc( $external_status ) {
		$external_status = strtoupper( trim( $external_status ) );

		$status_mapping = array(
			'CREATED'     => 'processing',
			'IN_TRANSIT'  => 'on-hold',
			'IN TRANSIT'  => 'on-hold', // Handle space variant
			'DELIVERED'   => 'completed',
			'CANCELLED'   => 'cancelled',
			'CANCELED'    => 'cancelled', // Handle US spelling
		);

		// Direct mapping
		if ( isset( $status_mapping[ $external_status ] ) ) {
			return $status_mapping[ $external_status ];
		}

		// Try partial matches for flexibility
		if ( false !== strpos( $external_status, 'CREATED' ) ) {
			return 'processing';
		} elseif ( false !== strpos( $external_status, 'TRANSIT' ) ) {
			return 'on-hold';
		} elseif ( false !== strpos( $external_status, 'DELIVERED' ) ) {
			return 'completed';
		} elseif ( false !== strpos( $external_status, 'CANCEL' ) ) {
			return 'cancelled';
		}

		// No mapping found
		return null;
	}

	/**
	 * Prepare order data for API according to Asyad Express API schema
	 *
	 * @param WC_Order $order WooCommerce order object.
	 * @return array Prepared order data matching API schema.
	 */
	private function prepare_order_data( $order ) {
		// Get shipping address (consignee) - use shipping if available, otherwise billing
		$consignee_name = trim( $order->get_shipping_first_name() . ' ' . $order->get_shipping_last_name() );
		if ( empty( $consignee_name ) ) {
			$consignee_name = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
		}

		$shipping_city = $order->get_shipping_city() ?: $order->get_billing_city();
		$shipping_country_code = $order->get_shipping_country() ?: $order->get_billing_country();
		$shipping_state = $order->get_shipping_state() ?: $order->get_billing_state();
		$shipping_postcode = $order->get_shipping_postcode() ?: $order->get_billing_postcode();
		$shipping_address_1 = $order->get_shipping_address_1() ?: $order->get_billing_address_1();
		$shipping_address_2 = $order->get_shipping_address_2() ?: $order->get_billing_address_2();
		$shipping_phone = $order->get_shipping_phone() ?: $order->get_billing_phone();
		$shipping_email = $order->get_billing_email();
		
		// Convert country code to full name (API expects "Oman" not "OM")
		$shipping_country = $this->convert_country_code_to_name( $shipping_country_code );
		
		// Get Area (required for Oman) - try to get from city or state if available
		$shipping_area = '';
		if ( strtolower( $shipping_country ) === 'oman' || strtolower( $shipping_country ) === 'عمان' ) {
			// For Oman, Area is required - use city or state as fallback
			$shipping_area = $shipping_city ?: $shipping_state ?: 'Muscat'; // Default to Muscat if not provided
		}

		// Determine payment type (COD or PREPAID) - per API documentation
		$payment_method = $order->get_payment_method();
		$is_cod = in_array( strtolower( $payment_method ), array( 'cod', 'cash_on_delivery' ), true );
		$payment_type = $is_cod ? 'COD' : 'PREPAID'; // API expects PREPAID, not Prepaid
		$total_amount = $is_cod ? (float) $order->get_total() : 0;

		// Calculate total shipment value (sum of line items) - must be in USD per API docs
		// Note: API requires value in USD, but WooCommerce may store in local currency
		// For now, we'll use the order total - conversion to USD should be handled by currency conversion
		$total_shipment_value = 0;
		foreach ( $order->get_items() as $item ) {
			$total_shipment_value += (float) $item->get_total();
		}
		
		// Ensure minimum value (API requires > 0)
		if ( $total_shipment_value <= 0 ) {
			$total_shipment_value = (float) $order->get_total();
		}
		
		// If still 0, set to 1 USD minimum
		if ( $total_shipment_value <= 0 ) {
			$total_shipment_value = 1.00;
		}

		// Get warehouse name from settings (required by API)
		$warehouse_name = $this->settings->get_setting( 'warehouse_name', 'DUBAI_FC' );
		
		// Prepare order data according to ASYADExpress MW v2.1c API schema
		// All user-facing data is sanitized to prevent XSS and injection attacks
		$order_data = array(
			'ClientOrderRef' => sanitize_text_field( (string) $order->get_order_number() ),
			'WarehouseName'  => sanitize_text_field( $warehouse_name ), // Required by API
			'Description'    => sanitize_text_field( sprintf( 
				__( 'WooCommerce Order #%s', 'order-api-integration' ), 
				$order->get_order_number() 
			) ),
			'PaymentType'    => $payment_type, // COD or PREPAID
			'TotalAmount'    => abs( (float) $total_amount ), // COD amount (0 for PREPAID)
			'TotalShipmentValue' => abs( (float) $total_shipment_value ), // Must be > 0, in USD
			'comments'       => sanitize_textarea_field( $order->get_customer_note() ?: '' ),
			'ShipmentProduct' => 'EXPRESS', // Default, can be made configurable
			'ShipmentService' => 'ALL_DAY', // Default, can be made configurable
			'JourneyOptions' => array(
				'AdditionalInfo' => '',
				'NOReturn'       => false,
				'Extra'          => array(
					'Instructions' => sanitize_textarea_field( $order->get_customer_note() ?: '' ),
				),
			),
			'Consignee' => array(
				'Name'         => sanitize_text_field( $consignee_name ?: __( 'Customer', 'order-api-integration' ) ),
				'CompanyName'  => sanitize_text_field( $order->get_shipping_company() ?: $order->get_billing_company() ?: '' ),
				'AddressLine1' => sanitize_text_field( $shipping_address_1 ?: '' ),
				'AddressLine2' => sanitize_text_field( $shipping_address_2 ?: '' ),
				'Area'         => sanitize_text_field( $shipping_area ), // Required if Country = "Oman"
				'City'         => sanitize_text_field( $shipping_city ?: 'Muscat' ), // Must be from Master City List, default to Muscat
				'Region'       => sanitize_text_field( $shipping_state ?: '' ),
				'Country'      => sanitize_text_field( $shipping_country ?: 'Oman' ), // API expects full country name
				'ZipCode'      => sanitize_text_field( $shipping_postcode ?: '' ), // Conditional based on country
				'MobileNo'     => $this->format_phone_number( $shipping_phone ),
				'PhoneNo'      => '',
				'Email'        => sanitize_email( $shipping_email ?: '' ),
				'Latitude'     => '',
				'Longitude'    => '',
				'Instruction'  => sanitize_textarea_field( $order->get_customer_note() ?: '' ),
				'What3Words'   => '',
				'NationalId'   => '', // Required for some countries for customs
				'ReferenceNo'  => sanitize_text_field( $order->get_order_number() ),
				'Vattaxcode'   => '', // Required for B2B parcels in some countries
				'Eorinumber'   => '', // Required for European B2B parcels
			),
			'items' => array(), // Per API docs: items array with quantity and sku
		);

		// Add items array (per API documentation - not PackageDetails)
		$items_without_sku = array();
		
		foreach ( $order->get_items() as $item_id => $item ) {
			$product = $item->get_product();
			$sku = $product ? $product->get_sku() : '';
			
			// Try to get HS Code as alternative SKU if available
			$hs_code = '';
			if ( class_exists( 'OAPI_Product_Fields' ) ) {
				$hs_code = OAPI_Product_Fields::get_hs_code( $product );
			}
			
			// API requires valid SKU from Master SKU List
			// Priority: SKU > HS Code > Product ID
			if ( empty( $sku ) ) {
				// Try HS Code first if available
				if ( ! empty( $hs_code ) ) {
					$sku = $hs_code;
					OAPI_Logger::info( sprintf( 
						'Product #%d (%s) using HS Code as SKU: %s',
						$item->get_product_id(),
						$item->get_name(),
						$hs_code
					), array(
						'product_id' => $item->get_product_id(),
						'order_id' => $order->get_id(),
						'hs_code' => $hs_code,
					) );
				} else {
					// Fallback to product ID
					$sku = $product ? (string) $product->get_id() : (string) $item->get_product_id();
					
					// Store products without SKU for warning
					$items_without_sku[] = array(
						'product_id' => $item->get_product_id(),
						'product_name' => $item->get_name(),
					);
					
					// Log warning
					OAPI_Logger::warning( sprintf( 
						'Product #%d (%s) has no SKU or HS Code. Using product ID as SKU. Please add a valid SKU from ASYAD Master SKU List or HS Code from Customs Tariff.',
						$item->get_product_id(),
						$item->get_name()
					), array(
						'product_id' => $item->get_product_id(),
						'order_id' => $order->get_id(),
					) );
				}
			}

			$order_data['items'][] = array(
				'quantity' => absint( $item->get_quantity() ),
				'sku'      => sanitize_text_field( $sku ),
			);
		}

		// If no items, add a default item (shouldn't happen but safety check)
		if ( empty( $order_data['items'] ) ) {
			$order_data['items'][] = array(
				'quantity' => 1,
				'sku'      => sanitize_text_field( (string) $order->get_order_number() ),
			);
		}
		
		// Add warning note if products are missing SKU
		if ( ! empty( $items_without_sku ) ) {
			$warning_message = __( 'Warning: Some products are missing SKU. Please ensure all products have valid SKUs from ASYAD Master SKU List.', 'order-api-integration' );
			$order->add_order_note( $warning_message );
			
			// Log detailed warning
			OAPI_Logger::warning( 'Order contains products without SKU', array(
				'order_id' => $order->get_id(),
				'products' => $items_without_sku,
			) );
		}

		// Validate required fields before returning
		$validation_errors = $this->validate_order_data( $order_data );
		if ( ! empty( $validation_errors ) ) {
			OAPI_Logger::error( 'Order Data Validation Failed', array(
				'order_id' => $order->get_id(),
				'errors' => $validation_errors,
			) );
			// Log the order data for debugging
			if ( $this->settings->is_debug_mode() ) {
				OAPI_Logger::debug( 'Invalid Order Data', array(
					'order_data' => $order_data,
				) );
			}
		}
		
		// Ensure all required fields are present and not empty
		// Double-check critical fields that API requires
		if ( empty( $order_data['ClientOrderRef'] ) ) {
			$order_data['ClientOrderRef'] = (string) $order->get_order_number();
		}
		if ( empty( $order_data['WarehouseName'] ) ) {
			$order_data['WarehouseName'] = $this->settings->get_setting( 'warehouse_name', 'DUBAI_FC' );
		}
		if ( empty( $order_data['Description'] ) ) {
			$order_data['Description'] = sprintf( 'WooCommerce Order #%s', $order->get_order_number() );
		}
		if ( empty( $order_data['PaymentType'] ) ) {
			$order_data['PaymentType'] = 'PREPAID';
		}
		if ( ! isset( $order_data['TotalAmount'] ) ) {
			$order_data['TotalAmount'] = 0;
		}
		if ( empty( $order_data['Consignee'] ) || ! is_array( $order_data['Consignee'] ) ) {
			OAPI_Logger::error( 'Consignee data is missing or invalid', array(
				'order_id' => $order->get_id(),
				'consignee' => $order_data['Consignee'] ?? 'NOT_SET',
			) );
		}
		if ( empty( $order_data['items'] ) || ! is_array( $order_data['items'] ) ) {
			OAPI_Logger::error( 'Items array is missing or invalid', array(
				'order_id' => $order->get_id(),
				'items' => $order_data['items'] ?? 'NOT_SET',
			) );
		}
		
		return $order_data;
	}

	/**
	 * Validate order data before sending to API
	 *
	 * @param array $order_data Order data to validate.
	 * @return array Array of validation error messages.
	 */
	private function validate_order_data( $order_data ) {
		$errors = array();
		
		// Required fields validation
		if ( empty( $order_data['ClientOrderRef'] ) ) {
			$errors[] = 'ClientOrderRef is required';
		}
		
		if ( empty( $order_data['Description'] ) ) {
			$errors[] = 'Description is required';
		}
		
		if ( ! in_array( $order_data['PaymentType'], array( 'COD', 'PREPAID' ), true ) ) {
			$errors[] = 'PaymentType must be COD or PREPAID';
		}
		
		if ( $order_data['PaymentType'] === 'COD' && $order_data['TotalAmount'] <= 0 ) {
			$errors[] = 'TotalAmount must be greater than 0 for COD orders';
		}
		
		if ( $order_data['TotalShipmentValue'] <= 0 ) {
			$errors[] = 'TotalShipmentValue must be greater than 0';
		}
		
		// Consignee validation
		if ( empty( $order_data['Consignee']['Name'] ) ) {
			$errors[] = 'Consignee Name is required';
		}
		
		if ( empty( $order_data['Consignee']['AddressLine1'] ) ) {
			$errors[] = 'Consignee AddressLine1 is required';
		}
		
		if ( empty( $order_data['Consignee']['City'] ) ) {
			$errors[] = 'Consignee City is required';
		}
		
		if ( empty( $order_data['Consignee']['Country'] ) ) {
			$errors[] = 'Consignee Country is required';
		}
		
		// Area is required for Oman
		if ( strtolower( $order_data['Consignee']['Country'] ) === 'oman' && empty( $order_data['Consignee']['Area'] ) ) {
			$errors[] = 'Consignee Area is required for Oman';
		}
		
		if ( empty( $order_data['Consignee']['MobileNo'] ) ) {
			$errors[] = 'Consignee MobileNo is required';
		}
		
		if ( empty( $order_data['Consignee']['Email'] ) ) {
			$errors[] = 'Consignee Email is required';
		}
		
		// Items validation
		if ( empty( $order_data['items'] ) || ! is_array( $order_data['items'] ) ) {
			$errors[] = 'At least one item is required';
		} else {
			foreach ( $order_data['items'] as $index => $item ) {
				if ( empty( $item['sku'] ) ) {
					$errors[] = "Item #{$index} SKU is required";
				}
				if ( empty( $item['quantity'] ) || $item['quantity'] <= 0 ) {
					$errors[] = "Item #{$index} quantity must be greater than 0";
				}
				// Warn if SKU looks auto-generated (starts with WC_)
				if ( ! empty( $item['sku'] ) && 0 === strpos( $item['sku'], 'WC_' ) ) {
					$errors[] = sprintf( 
						"Item #%d has auto-generated SKU (%s). Please add a valid SKU from ASYAD Master SKU List to the product.",
						$index,
						$item['sku']
					);
				}
			}
		}
		
		return $errors;
	}

	/**
	 * Convert country code to full country name
	 *
	 * @param string $country_code ISO country code (e.g., 'OM', 'US').
	 * @return string Full country name.
	 */
	private function convert_country_code_to_name( $country_code ) {
		$country_map = array(
			'OM' => 'Oman',
			'OMN' => 'Oman',
			'US' => 'United States',
			'GB' => 'United Kingdom',
			'AE' => 'United Arab Emirates',
			'SA' => 'Saudi Arabia',
			'KW' => 'Kuwait',
			'QA' => 'Qatar',
			'BH' => 'Bahrain',
		);
		
		$country_code = strtoupper( trim( $country_code ) );
		
		if ( isset( $country_map[ $country_code ] ) ) {
			return $country_map[ $country_code ];
		}
		
		// If not found, try to get from WooCommerce countries
		if ( function_exists( 'WC' ) && WC()->countries ) {
			$countries = WC()->countries->get_countries();
			if ( isset( $countries[ $country_code ] ) ) {
				return $countries[ $country_code ];
			}
		}
		
		// Default to Oman if code is empty or unknown
		return 'Oman';
	}

	/**
	 * Format phone number for API
	 *
	 * Sanitizes and formats phone numbers according to API requirements.
	 * Removes invalid characters and ensures proper format.
	 * For Oman numbers, ensures they start with country code 968.
	 *
	 * @param string $phone Phone number to format.
	 * @return string Formatted phone number or empty string if invalid.
	 */
	private function format_phone_number( $phone ) {
		if ( empty( $phone ) || ! is_string( $phone ) ) {
			return '';
		}

		// Sanitize input
		$phone = sanitize_text_field( trim( $phone ) );

		// Remove all non-digit characters except +
		$phone = preg_replace( '/[^\d+]/', '', $phone );

		// Validate length (reasonable phone number length)
		if ( strlen( $phone ) > 20 || strlen( $phone ) < 7 ) {
			return '';
		}

		// Remove leading + if present for processing
		$phone_clean = ltrim( $phone, '+' );
		
		// For Oman numbers (starting with 968 or without country code)
		if ( preg_match( '/^968/', $phone_clean ) ) {
			// Already has country code
			$phone = '+' . $phone_clean;
		} elseif ( preg_match( '/^9\d{7}$/', $phone_clean ) ) {
			// Omani mobile number without country code (starts with 9, 8 digits total)
			$phone = '+968' . $phone_clean;
		} elseif ( ! empty( $phone_clean ) ) {
			// Other numbers - ensure it starts with +
			$phone = '+' . $phone_clean;
		} else {
			return '';
		}

		return $phone;
	}

	/**
	 * Get product weight in kg
	 *
	 * @param WC_Product|false $product Product object.
	 * @return float Weight in kg.
	 */
	private function get_product_weight( $product ) {
		if ( ! $product ) {
			return 0;
		}

		$weight = (float) $product->get_weight();
		$weight_unit = get_option( 'woocommerce_weight_unit', 'kg' );

		// Convert to kg if needed
		if ( 'g' === $weight_unit ) {
			$weight = $weight / 1000;
		} elseif ( 'lbs' === $weight_unit || 'oz' === $weight_unit ) {
			// Approximate conversion (1 lb = 0.453592 kg, 1 oz = 0.0283495 kg)
			$weight = 'lbs' === $weight_unit ? $weight * 0.453592 : $weight * 0.0283495;
		}

		return max( 0.1, $weight ); // Minimum 0.1 kg
	}

	/**
	 * Get product dimension in cm
	 *
	 * @param WC_Product|false $product Product object.
	 * @param string            $dimension Dimension type (width, length, height).
	 * @return float Dimension in cm.
	 */
	private function get_product_dimension( $product, $dimension ) {
		if ( ! $product ) {
			return 0;
		}

		$dimension_value = 0;
		switch ( $dimension ) {
			case 'width':
				$dimension_value = (float) $product->get_width();
				break;
			case 'length':
				$dimension_value = (float) $product->get_length();
				break;
			case 'height':
				$dimension_value = (float) $product->get_height();
				break;
		}

		$dimension_unit = get_option( 'woocommerce_dimension_unit', 'cm' );

		// Convert to cm if needed
		if ( 'm' === $dimension_unit ) {
			$dimension_value = $dimension_value * 100;
		} elseif ( 'mm' === $dimension_unit ) {
			$dimension_value = $dimension_value / 10;
		} elseif ( 'in' === $dimension_unit ) {
			$dimension_value = $dimension_value * 2.54;
		}

		return max( 1, $dimension_value ); // Minimum 1 cm
	}
}

