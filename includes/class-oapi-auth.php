<?php
/**
 * API Authentication class
 *
 * @package Order_API_Integration
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * OAPI_Auth class
 *
 * Handles authentication with the external API
 */
class OAPI_Auth {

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
	 * Transient name for storing auth token
	 *
	 * @var string
	 */
	private $token_transient = 'oapi_auth_token';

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
	 * Login to API and get authentication token
	 *
	 * Endpoint: POST /login
	 * Request body: { "username": "...", "password": "..." }
	 * Response: { "token": "...", "expires_in": 3600 } (structure may vary)
	 *
	 * @param string $username Username/email for login.
	 * @param string $password Password for login.
	 * @return array|WP_Error Response with token or WP_Error on failure.
	 */
	public function login( $username = '', $password = '' ) {
		// Get credentials from settings if not provided
		if ( empty( $username ) || empty( $password ) ) {
			$username = $this->settings->get_setting( 'api_username', '' );
			$password = $this->settings->get_setting( 'api_password', '' );
		}

		if ( empty( $username ) || empty( $password ) ) {
			$error_msg = __( 'Username and password are required for login.', 'order-api-integration' );
			error_log( 'OAPI Auth Error: ' . $error_msg );
			return new WP_Error( 'missing_credentials', $error_msg );
		}

		$credentials = array(
			'username' => sanitize_text_field( $username ),
			'password' => $password, // Don't sanitize password as it may contain special chars
		);

		// Endpoint: POST /login
		$endpoint = '/login';

		// Login endpoint doesn't require authentication
		$response = $this->client->post( $endpoint, $credentials, array(), false );

		if ( is_wp_error( $response ) ) {
			error_log( 'OAPI Login Error: ' . $response->get_error_message() );
			return $response;
		}

		// Parse response per ASYADExpress API documentation
		// Response structure: { "status": 302, "message": "...", "data": { "id": "...", "token": "...", "email": "...", "merchant_code": "..." } }
		$token = null;
		$expires_in = 3600; // Default 1 hour (not provided in API response)

		if ( is_array( $response['body'] ) ) {
			// Per API docs: token is in data.token
			if ( isset( $response['body']['data']['token'] ) ) {
				$token = sanitize_text_field( $response['body']['data']['token'] );
			} elseif ( isset( $response['body']['data']['access_token'] ) ) {
				$token = sanitize_text_field( $response['body']['data']['access_token'] );
			} elseif ( isset( $response['body']['token'] ) ) {
				// Fallback for other response formats
				$token = sanitize_text_field( $response['body']['token'] );
			}

			// Try to get expiry time (not in API docs but check anyway)
			if ( isset( $response['body']['expires_in'] ) ) {
				$expires_in = absint( $response['body']['expires_in'] );
			} elseif ( isset( $response['body']['data']['expires_in'] ) ) {
				$expires_in = absint( $response['body']['data']['expires_in'] );
			}
		} elseif ( is_string( $response['body'] ) ) {
			// Token might be returned as plain string (unlikely per API docs)
			$token = sanitize_text_field( $response['body'] );
		}

		if ( empty( $token ) ) {
			$error_msg = __( 'Token not found in login response.', 'order-api-integration' );
			error_log( 'OAPI Login Error: ' . $error_msg . ' | Response: ' . wp_json_encode( $response['body'] ) );
			return new WP_Error( 'no_token', $error_msg, $response );
		}

		// Store token in settings
		$this->settings->update_setting( 'api_token', $token );

		// Store token in transient (expires 5 minutes before actual expiry)
		$expiry_time = max( 300, $expires_in - 300 ); // At least 5 minutes
		set_transient( $this->token_transient, $token, $expiry_time );

		error_log( 'OAPI Login Success: Token stored (expires in ' . $expires_in . ' seconds)' );
		OAPI_Logger::info( 'Login successful: Token stored', array(
			'expires_in' => $expires_in,
			'merchant_code' => isset( $response_data['data']['merchant_code'] ) ? $response_data['data']['merchant_code'] : '',
		) );

		return $response;
	}

	/**
	 * Get account information
	 *
	 * Endpoint: GET /me
	 * Requires: Bearer token authentication
	 *
	 * @return array|WP_Error Response with account data or WP_Error on failure.
	 */
	public function get_account() {
		// Endpoint: GET /me
		$endpoint = '/me';

		$response = $this->client->get( $endpoint );

		if ( is_wp_error( $response ) ) {
			error_log( 'OAPI Get Account Error: ' . $response->get_error_message() );
			return $response;
		}

		return $response;
	}

	/**
	 * Get current authentication token
	 *
	 * @return string|false Token or false if not available
	 */
	public function get_token() {
		$token = get_transient( $this->token_transient );
		
		if ( false === $token ) {
			// Try to get from settings
			$token = $this->settings->get_api_token();
		}

		return $token;
	}

	/**
	 * Check if user is authenticated
	 *
	 * @return bool
	 */
	public function is_authenticated() {
		$token = $this->get_token();
		return ! empty( $token );
	}

	/**
	 * Logout and clear authentication token
	 *
	 * Note: The API may not have a logout endpoint.
	 * This method clears the stored token locally.
	 *
	 * @return bool True on success.
	 */
	public function logout() {
		// Clear token from settings
		$this->settings->update_setting( 'api_token', '' );

		// Clear token from transient
		delete_transient( $this->token_transient );

		error_log( 'OAPI Logout: Token cleared' );
		OAPI_Logger::info( 'Logout: Token cleared' );

		return true;
	}

	/**
	 * Refresh authentication token
	 *
	 * Note: If the API doesn't support token refresh, this will attempt to login again.
	 *
	 * @return array|WP_Error Response with new token or WP_Error on failure.
	 */
	public function refresh_token() {
		// Try to login again to get a new token
		$username = $this->settings->get_setting( 'api_username', '' );
		$password = $this->settings->get_setting( 'api_password', '' );

		if ( empty( $username ) || empty( $password ) ) {
			return new WP_Error( 'missing_credentials', __( 'Username and password are required to refresh token.', 'order-api-integration' ) );
		}

		return $this->login( $username, $password );
	}
}
