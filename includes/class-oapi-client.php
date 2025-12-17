<?php
/**
 * API Client wrapper class
 *
 * @package Order_API_Integration
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * OAPI_Client class
 *
 * Handles all HTTP requests to the external API using wp_remote_request
 * Implements retry logic and timeout handling for production reliability
 */
class OAPI_Client {

	/**
	 * Settings instance
	 *
	 * @var OAPI_Settings
	 */
	private $settings;

	/**
	 * Maximum number of retry attempts for failed requests
	 *
	 * @var int
	 */
	private $max_retries = 3;

	/**
	 * Delay between retries in seconds
	 *
	 * @var int
	 */
	private $retry_delay = 2;

	/**
	 * Default timeout in seconds
	 *
	 * @var int
	 */
	private $default_timeout = 30;

	/**
	 * Constructor
	 *
	 * @param OAPI_Settings $settings Settings instance.
	 */
	public function __construct( $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Make API request with retry logic
	 *
	 * @param string $endpoint API endpoint (relative to base URL).
	 * @param string $method HTTP method (GET, POST, PUT, DELETE).
	 * @param array  $body Request body data.
	 * @param array  $headers Additional headers.
	 * @param bool   $require_auth Whether to require authentication token.
	 * @param int    $timeout Request timeout in seconds (default: 30).
	 * @param int    $retry_count Current retry attempt (internal use).
	 * @return array|WP_Error Response array or WP_Error on failure.
	 */
	public function request( $endpoint, $method = 'GET', $body = array(), $headers = array(), $require_auth = true, $timeout = null, $retry_count = 0 ) {
		$base_url = $this->settings->get_api_base_url();
		
		if ( empty( $base_url ) ) {
			$error_msg = __( 'API Base URL is not configured.', 'order-api-integration' );
			error_log( 'OAPI Error: ' . $error_msg );
			return new WP_Error( 'no_base_url', $error_msg );
		}

		// Build full URL - ensure no double slashes
		$base_url = rtrim( $base_url, '/' );
		$endpoint = ltrim( $endpoint, '/' );
		$url = $base_url . '/' . $endpoint;

		// Default headers
		$default_headers = array(
			'Content-Type' => 'application/json',
			'Accept'       => 'application/json',
		);

		// Add API token if required and available
		if ( $require_auth ) {
			$api_token = $this->settings->get_api_token();
			if ( ! empty( $api_token ) ) {
				$default_headers['Authorization'] = 'Bearer ' . $api_token;
			} else {
				$error_msg = __( 'API token is not configured.', 'order-api-integration' );
				error_log( 'OAPI Error: ' . $error_msg );
				return new WP_Error( 'no_api_token', $error_msg );
			}
		}

		// Merge headers
		$request_headers = wp_parse_args( $headers, $default_headers );

		// Use provided timeout or default
		$request_timeout = null !== $timeout ? absint( $timeout ) : $this->default_timeout;

		// Prepare request arguments
		$args = array(
			'method'      => strtoupper( $method ),
			'headers'     => $request_headers,
			'timeout'     => $request_timeout,
			'sslverify'   => true,
			'redirection' => 5, // Maximum number of redirects.
			'user-agent'  => 'WordPress/' . get_bloginfo( 'version' ) . '; ' . home_url(),
			'blocking'    => true,
		);
		
		// Allow SSL verification to be disabled for staging/testing (not recommended for production)
		if ( defined( 'OAPI_DISABLE_SSL_VERIFY' ) && OAPI_DISABLE_SSL_VERIFY ) {
			$args['sslverify'] = false;
		}

		// Add body for POST/PUT/PATCH requests
		if ( in_array( strtoupper( $method ), array( 'POST', 'PUT', 'PATCH' ), true ) && ! empty( $body ) ) {
			$json_body = wp_json_encode( $body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
			if ( false === $json_body ) {
				$error_msg = __( 'Failed to encode request body as JSON.', 'order-api-integration' );
				OAPI_Logger::error( $error_msg, array(
					'json_error' => json_last_error_msg(),
					'body_preview' => is_array( $body ) ? array_keys( $body ) : gettype( $body ),
				) );
				return new WP_Error( 'json_encode_error', $error_msg );
			}
			$args['body'] = $json_body;
			
			// Log request body in debug mode
			if ( $this->settings->is_debug_mode() ) {
				OAPI_Logger::debug( 'Request Body: ' . substr( $json_body, 0, 2000 ), array(
					'endpoint' => $endpoint,
					'body_size' => strlen( $json_body ),
					'body_keys' => is_array( $body ) ? array_keys( $body ) : array(),
				) );
			}
		} elseif ( in_array( strtoupper( $method ), array( 'POST', 'PUT', 'PATCH' ), true ) && empty( $body ) ) {
			// Log warning if body is empty for POST/PUT/PATCH
			OAPI_Logger::warning( 'Empty request body for ' . $method . ' request', array(
				'endpoint' => $endpoint,
				'method' => $method,
			) );
		}

		// Log request in debug mode
		if ( $this->settings->is_debug_mode() ) {
			$this->log_request( $url, $method, $args );
			OAPI_Logger::log_request( $endpoint, $method, array(
				'url' => $url,
				'headers' => $request_headers,
			) );
		}

		// Make request
		$response = wp_remote_request( $url, $args );

		// Log response in debug mode
		if ( $this->settings->is_debug_mode() ) {
			$this->log_response( $response );
			$response_code = wp_remote_retrieve_response_code( $response );
			$response_body = wp_remote_retrieve_body( $response );
			OAPI_Logger::log_response( $endpoint, $response_code, array(
				'body' => substr( $response_body, 0, 500 ), // Limit response size
			) );
		}

		// Handle WordPress HTTP errors with retry logic
		if ( is_wp_error( $response ) ) {
			$error_code = $response->get_error_code();
			
			// Retry on certain errors (timeout, connection errors)
			$retryable_errors = array( 'http_request_failed', 'timeout', 'connect_timeout' );
			
			if ( in_array( $error_code, $retryable_errors, true ) && $retry_count < $this->max_retries ) {
				error_log( sprintf(
					'OAPI Retry: Attempt %d/%d for %s %s - Error: %s',
					$retry_count + 1,
					$this->max_retries,
					$method,
					$endpoint,
					$response->get_error_message()
				) );
				
				// Wait before retrying
				sleep( $this->retry_delay * ( $retry_count + 1 ) ); // Exponential backoff
				
				// Retry the request
				return $this->request( $endpoint, $method, $body, $headers, $require_auth, $timeout, $retry_count + 1 );
			}
			
			// Provide more user-friendly error messages
			$error_code = $response->get_error_code();
			$error_message = $response->get_error_message();
			
			// Map common WordPress HTTP errors to user-friendly messages
			$error_messages = array(
				'http_request_failed' => __( 'Failed to connect to API server. Please check your internet connection and API URL.', 'order-api-integration' ),
				'timeout'              => __( 'Request timed out. The API server may be slow or unavailable.', 'order-api-integration' ),
				'connect_timeout'     => __( 'Connection timeout. Please check your network connection.', 'order-api-integration' ),
				'ssl_connect_error'   => __( 'SSL connection error. Please check your SSL certificate settings.', 'order-api-integration' ),
			);
			
			if ( isset( $error_messages[ $error_code ] ) ) {
				$user_message = $error_messages[ $error_code ];
			} else {
				$user_message = sprintf(
					/* translators: %s: Error message */
					__( 'Error communicating with external resource: %s', 'order-api-integration' ),
					$error_message
				);
			}
			
			error_log( 'OAPI Error [' . $error_code . ']: ' . $error_message );
			error_log( 'OAPI URL: ' . $url );
			
			// Log to WooCommerce logger
			OAPI_Logger::error( 'HTTP Request Failed: ' . $user_message, array(
				'error_code' => $error_code,
				'original_error' => $error_message,
				'url' => $url,
				'endpoint' => $endpoint,
			) );
			
			return new WP_Error( $error_code, $user_message, array( 'original_error' => $error_message ) );
		}

		// Parse response
		$response_code = wp_remote_retrieve_response_code( $response );
		$response_body = wp_remote_retrieve_body( $response );
		
		// Safely parse JSON response
		$response_data = json_decode( $response_body, true );
		if ( json_last_error() !== JSON_ERROR_NONE && ! empty( $response_body ) ) {
			$error_msg = sprintf(
				/* translators: %s: JSON error message */
				__( 'Failed to parse JSON response: %s', 'order-api-integration' ),
				json_last_error_msg()
			);
			error_log( 'OAPI Error: ' . $error_msg . ' | Response: ' . substr( $response_body, 0, 500 ) );
			// Return raw body if JSON parsing fails
			$response_data = $response_body;
		}

		// Handle HTTP status codes
		if ( $response_code >= 400 ) {
			// Retry on 5xx server errors (up to max retries)
			if ( $response_code >= 500 && $response_code < 600 && $retry_count < $this->max_retries ) {
				error_log( sprintf(
					'OAPI Retry: Attempt %d/%d for %s %s - HTTP %d',
					$retry_count + 1,
					$this->max_retries,
					$method,
					$endpoint,
					$response_code
				) );
				
				// Wait before retrying
				sleep( $this->retry_delay * ( $retry_count + 1 ) ); // Exponential backoff
				
				// Retry the request
				return $this->request( $endpoint, $method, $body, $headers, $require_auth, $timeout, $retry_count + 1 );
			}
			
			// Extract error message from response
			$error_message = __( 'API request failed.', 'order-api-integration' );
			$detailed_errors = array();
			
			if ( is_array( $response_data ) ) {
				// Check for detailed errors in data.errors (can be array or object)
				if ( isset( $response_data['data']['errors'] ) ) {
					$errors_data = $response_data['data']['errors'];
					
					// Handle different error formats
					if ( is_array( $errors_data ) ) {
						// Format: { "errors": { "general": [...], "Consignee": [...], "items": [...] } }
						foreach ( $errors_data as $field => $field_errors ) {
							if ( is_array( $field_errors ) ) {
								$detailed_errors[] = $field . ': ' . implode( ', ', $field_errors );
							} else {
								$detailed_errors[] = $field . ': ' . (string) $field_errors;
							}
						}
					} elseif ( is_string( $errors_data ) ) {
						$detailed_errors[] = $errors_data;
					}
				}
				
				if ( isset( $response_data['message'] ) ) {
					$error_message = sanitize_text_field( $response_data['message'] );
				} elseif ( isset( $response_data['error'] ) ) {
					$error_message = is_string( $response_data['error'] ) ? sanitize_text_field( $response_data['error'] ) : wp_json_encode( $response_data['error'] );
				} elseif ( isset( $response_data['errors'] ) ) {
					$error_message = is_string( $response_data['errors'] ) ? sanitize_text_field( $response_data['errors'] ) : wp_json_encode( $response_data['errors'] );
				}
				
				// Add detailed errors to message if available
				if ( ! empty( $detailed_errors ) ) {
					$error_message .= ' - ' . implode( ' | ', $detailed_errors );
				}
			} elseif ( is_string( $response_data ) ) {
				$error_message = sanitize_text_field( $response_data );
			}
			
			// Log full error response for debugging
			if ( $this->settings->is_debug_mode() ) {
				OAPI_Logger::debug( 'API Error Response', array(
					'endpoint' => $endpoint,
					'status_code' => $response_code,
					'response_data' => $response_data,
					'error_message' => $error_message,
					'detailed_errors' => $detailed_errors,
				) );
			}
			
			// Check for Warehouse/Storer errors
			if ( false !== strpos( strtolower( $error_message ), 'storer' ) || 
				 false !== strpos( strtolower( $error_message ), 'warehouse' ) ||
				 false !== strpos( strtolower( $error_message ), 'is null' ) ) {
				$error_message = __( 'Warehouse Configuration Error: The warehouse name "%s" is not valid or not activated for your account. Please contact ASYAD Express to verify your warehouse configuration or update the warehouse name in plugin settings.', 'order-api-integration' );
				$warehouse_name = $this->settings->get_setting( 'warehouse_name', 'DUBAI_FC' );
				$error_message = sprintf( $error_message, $warehouse_name );
				$error_message .= ' ' . __( 'Common warehouse names: DUBAI_FC, MUSCAT_FC, etc. Contact ASYAD support to get the correct warehouse name for your account.', 'order-api-integration' );
			}
			
			// Check for SKU validation errors
			if ( false !== strpos( strtolower( $error_message ), 'owner/item is not valid' ) || 
				 false !== strpos( strtolower( $error_message ), 'sku' ) ||
				 false !== strpos( strtolower( $error_message ), 'item is not valid' ) ) {
				// Extract SKU from error message
				$invalid_sku = '';
				if ( preg_match( '/Owner\/Item is not valid\s+\d+\/([^\s"\'\)]+)/i', $error_message, $matches ) ) {
					$invalid_sku = trim( $matches[1] );
				}
				
				$error_message = __( 'Invalid SKU: The SKU "%s" is not valid in ASYAD Master SKU List. Please contact ASYAD Express to add this SKU to your Master List, or use a valid SKU from your existing Master List.', 'order-api-integration' );
				if ( ! empty( $invalid_sku ) ) {
					$error_message = sprintf( $error_message, $invalid_sku );
				} else {
					$error_message = __( 'Invalid SKU: One or more products have invalid SKU. Please ensure all products have valid SKUs from ASYAD Master SKU List.', 'order-api-integration' );
				}
				$error_message .= ' ' . __( 'Note: Custom SKUs (like HB-250-001) will not work. You must use SKUs from ASYAD Master SKU List only.', 'order-api-integration' );
			}

			$error_msg = sprintf(
				/* translators: 1: HTTP status code, 2: Error message */
				__( 'API Error [%1$d]: %2$s', 'order-api-integration' ),
				$response_code,
				$error_message
			);
			error_log( 'OAPI Error: ' . $error_msg );
			
			return new WP_Error( 
				'api_error', 
				$error_message, 
				array( 
					'status' => $response_code, 
					'response' => $response_data,
					'raw_body' => $response_body,
				) 
			);
		}

		return array(
			'code'     => $response_code,
			'body'     => $response_data,
			'headers'  => wp_remote_retrieve_headers( $response ),
			'raw_body' => $response_body,
		);
	}

	/**
	 * GET request
	 *
	 * @param string $endpoint API endpoint.
	 * @param array  $headers Additional headers.
	 * @param bool   $require_auth Whether to require authentication token.
	 * @return array|WP_Error
	 */
	public function get( $endpoint, $headers = array(), $require_auth = true ) {
		return $this->request( $endpoint, 'GET', array(), $headers, $require_auth );
	}

	/**
	 * POST request
	 *
	 * @param string $endpoint API endpoint.
	 * @param array  $body Request body.
	 * @param array  $headers Additional headers.
	 * @param bool   $require_auth Whether to require authentication token.
	 * @return array|WP_Error
	 */
	public function post( $endpoint, $body = array(), $headers = array(), $require_auth = true ) {
		return $this->request( $endpoint, 'POST', $body, $headers, $require_auth );
	}

	/**
	 * PUT request
	 *
	 * @param string $endpoint API endpoint.
	 * @param array  $body Request body.
	 * @param array  $headers Additional headers.
	 * @param bool   $require_auth Whether to require authentication token.
	 * @return array|WP_Error
	 */
	public function put( $endpoint, $body = array(), $headers = array(), $require_auth = true ) {
		return $this->request( $endpoint, 'PUT', $body, $headers, $require_auth );
	}

	/**
	 * DELETE request
	 *
	 * @param string $endpoint API endpoint.
	 * @param array  $headers Additional headers.
	 * @param bool   $require_auth Whether to require authentication token.
	 * @return array|WP_Error
	 */
	public function delete( $endpoint, $headers = array(), $require_auth = true ) {
		return $this->request( $endpoint, 'DELETE', array(), $headers, $require_auth );
	}

	/**
	 * Log API request
	 *
	 * @param string $url Request URL.
	 * @param string $method HTTP method.
	 * @param array  $args Request arguments.
	 */
	private function log_request( $url, $method, $args ) {
		$log_data = array(
			'url'    => $url,
			'method' => $method,
			'headers' => $args['headers'],
		);

		if ( isset( $args['body'] ) ) {
			$log_data['body'] = $args['body'];
		}

		error_log( 'OAPI Request: ' . wp_json_encode( $log_data ) );
	}

	/**
	 * Log API response
	 *
	 * @param array|WP_Error $response API response.
	 */
	private function log_response( $response ) {
		if ( is_wp_error( $response ) ) {
			error_log( 'OAPI Response Error: ' . $response->get_error_message() );
		} else {
			$log_data = array(
				'code' => wp_remote_retrieve_response_code( $response ),
				'body' => wp_remote_retrieve_body( $response ),
			);
			error_log( 'OAPI Response: ' . wp_json_encode( $log_data ) );
		}
	}
}

