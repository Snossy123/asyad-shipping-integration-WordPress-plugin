<?php
/**
 * Settings management class
 *
 * @package Order_API_Integration
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * OAPI_Settings class
 */
class OAPI_Settings {

	/**
	 * Settings option name
	 *
	 * @var string
	 */
	const OPTION_NAME = 'oapi_settings';

	/**
	 * Default settings
	 *
	 * @var array
	 */
	private $defaults = array(
		'api_base_url' => '',
		'api_token'    => '',
		'api_username' => '',
		'api_password' => '',
		'enabled'      => false,
		'auto_sync'    => true,
		'debug_mode'   => false,
		'warehouse_name' => 'DUBAI_FC', // Default warehouse name
	);

	/**
	 * Get settings
	 *
	 * @return array
	 */
	public function get_settings() {
		$settings = get_option( self::OPTION_NAME, array() );
		return wp_parse_args( $settings, $this->defaults );
	}

	/**
	 * Get a specific setting
	 *
	 * @param string $key Setting key.
	 * @param mixed  $default Default value if not found.
	 * @return mixed
	 */
	public function get_setting( $key, $default = null ) {
		$settings = $this->get_settings();
		
		if ( isset( $settings[ $key ] ) ) {
			return $settings[ $key ];
		}

		if ( null !== $default ) {
			return $default;
		}

		return isset( $this->defaults[ $key ] ) ? $this->defaults[ $key ] : null;
	}

	/**
	 * Update settings
	 *
	 * @param array $new_settings New settings to save.
	 * @return bool
	 */
	public function update_settings( $new_settings ) {
		$current_settings = $this->get_settings();
		$updated_settings = wp_parse_args( $new_settings, $current_settings );
		
		// Sanitize settings
		$updated_settings = $this->sanitize_settings( $updated_settings );
		
		return update_option( self::OPTION_NAME, $updated_settings );
	}

	/**
	 * Update a specific setting
	 *
	 * @param string $key Setting key.
	 * @param mixed  $value Setting value.
	 * @return bool
	 */
	public function update_setting( $key, $value ) {
		$settings = $this->get_settings();
		$settings[ $key ] = $value;
		$settings = $this->sanitize_settings( $settings );
		
		return update_option( self::OPTION_NAME, $settings );
	}

	/**
	 * Sanitize settings
	 *
	 * @param array $settings Settings to sanitize.
	 * @return array
	 */
	private function sanitize_settings( $settings ) {
		$sanitized = array();

		if ( isset( $settings['api_base_url'] ) ) {
			$sanitized['api_base_url'] = esc_url_raw( trim( $settings['api_base_url'] ) );
		}

		if ( isset( $settings['api_token'] ) ) {
			$sanitized['api_token'] = sanitize_text_field( trim( $settings['api_token'] ) );
		}

		if ( isset( $settings['api_username'] ) ) {
			$sanitized['api_username'] = sanitize_text_field( trim( $settings['api_username'] ) );
		}

		if ( isset( $settings['api_password'] ) ) {
			// Don't sanitize password as it may contain special characters
			$sanitized['api_password'] = $settings['api_password'];
		}

		if ( isset( $settings['enabled'] ) ) {
			$sanitized['enabled'] = (bool) $settings['enabled'];
		}

		if ( isset( $settings['auto_sync'] ) ) {
			$sanitized['auto_sync'] = (bool) $settings['auto_sync'];
		}

		if ( isset( $settings['debug_mode'] ) ) {
			$sanitized['debug_mode'] = (bool) $settings['debug_mode'];
		}

		if ( isset( $settings['warehouse_name'] ) ) {
			$sanitized['warehouse_name'] = sanitize_text_field( trim( $settings['warehouse_name'] ) );
		}

		return wp_parse_args( $sanitized, $this->get_settings() );
	}

	/**
	 * Check if plugin is enabled
	 *
	 * @return bool
	 */
	public function is_enabled() {
		return (bool) $this->get_setting( 'enabled' );
	}

	/**
	 * Check if auto sync is enabled
	 *
	 * @return bool
	 */
	public function is_auto_sync_enabled() {
		return (bool) $this->get_setting( 'auto_sync' );
	}

	/**
	 * Check if debug mode is enabled
	 *
	 * @return bool
	 */
	public function is_debug_mode() {
		return (bool) $this->get_setting( 'debug_mode' );
	}

	/**
	 * Get API base URL
	 *
	 * @return string
	 */
	public function get_api_base_url() {
		return $this->get_setting( 'api_base_url', '' );
	}

	/**
	 * Get API token
	 *
	 * @return string
	 */
	public function get_api_token() {
		return $this->get_setting( 'api_token', '' );
	}
}

