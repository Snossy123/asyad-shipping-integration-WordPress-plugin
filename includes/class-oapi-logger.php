<?php
/**
 * Logger class for Order API Integration
 *
 * Uses WooCommerce WC_Logger to create log files that appear in WooCommerce → Status → Logs
 *
 * @package Order_API_Integration
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * OAPI_Logger class
 *
 * Wrapper around WC_Logger for consistent logging
 */
class OAPI_Logger {

	/**
	 * Logger instance
	 *
	 * @var WC_Logger
	 */
	private static $logger = null;

	/**
	 * Log source name (appears in WooCommerce Logs)
	 *
	 * @var string
	 */
	private static $source = 'order-api-integration';

	/**
	 * Get logger instance
	 *
	 * @return WC_Logger
	 */
	private static function get_logger() {
		if ( null === self::$logger ) {
			if ( class_exists( 'WC_Logger' ) ) {
				self::$logger = wc_get_logger();
			}
		}
		return self::$logger;
	}

	/**
	 * Log a message
	 *
	 * @param string $message Log message.
	 * @param string $level Log level (info, error, warning, debug).
	 * @param array  $context Additional context data.
	 */
	public static function log( $message, $level = 'info', $context = array() ) {
		$logger = self::get_logger();
		
		if ( ! $logger ) {
			// Fallback to error_log if WC_Logger not available
			error_log( 'OAPI [' . strtoupper( $level ) . ']: ' . $message );
			return;
		}

		// Format message with context
		$formatted_message = $message;
		if ( ! empty( $context ) ) {
			$formatted_message .= ' | Context: ' . wp_json_encode( $context );
		}

		// Log to WooCommerce logger
		$logger->log( $level, $formatted_message, array( 'source' => self::$source ) );
	}

	/**
	 * Log info message
	 *
	 * @param string $message Log message.
	 * @param array  $context Additional context data.
	 */
	public static function info( $message, $context = array() ) {
		self::log( $message, 'info', $context );
	}

	/**
	 * Log error message
	 *
	 * @param string $message Log message.
	 * @param array  $context Additional context data.
	 */
	public static function error( $message, $context = array() ) {
		self::log( $message, 'error', $context );
	}

	/**
	 * Log warning message
	 *
	 * @param string $message Log message.
	 * @param array  $context Additional context data.
	 */
	public static function warning( $message, $context = array() ) {
		self::log( $message, 'warning', $context );
	}

	/**
	 * Log debug message
	 *
	 * @param string $message Log message.
	 * @param array  $context Additional context data.
	 */
	public static function debug( $message, $context = array() ) {
		self::log( $message, 'debug', $context );
	}

	/**
	 * Log API request
	 *
	 * @param string $endpoint API endpoint.
	 * @param string $method HTTP method.
	 * @param array  $data Request data.
	 */
	public static function log_request( $endpoint, $method, $data = array() ) {
		$message = sprintf( 'API Request: %s %s', strtoupper( $method ), $endpoint );
		$context = array(
			'endpoint' => $endpoint,
			'method'   => $method,
			'data'     => $data,
		);
		self::debug( $message, $context );
	}

	/**
	 * Log API response
	 *
	 * @param string $endpoint API endpoint.
	 * @param int    $status_code HTTP status code.
	 * @param array  $response Response data.
	 */
	public static function log_response( $endpoint, $status_code, $response = array() ) {
		$message = sprintf( 'API Response: %s %s (Status: %d)', $endpoint, $status_code >= 400 ? 'FAILED' : 'SUCCESS', $status_code );
		$context = array(
			'endpoint'    => $endpoint,
			'status_code' => $status_code,
			'response'    => $response,
		);
		
		if ( $status_code >= 400 ) {
			self::error( $message, $context );
		} else {
			self::info( $message, $context );
		}
	}

	/**
	 * Log order operation
	 *
	 * @param string $operation Operation name (push, track, cancel, etc.).
	 * @param int    $order_id Order ID.
	 * @param string $status Status (success, error).
	 * @param string $message Additional message.
	 * @param array  $context Additional context.
	 */
	public static function log_order_operation( $operation, $order_id, $status, $message = '', $context = array() ) {
		$log_message = sprintf( 
			'Order %s: Order #%d - %s %s',
			ucfirst( $operation ),
			$order_id,
			strtoupper( $status ),
			$message ? '- ' . $message : ''
		);
		
		$context = array_merge( array(
			'operation' => $operation,
			'order_id'  => $order_id,
			'status'    => $status,
		), $context );
		
		if ( 'error' === $status ) {
			self::error( $log_message, $context );
		} else {
			self::info( $log_message, $context );
		}
	}
}

